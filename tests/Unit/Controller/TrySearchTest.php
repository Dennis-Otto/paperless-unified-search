<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Controller;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Controller\SettingsController;
use OCA\PaperlessUnifiedSearch\Service\NextcloudFileLocator;
use OCA\PaperlessUnifiedSearch\Service\PaperlessNames;
use OCA\PaperlessUnifiedSearch\Service\SearchAccountSetup;
use OCA\PaperlessUnifiedSearch\Service\SearchExplainer;
use OCA\PaperlessUnifiedSearch\Service\SearchTrial;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppServices;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Files;
use OCA\PaperlessUnifiedSearch\Tests\Unit\MemoryCache;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Owners;
use OCA\PaperlessUnifiedSearch\Tests\Unit\SettingsStates;
use OCA\PaperlessUnifiedSearch\Tests\Unit\TabServices;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Try a search of the settings page, as the administrator alex tries the search of jamie
 * for "invoice": Paperless ranks four documents first, of twelve. The archive account
 * archive has shared the file of 412 with jamie, keeps the one of 389 to itself, and has
 * none of 371 and 360; jamie has a copy of 371 from sam. The same documents as those of
 * occ paperless_unified_search:search --explain, which SearchTest goes through.
 */
final class TrySearchTest extends TestCase {
	use Accounts;
	use SettingsStates;
	use Owners;
	use AppServices;
	use Files;
	use TabServices;

	/** What Paperless sends of each document besides its ID and title, which stays in the app. */
	private const CONTENT = ['content' => 'Account number DE00 0000 secret', '__search_hit__' => ['highlights' => 'Account <b>number</b>']];

	private const HITS = [
		['id' => 412, 'title' => 'Electricity invoice'] + self::CONTENT,
		['id' => 389, 'title' => 'Home insurance'] + self::CONTENT,
		['id' => 371, 'title' => 'Internet invoice'] + self::CONTENT,
		['id' => 360, 'title' => ' Letter '] + self::CONTENT,
	];

	/** The event dispatcher of the controller, a stub unless a test expects an event. */
	private ?IEventDispatcher $events = null;

	/** The root of the files when they fail to answer. */
	private ?IRootFolder $brokenRoot = null;

	protected function setUp(): void {
		$this->connected();
		$this->file('/archive/files/Paperless/Electricity [P412].pdf');
		$this->file('/jamie/files/Electricity [P412].pdf');
		$this->file('/archive/files/Paperless/Insurance [P389].pdf');
		$this->file('/jamie/files/Copy [P371].pdf', 'sam');
	}

	public function testNamesForEachDocumentWhetherItShowsToTheUserAndWhyNot(): void {
		$response = $this->controller($this->documents(self::HITS, 12))->trySearch(' invoice ', ' Jamie ');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame([
			'user' => 'jamie',
			'archiveAccount' => 'archive',
			'count' => 12,
			'documents' => [
				['id' => 412, 'title' => 'Electricity invoice', 'tags' => [], 'verdict' => 'shown'],
				['id' => 389, 'title' => 'Home insurance', 'tags' => [], 'verdict' => 'not_shared'],
				['id' => 371, 'title' => 'Internet invoice', 'tags' => [], 'verdict' => 'not_owned'],
				['id' => 360, 'title' => 'Letter', 'tags' => [], 'verdict' => 'no_file'],
			],
			'fileError' => false,
			'perUserArchives' => false,
		], $this->payload($response));
		[$url, $options] = $this->requests[0];
		self::assertSame('https://paperless.example.com/api/documents/', $url);
		self::assertSame(['query' => 'invoice', 'page' => 1, 'page_size' => 20], array_intersect_key($options['query'], ['query' => 0, 'page' => 0, 'page_size' => 0]));
	}

