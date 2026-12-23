<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use Exception;
use JsonException;
use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessQueryRejected;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Model\PaperlessStatus;
use OCA\PaperlessUnifiedSearch\Model\PaperlessVersion;
use OCA\PaperlessUnifiedSearch\Model\TokenWarning;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use SensitiveParameter;
use Throwable;
use UnexpectedValueException;

final class PaperlessApiService {
	/**
	 * The fields of a document that a result shows, its correspondent, its type and its
	 * tags as IDs, and __search_hit__ with the excerpt, and the ID of its owner, whose own
	 * files stand for it when Paperless Sync gives each owner an archive (decision 0013).
	 * Without them, Paperless sends the whole OCR text of every document, with its notes,
	 * custom fields, permissions and versions, half a megabyte for a long document, and
	 * runs queries of its own for them.
	 */
	private const SEARCH_FIELDS = 'id,title,created,correspondent,document_type,tags,owner,__search_hit__';

	/**
	 * The fields of a document that the dashboard shows, with the moment that Paperless
	 * added it, by which the dashboard lists the newest documents, instead of the date of
	 * the document and the excerpt of a search, and with its owner, as for a search.
	 */
	private const RECENT_FIELDS = 'id,title,added,correspondent,document_type,tags,owner';

	/** The field with the notes of a document, which the tab asks for only while it shows them. */
	private const NOTES_FIELD = 'notes';

	/**
	 * The field with the archive serial number of a document, which is also the filter of
	 * Paperless for the one document that has a number, and the fields of such a document for
	 * the preview of a link: those of LISTED_FIELDS, and the number, by which the app checks
	 * the answer.
	 */
	private const ARCHIVE_NUMBER_FIELD = 'archive_serial_number';
	private const NUMBERED_FIELDS = 'id,title,created,correspondent,document_type,tags,owner,archive_serial_number';

	/** The field in which Paperless sends the excerpt of a document that a search found. */
	private const EXCERPT_FIELD = '__search_hit__';

	/**
	 * The fields of a document that the dashboard shows of a user's own search: those of a
	 * result without the excerpt, for which a list has no room. Paperless sends the excerpt of
	 * a search all the same, which findListedDocuments() leaves out.
	 */
	private const LISTED_FIELDS = 'id,title,created,correspondent,document_type,tags,owner';

	/**
	 * The fields of a document that the tab in the sidebar of Files shows once the
	 * administrators let it show everything: those of LISTED_FIELDS, which it shows before
	 * that, with the archive serial number and the custom fields, each as the ID of the field
	 * and its value.
	 */
	private const DETAILS_FIELDS = 'id,title,created,correspondent,document_type,tags,owner,archive_serial_number,custom_fields';

	/**
	 * The fields of the documents that a custom field of another document links: their titles,
	 * and by their owners and tags whether the user may see them.
	 */
	private const LINKED_FIELDS = 'id,title,owner,tags';

	/**
	 * The fields of a document that the job of the notifications reads from the newest
	 * documents, with its owner, as for a search, and the moment that Paperless added it, by
	 * which the job notices that the IDs began anew, and the only one that it reads from the
	 * documents that a term finds.
	 */
	private const NEW_FIELDS = 'id,title,owner,added';

	/**
	 * The fields of the documents for occ paperless_unified_search:check, which looks for
	 * the file of each one in the folders of the user of its owner (decision 0013): only
	 * the ID, the owner and the tags as IDs, without which the files of an owner with tags
	 * count for none of their documents (decision 0015). The job of the notifications reads
	 * the same of the new documents whose files have arrived, and the search of the document
	 * that a term such as like:412 asks for similar ones of.
	 */
	private const OWNER_FIELDS = 'id,owner,tags';
	/**
	 * The largest ID that a document of Paperless can have: Django gives its documents an
	 * AutoField, an integer of 32 bits in every database that Paperless supports.
	 */
	private const LARGEST_ID = 2147483647;

	/** The largest archive serial number that Paperless takes, 0xFFFFFFFF. */
	private const LARGEST_ARCHIVE_NUMBER = 4294967295;
	private const MATCH_FIELDS = 'id';

	/**
	 * How many of the newest documents the test of the connection looks at for names that
	 * the account of the token can't see, as many as a page of a search, and the only
	 * fields of a document that it reads for them.
	 */
	private const NAMES_CHECK_DOCUMENTS = 25;
	private const NAMES_CHECK_FIELDS = 'id,correspondent,document_type,tags';

	/**
	 * The filter of Paperless for the documents of a day and later, by the date of the
	 * document, as Y-m-d: the same in Paperless-ngx 2, where the date has a time, and 3.
	 */
	public const CREATED_FROM = 'created__date__gte';

	/** The filter of Paperless for the documents of a day and earlier, by their date. */
	public const CREATED_UNTIL = 'created__date__lte';

	/**
	 * The filter of Paperless for the documents that it added on a day and later, by the
	 * day that it added them, as Y-m-d.
	 */
	public const ADDED_FROM = 'added__date__gte';

	/**
	 * The filter of Paperless for the documents with at least one of some tags, by their IDs
	 * separated by commas, such as 4,9: for a user who may see only the documents with
	 * those tags (decision 0015), which Paperless-ngx 2 and 3 take beside a search.
	 */
	public const TAGS_ANY = 'tags__id__in';

	/**
	 * The filter of Paperless for some documents by their IDs separated by commas, such as
	 * 412,389, which Paperless-ngx 2 and 3 take beside a search: for a user with a saved view,
	 * whose documents Paperless Sync has noted (decision 0644).
	 */
	public const IDS_ANY = 'id__in';

	/**
	 * The filter of Paperless for the documents of some owners, by the IDs of the users of
	 * Paperless separated by commas, such as 5,7: for the dashboard of a user whose own files
	 * stand for the documents of these owners (decision 0013).
	 */
	public const OWNERS_ANY = 'owner__id__in';

	/** The seconds that a request may take to connect to Paperless. */
	private const CONNECT_TIMEOUT = 3;

	/** The seconds that a request may take in all. */
	private const TIMEOUT = 10;

	/**
	 * The seconds that a request for the names of correspondents, types or tags may take
	 * in all: Paperless has just answered the search, and a result shows without the names.
	 */
	private const NAMES_TIMEOUT = 3;

	/**
	 * How many users or tags of Paperless one request for the names of all of them asks for,
	 * and for how many pages of them at most: Paperless sends up to 100,000 objects on a page.
	 */
	private const NAMES_PAGE_SIZE = 1000;
	private const MOST_NAMES_PAGES = 10;

	/**
	 * How many documents with their owners one request of the check asks for, and for how
	 * many pages of them at most: an ID and an owner are a few bytes of each document.
	 */
	private const OWNERS_PAGE_SIZE = 1000;
	private const MOST_OWNER_PAGES = 100;

	/**
	 * The seconds that the request for what the account of the token may do may take in
	 * all: Paperless has just answered the test of the connection, which passes without it.
	 */
	private const PRIVILEGES_TIMEOUT = 3;

	/**
	 * The answers of /api/ui_settings/ with which Paperless refuses to say what the
	 * account of the token may do: HTTP 403 to an account that may not view its UI
	 * settings. HTTP 404 is none: Paperless has just answered the documents, so it comes
	 * from a proxy that doesn't pass the page on, for an account that may be unchanged.
	 */
	private const PRIVILEGES_REFUSED = [403];

	/**
	 * The seconds that the request for the newest documents may take in all: the
	 * dashboard waits for it, and Paperless answers it from its database alone.
	 */
	private const RECENT_TIMEOUT = 5;

	/**
	 * The seconds that a request may take in all for the documents that hold the words of a
	 * term inside longer ones: the user waits for it with the results of the words already
	 * found, which stand without it.
	 */
	public const INSIDE_WORDS_TIMEOUT = 3;

