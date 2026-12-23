<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Search;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessQueryRejected;
use OCA\PaperlessUnifiedSearch\Model\SearchEvent;
use OCA\PaperlessUnifiedSearch\Service\AlwaysSearch;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\CreatedDate;
use OCA\PaperlessUnifiedSearch\Service\DocumentOwners;
use OCA\PaperlessUnifiedSearch\Service\Excerpt;
use OCA\PaperlessUnifiedSearch\Service\FilePictures;
use OCA\PaperlessUnifiedSearch\Service\NextcloudFileLocator;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\PaperlessNames;
use OCA\PaperlessUnifiedSearch\Service\PlainText;
use OCA\PaperlessUnifiedSearch\Service\SearchDiagnostics;
use OCA\PaperlessUnifiedSearch\Service\SearchRest;
use OCA\PaperlessUnifiedSearch\Service\UserTags;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\IDateTimeFormatter;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Search\FilterDefinition;
use OCP\Search\IExternalProvider;
use OCP\Search\IFilter;
use OCP\Search\IFilteringProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;
use Psr\Log\LoggerInterface;
use Throwable;

final class PaperlessSearchProvider implements IExternalProvider, IFilteringProvider {
	/** The ID in the routes of Nextcloud's search, through which the smart picker searches too. */
	public const ID = AppConstants::APP_ID . '_documents';

	/** The pages of Paperless that a search asks for at most to fill its results. */
	public const PAGE_BUDGET = 4;

	/**
	 * The pages of Paperless that a search asks for at most while it has found no result
	 * yet, 500 hits: a user who can open only a small part of a large archive still finds
	 * their documents behind the first 100 hits of others (decision 0017).
	 */
	public const EMPTY_PAGE_BUDGET = 20;

	/** After this many milliseconds, a search asks Paperless for no further page. */
	private const TIME_BUDGET_MS = 3000;

	/**
	 * The filters of Nextcloud's search for a span of time, each with the filter of
	 * Paperless for the date of a document that it becomes.
	 */
	private const DATE_FILTERS = [
		IFilter::BUILTIN_SINCE => PaperlessApiService::CREATED_FROM,
		IFilter::BUILTIN_UNTIL => PaperlessApiService::CREATED_UNTIL,
	];