	/**
	 * What the search of the user finds behind these, the documents that hold the words inside
	 * longer ones, comes behind them here too, without those that are there already.
	 */
	public function testNamesTheDocumentsWithTheWordsInsideLongerOnesToo(): void {
		$this->insideWords = $this->documents([self::HITS[0], self::HITS[1], ['title' => 'Without an ID']], 9);

		$payload = $this->payload($this->controller($this->documents([self::HITS[0]]))->trySearch('invoice', 'jamie'));

		self::assertSame([412, 389], array_column($payload['documents'], 'id'));
		self::assertSame(9, $payload['count']);
		self::assertSame(['invoice', null], array_map(static fn (array $request): ?string => $request[1]['query']['query'] ?? null, $this->requests));
		self::assertSame(['text' => 'invoice', 'page' => 1, 'page_size' => 20], array_intersect_key($this->requests[1][1]['query'], ['text' => 0, 'page' => 0, 'page_size' => 0]));
	}

	/**
	 * They only add to what the words find: without an answer to them, the others stand.
	 */
	public function testAFailureOfTheWordsInsideLongerOnesLeavesTheOthers(): void {
		$this->insideWords = new RuntimeException('cURL error 28: Operation timed out');

		$payload = $this->payload($this->controller($this->documents([self::HITS[0]]))->trySearch('invoice', 'jamie'));

		self::assertSame([412], array_column($payload['documents'], 'id'));
		self::assertSame(1, $payload['count']);
	}

	/**
	 * A file of the archive account that jamie may write shows no document: Try a search
	 * names the share with write permission as the reason.
	 */
	public function testNamesAFileThatTheUserMayWrite(): void {
		$this->file('/jamie/files/Upload/Receipt [P377].pdf', writable: true);

		$payload = $this->payload($this->controller($this->documents([['id' => 377, 'title' => 'Receipt'], ...self::HITS], 12))->trySearch('invoice', 'jamie'));

		self::assertSame(['id' => 377, 'title' => 'Receipt', 'tags' => [], 'verdict' => 'writable'], $payload['documents'][0]);
	}

	/**
	 * Administrators learn which titles a user finds, and nothing more of the documents:
	 * no content, no excerpt, no file and no account that owns one.
	 */
	public function testTheAnswerHoldsTheIdsAndTitlesOnly(): void {
		$answer = $this->controller($this->documents(self::HITS, 12))->trySearch('invoice', 'jamie')->render();

		foreach (['DE00', 'secret', 'number', '<b>', '[P', 'Paperless/', 'sam', '.pdf'] as $hidden) {
			self::assertStringNotContainsString($hidden, $answer);
		}
	}

	/**
	 * The tags tell two documents with one title apart: all of them, without the tag of the
	 * inbox, with one request for the page and none for the correspondents and the types,
	 * which the table doesn't show.
	 */
	public function testTheAnswerNamesTheTagsOfEachDocument(): void {
		$hits = [
			['id' => 412, 'title' => 'Invoice', 'correspondent' => 3, 'document_type' => 1, 'tags' => [1, 4, 2, 6]],
			['id' => 389, 'title' => 'Invoice', 'tags' => []],
			['id' => 412, 'title' => 'Again', 'tags' => [6]],
		];
		$tags = [
			['id' => 1, 'name' => 'Inbox', 'is_inbox_tag' => true],
			['id' => 2, 'name' => 'tax 2026', 'is_inbox_tag' => false],
			['id' => 4, 'name' => 'unpaid', 'is_inbox_tag' => false],
			['id' => 6, 'name' => 'warranty', 'is_inbox_tag' => false],
		];

		$payload = $this->payload($this->controller($this->documents($hits), null, 'alex', $this->documents($tags))->trySearch('invoice', 'jamie'));

		self::assertSame([['unpaid', 'tax 2026', 'warranty'], []], array_column($payload['documents'], 'tags'));
		self::assertSame([
			'https://paperless.example.com/api/documents/',
			'https://paperless.example.com/api/documents/',
			'https://paperless.example.com/api/tags/',
		], array_column($this->requests, 0));
		self::assertSame(['id__in' => '1,4,2,6', 'page_size' => 4], $this->requests[2][1]['query']);
	}

	/**
	 * The names of the tags only add to the answer: without them, it still says which
	 * documents show to the user.
	 */
	public function testAnAnswerWithoutTheNamesOfTheTagsStillNamesTheDocuments(): void {
		$hits = [['id' => 412, 'title' => 'Electricity invoice', 'tags' => [4]]];

		$payload = $this->payload($this->controller($this->documents($hits), null, 'alex', new RuntimeException('timeout'))->trySearch('invoice', 'jamie'));

		self::assertSame([['id' => 412, 'title' => 'Electricity invoice', 'tags' => [], 'verdict' => 'shown']], $payload['documents']);
	}

