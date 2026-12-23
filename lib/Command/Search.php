<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Command;

use OCA\PaperlessUnifiedSearch\Exception\PaperlessQueryRejected;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Model\Explanation;
use OCA\PaperlessUnifiedSearch\Model\TriedSearch;
use OCA\PaperlessUnifiedSearch\Model\Verdict;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\SearchTrial;
use OCA\PaperlessUnifiedSearch\Service\SettingsMessages;
use OCA\PaperlessUnifiedSearch\Service\UserTags;
use OCP\IUser;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ paperless_unified_search:search: the search of a user, with the documents that
 * Paperless found and whether each shows to the user, and with --explain why not. The
 * search itself leaves out a document without a file of the archive account that the user
 * can open, without a trace: a search where Paperless found twelve documents that the
 * user may not open looks exactly like one where it found none.
 */
final class Search extends Command {
	use ReportsProblems;

	private const DEFAULT_LIMIT = 10;

	/** The most hits of one page of Paperless, as the app asks for them. */
	private const MAX_LIMIT = 50;

	/** The words of the table for each verdict. */
	private const LABELS = [
		'shown' => 'shown',
		'hidden' => 'hidden',
		'writable' => 'writable',
		'writable_mount' => 'writable mount',
		'not_shared' => 'not shared',
		'not_owned' => 'not owned',
		'other_owner' => 'other owner',
		'no_file' => 'no file',
		'not_tagged' => 'not tagged',
		'not_given' => 'not given',
	];

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private SearchTrial $trial,
		private IUserManager $userManager,
		private SettingsMessages $messages,
		private UserTags $userTags,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('paperless_unified_search:search')
			->setDescription('Search Paperless as a user, and see which documents show to the user and why the others don\'t')
			->setHelp(<<<'HELP'
				Searches Paperless for the term as the search of the user does, and lists the
				documents that Paperless ranks first, with whether each shows to the user. With
				--explain, each hidden document names its reason:

				  not shared   the archive account, or the user of its owner, has a file of it,
				               but hasn't shared it with the user
				  not owned    the user sees a file with its marker, but another account owns that file
				  other owner  the user sees a file with its marker of another user than the one
				               whom Paperless Sync gives the owner of the document
				  no file      no file of the archive account carries its marker, such as [P412]
				  not tagged   Paperless Sync lets the user see only the documents with some tags,
				               and the document has none of them in Paperless
				  not given    Paperless Sync lets the user see a saved view of Paperless, and has
				               put no copy of the document into the files of the user

				A term such as [P412], the marker in the name of its file, asks for document 412
				alone, so with --explain it says why that one doesn't show to the user.

				A term such as like:[P412] finds the documents similar to document 412 only for a
				user whom document 412 shows to, as in the search. For anyone else, the command
				says whether document 412 shows, and with --explain why not.
				HELP)
			->addArgument('user', InputArgument::REQUIRED, 'The ID of the Nextcloud account that searches')
			->addArgument('term', InputArgument::REQUIRED, 'What to search for, as in the search of Nextcloud')
			->addOption('limit', null, InputOption::VALUE_REQUIRED, 'How many documents of the ranking of Paperless to go through, up to ' . self::MAX_LIMIT, (string)self::DEFAULT_LIMIT)
			->addOption('explain', null, InputOption::VALUE_NONE, 'Name why each hidden document doesn\'t show')
			->addOption('json', null, InputOption::VALUE_NONE, 'Write the documents as JSON');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$uid = $input->getArgument('user');
		$term = trim($input->getArgument('term'));
		$limit = $input->getOption('limit');
		if (!ctype_digit($limit) || (int)$limit < 1 || (int)$limit > self::MAX_LIMIT) {
			self::error($output, sprintf('The limit is a number from 1 to %d.', self::MAX_LIMIT));

			return self::INVALID;
		}
		if ($term === '') {
			self::error($output, 'Name a term to search for.');

			return self::INVALID;
		}

		$user = $this->userManager->get($uid);
		if ($user === null) {
			self::error($output, sprintf('There is no account "%s".', $uid));

			return self::FAILURE;
		}
		if (!$this->configService->isConfigured()) {
			self::notConfigured($output, $this->configService);

			return self::FAILURE;
		}
		$archiveOwner = $this->configService->getArchiveOwner();
		if ($archiveOwner === '') {
			self::error($output, 'No archive account exists, so the search shows no Paperless documents. Name the account that owns the synchronized files with occ paperless_unified_search:setup --archive-account.');

			return self::FAILURE;
		}

