<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Controller;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\InvalidSettingException;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessQueryRejected;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Exception\SearchAccountUnfinished;
use OCA\PaperlessUnifiedSearch\Model\Explanation;
use OCA\PaperlessUnifiedSearch\Model\PublicConfig;
use OCA\PaperlessUnifiedSearch\Model\SearchAccount;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\DocumentOwners;
use OCA\PaperlessUnifiedSearch\Service\DocumentTabs;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\PaperlessNames;
use OCA\PaperlessUnifiedSearch\Service\PaperlessObjects;
use OCA\PaperlessUnifiedSearch\Service\SearchAccountSetup;
use OCA\PaperlessUnifiedSearch\Service\SearchDiagnostics;
use OCA\PaperlessUnifiedSearch\Service\SearchTrial;
use OCA\PaperlessUnifiedSearch\Service\SettingsMessages;
use OCA\PaperlessUnifiedSearch\Service\SettingsState;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Throwable;

/**
 * The routes of the settings page. Every one of them passes Nextcloud's checks of the
 * login, the administrator and the CSRF token, as it opts out of none of them;
 * SettingsControllerRoutesTest makes sure it stays so.
 *
 * @psalm-import-type Light from SettingsState
 */
final class SettingsController extends Controller {
	/**
	 * The code of a refusal when something failed that the settings don't know of, such as
	 * the database.
	 */
	private const CODE_INTERNAL = 'internal';

	/**
	 * The code of a set-up of the search account that failed halfway, after which the user
	 * remains in Paperless.
	 */
	private const CODE_ACCOUNT_LEFT = 'search_account_left';

	/**
	 * How many documents of the ranking of Paperless Try a search goes through: those
	 * that an administrator reads in one table.
	 */
	public const TRY_LIMIT = 20;

	/** How many accounts the fields for an account suggest, as many as a list shows at once. */
	private const SUGGESTED_USERS = 10;