	public function testGoesThroughTheFirstDocumentsOfTheRankingEachOnce(): void {
		$hits = [['id' => 412, 'title' => 'First'], ['id' => 412, 'title' => 'Again'], ['id' => 'none'], ['title' => 'No ID'], ['id' => 0]];
		for ($id = 1; $id <= 25; $id++) {
			$hits[] = ['id' => 1000 + $id];
		}

		$payload = $this->payload($this->controller($this->documents($hits, 99))->trySearch('invoice', 'jamie'));

		self::assertSame(
			[412, ...range(1001, 1015)],
			array_column($payload['documents'], 'id'),
		);
		self::assertSame(['First', ...array_fill(0, 15, '')], array_column($payload['documents'], 'title'));
	}

	public function testSaysWhenPaperlessFindsNothing(): void {
		self::assertSame(
			['user' => 'jamie', 'archiveAccount' => 'archive', 'count' => 0, 'documents' => [], 'fileError' => false, 'perUserArchives' => false],
			$this->payload($this->controller($this->documents([], 0))->trySearch('nothing', 'jamie')),
		);
	}

	/**
	 * Paperless Sync gives jamie the documents that their user of Paperless may view as
	 * files of their own, such as 360, which the search doesn't show (#338): the answer says
	 * so, for the warning above the table, which explains why it is no file of the archive
	 * account.
	 */
	public function testSaysWhenPaperlessSyncGivesEachUserAnArchiveOfTheirOwn(): void {
		$this->settings['paperless_sync.target_user'] = 'archive';
		$this->settings['paperless_sync.ownership'] = 'per-user-shared';
		$this->file('/jamie/files/Paperless/Letter [P360].pdf', 'jamie');

		$payload = $this->payload($this->controller($this->documents(self::HITS, 12))->trySearch('invoice', 'jamie'));

		self::assertTrue($payload['perUserArchives']);
		self::assertSame(['shown', 'not_shared', 'not_owned', 'not_owned'], array_column($payload['documents'], 'verdict'));
	}

	/**
	 * With the documents of each owner in the files of their user (decision 0013), the file
	 * of 371 that sam shares with jamie read-only shows, as Paperless names sam its owner,
	 * and so does sam's own; jamie's own file renamed after 360, which Paperless names sam the
	 * owner of, counts for nobody. The answer warns of nothing then.
	 */
	public function testShowsTheFilesOfTheUserOfTheOwnerOfEachDocument(): void {
		$this->settings['paperless_sync.target_user'] = 'archive';
		$this->settings['paperless_sync.ownership'] = 'per-user';
		$this->file('/jamie/files/Forged [P360].pdf', 'jamie');
		$this->file('/sam/files/Copy [P371].pdf', 'sam');
		$hits = [
			['owner' => 5] + self::HITS[0],
			['owner' => null] + self::HITS[1],
			['owner' => 6] + self::HITS[2],
			['owner' => 6] + self::HITS[3],
		];
		$users = $this->answer(200, (string)json_encode(['count' => 2, 'next' => null, 'results' => [['id' => 5, 'username' => 'jamie'], ['id' => 6, 'username' => 'Sam']]]));

		$jamie = $this->payload($this->controller($this->documents($hits, 12), null, 'alex', $users)->trySearch('invoice', 'jamie'));
		$sam = $this->payload($this->controller($this->documents($hits, 12), null, 'alex', $users)->trySearch('invoice', 'sam'));

		self::assertFalse($jamie['perUserArchives']);
		self::assertSame([412 => 'shown', 389 => 'not_shared', 371 => 'shown', 360 => 'other_owner'], array_combine(array_column($jamie['documents'], 'id'), array_column($jamie['documents'], 'verdict')));
		self::assertSame([412 => 'not_shared', 389 => 'not_shared', 371 => 'shown', 360 => 'no_file'], array_combine(array_column($sam['documents'], 'id'), array_column($sam['documents'], 'verdict')));
	}

