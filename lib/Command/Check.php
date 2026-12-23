<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Command;

use DateTimeImmutable;
use DateTimeZone;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Model\PaperlessStatus;
use OCA\PaperlessUnifiedSearch\Service\ArchiveShares;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\DocumentOwners;
use OCA\PaperlessUnifiedSearch\Service\NextcloudFileLocator;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\SearchDiagnostics;
use OCA\PaperlessUnifiedSearch\Service\SettingsMessages;
use OCA\PaperlessUnifiedSearch\Service\TrustedMounts;
use OCA\PaperlessUnifiedSearch\Service\UnseenMounts;
use OCP\IUser;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * occ paperless_unified_search:check: everything that the search needs, in one go. The
 * connection to Paperless, what the account of the API token may do, the archive account,
 * with a warning when Paperless Sync gives each user copies of the documents that they may
 * view, which the search doesn't show, how many documents of Paperless have a file of the
 * archive account, or of the user of their owner when Paperless Sync gives each owner an
 * archive, which the search can show, and with whom the archive account shares its
 * files, with a warning for each share that allows changes. It exits with 1 when the
 * search can show no document at all, also when no document has a file, and with 0
 * otherwise: an account that may do more or less than the search needs gets a warning,
 * and the search works with it, as it does with the copies for the users who may view a
 * document.
 */
final class Check extends Command {
	use ReportsProblems;

	/** How many documents a line of the check names at most, without --all. */
	private const EXAMPLES = 10;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private PaperlessApiService $paperlessApi,
		private NextcloudFileLocator $fileLocator,
		private SearchDiagnostics $diagnostics,
		private IUserManager $userManager,
		private SettingsMessages $messages,
		private ArchiveShares $archiveShares,
		private DocumentOwners $documentOwners,
		private TrustedMounts $trustedMounts,
		private UnseenMounts $unseenMounts,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('paperless_unified_search:check')
			->setDescription('Check the connection to Paperless-ngx, the API token, the archive account, how many documents have a file and how the archive is shared')
			->setHelp('Tests the connection to Paperless, warns when the account of the API token may change documents or may not view correspondents, document types and tags, checks that the archive account exists, warns when Paperless Sync also puts the documents that each user may view into their own files, which the search does not show, compares the documents of Paperless with the files whose names carry their markers, such as [P412], of the archive account and, when Paperless Sync gives each user the documents that they own, of the user of their owner, and lists with whom the archive account shares its files, with a warning for each share that allows changes. It names ten of the documents without a file, and ten that have a file but that Paperless no longer shows, and with --all each of them. With --json, it writes one object for a monitoring instead of the lines, which holds the same messages, the numbers of the documents and the IDs of each one without a file or without a document. Exits with 1 when the search can show no Paperless document, and with 0 otherwise.')
			->addOption('all', null, InputOption::VALUE_NONE, 'Name each document without a file, and each file without a document, not only ten')
			->addOption('json', null, InputOption::VALUE_NONE, 'Write what the check finds as JSON');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$report = new CheckReport($output, $input->getOption('json') === true, $this->configService->getUrl());
		$status = $this->checkTheConnection($output, $report);
		$archive = $this->checkTheArchiveAccount($report);
		$report->showsDocuments = $status !== null && $archive !== null
			&& $this->checkTheCoverage($report, $status, $archive, $input->getOption('all') === true);
		if ($archive !== null) {
			$this->checkTheShares($report, $archive);
		}
		$this->checkTheHistory($report);
		$report->finish();