	/**
	 * A first try that failed within this many milliseconds failed before Paperless had the
	 * request: within the time to connect, with half a second to spare. One that failed
	 * later had a connection, and Paperless took too long to answer, as while it consumes
	 * documents or builds its index anew.
	 */
	private const RETRY_WITHIN_MS = self::CONNECT_TIMEOUT * 1000 + 500;

	/**
	 * The most characters of a term that Paperless 3 searches, in any of its modes; a
	 * longer one it refuses in its simple mode as well.
	 */
	private const LONGEST_TERM = 4096;

	/**
	 * A plain word of a term: letters and digits alone, so that nothing of the syntax of
	 * Paperless, such as a field, a quote or a wildcard, loses its meaning. Two characters are
	 * the fewest, as a single one is inside nearly every document.
	 */
	private const PLAIN_WORD = '/^[\p{L}\p{M}\p{N}]{2,}$/u';

	/** The words of the syntax of Paperless, in capitals. */
	private const OPERATORS = ['AND', 'OR', 'NOT'];

	/**
	 * The fewest characters of the longest word of a term that is looked for inside longer
	 * ones: shorter ones alone are inside too many.
	 */
	private const SHORTEST_INSIDE_WORD = 3;

	/**
	 * A term that asks for the documents similar to one, as More like this in the web
	 * interface of Paperless does: like: with the ID of the document, alone or as the marker
	 * of its file, such as like:412, like:P412 and like:[P412], in capitals or not. Nothing
	 * else fits, no further word and no ID with a leading zero, which no document has: such a
	 * term is a search like any other.
	 */
	private const SIMILAR_TERM = '/^like:(?|\[p([1-9]\d*)\]|p?([1-9]\d*))$/i';

	/**
	 * A term that asks for one document by the marker of its file, such as [P412], in
	 * capitals or not. Only the whole marker with its brackets fits: P412 or 412 alone may be
	 * words of a document, such as the number of a part.
	 */
	private const MARKER_TERM = '/^\[p([1-9]\d*)\]$/i';

	/**
	 * What Paperless answers with HTTP 403 to the question for documents similar to one that
	 * it doesn't have, and to one that the account of the token may not view: only these
	 * words, whereas it refuses an account that may view no documents at all with the field
	 * detail in JSON. The app asks for no language, so they are always in English.
	 * tests/e2e/paperless-contract.sh checks both against real Paperless servers.
	 */
	private const UNKNOWN_DOCUMENT = 'Invalid more_like_id';
	private const HIDDEN_DOCUMENT = 'Insufficient permissions.';
	/**
	 * What Paperless-ngx before 2.20.13 answers with HTTP 400 when a search fails for any
	 * reason, for documents similar to one that it doesn't have as well.
	 */
	private const SEARCH_ERROR = 'Error listing search results, check logs for more detail.';

	private IClient $client;