	/**
	 * What a cursor holds beside the filters of the search when its page goes on among the
	 * documents that hold the words of the term inside longer ones: another question than the
	 * one for the words themselves, so neither takes the cursor of the other.
	 */
	private const INSIDE_WORDS = ['inside_words' => '1'];

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private PaperlessApiService $paperlessApi,
		private NextcloudFileLocator $fileLocator,
		private IL10N $l10n,
		private IURLGenerator $urlGenerator,
		private IRequest $request,
		private LoggerInterface $logger,
		private ConfigService $configService,
		private SearchDiagnostics $diagnostics,
		private ITimeFactory $timeFactory,
		private PaperlessNames $names,
		private FilePictures $pictures,
		private IDateTimeFormatter $dateTimeFormatter,
		private IDateTimeZone $dateTimeZone,
		private AlwaysSearch $alwaysSearch,
		private IUserSession $userSession,
		private DocumentOwners $documentOwners,
		private UserTags $userTags,
		private SearchCursors $cursors,
		private SearchRest $rest,
	) {
	}

	public function getId(): string {
		return self::ID;
	}

	public function getName(): string {
		return $this->l10n->t('Paperless documents');
	}

	public function getOrder(string $route, array $routeParameters): ?int {
		return 40;
	}

	/**
	 * The filters of Nextcloud's search that the provider takes: the term, and the span of
	 * time of the date filter. Nextcloud's web search sends the date filter only to the
	 * providers that name since and until, and lists any other one under "Partial
	 * matches", searched without it.
	 *
	 * @return list<string>
	 */
	public function getSupportedFilters(): array {
		return [IFilter::BUILTIN_TERM, ...array_keys(self::DATE_FILTERS)];
	}

	/**
	 * @return list<string>
	 */
	public function getAlternateIds(): array {
		return [];
	}

	/**
	 * @return list<FilterDefinition>
	 */
	public function getCustomFilters(): array {
		return [];
	}

	/**
	 * Whether Nextcloud searches Paperless only with its switch Search connected services,
	 * which it turns off on every page that loads. Not for every user while the
	 * administrators trust Paperless, and not for a user who chose to include it in every
	 * search of their own: both are explicit opt-ins. Nextcloud asks it for the user of the
	 * request, as it lists the providers of the search. The terms still go server-to-server
	 * to the configured Paperless instance.
	 */
	public function isExternalProvider(): bool {
		return !$this->alwaysSearch->isOnFor($this->userSession->getUser());
	}

	/**
	 * A page of results, filled from as many pages of Paperless as it takes, within a
	 * budget: Paperless ranks all documents that match, also those that the user can't
	 * open, and Nextcloud's web search drops a provider whose first answer is empty and
	 * offers "Load more results" only for a page with as many results as it asked for.
	 * While it has found no result, the search goes on for more pages of Paperless than
	 * once it has one, within the same time (decision 0017).
	 *
	 * Whether a next page follows, and where it starts, depends on the documents that the
	 * user may open alone (decision 0016): the search looks for one result more than the
	 * page holds, and only a result that it found that way makes a next page, whose
	 * cursor, sealed, starts with it.
	 *
	 * Behind the documents that the words of the term find come those that hold them inside
	 * longer words, where Paperless can look for them (decision 0631).
	 *
	 * After a request to Paperless that got no answer, the searches rest for a while and
	 * find nothing without asking Paperless, so that they don't hold the PHP workers of
	 * Nextcloud while it is down (decision 0018).
	 */
	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$term = trim($query->getTerm());
		// Without an archive account no file can stand for a document, so Paperless
		// isn't even asked.
		$archiveOwner = $this->configService->getArchiveOwner();
		if ($term === '' || $archiveOwner === '' || !$this->configService->isConfigured()) {
			return $this->nothing();
		}

		// Nor is it for a cursor that the app didn't hand out for this search of this
		// user, or one past the end.
		$dateFilters = $this->getDateFilters($user, $query);
		$offset = $this->cursors->open($query->getCursor(), $user->getUID(), $term, $dateFilters);
		$insideWords = false;
		if ($offset === null && $this->paperlessApi->searchesInsideWords($term)) {
			$offset = $this->cursors->open($query->getCursor(), $user->getUID(), $term, $dateFilters + self::INSIDE_WORDS);
			$insideWords = $offset !== null;
		}
		$pager = PaperlessPager::at($offset ?? PaperlessPager::MAX_OFFSET, $query->getLimit());
		if ($pager->isPastTheEnd()) {
			return $this->nothing();
		}

		// Nor while the search rests after a request without answer: the failure is in the
		// history of the diagnostics already.
		$url = $this->configService->getUrl();
		if ($this->rest->isResting($url)) {
			$this->logger->debug('The search rests after Paperless gave no answer, so it finds nothing for a while', [
				'app' => AppConstants::APP_ID,
			]);

			return $this->nothing();
		}

		// A user who may see only the documents with some tags or of some saved views asks
		// Paperless for those alone, and meets none while there is none (decisions 0015 and 0644).
		$userFilters = $this->userTags->filtersFor($user->getUID());
		if ($userFilters === null) {
			return $this->nothing();
		}

		$filters = $dateFilters + $userFilters;
		$started = $this->timeFactory->now();
		$page = new ResultPage($pager, $insideWords, self::pageBudgetFor($userFilters, $this->userTags->restricts($user->getUID())));
		$failedLater = false;
		$rejected = false;
		try {
			// Documents similar to one tell something about that one, so a user learns of them
			// only with a file of it, by the same rule as for a hit (#403); without one, the
			// search finds nothing, as for a document that Paperless refuses.
			$similarTo = PaperlessApiService::similarTo($term);
			if ($similarTo !== null) {
				$source = $this->paperlessApi->findSimilarSource($similarTo);
				$page->step = SearchEvent::STEP_FILES;
				if ($source === null || !$this->shows($user, $source, $archiveOwner)) {
					return $this->nothing();
				}
			}

			if (!$page->insideWords) {
				$this->fill($page, $user, $term, $archiveOwner, $filters, $started);
			}
		} catch (PaperlessQueryRejected $rejection) {
			// A query that the user is still typing, or a page past the last one: Paperless
			// works, and there is nothing more to find.
			$this->logger->debug('Paperless rejected the query of a search with HTTP {status}', [
				'app' => AppConstants::APP_ID,
				'status' => $rejection->status,
			]);
			$rejected = true;
		} catch (Throwable $exception) {
			$this->logger->warning('Paperless unified search failed ({errorType})', [
				'app' => AppConstants::APP_ID,
				'errorType' => $exception::class,
			]);
			// A Paperless that gave no answer gets no search for a while; one that answered,
			// with any status, does, and so does one whose files failed.
			if ($page->step === SearchEvent::STEP_PAPERLESS) {
				$this->rest->restAfter($url, $exception);
			}
			if ($page->entries === []) {
				$this->recordFailure($page->step, $exception, $started, $term);

				return $this->nothing();
			}

			// The results of the pages before stay.
			$failedLater = true;
		}

		if ($page->insideWords || ($page->ended && $page->next === null && $this->paperlessApi->searchesInsideWords($term))) {
			$this->fillFromInsideWords($page, $user, $term, $archiveOwner, $filters, $started);
		}

		if ($page->entryError !== null) {
			$this->logger->warning('Paperless unified search left out {count} result(s) it could not show ({errorType})', [
				'app' => AppConstants::APP_ID,
				'count' => $page->leftOut,
				'errorType' => $page->entryError::class,
			]);
		}

		// A search whose query Paperless refused is no search for the diagnostics: what
		// users type can neither fill the history nor end a failure in it.
		if ($rejected) {
			return SearchResult::complete($this->getName(), $page->results());
		}

		// However many pages of Paperless it took, this is one search for the diagnostics.
		if ($page->entries === [] && $page->fileError !== null) {
			// Files failed to answer and the search shows nothing, maybe for that reason: to
			// the user, the search failed, and an earlier failure has not recovered.
			$this->recordFailure(SearchEvent::STEP_FILES, $page->fileError, $started, $term);
		} else {
			$this->diagnostics->recordSuccess();
		}

		// A search that spent its budget before it found a result for a next page is
		// complete, with or without results, so that its answer tells nothing about the
		// documents that the user can't open. After a failed later page of Paperless, the
		// next page of results asks for it again.
		$nextOffset = $page->next->offset ?? ($failedLater ? $page->pager->offset : null);
		$cursor = $nextOffset === null ? null : $this->cursors->seal($nextOffset, $user->getUID(), $term, $dateFilters + ($page->insideWords ? self::INSIDE_WORDS : []));
		if ($cursor !== null) {
			return SearchResult::paginated($this->getName(), $page->results(), $cursor);
		}

		return SearchResult::complete($this->getName(), $page->results());
	}

	/**
	 * The pages of Paperless that a search asks for at most once it has a result. A user with a
	 * saved view of more documents than Paperless can be asked for alone (UserTags::filtersFor())
	 * gets as many as a search without a result: their hits lie between those of others, and the
	 * usual budget would end the results while Paperless has more of theirs.
	 *
	 * @param array<string, string> $filters the filters for the documents of the user
	 * @param bool $restricted whether the user may see only some documents
	 */
	public static function pageBudgetFor(array $filters, bool $restricted): int {
		return $restricted && $filters === [] ? self::EMPTY_PAGE_BUDGET : self::PAGE_BUDGET;
	}

	/**
	 * Fills the page of results from the pages of Paperless, from where its pager is, in the
	 * ranking of the words of the term or in the one of the documents that hold them inside
	 * longer words, until a result for the next page is found, the ranking ends or the budget
	 * of the search is spent.
	 *
	 * @param array<string, string> $filters the filters of Paperless of the search
	 * @throws PaperlessQueryRejected when Paperless refuses the term or the page
	 * @throws Throwable the error of the request or of the lookup of the files
	 */
	private function fill(ResultPage $page, IUser $user, string $term, string $archiveOwner, array $filters, DateTimeImmutable $started): void {
		// Which of the documents that hold the words inside longer ones the words themselves
		// found, and so showed before, Paperless says by their IDs; none when they found none.
		$repeats = $page->insideWords && ($page->asked === 0 || $page->found > 0);
		do {
			$page->step = SearchEvent::STEP_PAPERLESS;
			$response = $page->insideWords
				? $this->paperlessApi->searchInsideWords($term, $page->pager->getPage(), PaperlessPager::PAGE_SIZE, $filters)
				: $this->paperlessApi->searchDocuments($term, $page->pager->getPage(), PaperlessPager::PAGE_SIZE, $filters);
			$hits = $page->pager->getHitsFromOffset($response['results']);
			$page->step = SearchEvent::STEP_FILES;
			// The files of all documents of the page that the user may see, in one search
			// of the file cache, of the archive account or of the user whom Paperless Sync
			// gives the owner, or the user's own for a user with tags or saved views. Whether
			// the user may see each document is decided again, whatever Paperless made of
			// the filter.
			[$documentIds, $documentUsers] = $this->documentOwners->forUser($user, $this->getDocumentIds($hits), $hits);
			$found = $this->fileLocator->findAllForUser($user, $documentIds, $archiveOwner, $documentUsers);
			$files = $found->files;
			if ($repeats && $files !== []) {
				$page->step = SearchEvent::STEP_PAPERLESS;
				$files = array_diff_key($files, array_flip($this->paperlessApi->findMatchingDocuments($term, array_keys($files), PaperlessApiService::INSIDE_WORDS_TIMEOUT)));
				$page->step = SearchEvent::STEP_FILES;
			}

			// The names of the correspondents, the types and the tags of the documents with
			// a file, with one request per kind at most, which never fails the search.
			$names = $this->names->of(self::withFiles($hits, $files));

			$page->asked++;
			$page->found = $response['count'];
			$page->ended = $response['next'] === null;
			[$entries, $used, $leftOut, $error] = $this->createEntries($user, $term, $hits, $files, $names, $page->wanted());
			$page->entries = [...$page->entries, ...$entries];
			$page->leftOut += $leftOut;
			$page->entryError ??= $error;
			$page->fileError ??= $found->error ?? $error;
			if ($page->wanted() === 0) {
				// One result more than the page holds: the next page of the search
				// starts with its hit, the last one that this page went through.
				$page->next = $page->pager->advance($used - 1);
			} else {
				$page->pager = $page->pager->nextPage();
			}
		} while ($page->next === null && !$page->ended && !$page->pager->isPastTheEnd()
			&& $page->asked < ($page->entries === [] ? self::EMPTY_PAGE_BUDGET : $page->budget)
			&& $this->getElapsedMs($started) < self::TIME_BUDGET_MS);
	}

	/**
	 * Fills what is left of the page with the documents that hold every word of the term
	 * inside their own, such as Zahnarztrechnung for "Rechnung Zahnarzt", behind those that
	 * the words themselves found (decision 0631). They only add to an answer that stands
	 * without them, so their failure costs nothing else: no failed search in the history and
	 * no rest for the searches.
	 *
	 * @param array<string, string> $filters the filters of Paperless of the search
	 */
	private function fillFromInsideWords(ResultPage $page, IUser $user, string $term, string $archiveOwner, array $filters, DateTimeImmutable $started): void {
		if (!$page->insideWords) {
			if ($page->asked >= self::EMPTY_PAGE_BUDGET || $this->getElapsedMs($started) >= self::TIME_BUDGET_MS) {
				return;
			}
			$page->goOnInsideWords();
		}

		try {
			$this->fill($page, $user, $term, $archiveOwner, $filters, $started);
		} catch (Throwable $exception) {
			$this->logger->debug('Paperless did not say which documents hold the words of a search inside longer ones ({errorType})', [
				'app' => AppConstants::APP_ID,
				'errorType' => $exception::class,
			]);
		}
	}

	/**
	 * The answer of a search that finds nothing, whatever the reason: a user can't tell one
	 * from another.
	 */
	private function nothing(): SearchResult {
		return SearchResult::complete($this->getName(), []);
	}

	/**
	 * Whether a document of Paperless shows to the user, by the rule of a hit: with a file
	 * that stands for it. A file that fails to answer fails the search, as one of a hit does
	 * when nothing else shows.
	 *
	 * @param array<array-key, mixed> $document with its fields id, owner and tags
	 * @throws Throwable the error of that file
	 */
	private function shows(IUser $user, array $document, string $archiveOwner): bool {
		[$documentIds, $documentUsers] = $this->documentOwners->forUser($user, $this->getDocumentIds([$document]), [$document]);
		$found = $this->fileLocator->findAllForUser($user, $documentIds, $archiveOwner, $documentUsers);
		if ($found->files === [] && $found->error !== null) {
			throw $found->error;
		}

		return $found->files !== [];
	}

	/**
	 * The span of time of the date filter as filters of Paperless for the date of a
	 * document, each bound that the search has. Nextcloud's web search sends a bound as
	 * a moment in UTC, such as midnight in the timezone of the browser for the first day
	 * of the span; its day in the timezone of the user is the day that the user picked.
	 *
	 * @return array<string, string>
	 */
	private function getDateFilters(IUser $user, ISearchQuery $query): array {
		$filters = [];
		foreach (self::DATE_FILTERS as $name => $parameter) {
			/** @psalm-suppress MixedAssignment The value of a filter is checked before use. */
			$moment = $query->getFilter($name)?->get();
			if ($moment instanceof DateTimeInterface) {
				$timeZone = $this->dateTimeZone->getTimeZone($moment->getTimestamp(), $user->getUID());
				$filters[$parameter] = DateTimeImmutable::createFromInterface($moment)->setTimezone($timeZone)->format('Y-m-d');
			}
		}

		return $filters;
	}

	private function recordFailure(string $step, Throwable $error, DateTimeImmutable $started, string $term): void {
		$this->diagnostics->recordFailure(
			$step,
			$error,
			$this->getElapsedMs($started),
			[$this->configService->getToken()],
			[$term],
		);
	}

	private function getElapsedMs(DateTimeImmutable $since): int {
		$seconds = (float)$this->timeFactory->now()->format('U.u') - (float)$since->format('U.u');

		return (int)round($seconds * 1000.0);
	}

	/**
	 * The IDs of the documents of these hits of Paperless.
	 *
	 * @param list<array<array-key, mixed>> $hits
	 * @return list<int>
	 */
	private function getDocumentIds(array $hits): array {
		$documentIds = [];
		foreach ($hits as $hit) {
			$documentId = self::getDocumentId($hit);
			if ($documentId !== null) {
				$documentIds[] = $documentId;
			}
		}

		return $documentIds;
	}

	/**
	 * The ID of the document of a hit of Paperless; a hit without a numeric ID has none.
	 *
	 * @param array<array-key, mixed> $hit
	 */
	private static function getDocumentId(array $hit): ?int {
		return isset($hit['id']) && is_numeric($hit['id']) ? (int)$hit['id'] : null;
	}

	/**
	 * The hits of documents that a file stands for, of which a page may show entries.
	 *
	 * @param list<array<array-key, mixed>> $hits
	 * @param array<int, File> $files by document ID
	 * @return list<array<array-key, mixed>>
	 */
	private static function withFiles(array $hits, array $files): array {
		$withFiles = [];
		foreach ($hits as $hit) {
			$documentId = self::getDocumentId($hit);
			if ($documentId !== null && isset($files[$documentId])) {
				$withFiles[] = $hit;
			}
		}

		return $withFiles;
	}

	/**
	 * Entries for the hits in their order, at most as many as wanted: one for every
	 * document with a file. A file that fails to answer costs only its own entry, not the
	 * search.
	 *
	 * @param string $term the term of the search, for the line of each entry
	 * @param list<array<array-key, mixed>> $hits
	 * @param array<int, File> $files by document ID
	 * @param array<string, array<int, string>> $names the names of correspondents, types and tags, as PaperlessNames finds them
	 * @return array{list<SearchResultEntry>, int, int, ?Throwable} the entries, how many
	 *                                                              hits they went through, how many entries their files cost, and the
	 *                                                              error of the first of these files
	 */
	private function createEntries(IUser $user, string $term, array $hits, array $files, array $names, int $wanted): array {
		$entries = [];
		$used = 0;
		$leftOut = 0;
		$firstError = null;
		foreach ($hits as $hit) {
			if (count($entries) >= $wanted) {
				break;
			}

			$used++;
			$documentId = self::getDocumentId($hit);
			if ($documentId === null || !isset($files[$documentId])) {
				continue;
			}

			try {
				$entries[] = $this->createEntry($user, $term, $hit, $files[$documentId], $names);
			} catch (Throwable $error) {
				$leftOut++;
				$firstError ??= $error;
			}
		}

		return [$entries, $used, $leftOut, $firstError];
	}

	/**
	 * The entry of a document: the preview of its file, or else the icon of the type of
	 * the file, its title, and a line with its date, its correspondent, its type and the
	 * text that Paperless found.
	 *
	 * @param array<array-key, mixed> $document
	 * @param array<string, array<int, string>> $names
	 */
	private function createEntry(IUser $user, string $term, array $document, File $file, array $names): SearchResultEntry {
		$title = isset($document['title']) && is_string($document['title']) ? trim($document['title']) : '';
		if ($title === '') {
			$title = $file->getName();
		}

		// The picture goes into the thumbnail, which every client shows, and none into the
		// icon: the smart picker shows an icon in place of the thumbnail, as the name of a
		// class of CSS, which a URL isn't.
		$entry = new SearchResultEntry(
			$this->pictures->urlOf($file),
			$title,
			$this->getSubline($term, $title, $document, $file, $names),
			$this->getResourceUrl($user, $file),
			'',
			false,
		);
		$entry->addAttribute('fileId', (string)$file->getId());
		$entry->addAttribute('path', $this->fileLocator->getPathForUser($user, $file));

		return $entry;
	}

	private function getResourceUrl(IUser $user, File $file): string {
		$webUrl = $this->urlGenerator->linkToRouteAbsolute(
			'files.view.showFile',
			['fileid' => $file->getId()],
		);
		$userAgent = $this->request->getHeader('User-Agent');

		if (preg_match(IRequest::USER_AGENT_CLIENT_IOS, $userAgent) !== 1
			|| !str_contains($userAgent, 'Nextcloud-iOS/')) {
			return $webUrl;
		}

		return 'nextcloud://open-file?' . http_build_query([
			'user' => $user->getUID(),
			'link' => $webUrl,
		], '', '&', PHP_QUERY_RFC3986);
	}

	/**
	 * The line below the title: what Paperless knows of the document, its date, its
	 * correspondent, its type and its tags, and the text that Paperless found, or else the
	 * name of the file, such as "Aug 12, 2026 · ACME Energy · Invoice · unpaid — Electricity
	 * invoice …". It is text without any tag of HTML, also where Paperless or the document
	 * has one.
	 *
	 * Nextcloud shows the start of the line alone, so the text comes right after the date and
	 * the correspondent where the title and the rest don't say why the document is a result,
	 * as for a scan whose title is the number of its file: "Mar 14, 2025 · Dr. Summer — …
	 * your invoice for the cleaning … — Invoice · unpaid" (decision 0631).
	 *
	 * @param array<array-key, mixed> $document
	 * @param array<string, array<int, string>> $names
	 */
	private function getSubline(string $term, string $title, array $document, File $file, array $names): string {
		$date = CreatedDate::of($document, $this->dateTimeFormatter);
		$sender = [...($date === '' ? [] : [$date]), ...PaperlessNames::namesOf($document, PaperlessNames::CORRESPONDENT, $names)];
		$facts = [...($date === '' ? [] : [$date]), ...PaperlessNames::shownOf($document, $names)];
		$excerpt = $this->getExcerpt($document);

		$parts = $excerpt === '' || PaperlessApiService::holdsTheWords($term, implode(' ', [$title, ...$facts]))
			? [implode(' · ', $facts), $excerpt === '' ? $file->getName() : $excerpt]
			: [implode(' · ', $sender), $excerpt, implode(' · ', array_slice($facts, count($sender)))];

		return PlainText::withoutMarkup(implode(' — ', array_filter($parts, static fn (string $part): bool => $part !== '')));
	}

	/**
	 * The text that Paperless found: its excerpt of the content, or else, for a search
	 * that matched a note only, its excerpt of the notes.
	 *
	 * @param array<array-key, mixed> $document
	 */
	private function getExcerpt(array $document): string {
		/** @psalm-suppress MixedAssignment JSON value is validated before use. */
		$searchHit = $document['__search_hit__'] ?? [];
		$searchHit = is_array($searchHit) ? $searchHit : [];
		$excerpt = Excerpt::of($searchHit['highlights'] ?? null);
		if ($excerpt !== '') {
			return $excerpt;
		}

		$note = Excerpt::of($searchHit['note_highlights'] ?? null);

		return $note === '' ? '' : $this->l10n->t('Note: %s', [$note]);
	}
}