		return $report->showsDocuments ? self::SUCCESS : self::FAILURE;
	}

	private function checkTheConnection(OutputInterface $output, CheckReport $report): ?PaperlessStatus {
		if (!$this->configService->isConfigured()) {
			$report->failed(self::whyNotConfigured($this->configService));

			return null;
		}

		try {
			// For the coverage, also where version 10 of the API lists no IDs with the first document.
			$status = $this->paperlessApi->probeTheSettings(withDocumentIds: true);
		} catch (PaperlessRequestException $exception) {
			self::requestFailed($output, $this->messages, $exception, [$this->configService->getToken()]);
			$report->found($this->messages->forFailure($exception));
			$report->failure = $exception->reason->value;

			return null;
		}

		$report->answers = true;
		$report->paperlessVersion = $status->version?->version;
		$report->apiVersion = $status->version?->apiVersion;
		$url = $this->configService->getUrl();
		$report->passed($status->version === null
			? sprintf('Paperless answers at %s.', $url)
			: sprintf('Paperless %s (API %s) answers at %s.', $status->version->version, $status->version->apiVersion, $url));
		$this->checkTheToken($report, $status);

		return $status;
	}

	/**
	 * What the account of the API token may do beyond what the search needs, or may not do
	 * of what the results show, as Paperless named it after the test of the connection.
	 */
	private function checkTheToken(CheckReport $report, PaperlessStatus $status): void {
		if ($status->tokenWarnings === null) {
			$report->noted($status->privilegesRefused
				? 'Paperless doesn\'t say what the account of the API token may do, so the check can\'t tell whether it may change documents. Give the account the permission View for UI Settings in Paperless, so that the check can tell.'
				: 'Paperless didn\'t answer in time, or not as Paperless does, what the account of the API token may do, so the check can\'t tell this time whether it may change documents, and the overview keeps the warnings of the last test. Run the check again.');

			return;
		}

		$warnings = $this->configService->shownTokenWarnings($status->tokenWarnings);
		if ($warnings === []) {
			$report->passed('The account of the API token may change no document, and may view correspondents, document types, tags and notes.');
		}
		foreach ($warnings as $warning) {
			$report->noted($this->messages->forTokenWarning($warning));
		}
	}

	private function checkTheArchiveAccount(CheckReport $report): ?IUser {
		$setting = $this->configService->getArchiveOwnerSetting();
		$named = $setting !== '' ? $setting : $this->configService->getSyncAccount();
		$archive = $named !== '' ? $this->userManager->get($named) : null;
		if ($archive === null) {
			$report->failed($named === ''
				? 'No archive account is set, and Paperless Sync names none, so the search shows no Paperless documents. Name the account that owns the synchronized files with occ paperless_unified_search:setup --archive-account.'
				: sprintf('The archive account "%s" does not exist, so the search shows no Paperless documents. Name the account that owns the synchronized files with occ paperless_unified_search:setup --archive-account.', $named));

			return null;
		}

		$report->archiveAccount = $archive->getUID();
		$report->passed($setting !== ''
			? sprintf('The archive account is %s.', $archive->getUID())
			: sprintf('The archive account is %s, the account of Paperless Sync.', $archive->getUID()));
		if ($this->configService->hasPerUserArchives()) {
			$report->noted(sprintf('%s See %s', $this->messages->forPerUserArchives(), $this->messages->perUserArchivesHelp()));
		}

		$unseen = $this->unseenMounts->warning($archive->getUID());
		if ($unseen !== null) {
			$report->noted($unseen);
		}

		return $archive;
	}

	/**
	 * Compares the documents of Paperless with the files of the archive account: by their
	 * IDs where Paperless lists them, and else only by their number. When Paperless Sync
	 * gives each owner an archive, the files of the user of the owner of each document count
	 * too, as for the search: the comparison looks through them where Paperless names the
	 * owners of the documents and its users, and otherwise says that it leaves them out, so
	 * that the documents without a file of the archive account may have one there.
	 *
	 * @param bool $nameAll whether to name each document that lacks its file or its place in
	 *                      Paperless, instead of the first ones
	 * @return bool whether the search can show a document, or Paperless has none to show
	 */
	private function checkTheCoverage(CheckReport $report, PaperlessStatus $status, IUser $archive, bool $nameAll): bool {
		$archived = $this->fileLocator->findArchivedDocumentIds($archive);
		$eachOwner = $this->configService->hasArchivesOfEachOwner();
		$owned = $eachOwner && $status->documentIds !== null && $status->documentIds !== [] ? $this->findTheFilesOfTheOwners() : null;
		$others = ($eachOwner && $owned === null ? ' Paperless Sync puts the documents of each user into their own files, which this count leaves out.' : '') . $this->trustedMountsLeftOut();
		$report->documents = $status->documentIds === null ? $status->documents : count($status->documentIds);
		if ($status->documentIds === null) {
			$report->noted(sprintf(
				'Coverage: %s document(s) have a file of the archive account; Paperless has %s document(s), without naming them.%s',
				number_format(count($archived)),
				number_format($status->documents),
				$others,
			));

			return self::showsDocuments($report, $archive, $others !== '' || $archived !== [] || $status->documents === 0);
		}

		$missing = array_diff($status->documentIds, $archived, $owned ?? []);
		$covered = count($status->documentIds) - count($missing);
		$report->withFile = $covered;
		$report->withoutFile = self::inOrder($missing);
		$coverage = sprintf(
			'Coverage: %s of %s Paperless document(s) have a file of the archive account%s.',
			number_format($covered),
			number_format(count($status->documentIds)),
			$owned === null ? '' : ' or of the user of their owner',
		);
		if ($missing === []) {
			$report->passed($coverage);
		} else {
			$report->noted(sprintf('%s Without one%s.%s', $coverage, self::named($missing, $nameAll), $others));
		}

		$unknown = array_diff($archived, $status->documentIds);
		$report->withoutDocument = self::inOrder($unknown);
		if ($unknown !== []) {
			$report->noted(sprintf(
				'%s document(s) have a file of the archive account, but the account of the API token doesn\'t see them in Paperless, maybe because they were deleted there%s.',
				number_format(count($unknown)),
				self::named($unknown, $nameAll),
			));
		}

		return self::showsDocuments($report, $archive, $others !== '' || $covered > 0 || $status->documentIds === [], $owned !== null);
	}

	/**
	 * The documents of a sentence by their IDs, in order, for its end: the first ones, with
	 * how to see the others, or each with --all.
	 *
	 * @param array<int, int> $documentIds
	 */
	private static function named(array $documentIds, bool $all): string {
		$documentIds = self::inOrder($documentIds);
		if ($all || count($documentIds) <= self::EXAMPLES) {
			return ': ' . implode(', ', $documentIds);
		}

		return sprintf(', among others: %s; --all names each', implode(', ', array_slice($documentIds, 0, self::EXAMPLES)));
	}

	/**
	 * @param array<int, int> $documentIds
	 * @return list<int>
	 */
	private static function inOrder(array $documentIds): array {
		sort($documentIds);

		return $documentIds;
	}

	/**
	 * The documents that have a file of the user whom Paperless Sync gives their owner, in
	 * the folders of that user, as the search finds them (decision 0013), or null when the
	 * check can't tell: when Paperless names no users, or not the owners of its documents.
	 * The users of Paperless come anew, not from the cache, so that the check tells what
	 * the search finds now, also right after the account got View for Users.
	 *
	 * @return ?list<int>
	 */
	private function findTheFilesOfTheOwners(): ?array {
		try {
			$documents = $this->paperlessApi->findDocumentOwners();
		} catch (Throwable) {
			// Such as a request without answer, or more documents than the check reads.
			return null;
		}
		$this->documentOwners->forget();
		$accounts = $this->documentOwners->accountsOf($documents);
		if ($accounts === null) {
			return null;
		}

		// Each user once; PHP would turn the key of an ID such as 1234 into a number.
		$users = [];
		foreach ($accounts as $account) {
			$users[$account->getUID()] = $account;
		}
		$owned = [];
		foreach ($users as $account) {
			$uid = $account->getUID();
			foreach ($this->fileLocator->findArchivedDocumentIds($account) as $documentId) {
				if (isset($accounts[$documentId]) && $accounts[$documentId]->getUID() === $uid) {
					$owned[] = $documentId;
				}
			}
		}

		return $owned;
	}

	/**
	 * The sentence that the count leaves out the files in the Team folders and external
	 * storages that the administrator trusts (decision 0019), which no account owns: who
	 * finds them there depends on who may only read them. Empty without such a mount.
	 */
	private function trustedMountsLeftOut(): string {
		$names = $this->trustedMounts->names();

		return $names === [] ? '' : sprintf(' The files in the trusted mounts %s stand for documents too, and this count leaves them out.', implode(', ', $names));
	}

	/**
	 * Says why the search shows no Paperless document although Paperless has some and the
	 * archive account exists, the mistake that the check is above all there to find.
	 *
	 * @param bool $shows whether a document has a file, or Paperless has none
	 * @param bool $ofTheOwners whether the files of the users of the owners counted as well
	 * @return bool the same, for the exit code of the check
	 */
	private static function showsDocuments(CheckReport $report, IUser $archive, bool $shows, bool $ofTheOwners = false): bool {
		if (!$shows) {
			$report->failed(sprintf(
				'No document of Paperless has a file of the archive account %s%s, so the search shows no Paperless documents. Name the account that owns the synchronized files with occ paperless_unified_search:setup --archive-account, and check that their names carry the markers of the documents, such as [P412].',
				$archive->getUID(),
				$ofTheOwners ? ' or of the user of its owner' : '',
			));
		}

		return $shows;
	}

	/**
	 * With whom the archive account shares its files, which decides who finds which
	 * document, and what is wrong with each share that allows changes: whoever may write
	 * into the archive can give a file the marker of any document.
	 */
	private function checkTheShares(CheckReport $report, IUser $archive): void {
		$overview = $this->archiveShares->of($archive->getUID());
		$warnings = $this->archiveShares->warnings($overview);
		$summary = $this->archiveShares->summarize($overview);
		if ($overview->shares === [] || $warnings !== [] || $overview->error !== null) {
			$report->noted($summary);
		} else {
			$report->passed($summary);
		}
		foreach ($warnings as $warning) {
			$report->noted($warning);
		}
	}

	/**
	 * Whether a search failed and none has worked since, as the history of the problems of
	 * the search in the settings keeps it.
	 */
	private function checkTheHistory(CheckReport $report): void {
		$history = $this->diagnostics->getHistory();
		if ($history === null || $history->lastFailureAt === null || !$history->awaitsRecovery()) {
			return;
		}

		$report->failingSince = (new DateTimeImmutable('@' . $history->lastFailureAt))->setTimezone(new DateTimeZone('UTC'));
		$report->noted(sprintf(
			'The last search failed at %s UTC, and none has worked since. The settings list the problems of the search.',
			$report->failingSince->format('Y-m-d H:i'),
		));
	}
}
