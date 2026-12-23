<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessQueryRejected;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Exception\RequestFailure;
use OCA\PaperlessUnifiedSearch\Model\AlertChoice;
use OCA\PaperlessUnifiedSearch\Model\AlertProgress;
use OCA\PaperlessUnifiedSearch\Notification\Notifier;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Notification\IManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One run of the job of the notifications about new documents. Paperless knows nothing of
 * the files and the users of Nextcloud, and a new document has no file yet until Paperless
 * Sync or a similar tool writes it, minutes or hours later. So a run:
 *
 * 1. asks Paperless once which documents are new, by their IDs, and keeps them waiting;
 * 2. looks for the files of the waiting documents in the archive account, which costs
 *    Paperless nothing, and goes no further while none has a file, or while the copy of one
 *    for a user with tags is still on its way;
 * 3. asks Paperless once per distinct saved search which of those documents it finds,
 *    within a budget of time, and rests when Paperless stops answering;
 * 4. sends each user one notification about those that they asked for and can open, each
 *    with the first of the user's saved searches that found it; a search for the documents
 *    similar to one, such as like:412, only for a user who may see that one, as in the
 *    search (#403).
 *
 * So with nothing new, Paperless gets one short request and nothing else. A user who asks
 * for the first time starts from what is new from then on, as does the first run after the
 * administrators allowed the notifications or changed the Paperless server. Failures go to
 * the log, not into the history of the problems of the search, and each one makes the job
 * wait longer before it asks Paperless again.
 */
final class NewDocumentAlerts {
	/** The setting that keeps the progress, a lazy value: only the job reads it. */
	public const PROGRESS = 'new_document_alerts_progress';

	/**
	 * How many new documents one run takes at most, as many as Paperless sends in one request
	 * of this app: of a larger import, only the newest count, which no notification lists
	 * in full anyway.
	 */
	public const BATCH = 100;

	/** How many documents wait at most for their files, the newest ones. */
	public const MOST_WAITING = 200;

	/**
	 * The seconds that a document waits for its file, after which it counts as one that
	 * never gets a file, such as one that the rules of Paperless Sync leave out.
	 */
	public const LONGEST_WAIT = 2 * 86400;

	/**
	 * The seconds that a document with a file waits for the copies of it that users with tags
	 * get (decision 0015): Paperless Sync writes the files of all documents of a run into the
	 * archive account first, and the copies after them.
	 */
	public const LONGEST_COPY_WAIT = 3600;

	/**
	 * The seconds that a document with a file waits for everyone when a user with a saved view
	 * asked for notifications and has no copy of it (decision 0646): only the copy tells whether
	 * the view shows it, and Paperless Sync writes it a little after the file of the archive
	 * account. Short, since most documents may never get one: a minute less than two times the
	 * five minutes between two runs of the job, which the cron of Nextcloud starts a little
	 * earlier or later.
	 */
	public const LONGEST_VIEW_WAIT = 540;

	/**
	 * The seconds that the job looks for the document of an ID that Paperless skipped. With
	 * several workers, Paperless adds documents side by side, each under the ID that it took
	 * as it began, and lists one only once it is done with it: so the document 413 may appear
	 * after the job has seen 414. Most skipped IDs belong to no document, as that of a file
	 * that Paperless failed to add.
	 */
	public const LONGEST_MISSING = 3600;

	/**
	 * How far before the last answer of Paperless the next request looks, in seconds. The
	 * IDs say which documents are new; the day only keeps the answer short, and a day of
	 * margin covers the time zones of the two servers, which needn't be the same.
	 */
	private const MARGIN = 86400;

	/**
	 * How far the moment of the last answer of Paperless has to move before a run that
	 * changed nothing else stores it, in seconds. The next request asks from the day before
	 * it (MARGIN), so a moment an hour older asks for the same documents; and every write
	 * of the configuration of the apps empties the cache of it for all of Nextcloud, which
	 * a run every five minutes would do 288 times a day.
	 */
	private const CHECKED_AT_STEP = 3600;

	/**
	 * How many saved searches in a row may go without an answer of Paperless, such as a
	 * timeout or a failed connection, before the run stops asking and rests: a Paperless
	 * that hangs gets no hundreds of requests that each wait for their time, and one or two
	 * searches too expensive to answer in time stop nobody's notifications.
	 */
	public const MOST_UNANSWERED = 3;

	/**
	 * The seconds that the saved searches of one run may take after the first of them that
	 * got no answer, after which the run stops asking and rests: the documents keep waiting,
	 * and the next run asks again. Each request may take up to ten seconds, and every user may
	 * save ten searches. A Paperless that answers every search, however slowly, is never cut
	 * off, since the next run would start from the first search again and never get further.
	 */
	public const SEARCH_SECONDS = 60;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private SavedSearches $savedSearches,
		private PaperlessApiService $paperlessApi,
		private NextcloudFileLocator $fileLocator,
		private IUserManager $userManager,
		private IManager $notifications,
		private IAppConfig $appConfig,
		private ITimeFactory $timeFactory,
		private LoggerInterface $logger,
		private DocumentOwners $documentOwners,
		private UserTags $userTags,
	) {
	}

	public function run(): void {
		$archiveOwner = $this->configService->getArchiveOwner();
		$choices = $this->configService->isNewDocumentAlertsAllowed() && $this->configService->isConfigured() && $archiveOwner !== ''
			? $this->savedSearches->ofEveryone()
			: [];
		if ($choices === []) {
			// Whoever asks next starts from then on, not from the documents of this pause. A
			// deletion empties the cache of the configuration of all apps even without the
			// key, so only a progress that is there goes.
			if ($this->appConfig->hasKey(AppConstants::APP_ID, self::PROGRESS, lazy: true)) {
				$this->appConfig->deleteKey(AppConstants::APP_ID, self::PROGRESS);
			}

			return;
		}

		$now = $this->timeFactory->getTime();
		$server = hash('sha256', $this->configService->getUrl());
		$stored = AlertProgress::fromStored($this->appConfig->getValueArray(AppConstants::APP_ID, self::PROGRESS, [], lazy: true), $server);
		$progress = $stored ?? new AlertProgress($server, null, $now);
		if ($progress->restingUntil > $now) {
			return;
		}

		try {
			if ($progress->lastSeen === null) {
				$this->store(new AlertProgress($server, $this->highestId(), $now));

				return;
			}

			$progress = $this->withNewDocuments($progress, $progress->lastSeen, $now);
			$waiting = $this->documentsOf($progress);
			$documentUsers = $this->documentOwners->of($waiting);
			$files = $this->filesOfTheArchive($progress, $archiveOwner, $documentUsers);
			$waits = $this->withoutTheirCopy($choices, array_keys($files), $waiting, $archiveOwner);
			$progress = self::waitingForCopies($progress, array_keys($waits), $now);
			// A document whose copies are on their way waits for them, with everyone who asked for it.
			$files = array_filter($files, static fn (int $id): bool => !isset($waits[$id]) || $now - ($progress->waiting[$id]['arrived'] ?? $now) >= $waits[$id], ARRAY_FILTER_USE_KEY);
			// Who can't get a notification costs Paperless no search either.
			$accounts = $files === [] ? [] : $this->enabledAccountsOf($choices);
			$choices = array_intersect_key($choices, $accounts);
			$found = $files === [] ? [] : $this->findTerms($choices, array_keys($files));
			$documents = self::arrived($waiting, $files);
			$sources = $this->sourcesOf($choices);
		} catch (Throwable $error) {
			$this->rest($progress, $now, $error);

			return;
		}

		// Stored before the first notification goes out: a run that dies halfway costs a few
		// users a notification, which is better than one that repeats for everyone. A run
		// without news stores nothing.
		$next = new AlertProgress(
			$server,
			$progress->lastSeen,
			$progress->checkedAt,
			array_diff_key($progress->waiting, $files),
			missing: $progress->missing,
		);
		if ($next->differsFrom($stored, self::CHECKED_AT_STEP)) {
			$this->store($next);
		}
		foreach ($accounts as $userId => $user) {
			$this->notifyUser($user, $choices[$userId], array_keys($files), $found, $sources, $progress, $archiveOwner, $documents);
		}
	}

	/**
	 * The accounts of these users that can get a notification now. A disabled one keeps its
	 * searches for the day it comes back. One that fails to answer costs only its own
	 * notification.
	 *
	 * @param array<array-key, AlertChoice> $choices by the ID of the user
	 * @return array<array-key, IUser> by the ID of the user as well
	 */
	private function enabledAccountsOf(array $choices): array {
		$accounts = [];
		foreach (array_keys($choices) as $userId) {
			try {
				// PHP keeps the ID of a user like 12345 as a number in the keys of the array.
				$user = $this->userManager->get((string)$userId);
				if ($user !== null && $user->isEnabled()) {
					$accounts[$userId] = $user;
				}
			} catch (Throwable $error) {
				$this->missedNotification($error);
			}
		}

		return $accounts;
	}

	/**
	 * How far the IDs of the server go now: what it holds counts as seen, so the first run
	 * notifies nobody about the archive of years. One document tells.
	 */
	private function highestId(): int {
		/** @psalm-suppress MixedAssignment The ID is checked before use. */
		$id = $this->paperlessApi->findNewestDocuments(1, null)[0]['id'] ?? null;

		return is_int($id) ? $id : 0;
	}

	/**
	 * The progress with the documents that Paperless added since the last run in waiting,
	 * those with an ID above the highest one so far and those of the IDs that it skipped, and
	 * without those that waited too long.
	 */
	private function withNewDocuments(AlertProgress $progress, int $lastSeen, int $now): AlertProgress {
		$documents = $this->paperlessApi->findNewestDocuments(self::BATCH, gmdate('Y-m-d', $progress->checkedAt - self::MARGIN));

		$lastSeen = $this->whereTheIdsAre($progress, $lastSeen, $documents);
		$highest = $lastSeen;
		$new = [];
		$listed = [];
		foreach ($documents as $document) {
			/** @psalm-suppress MixedAssignment The ID is checked before use. */
			$id = $document['id'] ?? null;
			if (!is_int($id)) {
				continue;
			}
			$listed[] = $id;
			if ($id > $lastSeen || isset($progress->missing[$id])) {
				/** @psalm-suppress MixedAssignment The title is checked before use. */
				$title = $document['title'] ?? null;
				/** @psalm-suppress MixedAssignment The owner is checked before use. */
				$owner = $document['owner'] ?? null;
				$new[$id] = ['title' => is_string($title) ? PlainText::oneLine($title) : '', 'since' => $now] + (is_int($owner) ? ['owner' => $owner] : []);
				$highest = max($highest, $id);
			}
		}
		if (count($new) === self::BATCH) {
			$this->logger->info('Paperless added {count} or more documents between two runs of the notifications about new documents: older ones get none', [
				'app' => AppConstants::APP_ID,
				'count' => self::BATCH,
			]);
		}

		$waiting = array_filter(
			$new + $progress->waiting,
			static fn (array $document): bool => $now - ($document['arrived'] ?? $document['since']) < self::LONGEST_WAIT,
		);
		krsort($waiting);

		return new AlertProgress(
			$progress->server,
			$highest,
			$now,
			array_slice($waiting, 0, self::MOST_WAITING, true),
			$progress->failures,
			missing: self::missingOf($progress, $lastSeen, $highest, $listed, $now),
		);
	}

	/**
	 * The highest ID so far, or, once Paperless numbers its documents anew, the highest one
	 * that it has now: after a new Paperless at the same address, or one restored from an older
	 * backup, whose documents would otherwise bring no notification until their IDs pass the
	 * old highest one, which for a large archive takes years. A document tells that Paperless
	 * added since its last answer under an ID that the job counts as seen. As in a first run,
	 * what Paperless has by now counts as seen, so nobody hears about the whole archive that
	 * someone gives a new Paperless. A lower highest ID alone, as after the newest document was
	 * deleted, changes nothing.
	 *
	 * @param list<array<array-key, mixed>> $documents the documents of the last days, the
	 *                                                 highest ID first
	 */
	private function whereTheIdsAre(AlertProgress $progress, int $lastSeen, array $documents): int {
		$highest = 0;
		$anew = false;
		foreach ($documents as $document) {
			/** @psalm-suppress MixedAssignment The ID and the moment are checked before use. */
			[$id, $added] = [$document['id'] ?? null, $document['added'] ?? null];
			if (!is_int($id)) {
				continue;
			}
			$highest = max($highest, $id);
			$moment = strtotime(is_string($added) ? $added : '');
			$anew = $anew || (!isset($progress->missing[$id]) && !isset($progress->waiting[$id]) && $moment !== false && $moment > $progress->checkedAt);
		}
		if (!$anew || $highest >= $lastSeen) {
			return $lastSeen;
		}

		$this->logger->info('Paperless numbers its documents anew, from {highest} on instead of {lastSeen}: the notifications about new documents go on from there', [
			'app' => AppConstants::APP_ID,
			'highest' => $highest,
			'lastSeen' => $lastSeen,
		]);

		return $highest;
	}

	/**
	 * The IDs that Paperless skipped and may still list a document of: those between the
	 * highest one so far and the highest one now without a document in its answer, and those
	 * of the runs before, each for LONGEST_MISSING. Of an answer as long as one can be, only
	 * the IDs within it count, since the documents before it get no notification (BATCH).
	 *
	 * @param list<int> $listed the IDs of the documents in the answer
	 * @return array<int, int> the moment that the job first missed each, highest ID first
	 */
	private static function missingOf(AlertProgress $progress, int $lastSeen, int $highest, array $listed, int $now): array {
		$lowest = count($listed) >= self::BATCH ? max($lastSeen, min($listed)) : $lastSeen;
		$missing = [];
		for ($id = $highest - 1; $id > $lowest && count($missing) < self::BATCH; $id--) {
			if (!in_array($id, $listed, true)) {
				$missing[$id] = $now;
			}
		}
		foreach ($progress->missing as $id => $since) {
			if (!in_array($id, $listed, true) && $now - $since < self::LONGEST_MISSING) {
				$missing[$id] = $since;
			}
		}

		return array_slice($missing, 0, self::BATCH, true);
	}

	/**
	 * The waiting documents with the IDs of their owners in Paperless, as DocumentOwners
	 * reads them.
	 *
	 * @return list<array{id: int, owner: ?int}>
	 */
	private static function ownersOf(AlertProgress $progress): array {
		$documents = [];
		foreach ($progress->waiting as $id => $document) {
			$documents[] = ['id' => $id, 'owner' => $document['owner'] ?? null];
		}

		return $documents;
	}

	/**
	 * The waiting documents with the IDs of their owners: as the job first saw them, or,
	 * while some users may see only the documents with some tags (decision 0015), as
	 * Paperless has them now, with their tags, which may have come or gone since, in one
	 * request. Their tags decide both where the file of each one arrives, since Paperless
	 * Sync writes a document of an owner with tags into that owner's own folder only when
	 * it carries one of them, and which user each run below may tell about it.
	 *
	 * @return list<array<array-key, mixed>>
	 * @throws Throwable when Paperless doesn't send them
	 */
	private function documentsOf(AlertProgress $progress): array {
		$documentIds = array_keys($progress->waiting);
		if ($documentIds === [] || $this->userTags->lines() === []) {
			return self::ownersOf($progress);
		}

		return $this->paperlessApi->findDocumentTags($documentIds);
	}

	/**
	 * Those of the documents whose files have arrived, which each user's run below goes
	 * through.
	 *
	 * @param list<array<array-key, mixed>> $documents
	 * @param array<int, File> $files the files that have arrived, by document
	 * @return list<array<array-key, mixed>>
	 */
	private static function arrived(array $documents, array $files): array {
		$arrived = [];
		foreach ($documents as $document) {
			/** @psalm-suppress MixedAssignment Checked before use. */
			$id = $document['id'] ?? null;
			if (is_int($id) && isset($files[$id])) {
				$arrived[] = $document;
			}
		}

		return $arrived;
	}

	/**
	 * The files of the waiting documents in the archive account, or in the files of the
	 * user whom Paperless Sync gives their owner (decision 0013), highest ID first, of those
	 * that have one by now. Who else can open them, each user's run below finds out.
	 *
	 * @param array<int, string> $documentUsers the user of the owner, by the ID of the document
	 * @return array<int, File>
	 */
	private function filesOfTheArchive(AlertProgress $progress, string $archiveOwner, array $documentUsers): array {
		$archive = $this->userManager->get($archiveOwner);
		if ($archive === null) {
			return [];
		}

		$files = $this->fileLocator->findAllForUser($archive, array_keys($progress->waiting), $archiveOwner, $documentUsers)->files;
		foreach (array_unique($documentUsers) as $holder) {
			$account = $this->userManager->get($holder);
			$held = array_values(array_diff(array_keys($documentUsers, $holder, true), array_keys($files)));
			if ($account !== null && $held !== []) {
				$files += $this->fileLocator->findAllForUser($account, $held, $archiveOwner, $documentUsers)->files;
			}
		}
		krsort($files);

		return $files;
	}

	/**
	 * Those of the documents with a file whose copy a user with tags still lacks: someone who
	 * asked for notifications, may see the document by its tags and finds no file of it yet;
	 * and those of which a user with a saved view has no copy, whether or not one is to come.
	 * Only while the archive account is the target user of Paperless Sync, which then writes
	 * these copies. A user whose files fail to answer lacks none: that costs only their own
	 * notification, as notifyUser() has it.
	 *
	 * @param array<array-key, AlertChoice> $choices
	 * @param list<int> $documentIds the documents with a file
	 * @param list<array<array-key, mixed>> $documents the waiting documents, with their owners
	 *                                                 and tags
	 * @return array<int, int> the seconds that each document waits at most, by its ID
	 */
	private function withoutTheirCopy(array $choices, array $documentIds, array $documents, string $archiveOwner): array {
		if ($documentIds === [] || !$this->configService->isSyncArchive()) {
			return [];
		}

		$waits = [];
		foreach (array_map('strval', array_keys($choices)) as $userId) {
			if (!$this->userTags->restricts($userId)) {
				continue;
			}
			try {
				$user = $this->userManager->get($userId);
				if ($user === null || !$user->isEnabled()) {
					continue;
				}
				[$visibleIds, $documentUsers] = $this->documentOwners->forUser($user, $documentIds, $documents);
				$files = $this->fileLocator->findAllForUser($user, $visibleIds, $archiveOwner, $documentUsers)->files;
			} catch (Throwable) {
				continue;
			}
			if ($this->userTags->seesAView($userId)) {
				$waits += array_fill_keys(array_diff($documentIds, $visibleIds), self::LONGEST_VIEW_WAIT);
			}
			$waits = array_fill_keys(array_diff($visibleIds, array_keys($files)), self::LONGEST_COPY_WAIT) + $waits;
		}

		return $waits;
	}

	/**
	 * The progress with the moment that the file of each of these documents arrived, from
	 * which they wait for the copy of a user, and without that of a document whose copies
	 * have all come.
	 *
	 * @param list<int> $documentIds
	 */
	private static function waitingForCopies(AlertProgress $progress, array $documentIds, int $now): AlertProgress {
		$waiting = $progress->waiting;
		foreach ($waiting as $id => $document) {
			if (in_array($id, $documentIds, true)) {
				$waiting[$id]['arrived'] = $document['arrived'] ?? $now;
			} else {
				unset($waiting[$id]['arrived']);
			}
		}

		return new AlertProgress($progress->server, $progress->lastSeen, $progress->checkedAt, $waiting, $progress->failures, missing: $progress->missing);
	}

	/**
	 * Which of the documents each distinct saved search finds, with one request per search.
	 * A search that Paperless refuses finds nothing, and the log names the users whose
	 * searches it refused, without the searches: the words of a user stay out of the log.
	 * The personal settings check a new search as it is saved; one saved before that check,
	 * or before Paperless read it differently, finds its users this way. A search that
	 * fails, such as a wildcard too expensive for Paperless to answer in time, finds nothing
	 * as well, and the log names its users in the same way: one user's search stops nobody
	 * else's notifications, also when it is the only search of the instance or every search
	 * of this run fails (#414). Whether Paperless is down, the requests before decide, which
	 * hold no words of a user and have already answered in this run, for the new documents
	 * and their tags: a failure of those rests the job.
	 *
	 * Paperless can stop answering in the middle of a run, too, as it may while it consumes
	 * the new documents, which is when this job has work: after MOST_UNANSWERED searches in
	 * a row without an answer, or SEARCH_SECONDS after the first search without one, the run
	 * stops asking and rests, and the documents wait for the next one (#418).
	 *
	 * @param array<array-key, AlertChoice> $choices
	 * @param non-empty-list<int> $documentIds
	 * @return array<string, list<int>> the IDs of the documents that each term finds
	 * @throws PaperlessRequestException when Paperless stops answering, or the time is up
	 */
	private function findTerms(array $choices, array $documentIds): array {
		$unansweredSince = null;
		$found = [];
		$refused = [];
		$failed = [];
		$failure = null;
		$unanswered = 0;
		foreach ($choices as $choice) {
			foreach ($choice->everyDocument ? [] : $choice->terms as $term) {
				if (isset($found[$term])) {
					continue;
				}
				if ($unansweredSince !== null && $this->timeFactory->getTime() - $unansweredSince >= self::SEARCH_SECONDS) {
					throw new PaperlessRequestException(RequestFailure::Timeout, 'The saved searches went on for ' . self::SEARCH_SECONDS . ' seconds or more after one got no answer.');
				}

				try {
					$found[$term] = $this->paperlessApi->findMatchingDocuments($term, $documentIds);
					$unanswered = 0;
				} catch (PaperlessQueryRejected) {
					$found[$term] = [];
					$refused[$term] = true;
					$unanswered = 0;
				} catch (Throwable $error) {
					$found[$term] = [];
					$failed[$term] = true;
					$failure = $error;
					// An answer of Paperless that isn't a list of documents is still an answer.
					if ($error instanceof PaperlessRequestException) {
						$unanswered = 0;
						continue;
					}
					$unanswered++;
					$unansweredSince ??= $this->timeFactory->getTime();
					if ($unanswered === self::MOST_UNANSWERED) {
						// Not the message of the error, which may hold the URL with the words of a user.
						throw new PaperlessRequestException(PaperlessRequestException::unanswered($error)->reason, self::MOST_UNANSWERED . ' saved searches in a row got no answer (' . $error::class . ').', previous: $error);
					}
				}
			}
		}
		if ($failure !== null) {
			$this->logger->warning('{count} saved search(es) of the notifications about new Paperless documents failed ({errorType}), of the users {users}: they find nothing in this run', [
				'app' => AppConstants::APP_ID,
				'count' => count($failed),
				'errorType' => $failure::class,
				'users' => implode(', ', self::usersOf($choices, $failed)),
			]);
		}
		if ($refused !== []) {
			$this->logger->info('Paperless refused {count} saved search(es) of the notifications about new documents, of the users {users}: they find nothing until the users correct them in their personal settings', [
				'app' => AppConstants::APP_ID,
				'count' => count($refused),
				'users' => implode(', ', self::usersOf($choices, $refused)),
			]);
		}

		return $found;
	}

	/**
	 * The users whose searches in use hold one of these terms, as the log names them.
	 *
	 * @param array<array-key, AlertChoice> $choices by the ID of the user
	 * @param array<string, true> $terms
	 * @return list<string>
	 */
	private static function usersOf(array $choices, array $terms): array {
		$users = [];
		foreach ($choices as $userId => $choice) {
			if (!$choice->everyDocument && array_intersect_key(array_flip($choice->terms), $terms) !== []) {
				$users[] = (string)$userId;
			}
		}

		return $users;
	}

	/**
	 * The documents that the saved searches in use ask for similar ones of, such as 412 of
	 * like:412, with their IDs, owners and tags, by which each user's run below finds out
	 * whether they may see them: in one request for each MOST_WAITING of them, and none
	 * without such a search. It holds no words of a user, so its failure rests the job, as one
	 * of the requests before does.
	 *
	 * @param array<array-key, AlertChoice> $choices
	 * @return list<array<array-key, mixed>> without those that Paperless doesn't have or its
	 *                                       account may not view
	 * @throws Throwable when Paperless doesn't send them
	 */
	private function sourcesOf(array $choices): array {
		$ids = [];
		foreach ($choices as $choice) {
			foreach ($choice->everyDocument ? [] : $choice->terms as $term) {
				$id = self::sourceOf($term);
				if ($id !== null && $id > 0) {
					$ids[$id] = $id;
				}
			}
		}

		$sources = [];
		foreach (array_chunk($ids, self::MOST_WAITING) as $some) {
			array_push($sources, ...$this->paperlessApi->findDocumentTags($some));
		}

		return $sources;
	}

	/**
	 * The ID of the document that a saved search asks for similar ones of, or null for any
	 * other search; 0, which no document has, for an ID that is none of Paperless.
	 */
	private static function sourceOf(string $term): ?int {
		$similarTo = PaperlessApiService::similarTo($term);

		return $similarTo === null ? null : (PaperlessApiService::documentIdOf($similarTo) ?? 0);
	}

	/**
	 * The searches of a user that may find documents for them: all of them, but one for the
	 * documents similar to one only when that one shows to the user, by the rule of a hit.
	 * Documents similar to one tell something about it (#403).
	 *
	 * @param list<string> $terms the searches as the user saved them
	 * @param list<array<array-key, mixed>> $sources as sourcesOf() found them
	 * @return list<string>
	 */
	private function answeredTermsOf(IUser $user, array $terms, array $sources, string $archiveOwner): array {
		// The tags and the owner of a document that Paperless didn't send are unknown, so it
		// shows to nobody.
		$sent = array_column($sources, null, 'id');
		$asked = [];
		foreach ($terms as $term) {
			$id = self::sourceOf($term);
			if ($id !== null && isset($sent[$id])) {
				$asked[$id] = $sent[$id];
			}
		}
		[$visibleIds, $documentUsers] = $this->documentOwners->forUser($user, array_keys($asked), $asked);
		$files = $this->fileLocator->findAllForUser($user, $visibleIds, $archiveOwner, $documentUsers)->files;

		$answered = [];
		foreach ($terms as $term) {
			$id = self::sourceOf($term);
			if ($id === null || isset($files[$id])) {
				$answered[] = $term;
			}
		}

		return $answered;
	}

	/**
	 * The documents that the searches of a user find, in their order, each with the first of
	 * the searches that finds it, which the notification names (#413).
	 *
	 * @param list<string> $terms
	 * @param list<int> $documentIds
	 * @param array<string, list<int>> $found the IDs of the documents that each term finds
	 * @return array<int, string> the search of each document, by its ID
	 */
	private static function wantedOf(array $terms, array $documentIds, array $found): array {
		$searches = [];
		foreach ($terms as $term) {
			foreach ($found[$term] as $id) {
				$searches[$id] ??= $term;
			}
		}

		$wanted = [];
		foreach ($documentIds as $id) {
			if (isset($searches[$id])) {
				$wanted[$id] = $searches[$id];
			}
		}

		return $wanted;
	}

	/**
	 * One notification about the documents whose files the user can open, and none without
	 * any; for a user with tags only about those with one of them. A user whose files fail
	 * to answer costs only their own notification.
	 *
	 * @param list<int> $documentIds the documents whose files have arrived, highest ID first
	 * @param array<string, list<int>> $found the IDs of the documents that each term finds
	 * @param list<array<array-key, mixed>> $sources as sourcesOf() found them
	 * @param list<array<array-key, mixed>> $documents the documents with files, with their
	 *                                                 owners and tags
	 */
	private function notifyUser(IUser $user, AlertChoice $choice, array $documentIds, array $found, array $sources, AlertProgress $progress, string $archiveOwner, array $documents): void {
		try {
			$wanted = $choice->everyDocument
				? array_fill_keys($documentIds, null)
				: self::wantedOf($this->answeredTermsOf($user, $choice->terms, $sources, $archiveOwner), $documentIds, $found);
			[$visibleIds, $documentUsers] = $this->documentOwners->forUser($user, array_keys($wanted), $documents);
			$files = $this->fileLocator->findAllForUser($user, $visibleIds, $archiveOwner, $documentUsers)->files;
			if ($files !== []) {
				$this->notify($user, $files, $progress, $wanted);
			}
		} catch (Throwable $error) {
			$this->missedNotification($error);
		}
	}

	private function missedNotification(Throwable $error): void {
		$this->logger->warning('A user got no notification about new Paperless documents ({errorType})', [
			'app' => AppConstants::APP_ID,
			'errorType' => $error::class,
		]);
	}

	/**
	 * A document that a saved search found keeps that search, which the notification names;
	 * one that the user asked for as one of every new document has none.
	 *
	 * @param array<int, File> $files the files that the user can open, by document, highest ID first
	 * @param array<int, ?string> $wanted the search that found each document, by its ID
	 */
	private function notify(IUser $user, array $files, AlertProgress $progress, array $wanted): void {
		$documents = [];
		foreach (array_slice($files, 0, Notifier::MOST_LISTED, true) as $id => $file) {
			$title = $progress->waiting[$id]['title'] ?? '';
			$search = $wanted[$id];
			$documents[] = [
				'title' => $title !== '' ? $title : $file->getName(),
				'fileId' => $file->getId(),
				'path' => $this->fileLocator->getPathForUser($user, $file),
			] + ($search !== null ? ['search' => $search] : []);
		}

		$notification = $this->notifications->createNotification();
		$notification
			->setApp(AppConstants::APP_ID)
			->setUser($user->getUID())
			->setDateTime($this->timeFactory->getDateTime())
			->setObject(Notifier::OBJECT_TYPE, (string)array_key_first($files))
			->setSubject(Notifier::SUBJECT, ['count' => count($files), 'documents' => $documents]);
		$this->notifications->notify($notification);
	}

	/**
	 * Keeps what the run has seen, and rests for longer with each failure in a row: while
	 * Paperless is down, the job asks less and less often, and at least once an hour.
	 */
	private function rest(AlertProgress $progress, int $now, Throwable $error): void {
		$failures = $progress->failures + 1;
		$seconds = match ($failures) {
			1 => 600,
			2 => 1200,
			3 => 2400,
			default => 3600,
		};
		$this->store(new AlertProgress($progress->server, $progress->lastSeen, $progress->checkedAt, $progress->waiting, $failures, $now + $seconds, $progress->missing));
		$this->logger->warning('The notifications about new Paperless documents try again in {seconds} seconds ({error})', [
			'app' => AppConstants::APP_ID,
			'seconds' => $seconds,
			// The message of a failed request may hold its query, with the words of a user.
			'error' => $error instanceof PaperlessRequestException ? $error->getMessage() : $error::class,
		]);
	}

	private function store(AlertProgress $progress): void {
		$this->appConfig->setValueArray(AppConstants::APP_ID, self::PROGRESS, $progress->toStored(), lazy: true);
	}
}