		$explain = $input->getOption('explain') === true;
		try {
			$tried = $this->trial->run($user, $term, (int)$limit, $archiveOwner, $explain);
		} catch (PaperlessQueryRejected $rejection) {
			self::error($output, match (true) {
				!$rejection->refusesTheDocument() => sprintf('Paperless refused the query (HTTP %d): it can\'t read it in its advanced syntax, as a range of dates that isn\'t complete, such as created:[2026 to.', (int)$rejection->status),
				PaperlessApiService::documentNamedBy($term) !== null => sprintf('The account of the API token finds no document %s in Paperless, so it shows to nobody: it was deleted there, or belongs to a user of Paperless who doesn\'t let that account view it.', $term),
				default => 'Paperless has no document with this ID that its account may view, so it can\'t find similar ones.',
			});

			return self::FAILURE;
		} catch (PaperlessRequestException $exception) {
			// An answer of Paperless that isn't the documents, or a request without answer.
			self::requestFailed($output, $this->messages, $exception, [$this->configService->getToken()], [$term]);

			return self::FAILURE;
		}

		if ($input->getOption('json') === true) {
			$output->writeln((string)json_encode([
				'user' => $user->getUID(),
				'term' => $term,
				'count' => $tried->count,
				'documents' => array_map(
					static fn (Explanation $explanation): array => ['title' => $tried->titleOf($explanation->documentId)] + $explanation->jsonSerialize(),
					$tried->explanations,
				),
			] + ($tried->hiddenSource === null ? [] : ['hiddenSource' => $tried->hiddenSource]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);
		} else {
			$this->table($output, $tried, $user);
			$this->summarize($output, $tried, $term, $user, $archiveOwner, $explain);
		}

		if ($tried->fileError !== null) {
			self::errors($output)->writeln(OutputFormatter::escape(sprintf(
				'Nextcloud failed to read a file (%s), so a document without a file above may have one.',
				$tried->fileError::class,
			)));
		}

		return self::SUCCESS;
	}

	/**
	 * The documents of the search, or the one that a term such as like:412 names when it
	 * doesn't show to the user, who then finds none.
	 */
	private function table(OutputInterface $output, TriedSearch $tried, IUser $user): void {
		$explanations = self::explanationsOf($tried);
		if ($explanations === []) {
			return;
		}

		$table = new Table($output);
		$table->setHeaders(['ID', 'Title', 'Verdict', 'File']);
		foreach ($explanations as $explanation) {
			$table->addRow(array_map([OutputFormatter::class, 'escape'], [
				(string)$explanation->documentId,
				$tried->titleOf($explanation->documentId),
				self::LABELS[$explanation->verdict->value],
				$this->fileOf($explanation, $user),
			]));
		}
		$table->render();
	}

	/**
	 * The file that decides the verdict, with whom it belongs to when that matters.
	 */
	private function fileOf(Explanation $explanation, IUser $user): string {
		return match ($explanation->verdict) {
			Verdict::Writable => sprintf('%s of %s, %s may write it', $explanation->path, $explanation->owner, $user->getUID()),
			Verdict::WritableMount => sprintf('%s, %s may write it', $explanation->path, $user->getUID()),
			Verdict::NotShared => sprintf('%s of %s, not shared with %s', $explanation->path, $explanation->owner, $user->getUID()),
			Verdict::NotOwned, Verdict::OtherOwner => sprintf('%s of %s', $explanation->path, $explanation->owner !== '' ? $explanation->owner : 'no account'),
			default => $explanation->path,
		};
	}

	/**
	 * @return list<Explanation>
	 */
	private static function explanationsOf(TriedSearch $tried): array {
		return $tried->hiddenSource === null ? $tried->explanations : [$tried->hiddenSource];
	}

	private function summarize(OutputInterface $output, TriedSearch $tried, string $term, IUser $user, string $archiveOwner, bool $explained): void {
		$explanations = self::explanationsOf($tried);
		$shown = count(array_filter($explanations, static fn (Explanation $explanation): bool => $explanation->verdict === Verdict::Shown));
		$output->writeln(OutputFormatter::escape(match (true) {
			$tried->hiddenSource !== null => sprintf(
				'"%1$s" finds nothing for %2$s: the documents similar to one tell something about it, so they show only to a user whom that document shows to as well, and document %3$d doesn\'t show to %2$s.',
				$term,
				$user->getUID(),
				$tried->hiddenSource->documentId,
			),
			$tried->count === 0 && $explanations === [] => sprintf('Paperless found no document for "%s".', $term),
			default => sprintf(
				'Paperless found %d document(s) for "%s"; %d of the %d above show to %s.',
				$tried->count,
				$term,
				$shown,
				count($explanations),
				$user->getUID(),
			),
		}));
		if ($shown === count($explanations)) {
			return;
		}

		if ($explained) {
			$this->explainTheOthers($output, $explanations, $user, $archiveOwner);
		} else {
			$output->writeln($tried->hiddenSource === null ? 'Add --explain to see why the others don\'t.' : 'Add --explain to see why it doesn\'t.');
		}
	}

	/**
	 * Why the documents that don't show to the user don't, and what corrects it.
	 *
	 * @param list<Explanation> $explanations
	 */
	private function explainTheOthers(OutputInterface $output, array $explanations, IUser $user, string $archiveOwner): void {
		// What each reason means and what corrects it, with the documents that it hides:
		// %1$s is the user, %2$s the archive account, %3$s the IDs, %4$s the first marker and
		// %5$s the tags and the saved views that the user may see.
		$reasons = [
			[Verdict::NotTagged, 'Not tagged (%3$s): Paperless Sync lets %1$s see only the documents with one of the tags %5$s, and these have none of them in Paperless. Add one to a document in Paperless, or change the tags of %1$s in the setting "Tags that a user may see" of Paperless Sync.'],
			[Verdict::NotGiven, 'Not given (%3$s): Paperless Sync lets %1$s see only the documents of %5$s, where view: stands for a saved view of Paperless, and has put no copy of these into the files of %1$s. Its next run may bring them; else the tags and the saved views leave them out, or another setting of Paperless Sync, such as an excluded tag. occ paperless_sync:explain says why.'],
			[Verdict::Writable, 'Writable (%3$s): %1$s may change the file of the archive account %2$s, or add files to its folder, so anyone with that share could have given it the marker of the document. Share it read-only with %1$s.'],
			[Verdict::WritableMount, 'Writable mount (%3$s): the file lies in a Team folder or an external storage that the administrator trusts with the archive, but %1$s may change it there, or add files to its folder, so %1$s could have given it the marker of the document. Let %1$s only read the folder.'],
			[Verdict::NotShared, $this->configService->hasArchivesOfEachOwner()
				? 'Not shared (%3$s): the archive account %2$s, or the user whom Paperless Sync gives the owner of the document, has the file, but hasn\'t shared it with %1$s. Share the file, or a folder that holds it, read-only with %1$s.'
				: 'Not shared (%3$s): the archive account %2$s has the file, but hasn\'t shared it with %1$s. Share the file, or a folder that holds it, read-only with %1$s.'],
			[Verdict::NotOwned, 'Not owned (%3$s): %1$s sees a file with the marker of the document, but only the files of the archive account %2$s stand for documents.'],
			[Verdict::OtherOwner, 'Other owner (%3$s): %1$s sees a file with the marker of the document, but Paperless names another owner of it, and only the files of the archive account %2$s and of the user whom Paperless Sync gives that owner stand for it.'],
			[Verdict::NoFile, 'No file (%3$s): no file of the archive account %2$s has the marker of the document, such as %4$s, in its name. The synchronization hasn\'t written it yet, or names files without it.'],
		];
		foreach ($reasons as [$verdict, $reason]) {
			$documentIds = array_map(
				static fn (Explanation $explanation): int => $explanation->documentId,
				array_values(array_filter($explanations, static fn (Explanation $explanation): bool => $explanation->verdict === $verdict)),
			);
			if ($documentIds !== []) {
				$output->writeln(OutputFormatter::escape(sprintf($reason, $user->getUID(), $archiveOwner, implode(', ', $documentIds), '[P' . $documentIds[0] . ']', implode(', ', $this->userTags->namesOf($user->getUID())))));
			}
		}
	}
}
