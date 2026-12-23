<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Settings;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\RequestFailure;
use OCA\PaperlessUnifiedSearch\Model\DiagnosticsHistory;
use OCA\PaperlessUnifiedSearch\Model\PublicConfig;
use OCA\PaperlessUnifiedSearch\Model\SearchEvent;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\SearchDiagnostics;
use OCA\PaperlessUnifiedSearch\Service\SearchRest;
use OCA\PaperlessUnifiedSearch\Service\SettingsMessages;
use OCA\PaperlessUnifiedSearch\Service\SettingsState;
use OCA\PaperlessUnifiedSearch\Service\TrustedMounts;
use OCA\PaperlessUnifiedSearch\Settings\AdminSection;
use OCA\PaperlessUnifiedSearch\Settings\AdminSettings;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\MemoryAppConfig;
use OCA\PaperlessUnifiedSearch\Tests\Unit\NextcloudVersion;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Shares;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Constants;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Security\ICredentialsManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class AdminSettingsTest extends TestCase {
	use Accounts;
	use NextcloudVersion;
	use Shares;

	public function testTheFormShowsThePublicConfigAndTheRoutesOfTheSettings(): void {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key): string => match ($app . '.' . $key) {
			AppConstants::APP_ID . '.paperless_url' => 'https://paperless.example.com',
			'paperless_sync.target_user' => 'sync',
			default => '',
		});
		$config->method('getValueBool')->willReturn(true);

		$credentials = $this->createStub(ICredentialsManager::class);
		$credentials->method('retrieve')->willReturn('TEST_VALUE');

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->expects(self::exactly(8))
			->method('linkToRoute')
			->willReturnCallback(static fn (string $routeName): string => match ($routeName) {
				AppConstants::APP_ID . '.settings.save' => '/apps/paperless_unified_search/settings#save',
				AppConstants::APP_ID . '.settings.reset' => '/apps/paperless_unified_search/settings#reset',
				AppConstants::APP_ID . '.settings.clearDiagnostics' => '/apps/paperless_unified_search/settings/diagnostics',
				AppConstants::APP_ID . '.settings.trySearch' => '/apps/paperless_unified_search/settings/try',
				AppConstants::APP_ID . '.settings.createAccount' => '/apps/paperless_unified_search/settings/account',
				AppConstants::APP_ID . '.settings.state' => '/apps/paperless_unified_search/settings/state',
				AppConstants::APP_ID . '.settings.users' => '/apps/paperless_unified_search/settings/users',
				AppConstants::APP_ID . '.settings.groups' => '/apps/paperless_unified_search/settings/groups',
			});

		$form = $this->settings($config, $credentials, $urlGenerator)->getForm();

		self::assertSame(AppConstants::APP_ID, $form->getApp());
		self::assertSame('settings', $form->getTemplateName());
		self::assertSame(TemplateResponse::RENDER_AS_USER, $form->getRenderAs());

		$params = $form->getParams();
		self::assertSame('/apps/paperless_unified_search/settings#save', $params['saveUrl']);
		self::assertSame('/apps/paperless_unified_search/settings#reset', $params['resetUrl']);
		self::assertSame('/apps/paperless_unified_search/settings/diagnostics', $params['clearDiagnosticsUrl']);
		self::assertSame('/apps/paperless_unified_search/settings/try', $params['tryUrl']);
		self::assertSame('/apps/paperless_unified_search/settings/account', $params['accountUrl']);
		self::assertSame('/apps/paperless_unified_search/settings/state', $params['stateUrl']);
		self::assertSame('/apps/paperless_unified_search/settings/users', $params['usersUrl']);
		self::assertSame('/apps/paperless_unified_search/settings/groups', $params['groupsUrl']);
		self::assertSame('core: More from connected services', $params['connectedServices']);
		// The page asks Paperless itself, once it has loaded.
		self::assertSame(['pending', 'warning', 'ok'], array_column($params['state'], 'level'));
		// A form with a URL keeps it, whatever Paperless Sync names.
		self::assertSame('', $params['syncUrl']);
		self::assertFalse($params['syncAllowLocal']);
		self::assertInstanceOf(PublicConfig::class, $params['config']);
		self::assertSame([
			'url' => 'https://paperless.example.com',
			'tokenConfigured' => true,
			'alwaysSearch' => true,
			'archiveOwner' => '',
			'syncAccount' => 'sync',
			'tokenUnreadable' => false,
			'archiveOwnerMissing' => false,
			'allowLocal' => true,
			'paperlessVersion' => '',
			'paperlessApiVersion' => '',
			'personalAlwaysSearch' => true,
			'tokenWarnings' => [],
			'newDocumentAlerts' => true,
			'perUserArchives' => false,
			'documentTab' => true,
			'documentTabComplete' => true,
			'documentTabNotes' => true,
			'publicUrl' => '',
			'linkGroup' => '',
		], $params['config']->jsonSerialize());
		self::assertStringNotContainsString('TEST_VALUE', json_encode($params, JSON_THROW_ON_ERROR));
		self::assertNull($params['history']);
		self::assertSame([], $params['tokenWarnings']);
		// The shares of the account of Paperless Sync, the archive account in use.
		self::assertSame(['summary' => 'The archive account shares none of its files, so only it finds its documents.', 'warnings' => []], $params['shares']);
		self::assertSame(['sync'], $this->askedForSharesOf);
	}

	/**
	 * The empty form starts with the Paperless of Paperless Sync, as Paperless Sync stores
	 * its address and whether it runs in the local network: lazy values.
	 */
	public function testTheEmptyFormStartsWithThePaperlessOfPaperlessSync(): void {
		$config = new MemoryAppConfig();
		$config->seed('paperless_sync', 'paperless_url', ' http://paperless:8000/ ', lazy: true);
		$config->seed('paperless_sync', 'paperless_local_network', true, lazy: true);

		$params = $this->settings($config, $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class))->getForm()->getParams();

		self::assertSame('http://paperless:8000', $params['syncUrl']);
		self::assertTrue($params['syncAllowLocal']);
	}

	/**
	 * Next to the shares, the page names the Team folders and external storages whose
	 * files stand for documents too (decision 0019), and none without them.
	 */
	public function testTheFormNamesTheTrustedMounts(): void {
		$config = new MemoryAppConfig([AppConstants::APP_ID . '.' . TrustedMounts::KEY => 'team:3 external:7 share:4']);

		$params = $this->settings($config, $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class))->getForm()->getParams();

		self::assertSame('The files in these Team folders and external storages stand for documents too, for each user who may only read them there: team:3, external:7. occ paperless_unified_search:trusted-mounts changes them.', $params['trustedMounts']);
		self::assertNull($this->settings(new MemoryAppConfig(), $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class))->getForm()->getParams()['trustedMounts']);
	}

	/**
	 * The page names the users whom Paperless Sync lets see only the documents with some
	 * tags, as its table Tags that a user may see holds them (decision 0015), with the saved
	 * views by their names, or by their IDs without one, and nobody without Paperless Sync.
	 */
	public function testTheFormNamesTheUsersWithTags(): void {
		$config = new MemoryAppConfig();
		$config->seed('paperless_sync', 'user_tags', "robin = Robin, Household\nalex =\naccountant = Taxes, view:3, view:4", lazy: true);
		$config->seed('paperless_sync', 'known_user_views', '{"3":{"id":3,"name":"Tax return","other":false},"4":{"id":4,"name":"","other":false}}', lazy: true);

		$params = $this->settings($config, $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class))->getForm()->getParams();

		self::assertSame(['robin' => ['Robin', 'Household'], 'accountant' => ['Taxes', 'saved view Tax return', 'saved view 4']], $params['userTags']);
		self::assertSame([], $this->settings(new MemoryAppConfig(), $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class))->getForm()->getParams()['userTags']);
	}

	/**
	 * Below the archive account, the page says with whom it shares its files, and what is
	 * wrong with each share that allows changes.
	 */
	public function testTheFormSaysHowTheArchiveIsShared(): void {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key): string => $app . '.' . $key === AppConstants::APP_ID . '.archive_owner' ? 'sync' : '');
		$this->share(IShare::TYPE_GROUP, 'staff', '/Paperless', owner: 'sync');
		$this->share(IShare::TYPE_USER, 'sam', '/Paperless', Constants::PERMISSION_ALL, owner: 'sync');

		$params = $this->settings($config, $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class))->getForm()->getParams();

		self::assertSame([
			'summary' => 'Shared: 1 user, 1 group.',
			'warnings' => ['/Paperless is shared with the user sam with write permission, so the search shows sam none of the documents in it. Share it read-only.'],
		], $params['shares']);
	}

	/**
	 * The website has the help in English and in German.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function languagesOfTheWebsite(): array {
		$english = 'https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html#paperless-sync-gives-each-user-their-own-archive';
		$german = 'https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv';

		return [
			'German' => ['de', $german],
			'German, formal' => ['de_DE', $german],
			'English' => ['en', $english],
			'a language that the website lacks' => ['fr', $english],
		];
	}

	/**
	 * Below the archive account, the page warns when Paperless Sync gives each user the
	 * documents of their user of Paperless as files of their own, which the search doesn't
	 * show (#338), with a link to what to do on the website in the language of the
	 * administrator.
	 */
	#[DataProvider('languagesOfTheWebsite')]
	public function testTheFormWarnsOfTheArchivesForEachUserWithHelpInTheLanguageOfTheAdministrator(string $language, string $help): void {
		$config = new MemoryAppConfig();
		$config->seed('paperless_sync', 'target_user', 'sync', lazy: true);
		$config->seed('paperless_sync', 'ownership', 'per-user-shared', lazy: true);

		$params = $this->settings($config, $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class), $language)->getForm()->getParams();

		self::assertInstanceOf(PublicConfig::class, $params['config']);
		self::assertTrue($params['config']->perUserArchives);
		self::assertSame("Paperless Sync also puts copies of the documents that each user may view in Paperless into their own files, which the search doesn't show: it shows the files of the archive account and of the owner of each document.", $params['perUserArchives']);
		self::assertSame($help, $params['perUserArchivesHelp']);
	}

	/**
	 * The page shows the warnings about the account of the token that the last test of the
	 * connection found, in the language of the administrator.
	 */
	public function testTheFormNamesTheWarningsAboutTheToken(): void {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = '', bool $lazy = false): string => match ($app . '.' . $key) {
			AppConstants::APP_ID . '.paperless_url' => 'https://paperless.example.com',
			AppConstants::APP_ID . '.token_warnings' => $lazy ? 'superuser,hides_correspondents' : '',
			default => '',
		});
		$credentials = $this->createStub(ICredentialsManager::class);
		$credentials->method('retrieve')->willReturn('TEST_VALUE');

		$params = $this->settings($config, $credentials, $this->createStub(IURLGenerator::class))->getForm()->getParams();

		self::assertSame([
			'The API token belongs to a Superuser of Paperless: whoever gets hold of it can change and delete every document. Use the token of an account that may only view documents.',
			'The account of the API token may not view correspondents in Paperless, so results show without them. Give the account the permission View for Correspondents.',
		], $params['tokenWarnings']);
		self::assertInstanceOf(PublicConfig::class, $params['config']);
		self::assertSame(['superuser', 'hides_correspondents'], $params['config']->jsonSerialize()['tokenWarnings']);
	}

	/**
	 * After a move or a restore of Nextcloud with another secret in config.php, the stored
	 * token can't be decrypted. The page failed with HTTP 500 then, so that the token
	 * couldn't even be entered again (#99).
	 */
	public function testTheFormAsksForTheTokenAgainWhenTheStoredOneCannotBeDecrypted(): void {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key): string => match ($app . '.' . $key) {
			AppConstants::APP_ID . '.paperless_url' => 'https://paperless.example.com',
			AppConstants::APP_ID . '.archive_owner' => 'deleted',
			default => '',
		});
		$credentials = $this->createStub(ICredentialsManager::class);
		$credentials->method('retrieve')->willThrowException(new RuntimeException('HMAC does not match.'));

		$params = $this->settings($config, $credentials, $this->createStub(IURLGenerator::class))->getForm()->getParams();

		self::assertInstanceOf(PublicConfig::class, $params['config']);
		self::assertSame('https://paperless.example.com', $params['config']->url);
		self::assertFalse($params['config']->tokenConfigured);
		self::assertTrue($params['config']->tokenUnreadable);
		self::assertTrue($params['config']->archiveOwnerMissing);
		// Without an archive account, there are no shares to show.
		self::assertNull($params['shares']);
		self::assertSame([], $this->askedForSharesOf);
	}

	public function testTheFormShowsTheHistoryOfTheProblemsWithFormattedTimes(): void {
		$history = DiagnosticsHistory::start(1791400000)
			->with(new SearchEvent(1791500000, SearchEvent::KIND_FAILED, SearchEvent::STEP_FILES, 'RuntimeException', 'Storage unavailable', 12))
			->recovered(1791500060)
			->with(new SearchEvent(1791500100, SearchEvent::KIND_RETRIED, SearchEvent::STEP_PAPERLESS, 'ConnectException', '', 3001));
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueArray')->willReturn($history->jsonSerialize());

		$params = $this->settings($config, $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class))
			->getForm()
			->getParams();

		self::assertSame([
			'since' => 'at 1791400000',
			'failed' => 1,
			'retried' => 1,
			'lastFailure' => 'at 1791500000',
			'recovery' => 'at 1791500060',
			'events' => [
				['time' => 'at 1791500100', 'kind' => SearchEvent::KIND_RETRIED, 'step' => SearchEvent::STEP_PAPERLESS, 'error' => 'ConnectException', 'advice' => '', 'durationMs' => 3001],
				['time' => 'at 1791500000', 'kind' => SearchEvent::KIND_FAILED, 'step' => SearchEvent::STEP_FILES, 'error' => 'RuntimeException: Storage unavailable', 'advice' => '', 'durationMs' => 12],
			],
		], $params['history']);
	}

	/**
	 * A problem of a request to Paperless whose cause the history keeps says what failed and
	 * what to do in the words of the test of the connection, with the status of the answer;
	 * the error stays as it is beside it, for a bug report.
	 */
	public function testAProblemWithACauseGetsTheAdviceOfTheTestOfTheConnection(): void {
		$history = DiagnosticsHistory::start(1791400000)
			->with(new SearchEvent(1791500000, SearchEvent::KIND_FAILED, SearchEvent::STEP_PAPERLESS, 'PaperlessRequestException', 'Paperless returned HTTP 401.', 40, RequestFailure::Unauthorized, 401))
			->with(new SearchEvent(1791500100, SearchEvent::KIND_RETRIED, SearchEvent::STEP_PAPERLESS, 'ConnectException', 'cURL error 28: Connection timed out', 3001, RequestFailure::Timeout));
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueArray')->willReturn($history->jsonSerialize());

		$params = $this->settings($config, $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class))
			->getForm()
			->getParams();

		self::assertIsArray($params['history']);
		self::assertSame([
			['time' => 'at 1791500100', 'kind' => SearchEvent::KIND_RETRIED, 'step' => SearchEvent::STEP_PAPERLESS, 'error' => 'ConnectException: cURL error 28: Connection timed out', 'advice' => 'Paperless did not answer in time. Check that it runs and is not overloaded, then try again.', 'durationMs' => 3001],
			['time' => 'at 1791500000', 'kind' => SearchEvent::KIND_FAILED, 'step' => SearchEvent::STEP_PAPERLESS, 'error' => 'PaperlessRequestException: Paperless returned HTTP 401.', 'advice' => 'Paperless rejected the API token (HTTP 401). Check the token, and that its account may view documents.', 'durationMs' => 40],
		], $params['history']['events']);
	}

	public function testAHistoryOfRetriesOnlyHasNoLastFailureAndNoRecovery(): void {
		$history = DiagnosticsHistory::start(1791400000)
			->with(new SearchEvent(1791500100, SearchEvent::KIND_RETRIED, SearchEvent::STEP_PAPERLESS, 'ConnectException', 'cURL error 7', 3001));
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueArray')->willReturn($history->jsonSerialize());

		$params = $this->settings($config, $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class))
			->getForm()
			->getParams();

		self::assertIsArray($params['history']);
		self::assertSame('', $params['history']['lastFailure']);
		self::assertSame('', $params['history']['recovery']);
	}

	public function testAHistoryWithoutEventsShowsNoProblem(): void {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueArray')->willReturn(DiagnosticsHistory::start(1791400000)->jsonSerialize());

		$params = $this->settings($config, $this->createStub(ICredentialsManager::class), $this->createStub(IURLGenerator::class))
			->getForm()
			->getParams();

		self::assertNull($params['history']);
	}

	public function testTheFormHasASectionOfItsOwn(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$urlGenerator->method('imagePath')
			->willReturnCallback(static fn (string $app, string $image): string => "/apps/{$app}/img/{$image}");
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')
			->willReturnCallback(static fn (string $text): string => $text === 'Paperless Unified Search' ? 'Paperless-Suche' : $text);
		$settings = $this->settings($this->createStub(IAppConfig::class), $this->createStub(ICredentialsManager::class), $urlGenerator);
		$section = new AdminSection($l10n, $urlGenerator);

		self::assertSame(AppConstants::APP_ID, $section->getID());
		self::assertSame($section->getID(), $settings->getSection());
		self::assertSame('Paperless-Suche', $section->getName());
		// The monochrome icon, which Nextcloud turns white on the active section and in
		// its dark theme; the coloured one turned pink there.
		self::assertSame('/apps/paperless_unified_search/img/app-dark.svg', $section->getIcon());
		self::assertSame(55, $section->getPriority());
		self::assertSame(50, $settings->getPriority());
	}

	private function settings(IAppConfig $config, ICredentialsManager $credentials, IURLGenerator $urlGenerator, string $language = 'en'): AdminSettings {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('getLanguageCode')->willReturn($language);
		$formatter = $this->createStub(IDateTimeFormatter::class);
		$formatter->method('formatDateTime')->willReturnCallback(static function (mixed $timestamp, string $date, string $time): string {
			self::assertIsInt($timestamp);
			self::assertSame(['short', 'medium'], [$date, $time]);

			return 'at ' . $timestamp;
		});

		$configService = new ConfigService($config, $credentials, $this->accounts('sync'), $this->createStub(LoggerInterface::class), $this->createStub(IConfig::class));
		$diagnostics = new SearchDiagnostics($config, $this->createStub(ITimeFactory::class), $this->createStub(ICacheFactory::class));
		$cacheFactory = $this->createStub(ICacheFactory::class);
		$paperlessApi = new PaperlessApiService($configService, $this->createStub(IClientService::class), $diagnostics, $this->createStub(ITimeFactory::class), $this->createStub(IAppManager::class), new SearchRest($cacheFactory, $this->createStub(LoggerInterface::class)));
		$stateTime = $this->createStub(IDateTimeFormatter::class);
		$stateTime->method('formatDateTime')->willReturn('then');

		return new AdminSettings(
			$configService,
			$urlGenerator,
			$diagnostics,
			$formatter,
			new SettingsState($configService, $paperlessApi, $diagnostics, $this->archiveShares(), new SettingsMessages($l10n), $stateTime, $l10n),
			$this->connectedServices(),
			new SettingsMessages($l10n),
			new TrustedMounts($config),
		);
	}
}