	public function __construct(
		string $appName,
		IRequest $request,
		private ConfigService $configService,
		private PaperlessApiService $paperlessApi,
		private SearchDiagnostics $diagnostics,
		private SettingsMessages $messages,
		private IL10N $l10n,
		private LoggerInterface $logger,
		private SearchTrial $trial,
		private IUserManager $userManager,
		private IUserSession $userSession,
		private IEventDispatcher $events,
		private PaperlessNames $names,
		private SearchAccountSetup $accountSetup,
		private DocumentOwners $documentOwners,
		private SettingsState $state,
		private DocumentTabs $tabs,
		private PaperlessObjects $objects,
		private IGroupManager $groupManager,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Saves the settings once Paperless answers at the URL with the token, with what the
	 * account of the token may do beyond what the search needs, or may not do of what the
	 * results show, which the answer names as warnings and saving doesn't refuse. Like
	 * Disconnect, it asks for the password of the administrator when it wasn't confirmed
	 * in the last 30 minutes. $allowLocal lets Nextcloud reach this Paperless, and only
	 * this one, at an address of the local network, $personalAlwaysSearch lets users
	 * include Paperless in all their searches, in their personal settings, and
	 * $newDocumentAlerts lets them ask for a notification about new documents there. The tab
	 * in the sidebar of Files shows with $documentTab, with $documentTabComplete also what no
	 * result of the search shows, with $documentTabNotes the notes of the document, and with
	 * $publicUrl a link to Paperless, for the members of $linkGroup or for everyone. A save without one of these keeps its stored choice, so that
	 * no script turns it back on.
	 * After a save, the search asks Paperless anew for its users and for its lists of
	 * correspondents, types and tags, also when it refused them a moment ago, as before the
	 * account got View for Users or View for Tag.
	 *
	 * A refusal answers the message to show, in the language of the administrator, and a
	 * code that says what failed, such as unauthorized or invalid_url. A failed test of the
	 * connection also goes into the log, with the error of the request but without the
	 * token and the query of a URL.
	 *
	 * While a connection is stored, a failed test of the connection still saves the options
	 * that don't depend on Paperless, the archive account, the three switches and the tab in
	 * the sidebar of Files, and keeps the stored URL, token and choice of the local network:
	 * so an administrator can turn off Always include Paperless in global search exactly while
	 * Paperless is down, slow or being moved. The answer is then the settings as stored, with connectionFailure,
	 * the message and the code of the failure, as a refusal has them.
	 *
	 * @return JSONResponse<Http::STATUS_OK, PublicConfig|array{connectionFailure: array{message: string, code: string}, ...<string, mixed>}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string, code: string}, array{}>
	 */
	#[FrontpageRoute(verb: 'POST', url: '/settings')]
	#[PasswordConfirmationRequired]
	public function save(string $url, #[SensitiveParameter] string $token = '', bool $alwaysSearch = false, string $archiveOwner = '', bool $allowLocal = false, ?bool $personalAlwaysSearch = null, ?bool $newDocumentAlerts = null, ?bool $documentTab = null, ?bool $documentTabComplete = null, ?string $publicUrl = null, ?string $linkGroup = null, ?bool $documentTabNotes = null): JSONResponse {
		$effectiveToken = '';
		try {
			$normalizedUrl = $this->configService->normalizeUrl($url);
			$effectiveToken = $this->configService->resolveToken($token, $normalizedUrl);
			$owner = $this->configService->resolveArchiveOwner($archiveOwner);
			$personal = $personalAlwaysSearch ?? $this->configService->isPersonalAlwaysSearchAllowed();
			$tab = $this->tabs->choose($documentTab, $documentTabComplete, $publicUrl, $linkGroup, $documentTabNotes);
			try {
				$status = $this->paperlessApi->probe($normalizedUrl, $effectiveToken, $allowLocal);
			} catch (PaperlessRequestException $exception) {
				$cause = $exception->getPrevious() ?? $exception;
				$this->logger->warning('The test of the connection to Paperless failed: {reason} ({errorType}: {detail})', [
					'app' => AppConstants::APP_ID,
					'reason' => $exception->reason->value,
					'errorType' => $cause::class,
					'detail' => SearchDiagnostics::describe($cause->getMessage(), [$effectiveToken]),
				]);
				if (!$this->configService->isConfigured()) {
					return $this->refusal($this->messages->forFailure($exception), $exception->reason->value);
				}

				return new JSONResponse([
					...$this->configService->saveOptions($alwaysSearch, $owner, $personal, $newDocumentAlerts, $tab)->jsonSerialize(),
					'connectionFailure' => [
						'message' => $this->messages->forFailure($exception) . ' ' . $this->messages->forOptionsWithoutConnection(),
						'code' => $exception->reason->value,
					],
				]);
			}
			$config = $this->configService->save($normalizedUrl, $effectiveToken, $alwaysSearch, $owner, $allowLocal, $status->version, $personal, $status->tokenWarnings, $newDocumentAlerts, $tab);
			$this->documentOwners->forget();
			$this->names->forget();
			$this->objects->forget();

			return new JSONResponse($config);
		} catch (InvalidSettingException $exception) {
			return $this->refusal($this->messages->forSetting($exception->problem, trim($archiveOwner)), $exception->problem->value);
		} catch (Throwable $exception) {
			$this->logger->error('The settings of Paperless Unified Search could not be saved ({errorType}: {detail})', [
				'app' => AppConstants::APP_ID,
				'errorType' => $exception::class,
				'detail' => SearchDiagnostics::describe($exception->getMessage(), [$effectiveToken]),
			]);

			return $this->refusal(
				$this->l10n->t('The settings could not be saved. The log of Nextcloud has the details.'),
				self::CODE_INTERNAL,
				Http::STATUS_INTERNAL_SERVER_ERROR,
			);
		}
	}