	private ?string $userAgent = null;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		IClientService $clientService,
		private SearchDiagnostics $diagnostics,
		private ITimeFactory $timeFactory,
		private IAppManager $appManager,
		private SearchRest $rest,
	) {
		$this->client = $clientService->newClient();
	}

	/**
	 * The test of the connection to the Paperless of the settings, as occ and its checks
	 * run it. The version that Paperless names replaces the stored one, and so do the
	 * warnings about the account of the token, which the overview of the administration
	 * settings and the settings page show, as ConfigService::rememberTokenWarnings() says.
	 *
	 * @param bool $withDocumentIds whether the status names the IDs of the documents also
	 *                              where version 10 of the API lists none in its field all:
	 *                              then they come from the pages of the documents with
	 *                              their IDs alone, and stay unknown when one of these fails
	 * @throws PaperlessRequestException whatever failed, also when the request got no answer
	 */
	public function probeTheSettings(bool $withDocumentIds = false): PaperlessStatus {
		[$status, $api] = $this->probeWith(
			$this->configService->getUrl(),
			$this->configService->getToken(),
			$this->configService->isLocalNetworkAllowed(),
		);
		$this->configService->rememberPaperlessVersion($status->version);
		$this->configService->rememberTokenWarnings($status->tokenWarnings, $status->privilegesRefused);
		if (!$withDocumentIds || $status->documentIds !== null || $api < PaperlessVersion::NEWEST_API) {
			return $status;
		}

		try {
			$documentIds = $this->findDocumentIds($api);
		} catch (Throwable) {
			// Such as a request without answer, or more documents than the check reads.
			$documentIds = null;
		}

		return new PaperlessStatus($status->version, $status->documents, $documentIds, $status->tokenWarnings, $status->privilegesRefused);
	}

	/**
	 * Asks Paperless for its first document, which tells whether it answers, its version
	 * and how many documents the account of the token may view, in version 9 of the API
	 * with their IDs in the field all, which Paperless-ngx adds to every list for the
	 * selection of all documents. The request asks for the version of the API that the
	 * last answer of Paperless named, and for the other one once when Paperless refuses it
	 * with HTTP 406, as a Paperless that was updated or replaced since may; the further
	 * requests of the test ask for the version that Paperless answered in. Once
	 * Paperless has answered, it asks what the account of the token may do, for the
	 * warnings about it, and whether it can see the names of what it may view. A Paperless
	 * that answers gets searches at once again, also while they rest after a request
	 * without answer (decision 0018): after a save of the settings, and after occ
	 * paperless_unified_search:test and :check.
	 *
	 * @param bool $allowLocal whether Nextcloud may reach this Paperless at an address of
	 *                         the local network
	 * @throws PaperlessRequestException whatever failed, with the reason that the settings
	 *                                   name: also when the request got no answer
	 */
	public function probe(string $url, #[SensitiveParameter] string $token, bool $allowLocal): PaperlessStatus {
		return $this->probeWith($url, $token, $allowLocal)[0];
	}

	/**
	 * The test of the connection, as probe() describes it, and the version of the API that
	 * Paperless answered it in.
	 *
	 * @return array{PaperlessStatus, int}
	 * @throws PaperlessRequestException whatever failed, also when the request got no answer
	 */
	private function probeWith(string $url, #[SensitiveParameter] string $token, bool $allowLocal): array {
		$api = $this->apiToAsk();
		try {
			[$data, $version] = $this->firstDocument($url, $token, $allowLocal, $api);
		} catch (PaperlessRequestException $refusal) {
			if ($refusal->status !== 406) {
				throw $refusal;
			}

			$api = PaperlessVersion::otherApi($api);
			try {
				[$data, $version] = $this->firstDocument($url, $token, $allowLocal, $api);
			} catch (PaperlessRequestException $exception) {
				// Paperless speaks neither: the refusal of the version that it last named says why.
				throw $exception->status === 406 ? $refusal : $exception;
			}
		}

		$documents = self::documentsOf($data)['count'];
		$this->rest->end($url);
		[$warnings, $refused] = $this->findTokenWarnings($url, $token, $allowLocal, $documents, $api);

		return [new PaperlessStatus($version, $documents, self::idsOf($data['all'] ?? null), $warnings, $refused), $api];
	}

	/**
	 * The first document of the test of the connection, in this version of the API.
	 *
	 * @return array{array{results: array<array-key, mixed>, ...<array-key, mixed>}, ?PaperlessVersion}
	 * @throws PaperlessRequestException whatever failed, also when the request got no answer
	 */
	private function firstDocument(string $url, #[SensitiveParameter] string $token, bool $allowLocal, int $api): array {
		try {
			// The test reads nothing of the document, so Paperless sends only its ID.
			return $this->requestDocuments($url, $token, $allowLocal, [
				'page' => 1,
				'page_size' => 1,
				'fields' => 'id',
			], api: $api);
		} catch (PaperlessRequestException $exception) {
			throw $exception;
		} catch (Throwable $error) {
			throw PaperlessRequestException::unanswered($error);
		}
	}

	/**
	 * What the account of the token may do beyond what the search needs, or may not do of
	 * what the results show, as /api/ui_settings/ of Paperless names it: the user of the
	 * token and the permissions of its account and its groups. Paperless answers it only to
	 * an account that may view its UI settings, and refuses it with HTTP 403 otherwise. The
	 * warnings only add to a test that Paperless has passed, so the request gets one try, a
	 * short time and no place in the history of the problems of the search; a refusal, a
	 * request without an answer, another answer than HTTP 200 and one that isn't JSON leave
	 * the warnings unknown, but only a refusal says that Paperless won't tell until the
	 * account may view its UI settings.
	 *
	 * @param int $documents how many documents the account of the token may view
	 * @param int $api the version of the API that Paperless answered the test in
	 * @return array{?list<TokenWarning>, bool} the warnings, null when Paperless doesn't
	 *                                          say what the account may do, and whether
	 *                                          it refused to
	 */
	private function findTokenWarnings(string $url, #[SensitiveParameter] string $token, bool $allowLocal, int $documents, int $api): array {
		try {
			$response = $this->client->get(
				rtrim($url, '/') . '/api/ui_settings/',
				$this->options($token, $allowLocal, [], self::PRIVILEGES_TIMEOUT, $api),
			);
			$status = $response->getStatusCode();
			$body = $response->getBody();
			if ($status !== 200 || !is_string($body)) {
				return [null, in_array($status, self::PRIVILEGES_REFUSED, true)];
			}

			$warnings = TokenWarning::of(json_decode($body, true, flags: JSON_THROW_ON_ERROR));
		} catch (Exception) {
			// The errors of the client of Nextcloud, such as a timeout, and of JSON.
			return [null, false];
		}

		// A superuser sees every name, and an account without documents misses none.
		if ($warnings === null || $documents === 0 || in_array(TokenWarning::Superuser, $warnings, true)) {
			return [$warnings, false];
		}

		return [$this->hidesNamesOfOthers($url, $token, $allowLocal, $api) ? [...$warnings, TokenWarning::HidesNamesOfOthers] : $warnings, false];
	}

	/**
	 * Whether the account of the token can't see the name of a correspondent, a type or a
	 * tag of the newest documents that it may view. The permission to view them, which
	 * /api/ui_settings/ names, doesn't tell: Paperless applies the permissions of each
	 * object to them as it does to documents, and whoever adds one in its web interface
	 * owns it. A document names the ID of such an object all the same, while the
	 * list of the objects leaves it out, so asking for both tells. Like the question for
	 * the privileges, it only adds to a test that Paperless has passed: its requests get
	 * one try, a short time and no place in the history of the problems of the search, and
	 * one that fails finds nothing.
	 */
	private function hidesNamesOfOthers(string $url, #[SensitiveParameter] string $token, bool $allowLocal, int $api): bool {
		try {
			[$data] = $this->requestDocuments($url, $token, $allowLocal, [
				'ordering' => '-added',
				'page' => 1,
				'page_size' => self::NAMES_CHECK_DOCUMENTS,
				'fields' => self::NAMES_CHECK_FIELDS,
			], timeout: self::PRIVILEGES_TIMEOUT, retry: false, api: $api);
		} catch (Exception) {
			return false;
		}

		$documents = self::documentsOf($data)['results'];
		foreach (PaperlessNames::FIELDS as $field => $list) {
			$ids = PaperlessNames::idsIn($documents, $field);
			if ($ids !== [] && $this->lacksNames($url, $token, $allowLocal, $list, $ids, $api)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a list of Paperless leaves out one of these IDs. A list that fails says
	 * nothing, as one that the account may not view at all, which has its own warning. The
	 * tag of the inbox counts as seen: the app leaves its name out, not Paperless.
	 *
	 * @param string $list the path of the list in the API of Paperless: correspondents, document_types or tags
	 * @param non-empty-array<int, int> $ids
	 * @param int $api the version of the API that Paperless answered the test in
	 */
	private function lacksNames(string $url, #[SensitiveParameter] string $token, bool $allowLocal, string $list, array $ids, int $api): bool {
		try {
			return array_diff($ids, array_keys($this->namesFrom($url, $token, $allowLocal, $list, $ids, withInbox: true, api: $api))) !== [];
		} catch (Exception) {
			return false;
		}
	}

	/**
	 * Search Paperless through its native full-text index. A query in the advanced syntax
	 * of Paperless 3 that it can't parse, as one that is still being typed, goes to its
	 * simple mode instead, which takes any input, with only its plain words: the simple
	 * mode looks for every word it gets, and the field still being typed would match no
	 * document. Paperless 2 never gets it: it ignores the parameter and would list all
	 * documents. A term such as like:[P412] asks for the documents similar to that one, as
	 * SIMILAR_TERM says, without the document itself, which Paperless leaves out, and [P412]
	 * alone for that document, as MARKER_TERM says. The filters
	 * narrow the documents in every case but one: [P412] takes the place of IDS_ANY, so its
	 * document may be none of those. None of them replaces the term, the page or the fields.
	 *
	 * @param array<string, string> $filters filters of Paperless on the documents, such as
	 *                                       CREATED_FROM => '2026-08-01'
	 * @return array{count: int, next: ?string, results: list<array<array-key, mixed>>}
	 * @throws PaperlessQueryRejected when Paperless refuses the term, the page or the document
	 *                                to find similar ones of, which is no problem of the search
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, as the history shows it
	 */
	public function searchDocuments(string $term, int $page, int $pageSize, array $filters = []): array {
		$parameters = [
			'page' => max(1, $page),
			'page_size' => max(1, min(50, $pageSize)),
			'fields' => self::SEARCH_FIELDS,
		] + $filters;
		[$documents, $version] = $this->searchOrSimply($term, $parameters, true);
		$this->configService->rememberPaperlessVersion($version);

		return $documents;
	}

	/**
	 * The search for a term in the advanced syntax, or in the simple mode for a term that
	 * Paperless refuses in it, where it has one and $simply allows it.
	 *
	 * @param array<string, int|string> $parameters the page, its size, the fields and the filters
	 * @param bool $retry whether a request without answer gets a second try, as send() decides
	 * @param bool $simply whether a term that Paperless refuses in its advanced syntax goes to
	 *                     its simple mode; without, the refusal is thrown
	 * @param int $timeout the seconds that each request may take in all
	 * @return array{array{count: int, next: ?string, results: list<array<array-key, mixed>>}, ?PaperlessVersion}
	 */
	private function searchOrSimply(string $term, array $parameters, bool $retry, bool $simply = true, int $timeout = self::TIMEOUT): array {
		$similarTo = self::similarTo($term);
		$named = self::documentNamedBy($term);
		try {
			return $this->search(match (true) {
				$similarTo !== null => ['more_like_id' => $similarTo],
				$named !== null => [self::IDS_ANY => (string)$named],
				default => ['query' => $term],
			} + $parameters, $term, $retry, $timeout);
		} catch (PaperlessQueryRejected $rejection) {
			$words = self::wordsOf($term);
			if (!$simply || !$rejection->allowsSimpleSearch() || $words === '' || mb_strlen($words) > self::LONGEST_TERM) {
				throw $rejection;
			}

			return $this->search(['text' => $words] + $parameters, $words, $retry, $timeout);
		}
	}

	/**
	 * Whether Paperless can look for the words of a term inside longer ones, as
	 * searchInsideWords() asks it to: only plain words, of which one has three characters or
	 * more, and only the simple mode of Paperless 3 does it.
	 */
	public function searchesInsideWords(string $term): bool {
		if ($this->configService->getPaperlessVersion()?->hasSimpleSearch() !== true) {
			return false;
		}

		$longest = 0;
		foreach (explode(' ', PlainText::oneLine($term)) as $word) {
			if (preg_match(self::PLAIN_WORD, $word) !== 1 || in_array($word, self::OPERATORS, true)) {
				return false;
			}
			$longest = max($longest, mb_strlen($word));
		}

		return $longest >= self::SHORTEST_INSIDE_WORD;
	}

	/**
	 * The documents that hold every word of a term in their title or their text, also inside
	 * a longer word, such as Zahnarztrechnung for "Rechnung Zahnarzt", or one that is still
	 * being typed (decision 0631): the simple mode of Paperless 3, with which its own web
	 * interface searches. The words themselves have found their documents before it, in a
	 * request of its own, so it gets one try, a shorter time and no place in the history of
	 * the problems of the search. Only for a term that searchesInsideWords() lets through.
	 *
	 * @param array<string, string> $filters the filters of the search, as for searchDocuments()
	 * @return array{count: int, next: ?string, results: list<array<array-key, mixed>>}
	 * @throws PaperlessQueryRejected when Paperless refuses the term or the page
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer
	 */
	public function searchInsideWords(string $term, int $page, int $pageSize, array $filters = []): array {
		[$documents] = $this->search([
			'text' => PlainText::oneLine($term),
			'page' => max(1, $page),
			'page_size' => max(1, min(50, $pageSize)),
			'fields' => self::SEARCH_FIELDS,
		] + $filters, $term, false, self::INSIDE_WORDS_TIMEOUT);

		return $documents;
	}

	/**
	 * The documents that Paperless added last, newest first, as many as asked for, with
	 * the fields that the dashboard shows: as far as the account of the token may view
	 * them, also those that a user can't open, and with a page after the first the next
	 * older ones, as many again; next links the page after this one, and is null on the
	 * last. The dashboard waits for the answer, so the request gets one try and a short time,
	 * and no place in the history of the problems of the search, which is about searches.
	 *
	 * @param array<string, string> $filters filters of Paperless on the documents, such as
	 *                                       TAGS_ANY => '4,9'
	 * @return array{count: int, next: ?string, results: list<array<array-key, mixed>>}
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function findRecentDocuments(int $count, array $filters = [], int $page = 1): array {
		[$data, $version] = $this->requestDocuments(
			$this->configService->getUrl(),
			$this->configService->getToken(),
			$this->configService->isLocalNetworkAllowed(),
			[
				'ordering' => '-added',
				'page' => $page,
				'page_size' => max(1, min(100, $count)),
				'fields' => self::RECENT_FIELDS,
			] + $filters,
			timeout: self::RECENT_TIMEOUT,
			retry: false,
		);
		$this->configService->rememberPaperlessVersion($version);

		return self::documentsOf($data);
	}

	/**
	 * A page of the documents that a user's own search for the dashboard finds, with the
	 * fields that it shows: the ones with the latest date first, since such a list is one of
	 * what to do or what came in, such as the unpaid bills, not the best match for a word; the
	 * documents similar to one, such as those of like:412, in the order of Paperless. The
	 * dashboard waits for the answer, so the request gets one try and a short time, and no
	 * place in the history of the problems of the search, as findRecentDocuments(). The
	 * personal settings refuse a term that Paperless can't read, so it gets none in the
	 * simple mode either. The cache of Nextcloud keeps the answer for a minute, so the
	 * excerpts, which are text of the documents that nobody reads here, don't get that far.
	 *
	 * @param array<string, string> $filters filters of Paperless on the documents, such as
	 *                                       TAGS_ANY => '4,9'
	 * @return array{count: int, next: ?string, results: list<array<array-key, mixed>>}
	 * @throws PaperlessQueryRejected when Paperless refuses the term, the page or the document
	 *                                to find similar ones of
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function findListedDocuments(string $term, int $count, array $filters = [], int $page = 1): array {
		[$documents, $version] = $this->searchOrSimply($term, [
			'page' => $page,
			'page_size' => max(1, min(100, $count)),
			'fields' => self::LISTED_FIELDS,
		] + (self::similarTo($term) === null ? ['ordering' => '-created'] : []) + $filters, false, false, self::RECENT_TIMEOUT);
		$this->configService->rememberPaperlessVersion($version);
		$documents['results'] = array_map(
			static fn (array $document): array => array_diff_key($document, [self::EXCERPT_FIELD => true]),
			$documents['results'],
		);

		return $documents;
	}

	/**
	 * The document that a search for similar ones, such as like:412, names, with its fields
	 * id, owner and tags, by which the search decides whether the user may see it, as for a
	 * hit (#403): one request, which gets a second try as one of the search, since a user
	 * waits for it. Null when Paperless doesn't have it or its account may not view it, and,
	 * without a request, for an ID that no document can have.
	 *
	 * @param string $documentId the ID as similarTo() finds it in the term
	 * @return ?array<array-key, mixed>
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function findSimilarSource(string $documentId): ?array {
		$id = self::documentIdOf($documentId);

		return $id === null ? null : $this->documentWith($id, self::OWNER_FIELDS, self::TIMEOUT, true);
	}

	/**
	 * One document for the tab in the sidebar of Files, with the fields that the search shows
	 * of it, with $complete its archive serial number and its custom fields as well, and with
	 * $notes its notes: a user waits for it, so the request gets one try and a short time, as
	 * for the dashboard, and no place in the history of the problems of the search. Null when Paperless doesn't have the
	 * document or its account may not view it, and, without a request, for an ID that no
	 * document can have.
	 *
	 * @return ?array<array-key, mixed>
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function findDocument(int $id, bool $complete, bool $notes): ?array {
		$fields = ($complete ? self::DETAILS_FIELDS : self::LISTED_FIELDS) . ($notes ? ',' . self::NOTES_FIELD : '');

		return $id > self::LARGEST_ID ? null : $this->documentWith($id, $fields, self::RECENT_TIMEOUT, false);
	}

	/**
	 * The document with this archive serial number, for the preview of a link such as /asn/1287,
	 * with the fields that the search shows of it and under the same terms. Paperless gives a
	 * number to one document alone.
	 *
	 * @return array<int, array<array-key, mixed>> by its ID, or empty without one
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function findDocumentByArchiveNumber(int $number): array {
		foreach ($this->documentsBy([self::ARCHIVE_NUMBER_FIELD => $number], 1, self::NUMBERED_FIELDS, self::RECENT_TIMEOUT, false) as $document) {
			/** @psalm-suppress MixedAssignment The ID is checked before use. */
			$id = $document['id'] ?? null;
			// Paperless ignores a filter that it doesn't know, and would send any document.
			if (is_int($id) && ($document[self::ARCHIVE_NUMBER_FIELD] ?? null) === $number) {
				return [$id => $document];
			}
		}

		return [];
	}

	/**
	 * The documents with these IDs that a custom field of another document links, for the same
	 * tab and under the same terms. One that Paperless doesn't have, or that the account of the
	 * token may not view, is missing.
	 *
	 * @param non-empty-list<int> $ids
	 * @return array<int, array<array-key, mixed>> by ID
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function findLinkedDocuments(array $ids): array {
		return $this->documentsWith($ids, self::LINKED_FIELDS, self::RECENT_TIMEOUT, false);
	}

	/**
	 * The document of this ID with these fields, or null when Paperless lists none.
	 *
	 * @param int $timeout the seconds that the request may take in all
	 * @param bool $retry whether a request without answer gets a second try, as send() decides
	 * @return ?array<array-key, mixed>
	 */
	private function documentWith(int $id, string $fields, int $timeout, bool $retry): ?array {
		return $this->documentsWith([$id], $fields, $timeout, $retry)[$id] ?? null;
	}

	/**
	 * The documents of these IDs with these fields, by ID, without those that Paperless
	 * doesn't list, in one request; the rest as documentWith().
	 *
	 * @param non-empty-list<int> $ids
	 * @return array<int, array<array-key, mixed>>
	 */
	private function documentsWith(array $ids, string $fields, int $timeout, bool $retry): array {
		$documents = [];
		foreach ($this->documentsBy([self::IDS_ANY => implode(',', $ids)], count($ids), $fields, $timeout, $retry) as $document) {
			/** @psalm-suppress MixedAssignment The ID is checked before use. */
			$id = $document['id'] ?? null;
			if (is_int($id) && in_array($id, $ids, true)) {
				$documents[$id] = $document;
			}
		}

		return $documents;
	}

	/**
	 * The first documents, at most $count, that a filter of Paperless leaves, with these fields,
	 * in one request; the rest as documentWith().
	 *
	 * @param non-empty-array<string, int|string> $filter
	 * @return list<array<array-key, mixed>>
	 */
	private function documentsBy(array $filter, int $count, string $fields, int $timeout, bool $retry): array {
		[$data] = $this->requestDocuments(
			$this->configService->getUrl(),
			$this->configService->getToken(),
			$this->configService->isLocalNetworkAllowed(),
			$filter + [
				'page' => 1,
				'page_size' => $count,
				'fields' => $fields,
			],
			timeout: $timeout,
			retry: $retry,
		);

		return self::documentsOf($data)['results'];
	}

	/**
	 * The ID of the document that a term asks for similar ones of, as Paperless takes it:
	 * as text, so that a number too large for an integer stays what it is, one that
	 * Paperless doesn't know. Null for any other term.
	 */
	public static function similarTo(string $term): ?string {
		return preg_match(self::SIMILAR_TERM, trim($term), $match) === 1 ? $match[1] : null;
	}

	/**
	 * The ID of a document as similarTo() finds it in a term, as a number, or null for one
	 * that no document of Paperless can have.
	 */
	public static function documentIdOf(string $documentId): ?int {
		$id = filter_var($documentId, FILTER_VALIDATE_INT, ['options' => ['max_range' => self::LARGEST_ID]]);

		return $id === false ? null : $id;
	}

	/**
	 * An archive serial number of at most ten digits, which may begin with zeros as on a
	 * printed label, or null for one that no document of Paperless can have.
	 */
	public static function archiveNumberOf(string $digits): ?int {
		$number = (int)$digits;

		return $number > self::LARGEST_ARCHIVE_NUMBER ? null : $number;
	}

	/**
	 * The ID of the document that a term asks for by the marker of its file, such as [P412],
	 * or null for any other term, also for the marker of an ID that no document can have.
	 */
	public static function documentNamedBy(string $term): ?int {
		return preg_match(self::MARKER_TERM, trim($term), $match) === 1 ? self::documentIdOf($match[1]) : null;
	}

	/**
	 * The newest documents of Paperless, those with the highest IDs first, as many as asked
	 * for, with their IDs and titles, for the job of the notifications: as far as the account
	 * of the token may view them, also those that no user can open.
	 *
	 * With a day, only the documents that Paperless added on it or later: every answer of
	 * Paperless to a list holds the IDs of all its documents, on every page, which for a
	 * whole archive a job shouldn't ask for every five minutes. No user waits for the job,
	 * so the request gets one try, and no place in the history of the problems of the search.
	 *
	 * @param ?string $from the day as Y-m-d, null for all documents
	 * @return list<array<array-key, mixed>>
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function findNewestDocuments(int $count, ?string $from): array {
		[$data, $version] = $this->requestDocuments(
			$this->configService->getUrl(),
			$this->configService->getToken(),
			$this->configService->isLocalNetworkAllowed(),
			[
				'ordering' => '-id',
				'page' => 1,
				'page_size' => max(1, min(100, $count)),
				'fields' => self::NEW_FIELDS,
			] + ($from === null ? [] : [self::ADDED_FROM => $from]),
			retry: false,
		);
		$this->configService->rememberPaperlessVersion($version);

		return self::documentsOf($data)['results'];
	}

	/**
	 * Which of these documents a saved search finds, as a search for its term would, by its
	 * words alone and not inside longer ones: for the job of the notifications, with one try
	 * and no place in the history of the problems of the search, as findNewestDocuments(); and
	 * for the search itself, to tell which documents its words found before.
	 *
	 * @param non-empty-list<int> $documentIds
	 * @param int $timeout the seconds that each request may take in all
	 * @return list<int> the IDs of the documents that the term finds
	 * @throws PaperlessQueryRejected when Paperless refuses the term
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function findMatchingDocuments(string $term, array $documentIds, int $timeout = self::TIMEOUT): array {
		// Such a term asks for its document alone: Paperless takes one list of IDs, not two.
		$named = self::documentNamedBy($term);
		if ($named !== null) {
			return in_array($named, $documentIds, true) ? [$named] : [];
		}

		[$documents] = $this->searchOrSimply($term, [
			self::IDS_ANY => implode(',', $documentIds),
			'page' => 1,
			'page_size' => count($documentIds),
			'fields' => self::MATCH_FIELDS,
		], false, timeout: $timeout);

		$found = [];
		foreach ($documents['results'] as $document) {
			/** @psalm-suppress MixedAssignment The ID is checked before use. */
			$id = $document['id'] ?? null;
			if (is_int($id)) {
				$found[] = $id;
			}
		}

		return $found;
	}

	/**
	 * Checks that Paperless reads a saved search as it is written, for the personal settings
	 * that save it: one request for a page of one document with its ID alone, with one try
	 * and no place in the history of the problems of the search, as findMatchingDocuments().
	 * The check stays in the advanced syntax: a term that Paperless 3 reads only in its
	 * simple mode would look for its plain words there, which is another search than the
	 * one the user wrote, so the request of the simple mode would only be lost.
	 *
	 * @throws PaperlessQueryRejected when Paperless refuses the term in its advanced syntax,
	 *                                or the document that it asks for similar ones of
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function checkSavedSearch(string $term): void {
		$this->searchOrSimply($term, [
			'page' => 1,
			'page_size' => 1,
			'fields' => self::MATCH_FIELDS,
		], false, false);
	}

	/**
	 * These documents with their IDs, owners and tags, as they are now, for the job of the
	 * notifications, which shows a user with tags only the documents with one of them
	 * (decision 0015): a tag may have come or gone since the job first saw a document. One
	 * try, and no place in the history of the problems of the search, as
	 * findNewestDocuments().
	 *
	 * @param non-empty-list<int> $documentIds
	 * @return list<array<array-key, mixed>> the documents, with their fields id, owner and tags
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function findDocumentTags(array $documentIds): array {
		[$data] = $this->requestDocuments(
			$this->configService->getUrl(),
			$this->configService->getToken(),
			$this->configService->isLocalNetworkAllowed(),
			[
				self::IDS_ANY => implode(',', $documentIds),
				'page' => 1,
				'page_size' => count($documentIds),
				'fields' => self::OWNER_FIELDS,
			],
			retry: false,
		);

		return self::documentsOf($data)['results'];
	}

	/**
	 * Every document that the account of the token may view, with its ID and its owner, for
	 * occ paperless_unified_search:check, which looks for their files in the folders of the
	 * users of their owners when Paperless Sync gives each owner an archive. The app asks
	 * for the pages by their numbers, ordered by ID, never by the link of the next one, as
	 * for the users. No search waits for them, so each request gets one try, and no place in
	 * the history of the problems of the search, as findNewestDocuments().
	 *
	 * @return list<array<array-key, mixed>> the documents, with their fields id and owner
	 * @throws PaperlessRequestException when Paperless answers, but not with documents, or
	 *                                   with more documents than the check reads
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	public function findDocumentOwners(): array {
		return $this->everyDocument(self::OWNER_FIELDS);
	}

	/**
	 * The IDs of every document that the account of the token may view, for occ
	 * paperless_unified_search:check, which compares them with the files, from a Paperless
	 * that speaks version 10 of its API: its lists have no field all, from which the test
	 * of the connection reads them in version 9. Its pages hold only the IDs, as those of
	 * findDocumentOwners() hold the owners.
	 *
	 * @param int $api the version of the API to ask for
	 * @return list<int>
	 * @throws PaperlessRequestException when Paperless answers, but not with documents, with
	 *                                   more documents than the check reads, or with a
	 *                                   document without an ID
	 * @throws Throwable the error of a request without answer
	 */
	private function findDocumentIds(int $api): array {
		$ids = [];
		foreach ($this->everyDocument('id', $api) as $document) {
			/** @psalm-suppress MixedAssignment The ID is checked before use. */
			$id = $document['id'] ?? null;
			$ids[] = is_int($id) ? $id : throw PaperlessRequestException::notPaperless('Paperless listed a document without an ID.');
		}

		return $ids;
	}

	/**
	 * Every document that the account of the token may view, with these fields, for occ
	 * paperless_unified_search:check. The app asks for the pages by their numbers, ordered
	 * by ID, never by the link of the next one, as for the users. No search waits for them,
	 * so each request gets one try, and no place in the history of the problems of the
	 * search.
	 *
	 * @param string $fields the fields of each document, separated by commas
	 * @param ?int $api the version of the API to ask for, null for the one that the last
	 *                  answer of Paperless named
	 * @return list<array<array-key, mixed>>
	 * @throws PaperlessRequestException when Paperless answers, but not with documents, or
	 *                                   with more documents than the check reads
	 * @throws Throwable the error of a request without answer, or without the settings
	 */
	private function everyDocument(string $fields, ?int $api = null): array {
		$documents = [];
		for ($page = 1; $page <= self::MOST_OWNER_PAGES; $page++) {
			[$data] = $this->requestDocuments(
				$this->configService->getUrl(),
				$this->configService->getToken(),
				$this->configService->isLocalNetworkAllowed(),
				[
					'ordering' => 'id',
					'page' => $page,
					'page_size' => self::OWNERS_PAGE_SIZE,
					'fields' => $fields,
				],
				retry: false,
				api: $api,
			);
			$list = self::documentsOf($data);
			array_push($documents, ...$list['results']);
			if ($list['next'] === null) {
				return $documents;
			}
		}

		throw PaperlessRequestException::notPaperless(sprintf('Paperless lists more than %d documents.', self::OWNERS_PAGE_SIZE * self::MOST_OWNER_PAGES));
	}

	/**
	 * Whether a text, such as the title of a document with what Paperless knows of it, holds
	 * every plain word of a term, in any case and also inside a longer word: then it says by
	 * itself why the document is a result. So it does for a term without plain words, such as
	 * tag:unpaid.
	 */
	public static function holdsTheWords(string $term, string $text): bool {
		foreach (explode(' ', self::wordsOf($term)) as $word) {
			$plain = trim($word, '*?.,;!+-~^');
			if ($plain !== '' && mb_stripos($text, $plain) === false) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The plain words of a query in the advanced syntax, for the simple mode: without its
	 * fields, finished or not, such as created:[2026 to or tag:bills, without brackets and
	 * quotes, and without the operators AND, OR and NOT.
	 */
	private static function wordsOf(string $term): string {
		$words = preg_replace(
			['/\S+:\s*[\[{][^\]}]*(?:[\]}]|$)/u', '/\S+:\S*/u', '/[\[\]{}()"]/u', '/(?<!\S)(?:AND|OR|NOT)(?!\S)/u', '/\s+/u'],
			[' ', ' ', ' ', ' ', ' '],
			$term,
		);

		return trim($words ?? '');
	}

	/**
	 * @param array<string, int|string> $query
	 * @param string $term the term of the query, which the history must not show
	 * @param bool $retry whether a request without answer gets a second try, as send() decides
	 * @param int $timeout the seconds that the request may take in all
	 * @return array{array{count: int, next: ?string, results: list<array<array-key, mixed>>}, ?PaperlessVersion}
	 */
	private function search(array $query, string $term, bool $retry, int $timeout): array {
		[$data, $version] = $this->requestDocuments(
			$this->configService->getUrl(),
			$this->configService->getToken(),
			$this->configService->isLocalNetworkAllowed(),
			$query,
			$term,
			$timeout,
			$retry,
		);

		return [self::documentsOf($data), $version];
	}

	/**
	 * Nextcloud refuses to connect to an address of the local network, unless the request
	 * allows it with the option allow_local_address, or allow_local_remote_servers in
	 * config.php allows it to every request of every app. With the option, Nextcloud
	 * would also follow a redirect of Paperless to any address of the network unchecked;
	 * so a request that allows the local network follows none, and only the address of
	 * the settings gets the exception. Returns the answer, a list of documents, and the
	 * version of Paperless that it names.
	 *
	 * @param array<string, int|string> $query
	 * @param string $term the term of a search, which the history must not show
	 * @param int $timeout the seconds that the request may take in all
	 * @param bool $retry whether a request without answer gets a second try, as send() decides
	 * @param ?int $api the version of the API to ask for, null for the one that the last
	 *                  answer of Paperless named
	 * @return array{array{results: array<array-key, mixed>, ...<array-key, mixed>}, ?PaperlessVersion}
	 * @throws PaperlessRequestException when Paperless answers, but not with documents
	 */
	private function requestDocuments(string $url, #[SensitiveParameter] string $token, bool $allowLocal, array $query, string $term = '', int $timeout = self::TIMEOUT, bool $retry = true, ?int $api = null): array {
		if ($url === '' || $token === '') {
			throw new UnexpectedValueException('Paperless is not configured.');
		}

		$api ??= $this->apiToAsk();
		$documents = rtrim($url, '/') . '/api/documents/';
		$options = $this->options($token, $allowLocal, $query, $timeout, $api);
		$response = $retry ? $this->send($documents, $options, [$token], [$term]) : $this->client->get($documents, $options);

		$statusCode = $response->getStatusCode();
		if ($statusCode < 200 || $statusCode >= 300) {
			throw self::failureOf($response, $query, $api);
		}

		$body = $response->getBody();
		if (!is_string($body)) {
			throw PaperlessRequestException::notPaperless('Paperless returned an invalid response body.');
		}

		try {
			$data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
		} catch (JsonException $error) {
			// A page of HTML, such as the login page of a proxy or another service.
			throw PaperlessRequestException::notPaperless('Paperless returned no JSON: ' . $error->getMessage(), $error);
		}
		if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) {
			throw PaperlessRequestException::notPaperless('Paperless returned an invalid document response.');
		}

		return [$data, PaperlessVersion::fromResponse($response)];
	}

	/**
	 * The documents of an answer of Paperless: their number, the link of the next page and
	 * the documents of this page, without anything else that the list may hold.
	 *
	 * @param array{results: array<array-key, mixed>, ...<array-key, mixed>} $data
	 * @return array{count: int, next: ?string, results: list<array<array-key, mixed>>}
	 */
	private static function documentsOf(array $data): array {
		$results = [];
		/** @psalm-suppress MixedAssignment JSON values are validated before use. */
		foreach ($data['results'] as $result) {
			if (is_array($result)) {
				$results[] = $result;
			}
		}

		return [
			'count' => isset($data['count']) && is_numeric($data['count']) ? (int)$data['count'] : count($results),
			'next' => isset($data['next']) && is_string($data['next']) ? $data['next'] : null,
			'results' => $results,
		];
	}

	/**
	 * The names of the objects with these IDs in a list of Paperless, such as its
	 * correspondents, in one request. The names only add to results that Paperless has
	 * just sent, so the request gets one try, a shorter time and no place in the history
	 * of the problems of the search. An object that the account of the token may not
	 * view, or that no longer exists, has no name, and neither has a tag of the inbox,
	 * which Paperless gives every new document until someone has looked at it: it says
	 * nothing about the document, and most documents of a busy archive have it.
	 *
	 * @param string $list the path of the list in the API of Paperless: correspondents, document_types or tags
	 * @param list<int> $ids
	 * @return array<int, string> the names, by ID
	 * @throws PaperlessRequestException when Paperless answers, but not with a list
	 * @throws Throwable the error of a request without answer
	 */
	public function findNames(string $list, array $ids): array {
		$url = $this->configService->getUrl();
		$token = $this->configService->getToken();
		if ($ids === [] || $url === '' || $token === '') {
			return [];
		}

		return $this->namesFrom($url, $token, $this->configService->isLocalNetworkAllowed(), $list, $ids);
	}

	/**
	 * The objects with these IDs in a list of Paperless, such as its tags with their colors or
	 * the definitions of its custom fields, with every field that Paperless sends of them, in
	 * one request as findNames() makes it. An object that the account of the token may not
	 * view, or that no longer exists, is missing.
	 *
	 * @param string $list the path of the list in the API of Paperless, such as tags or custom_fields
	 * @param list<int> $ids
	 * @return array<int, array<array-key, mixed>> the objects, by ID
	 * @throws PaperlessRequestException when Paperless answers, but not with a list
	 * @throws Throwable the error of a request without answer
	 */
	public function findObjects(string $list, array $ids): array {
		$url = $this->configService->getUrl();
		$token = $this->configService->getToken();
		if ($ids === [] || $url === '' || $token === '') {
			return [];
		}

		return $this->objectsFrom($url, $token, $this->configService->isLocalNetworkAllowed(), $list, $ids);
	}

	/**
	 * The usernames of every user of Paperless, by ID, as /api/users/ lists them to an
	 * account that may view users, for the archives that Paperless Sync gives each owner
	 * (decision 0013). The app asks for the pages by their numbers, never by the link of the
	 * next one that Paperless writes into its answer, which could name another host. Like
	 * the names, they only add to results: each request gets one try, the shorter time and
	 * no place in the history of the problems of the search.
	 *
	 * @return array<int, string> the usernames, by ID
	 * @throws PaperlessRequestException when Paperless answers, but not with a list, such as
	 *                                   HTTP 403 for an account that may not view users, or
	 *                                   with more users than the app reads
	 * @throws Throwable the error of a request without answer
	 */
	public function findUsers(): array {
		return $this->everyName('users', 'username');
	}

	/**
	 * The names of every tag of Paperless, by ID, as /api/tags/ lists them to the account of
	 * the token, the tag of the inbox included: for the users who may see only the documents
	 * with some tags (decision 0015), whose names Paperless Sync compares, whatever their
	 * case. The pages go by their numbers, as for the users; each request gets one try, the
	 * shorter time and no place in the history of the problems of the search.
	 *
	 * @return array<int, string> the names, by ID
	 * @throws PaperlessRequestException when Paperless answers, but not with a list, such as
	 *                                   HTTP 403 for an account that may not view tags, or
	 *                                   with more tags than the app reads
	 * @throws Throwable the error of a request without answer
	 */
	public function findTags(): array {
		return $this->everyName('tags', 'name');
	}

	/**
	 * The names of everything in a list of Paperless, by ID, page by page by their numbers;
	 * without the settings, none.
	 *
	 * @param string $list the path of the list in the API of Paperless: users or tags
	 * @param string $field the field that holds the name of an object of the list
	 * @return array<int, string>
	 * @throws PaperlessRequestException when Paperless answers, but not with a list, or with
	 *                                   more of it than the app reads
	 * @throws Throwable the error of a request without answer
	 */
	private function everyName(string $list, string $field): array {
		$url = $this->configService->getUrl();
		$token = $this->configService->getToken();
		if ($url === '' || $token === '') {
			return [];
		}

		$names = [];
		for ($page = 1; $page <= self::MOST_NAMES_PAGES; $page++) {
			$data = $this->listFrom($url, $token, $this->configService->isLocalNetworkAllowed(), $list, [
				'page' => $page,
				'page_size' => self::NAMES_PAGE_SIZE,
			]);
			/** @psalm-suppress MixedAssignment JSON values are validated before use. */
			foreach ($data['results'] as $object) {
				$id = is_array($object) ? ($object['id'] ?? null) : null;
				$name = is_array($object) ? ($object[$field] ?? null) : null;
				if (is_int($id) && is_string($name)) {
					$names[$id] = $name;
				}
			}
			if (($data['next'] ?? null) === null) {
				return $names;
			}
		}

		throw PaperlessRequestException::notPaperless(sprintf('Paperless lists more than %d %s.', self::NAMES_PAGE_SIZE * self::MOST_NAMES_PAGES, $list));
	}

	/**
	 * @param string $list the path of the list in the API of Paperless: correspondents, document_types or tags
	 * @param non-empty-array<int, int> $ids
	 * @param bool $withInbox whether the tag of the inbox, which no result shows, keeps its name
	 * @param ?int $api the version of the API to ask for, null for the one that the last
	 *                  answer of Paperless named
	 * @return array<int, string> the names, by ID
	 * @throws PaperlessRequestException when Paperless answers, but not with a list
	 * @throws Throwable the error of a request without answer
	 */
	private function namesFrom(string $url, #[SensitiveParameter] string $token, bool $allowLocal, string $list, array $ids, bool $withInbox = false, ?int $api = null): array {
		$names = [];
		foreach ($this->objectsFrom($url, $token, $allowLocal, $list, $ids, $api) as $id => $object) {
			/** @psalm-suppress MixedAssignment JSON values are validated before use. */
			$name = $object['name'] ?? null;
			if (is_string($name) && ($withInbox || ($object['is_inbox_tag'] ?? null) !== true)) {
				$names[$id] = $name;
			}
		}

		return $names;
	}

	/**
	 * @param string $list the path of the list in the API of Paperless, such as tags
	 * @param non-empty-array<int, int> $ids
	 * @param ?int $api the version of the API to ask for, null for the one that the last
	 *                  answer of Paperless named
	 * @return array<int, array<array-key, mixed>> the objects with an ID, by ID
	 * @throws PaperlessRequestException when Paperless answers, but not with a list
	 * @throws Throwable the error of a request without answer
	 */
	private function objectsFrom(string $url, #[SensitiveParameter] string $token, bool $allowLocal, string $list, array $ids, ?int $api = null): array {
		// Paperless-ngx 2 and 3 filter their lists by id__in; they send every field of an
		// object, also when asked for fewer, which for a correspondent is a few hundred bytes.
		$data = $this->listFrom($url, $token, $allowLocal, $list, [
			'id__in' => implode(',', $ids),
			'page_size' => count($ids),
		], $api);

		$objects = [];
		/** @psalm-suppress MixedAssignment JSON values are validated before use. */
		foreach ($data['results'] as $object) {
			$id = is_array($object) ? ($object['id'] ?? null) : null;
			if (is_int($id) && is_array($object)) {
				$objects[$id] = $object;
			}
		}

		return $objects;
	}

	/**
	 * A page of a list of Paperless other than its documents, such as its correspondents,
	 * in one request with the shorter time of the names.
	 *
	 * @param string $list the path of the list in the API of Paperless, such as correspondents or users
	 * @param array<string, int|string> $query
	 * @param ?int $api the version of the API to ask for, null for the one that the last
	 *                  answer of Paperless named
	 * @return array{results: array<array-key, mixed>, ...<array-key, mixed>}
	 * @throws PaperlessRequestException when Paperless answers, but not with a list
	 * @throws Throwable the error of a request without answer
	 */
	private function listFrom(string $url, #[SensitiveParameter] string $token, bool $allowLocal, string $list, array $query, ?int $api = null): array {
		$api ??= $this->apiToAsk();
		$response = $this->client->get(
			rtrim($url, '/') . '/api/' . $list . '/',
			$this->options($token, $allowLocal, $query, self::NAMES_TIMEOUT, $api),
		);
		$status = $response->getStatusCode();
		if ($status < 200 || $status >= 300) {
			throw PaperlessRequestException::forAnswer($response, self::bodyOf($response), $api);
		}

		$body = $response->getBody();
		try {
			$data = json_decode(is_string($body) ? $body : '', true, flags: JSON_THROW_ON_ERROR);
		} catch (JsonException $error) {
			throw PaperlessRequestException::notPaperless('Paperless returned no JSON: ' . $error->getMessage(), $error);
		}
		if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) {
			throw PaperlessRequestException::notPaperless('Paperless returned an invalid list.');
		}

		return $data;
	}

	/**
	 * The version of the API that a request asks for: the newest that the app knows where
	 * the last answer of Paperless named it, as PaperlessVersion::apiToAsk() says.
	 */
	private function apiToAsk(): int {
		return PaperlessVersion::apiToAsk($this->configService->getPaperlessVersion());
	}

	/**
	 * The options of a request to Paperless. Every answer of Paperless reaches the check
	 * of its status, whatever the status is.
	 *
	 * @param array<string, int|string> $query
	 * @param int $api the version of the API to ask for
	 * @return array<string, mixed>
	 */
	private function options(#[SensitiveParameter] string $token, bool $allowLocal, array $query, int $timeout, int $api): array {
		return [
			'headers' => [
				'Authorization' => 'Token ' . $token,
				'Accept' => 'application/json; version=' . $api,
				'User-Agent' => $this->getUserAgent(),
			],
			'connect_timeout' => self::CONNECT_TIMEOUT,
			'timeout' => $timeout,
			'http_errors' => false,
			'query' => $query,
			'nextcloud' => ['allow_local_address' => $allowLocal],
		] + ($allowLocal ? ['allow_redirects' => false] : []);
	}

	/**
	 * The IDs of the field all of an answer, or null when it holds no list of IDs.
	 *
	 * @return ?list<int>
	 */
	private static function idsOf(mixed $all): ?array {
		if (!is_array($all)) {
			return null;
		}

		$ids = [];
		/** @psalm-suppress MixedAssignment Every ID is checked before use. */
		foreach ($all as $id) {
			if (!is_int($id)) {
				return null;
			}
			$ids[] = $id;
		}

		return $ids;
	}

	/**
	 * The failure of an answer whose status isn't 2xx. Of a search, Paperless refuses a
	 * query that it can't parse with HTTP 400 and the errors of the field query, and a
	 * page past the last one with HTTP 404, as when the hits of a search change between
	 * two of its pages, and with a refusal of the document to the question for documents
	 * similar to one. All of them come from what the user typed: the search finds nothing.
	 * Any other answer is a failure, also HTTP 400 for another reason, such as the page of a
	 * proxy, HTTP 403 for an account that may view no documents, and HTTP 404 for the first
	 * page, which a wrong URL answers. The client of Nextcloud hands out the body of an
	 * answer once, so it is read here once for every check.
	 *
	 * @param array<string, int|string> $query
	 * @param int $api the version of the API that the request asked for
	 */
	private static function failureOf(IResponse $response, array $query, int $api): PaperlessRequestException {
		$status = $response->getStatusCode();
		$body = self::bodyOf($response);
		$similar = isset($query['more_like_id']);
		$searches = $similar || isset($query['query']) || isset($query['text']);
		if ($searches && $status === 400 && self::refusesTheQuery($body)) {
			return new PaperlessQueryRejected($status, PaperlessVersion::fromResponse($response));
		}

		if ($similar && self::refusesTheDocument($response, $body)) {
			return new PaperlessQueryRejected($status, refusedDocument: true);
		}

		$page = $query['page'] ?? 1;
		if ($searches && $status === 404 && $page > 1) {
			return new PaperlessQueryRejected($status);
		}

		return PaperlessRequestException::forAnswer($response, $body, $api);
	}

	/**
	 * The body of an answer, which the client of Nextcloud hands out once, as text: empty
	 * for none.
	 */
	private static function bodyOf(IResponse $response): string {
		$body = $response->getBody();

		return is_string($body) ? $body : '';
	}

	/**
	 * Whether an answer to the question for documents similar to one refuses that document:
	 * HTTP 403 with the words of Paperless for one that it doesn't have or that the account
	 * of the token may not view, or, from a Paperless that doesn't check the document yet,
	 * HTTP 400 with the words of its error. That Paperless says the same when its index
	 * fails, so such a failure counts as a refusal here; any other search still notices it.
	 */
	private static function refusesTheDocument(IResponse $response, string $body): bool {
		$status = $response->getStatusCode();
		if ($status === 403) {
			return in_array($body, [self::UNKNOWN_DOCUMENT, self::HIDDEN_DOCUMENT], true);
		}

		$version = PaperlessVersion::fromResponse($response);

		return $status === 400 && $body === self::SEARCH_ERROR && $version !== null && !$version->checksSimilarDocument();
	}

	/**
	 * Whether an answer of HTTP 400 holds the errors of the field query, as Django REST
	 * Framework writes them for Paperless: {"query": ["Invalid date value …"]}.
	 */
	private static function refusesTheQuery(string $body): bool {
		try {
			/** @psalm-suppress MixedAssignment Only its shape counts, which is checked below. */
			$data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			return false;
		}

		return is_array($data) && array_key_exists('query', $data);
	}

	/**
	 * The User-Agent of the requests, with the version of the app, so that the logs of
	 * Paperless and of a proxy tell the app and its version apart.
	 */
	private function getUserAgent(): string {
		return $this->userAgent ??= 'Nextcloud-Paperless-Unified-Search/' . $this->appManager->getAppVersion(AppConstants::APP_ID);
	}

	/**
	 * A request that gets no answer before a connection exists, because the name of the
	 * host doesn't resolve, also when Nextcloud's own lookup reports it, or the connection
	 * fails or isn't set up in time, gets one more try: such failures often pass within a
	 * moment. None gets an answer of Paperless, whatever its status; a request that failed
	 * only after the time to connect, which had a connection and timed out waiting for
	 * Paperless, as a Paperless that hangs does, since a second try would make the user
	 * wait twice and load Paperless twice; and an address that Nextcloud refuses as one of
	 * the local network, which it would refuse again. A second try that gets an answer goes
	 * into the history of the diagnostics; one that fails as well fails the request.
	 *
	 * @param array<string, mixed> $options
	 * @param list<string> $secrets the token, which the history must not show
	 * @param list<string> $terms the search terms, which the history must not show as words
	 */
	private function send(string $url, #[SensitiveParameter] array $options, #[SensitiveParameter] array $secrets, array $terms): IResponse {
		$started = $this->getSeconds();
		try {
			return $this->client->get($url, $options);
		} catch (Throwable $error) {
			$durationMs = (int)round(($this->getSeconds() - $started) * 1000.0);
			if ($durationMs >= self::RETRY_WITHIN_MS || PaperlessRequestException::isRefusedAddress($error)) {
				throw $error;
			}

			$response = $this->client->get($url, $options);
			$this->diagnostics->recordRetry($error, $durationMs, $secrets, $terms);

			return $response;
		}
	}

	private function getSeconds(): float {
		return (float)$this->timeFactory->now()->format('U.u');
	}
}