	public function testSaysThatAFileFailedToAnswer(): void {
		$broken = $this->createStub(File::class);
		$broken->method('getName')->willReturn('Letter [P360].pdf');
		$broken->method('getPath')->willReturn('/jamie/files/Letter [P360].pdf');
		$broken->method('getOwner')->willThrowException(new RuntimeException('Storage unavailable'));
		$this->visible['jamie'][] = $broken;

		$payload = $this->payload($this->controller($this->documents(self::HITS, 12))->trySearch('invoice', 'jamie'));

		self::assertTrue($payload['fileError']);
	}

	/**
	 * The log says which administrator saw the titles of which user, without the term,
	 * which the history of the problems keeps out as well.
	 */
	public function testLogsWhoTriedASearchAsWhomWithoutTheTerm(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())
			->method('info')
			->with('{admin} tried a search of Paperless as {user} in the settings', ['app' => AppConstants::APP_ID, 'admin' => 'alex', 'user' => 'jamie']);

		$this->controller($this->documents(self::HITS, 12), $logger)->trySearch('invoice', 'JAMIE');
	}

	/**
	 * The app admin_audit writes the event to the audit log whatever the log level, where
	 * the entry at level info is missing on a default installation.
	 */
	public function testTellsTheAuditLogWhoTriedASearchAsWhomWithoutTheTerm(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects(self::once())
			->method('dispatchTyped')
			->with(self::callback(static fn (CriticalActionPerformedEvent $event): bool => $event->getLogMessage() === 'Paperless Unified Search: %s tried a search as %s'
				&& $event->getParameters() === ['admin' => 'alex', 'user' => 'jamie']
				&& !$event->getObfuscateParameters()));
		$this->events = $events;

		$this->controller($this->documents(self::HITS, 12))->trySearch('invoice', 'JAMIE');
	}

	public function testTellsTheAuditLogNothingOfARefusedTry(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects(self::never())->method('dispatchTyped');
		$this->events = $events;

		$this->controller($this->documents(self::HITS, 12))->trySearch('invoice', 'nobody');
	}

	public function testLogsAnAdministratorWithoutASession(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())
			->method('info')
			->with(self::anything(), self::callback(static fn (array $context): bool => $context['admin'] === ''));

		$this->controller($this->documents(self::HITS, 12), $logger, null)->trySearch('invoice', 'jamie');
	}

	/**
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function invalidTries(): array {
		return [
			'a blank term' => [' ', 'jamie', 'no_term', 'Enter a term to search for.'],
			'no user' => ['invoice', ' ', 'unknown_user', 'Enter the user ID of the account to search as.'],
			'an account that does not exist' => ['invoice', 'nobody', 'unknown_user', 'There is no account nobody.'],
		];
	}

	#[DataProvider('invalidTries')]
	public function testRefusesATryWithoutATermOrAnAccount(string $term, string $user, string $code, string $message): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('info');

		$response = $this->controller(null, $logger)->trySearch($term, $user);

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['message' => $message, 'code' => $code], $this->payload($response));
		self::assertSame([], $this->requests);
	}

	public function testNeedsAConnection(): void {
		$this->settings = [];

		$response = $this->controller()->trySearch('invoice', 'jamie');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['message' => 'Paperless is not connected yet. Save its URL and API token above first.', 'code' => 'not_configured'], $this->payload($response));
	}

	public function testNeedsAnArchiveAccount(): void {
		$this->connected('');

		$response = $this->controller()->trySearch('invoice', 'jamie');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame([
			'message' => 'No archive account exists, so the search shows no Paperless documents. Name the account that owns the synchronized files above.',
			'code' => 'no_archive_account',
		], $this->payload($response));
		self::assertSame([], $this->requests);
	}

	/**
	 * @return array<string, array{IResponse|Throwable, string, string}>
	 */
	public static function failures(): array {
		return [
			'an error of Paperless' => [
				self::reply(500, 'Server Error'),
				'http',
				'Paperless answered with an error (HTTP 500). Check its log, or try again later.',
			],
			'a query that Paperless 2 cannot read' => [
				self::reply(400, '{"query":["Invalid date value"]}', ['X-Version' => '2.20.13', 'X-Api-Version' => '9']),
				'query_rejected',
				'Paperless can\'t read this term in its advanced syntax, such as a range of dates that isn\'t complete like created:[2026 to. Correct the term and try again.',
			],
		];
	}

	#[DataProvider('failures')]
	public function testNamesWhatFailedInPaperless(IResponse $answer, string $code, string $message): void {
		$response = $this->controller($answer)->trySearch('created:[2026 to', 'jamie');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['message' => $message, 'code' => $code], $this->payload($response));
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function refusedDocuments(): array {
		return [
			'a document that Paperless does not have' => ['Invalid more_like_id'],
			'a document that the account may not view' => ['Insufficient permissions.'],
		];
	}

	/**
	 * A term such as like:389 answers only a user who may see document 389 (#403): jamie's
	 * search finds nothing, so the answer lists no document that jamie's search doesn't show,
	 * and names 389 with the reason why it doesn't show, but neither its file nor its owner.
	 */
	public function testSaysWhyDocumentsLikeOneThatTheUserMayNotSeeFindNothing(): void {
		$response = $this->controller(self::source(389))->trySearch('like:[P389]', 'jamie');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame([
			'user' => 'jamie',
			'archiveAccount' => 'archive',
			'count' => 0,
			'documents' => [],
			'fileError' => false,
			'perUserArchives' => false,
			'hiddenSource' => ['id' => 389, 'verdict' => 'not_shared'],
		], $this->payload($response));
		self::assertCount(1, $this->requests);
	}

	/**
	 * jamie may see 412, so the answer lists the documents similar to it, as of any search.
	 */
	public function testListsTheDocumentsLikeOneThatTheUserMaySee(): void {
		$payload = $this->payload($this->controller(self::source(412), null, 'alex', $this->documents([self::HITS[1]], 1))->trySearch('like:412', 'jamie'));

		self::assertSame([['id' => 389, 'title' => 'Home insurance', 'tags' => [], 'verdict' => 'not_shared']], $payload['documents']);
		self::assertArrayNotHasKey('hiddenSource', $payload);
	}

	public function testNamesADocumentToFindSimilarOnesOfThatPaperlessDoesNotList(): void {
		$response = $this->controller(self::source())->trySearch('like:[P412]', 'jamie');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame('unknown_document', $this->payload($response)['code']);
	}

	/**
	 * The marker of a document asks about that one alone, by its ID, so an administrator
	 * needn't know a term that finds it; and when Paperless shows none to its account, the
	 * answer says so, instead of that a search found nothing.
	 */
	public function testTheMarkerOfADocumentAsksAboutThatOneAlone(): void {
		$payload = $this->payload($this->controller($this->documents([self::HITS[1]], 1))->trySearch('[P389]', 'jamie'));

		self::assertSame([['id' => 389, 'title' => 'Home insurance', 'tags' => [], 'verdict' => 'not_shared']], $payload['documents']);
		self::assertSame('389', $this->requests[0][1]['query']['id__in']);
		self::assertArrayNotHasKey('query', $this->requests[0][1]['query']);

		$response = $this->controller($this->documents([]))->trySearch('[P7]', 'jamie');
		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame([
			'message' => 'The account of the API token finds no document [P7] in Paperless, so it shows to nobody: it was deleted there, or belongs to a user of Paperless who doesn\'t let that account view it.',
			'code' => 'unknown_document',
		], $this->payload($response));
	}

	/**
	 * A failure of the files of Nextcloud is none of Paperless: it reaches Nextcloud, which
	 * logs it, instead of a message that blames the connection.
	 */
	public function testAFailureOfTheFilesIsNoFailureOfPaperless(): void {
		$this->brokenRoot = $this->createStub(IRootFolder::class);
		$this->brokenRoot->method('getUserFolder')->willThrowException(new RuntimeException('Storage unavailable'));

		foreach (['invoice' => $this->documents(self::HITS, 12), 'like:412' => self::source(412)] as $term => $answer) {
			$message = null;
			try {
				$this->controller($answer)->trySearch($term, 'jamie');
			} catch (RuntimeException $error) {
				$message = $error->getMessage();
			}

			self::assertSame('Storage unavailable', $message);
		}
	}

	/**
	 * A marker that is wrong or of a document that the account may not view is no query that
	 * Paperless can't read.
	 */
	#[DataProvider('refusedDocuments')]
	public function testNamesADocumentThatPaperlessRefusesToFindSimilarOnesOf(string $body): void {
		$response = $this->controller(self::source(412), null, 'alex', self::reply(403, $body))->trySearch('like:[P412]', 'jamie');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame([
			'message' => 'Paperless has no document with this ID that its account may view, so it can\'t find similar ones. Correct the term and try again.',
			'code' => 'unknown_document',
		], $this->payload($response));
	}

	public function testNamesARequestWithoutAnswer(): void {
		$error = new RuntimeException('cURL error 28: Operation timed out after 3001 ms for https://paperless.example.com/api/documents/?query=invoice');

		$response = $this->controller($error, null, 'alex', $error)->trySearch('invoice', 'jamie');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame([
			'message' => 'Paperless did not answer in time. Check that it runs and is not overloaded, then try again.',
			'code' => 'timeout',
		], $this->payload($response));
	}

	/**
	 * The route as Nextcloud builds it, with the services of the app and a Paperless that
	 * gives these answers; $admin is the account of the session, null without one.
	 */
	private function controller(IResponse|Throwable|null $answer = null, ?LoggerInterface $logger = null, ?string $admin = 'alex', IResponse|Throwable ...$more): SettingsController {
		$accounts = $this->accounts('archive', 'jamie', 'sam', 'alex');
		$configService = $this->configService($accounts);
		$locator = new NextcloudFileLocator($this->brokenRoot ?? $this->rootFolder(), $this->createStub(LoggerInterface::class));
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($admin === null ? null : $accounts->get($admin));
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		$api = $this->paperlessApi($configService, $this->paperless(...($answer === null ? [] : [$answer, ...$more])));
		$cacheFactory = $this->createStub(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn(new MemoryCache(static fn (): int => 1791500000));
		$owners = $this->documentOwners($api, $configService, $accounts, $cacheFactory);

		return new SettingsController(
			AppConstants::APP_ID,
			$this->createStub(IRequest::class),
			$configService,
			$api,
			$this->diagnostics(),
			$this->messages(),
			$l10n,
			$logger ?? $this->createStub(LoggerInterface::class),
			new SearchTrial($api, new SearchExplainer($locator, $accounts, $owners, $this->userTags($api, $configService, $cacheFactory))),
			$accounts,
			$session,
			$this->events ?? $this->createStub(IEventDispatcher::class),
			new PaperlessNames($api, $configService, $cacheFactory, $this->createStub(LoggerInterface::class)),
			new SearchAccountSetup($this->createStub(IClientService::class), $this->createStub(ISecureRandom::class), $this->createStub(IAppManager::class)),
			$owners,
			$this->settingsState($configService, $api, $this->diagnostics(), $this->messages(), $l10n),
			$this->documentTabs($configService),
			$this->paperlessObjects($api, $configService),
			$this->createStub(IGroupManager::class),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function payload(JSONResponse $response): array {
		$payload = json_decode($response->render(), true, 512, JSON_THROW_ON_ERROR);
		self::assertIsArray($payload);

		return $payload;
	}

	/**
	 * What Paperless answers to the question for the document of a term such as like:412,
	 * without an owner and tags, or with no document.
	 */
	private static function source(int ...$ids): IResponse {
		return self::reply(200, (string)json_encode(['count' => count($ids), 'next' => null, 'results' => array_map(static fn (int $id): array => ['id' => $id, 'owner' => null, 'tags' => []], array_values($ids))]));
	}

	/**
	 * An answer of Paperless for the data providers, which run before any test.
	 *
	 * @param array<string, string> $headers
	 */
	private static function reply(int $status, string $body, array $headers = self::VERSION_HEADERS): IResponse {
		return new class($status, $body, $headers) implements IResponse {
			/**
			 * @param array<string, string> $headers
			 */
			public function __construct(
				private int $status,
				private string $body,
				private array $headers,
			) {
			}

			public function getBody() {
				return $this->body;
			}

			public function getStatusCode(): int {
				return $this->status;
			}

			public function getHeader(string $key): string {
				return $this->headers[$key] ?? '';
			}

			public function getHeaders(): array {
				return [];
			}
		};
	}
}