	/**
	 * Create the search account in Paperless (decision 0012): with the token of a superuser
	 * of Paperless, which serves these requests alone and is neither stored, nor logged,
	 * nor answered, it adds the user nextcloud-search, which may only view, and saves the
	 * settings with its token, as save() does with a token entered, so that the warnings
	 * about the token stay silent. $viewNew adds a workflow that lets it view each new
	 * document, and $viewExisting adds it to the permission to view of the documents,
	 * correspondents, document types and tags that Paperless has. Nothing in Paperless
	 * changes while the URL or the archive account is invalid, and a set-up that fails
	 * halfway removes the user again. Like save(), it asks for the password of the
	 * administrator, and its refusals have a message and a code; the log and the audit
	 * log record which administrator created the account.
	 *
	 * @return JSONResponse<Http::STATUS_OK, SearchAccount, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string, code: string}, array{}>
	 */
	#[FrontpageRoute(verb: 'POST', url: '/settings/account')]
	#[PasswordConfirmationRequired]
	public function createAccount(string $url, #[SensitiveParameter] string $superuserToken = '', bool $viewNew = true, bool $viewExisting = true, bool $alwaysSearch = false, string $archiveOwner = '', bool $allowLocal = false, ?bool $personalAlwaysSearch = null, ?bool $newDocumentAlerts = null, ?bool $documentTab = null, ?bool $documentTabComplete = null, ?string $publicUrl = null, ?string $linkGroup = null, ?bool $documentTabNotes = null): JSONResponse {
		try {
			$normalizedUrl = $this->configService->normalizeUrl($url);
			$owner = $this->configService->resolveArchiveOwner($archiveOwner);
			$personal = $personalAlwaysSearch ?? $this->configService->isPersonalAlwaysSearchAllowed();
			$tab = $this->tabs->choose($documentTab, $documentTabComplete, $publicUrl, $linkGroup, $documentTabNotes);
			$account = $this->accountSetup->create(
				$normalizedUrl,
				$superuserToken,
				$allowLocal,
				$viewNew,
				$viewExisting,
				function (#[SensitiveParameter] string $token) use ($normalizedUrl, $alwaysSearch, $owner, $allowLocal, $personal, $newDocumentAlerts, $tab): PublicConfig {
					$status = $this->paperlessApi->probe($normalizedUrl, $token, $allowLocal);

					return $this->configService->save($normalizedUrl, $token, $alwaysSearch, $owner, $allowLocal, $status->version, $personal, $status->tokenWarnings, $newDocumentAlerts, $tab);
				},
				$tab->needsCustomFields(),
			);
		} catch (InvalidSettingException $exception) {
			return $this->refusal($this->messages->forSetting($exception->problem, trim($archiveOwner)), $exception->problem->value);
		} catch (SearchAccountUnfinished $exception) {
			$this->logFailedAccount(self::CODE_ACCOUNT_LEFT, $exception, $superuserToken);

			return $this->refusal($this->messages->forUnfinishedAccount($exception), self::CODE_ACCOUNT_LEFT);
		} catch (PaperlessRequestException $exception) {
			$this->logFailedAccount($exception->reason->value, $exception, $superuserToken);

			return $this->refusal($this->messages->forFailure($exception), $exception->reason->value);
		} catch (Throwable $exception) {
			$this->logFailedAccount(self::CODE_INTERNAL, $exception, $superuserToken);

			return $this->refusal(
				$this->l10n->t('The settings could not be saved. The log of Nextcloud has the details.'),
				self::CODE_INTERNAL,
				Http::STATUS_INTERNAL_SERVER_ERROR,
			);
		}

		$admin = $this->userSession->getUser()?->getUID() ?? '';
		$this->logger->info('{admin} created the search account {account} in Paperless', [
			'app' => AppConstants::APP_ID,
			'admin' => $admin,
			'account' => $account->username,
		]);
		$this->events->dispatchTyped(new CriticalActionPerformedEvent(
			'Paperless Unified Search: %s created the search account %s in Paperless',
			['admin' => $admin, 'account' => $account->username],
		));

		return new JSONResponse($account);
	}

	/**
	 * @return JSONResponse<Http::STATUS_OK, PublicConfig, array{}>
	 */
	#[FrontpageRoute(verb: 'DELETE', url: '/settings')]
	#[PasswordConfirmationRequired]
	public function reset(): JSONResponse {
		$config = $this->configService->reset();
		$this->diagnostics->clear();

		return new JSONResponse($config);
	}

	/**
	 * @return JSONResponse<Http::STATUS_OK, array{}, array{}>
	 */
	#[FrontpageRoute(verb: 'DELETE', url: '/settings/diagnostics')]
	public function clearDiagnostics(): JSONResponse {
		$this->diagnostics->clear();

		return new JSONResponse([]);
	}

	/**
	 * The state of the search at a glance, for the top of the settings: whether Paperless
	 * answers now, which the test of the connection finds out that occ runs as well, how the
	 * archive account shares its files, and whether searches work. The page asks for it once
	 * it has loaded and after each change of the settings.
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{state: array{connection: Light, archive: Light, searches: ?Light}, shares: ?array{summary: string, warnings: list<string>}}, array{}>
	 */
	#[FrontpageRoute(verb: 'GET', url: '/settings/state')]
	public function state(): JSONResponse {
		return new JSONResponse(['state' => $this->state->get(true), 'shares' => $this->state->shares()]);
	}

	/**
	 * The accounts of Nextcloud whose ID or name holds the text, for the fields of the settings
	 * that take the ID of one: administrators know people by their names, and every
	 * administrator sees every account in the list of accounts of Nextcloud anyway.
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{users: array<array-key, array{id: string, name: string}>}, array{}>
	 */
	#[FrontpageRoute(verb: 'GET', url: '/settings/users')]
	public function users(string $search = ''): JSONResponse {
		$search = trim($search);

		return new JSONResponse(['users' => $search === '' ? [] : array_map(
			static fn (IUser $user): array => ['id' => $user->getUID(), 'name' => $user->getDisplayName()],
			$this->userManager->searchDisplayName($search, self::SUGGESTED_USERS),
		)]);
	}

	/**
	 * The groups of Nextcloud whose ID or name holds the text, for the field of the settings that
	 * takes the ID of one, as users().
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{groups: array<array-key, array{id: string, name: string}>}, array{}>
	 */
	#[FrontpageRoute(verb: 'GET', url: '/settings/groups')]
	public function groups(string $search = ''): JSONResponse {
		$search = trim($search);

		return new JSONResponse(['groups' => $search === '' ? [] : array_map(
			static fn (IGroup $group): array => ['id' => $group->getGID(), 'name' => $group->getDisplayName()],
			$this->groupManager->search($search, self::SUGGESTED_USERS),
		)]);
	}

	/**
	 * Try a search: the documents that Paperless ranks first for the term, each with
	 * whether it shows to the user and, if not, why, as occ paperless_unified_search:search
	 * --explain finds it, for administrators without a shell. The answer names each
	 * document by its ID, its title and its tags alone, without its content, an excerpt or
	 * its file, and the log and the audit log record which administrator tried a search as
	 * whom, without the term. The names of the tags only add to the answer, as they do to a
	 * result: without them, the answer holds no tags. It also says whether Paperless Sync
	 * gives each user an archive of their own, whose documents show as files of no archive
	 * account, so that the page can say why. A term such as [P412] asks about document 412
	 * alone. For a term such as like:412 whose document 412
	 * doesn't show to the user, who then finds nothing, the answer has no documents and
	 * names that one with its verdict in hiddenSource.
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{user: string, archiveAccount: string, count: int, documents: list<array{id: int, title: string, tags: list<string>, verdict: string}>, fileError: bool, perUserArchives: bool, hiddenSource?: array{id: int, verdict: string}}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string, code: string}, array{}>
	 */
	#[FrontpageRoute(verb: 'POST', url: '/settings/try')]
	public function trySearch(string $term = '', string $user = ''): JSONResponse {
		$term = trim($term);
		$uid = trim($user);
		if ($term === '') {
			return $this->refusal($this->l10n->t('Enter a term to search for.'), 'no_term');
		}
		$account = $uid !== '' ? $this->userManager->get($uid) : null;
		if ($account === null) {
			return $this->refusal(
				$uid === '' ? $this->l10n->t('Enter the user ID of the account to search as.') : $this->l10n->t('There is no account %s.', [$uid]),
				'unknown_user',
			);
		}
		if (!$this->configService->isConfigured()) {
			return $this->refusal($this->l10n->t('Paperless is not connected yet. Save its URL and API token above first.'), 'not_configured');
		}
		$archiveOwner = $this->configService->getArchiveOwner();
		if ($archiveOwner === '') {
			return $this->refusal($this->l10n->t('No archive account exists, so the search shows no Paperless documents. Name the account that owns the synchronized files above.'), 'no_archive_account');
		}

		$admin = $this->userSession->getUser()?->getUID() ?? '';
		$this->logger->info('{admin} tried a search of Paperless as {user} in the settings', [
			'app' => AppConstants::APP_ID,
			'admin' => $admin,
			'user' => $account->getUID(),
		]);
		// The audit log of the app admin_audit records it whatever the log level.
		$this->events->dispatchTyped(new CriticalActionPerformedEvent(
			'Paperless Unified Search: %s tried a search as %s',
			['admin' => $admin, 'user' => $account->getUID()],
		));
		try {
			$tried = $this->trial->run($account, $term, self::TRY_LIMIT, $archiveOwner);
		} catch (PaperlessQueryRejected $rejection) {
			return match (true) {
				!$rejection->refusesTheDocument() => $this->refusal($this->l10n->t('Paperless can\'t read this term in its advanced syntax, such as a range of dates that isn\'t complete like created:[2026 to. Correct the term and try again.'), 'query_rejected'),
				PaperlessApiService::documentNamedBy($term) !== null => $this->refusal($this->l10n->t('The account of the API token finds no document %s in Paperless, so it shows to nobody: it was deleted there, or belongs to a user of Paperless who doesn\'t let that account view it.', [$term]), 'unknown_document'),
				default => $this->refusal($this->l10n->t('Paperless has no document with this ID that its account may view, so it can\'t find similar ones. Correct the term and try again.'), 'unknown_document'),
			};
		} catch (PaperlessRequestException $exception) {
			return $this->refusal($this->messages->forFailure($exception), $exception->reason->value);
		}

		$names = $this->names->of($tried->hits, PaperlessNames::TAGS);

		return new JSONResponse([
			'user' => $account->getUID(),
			'archiveAccount' => $archiveOwner,
			'count' => $tried->count,
			'documents' => array_map(
				static fn (Explanation $explanation): array => [
					'id' => $explanation->documentId,
					'title' => $tried->titleOf($explanation->documentId),
					'tags' => PaperlessNames::namesOf($tried->hits[$explanation->documentId] ?? [], 'tags', $names),
					'verdict' => $explanation->verdict->value,
				],
				$tried->explanations,
			),
			'fileError' => $tried->fileError !== null,
			// A document of a user's own archive of Paperless Sync is no file of the archive account.
			'perUserArchives' => $this->configService->hasPerUserArchives(),
		] + ($tried->hiddenSource === null ? [] : [
			'hiddenSource' => ['id' => $tried->hiddenSource->documentId, 'verdict' => $tried->hiddenSource->verdict->value],
		]));
	}

	/**
	 * A set-up of the search account that failed goes into the log with the code of its
	 * refusal and its cause, without the token of the superuser and the query of a URL.
	 */
	private function logFailedAccount(string $reason, Throwable $exception, #[SensitiveParameter] string $superuserToken): void {
		$cause = $exception->getPrevious() ?? $exception;
		$this->logger->warning('The search account could not be set up in Paperless: {reason} ({errorType}: {detail})', [
			'app' => AppConstants::APP_ID,
			'reason' => $reason,
			'errorType' => $cause::class,
			'detail' => SearchDiagnostics::describe($cause->getMessage(), [$superuserToken]),
		]);
	}

	/**
	 * @param Http::STATUS_BAD_REQUEST|Http::STATUS_INTERNAL_SERVER_ERROR $status
	 * @return JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string, code: string}, array{}>
	 */
	private function refusal(string $message, string $code, int $status = Http::STATUS_BAD_REQUEST): JSONResponse {
		return new JSONResponse(['message' => $message, 'code' => $code], $status);
	}
}
