<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Command;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Command\Search;
use OCA\PaperlessUnifiedSearch\Service\NextcloudFileLocator;
use OCA\PaperlessUnifiedSearch\Service\SearchExplainer;
use OCA\PaperlessUnifiedSearch\Service\SearchTrial;
use OCA\PaperlessUnifiedSearch\Service\TrustedMounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppServices;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Files;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Owners;
use OCA\PaperlessUnifiedSearch\Tests\Unit\TeamFolderMount;
use OCP\Files\File;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException as MissingArguments;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Throwable;

/**
 * occ paperless_unified_search:search, as jamie searches for "invoice": Paperless ranks
 * four documents first, of twelve. The archive account archive has shared the file of 412
 * with jamie, keeps the one of 389 to itself, and has none of 371 and 360; jamie has a
 * copy of 371 from sam.
 */
final class SearchTest extends TestCase {
	use Accounts;
	use Owners;
	use AppServices;
	use Files;

	private const HITS = [
		['id' => 412, 'title' => 'Electricity invoice'],
		['id' => 389, 'title' => 'Home insurance'],
		['id' => 371, 'title' => 'Internet invoice'],
		['id' => 360, 'title' => ' Letter '],
	];

	protected function setUp(): void {
		$this->connected();
		$this->file('/archive/files/Paperless/Electricity [P412].pdf');
		$this->file('/jamie/files/Electricity [P412].pdf');
		$this->file('/archive/files/Paperless/Insurance [P389].pdf');
		$this->file('/jamie/files/Copy [P371].pdf', 'sam');
	}

	public function testListsWhetherEachDocumentShows(): void {
		$tester = $this->tester($this->documents(self::HITS, 12));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => ' invoice ']));

		self::assertSame([
			'| ID  | Title               | Verdict | File                    |',
			'| 412 | Electricity invoice | shown   | /Electricity [P412].pdf |',
			'| 389 | Home insurance      | hidden  |                         |',
			'| 371 | Internet invoice    | hidden  |                         |',
			'| 360 | Letter              | hidden  |                         |',
			'Paperless found 12 document(s) for "invoice"; 1 of the 4 above show to jamie.',
			'Add --explain to see why the others don\'t.',
		], self::rows($tester->getDisplay()));
		// As the search does it: one search of the file cache for the files of the page.
		self::assertCount(1, $this->searches);
		[$url, $options] = $this->requests[0];
		self::assertSame('https://paperless.example.com/api/documents/', $url);
		self::assertSame(['query' => 'invoice', 'page' => 1, 'page_size' => 10], array_intersect_key($options['query'], ['query' => 0, 'page' => 0, 'page_size' => 0]));
	}

	public function testExplainsWhyTheOthersDoNotShow(): void {
		$tester = $this->tester($this->documents(self::HITS, 12));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'invoice', '--explain' => true, '--limit' => '4']));

		self::assertSame([
			'| ID  | Title               | Verdict    | File                                                              |',
			'| 412 | Electricity invoice | shown      | /Electricity [P412].pdf                                           |',
			'| 389 | Home insurance      | not shared | /Paperless/Insurance [P389].pdf of archive, not shared with jamie |',
			'| 371 | Internet invoice    | not owned  | /Copy [P371].pdf of sam                                           |',
			'| 360 | Letter              | no file    |                                                                   |',
			'Paperless found 12 document(s) for "invoice"; 1 of the 4 above show to jamie.',
			'Not shared (389): the archive account archive has the file, but hasn\'t shared it with jamie. Share the file, or a folder that holds it, read-only with jamie.',
			'Not owned (371): jamie sees a file with the marker of the document, but only the files of the archive account archive stand for documents.',
			'No file (360): no file of the archive account archive has the marker of the document, such as [P360], in its name. The synchronization hasn\'t written it yet, or names files without it.',
		], self::rows($tester->getDisplay()));
		self::assertSame(4, $this->requests[0][1]['query']['page_size']);
	}

	/**
	 * A file that jamie may write proves nothing, since jamie could have named it: its
	 * share is what to correct.
	 */
	public function testExplainsThatJamieMayWriteTheFileOfADocument(): void {
		$this->file('/jamie/files/Upload/Receipt [P377].pdf', writable: true);
		$tester = $this->tester($this->documents([['id' => 377, 'title' => 'Receipt'], ...self::HITS], 12));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'invoice', '--explain' => true, '--limit' => '2']));

		self::assertSame([
			'| ID  | Title               | Verdict  | File                                                      |',
			'| 377 | Receipt             | writable | /Upload/Receipt [P377].pdf of archive, jamie may write it |',
			'| 412 | Electricity invoice | shown    | /Electricity [P412].pdf                                   |',
		], array_slice(self::rows($tester->getDisplay()), 0, 3));
		self::assertContains(
			'Writable (377): jamie may change the file of the archive account archive, or add files to its folder, so anyone with that share could have given it the marker of the document. Share it read-only with jamie.',
			self::rows($tester->getDisplay()),
		);
	}

	/**
	 * In a Team folder that the administrator trusts (decision 0019), jamie may write the
	 * file of a document: the folder is what to correct, not a share.
	 */
	public function testExplainsThatJamieMayWriteAFileInATrustedMount(): void {
		$this->settings[AppConstants::APP_ID . '.' . TrustedMounts::KEY] = 'team:3';
		$mount = $this->createStub(TeamFolderMount::class);
		$mount->method('getMountType')->willReturn('group');
		$mount->method('getFolderId')->willReturn(3);
		$this->file('/jamie/files/Archive/Receipt [P377].pdf', 'jamie', writable: true, mount: $mount);
		$tester = $this->tester($this->documents([['id' => 377, 'title' => 'Receipt']], 1));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'receipt', '--explain' => true]));

		$rows = self::rows($tester->getDisplay());
		self::assertSame('| 377 | Receipt | writable mount | /Archive/Receipt [P377].pdf, jamie may write it |', $rows[1]);
		self::assertContains(
			'Writable mount (377): the file lies in a Team folder or an external storage that the administrator trusts with the archive, but jamie may change it there, or add files to its folder, so jamie could have given it the marker of the document. Let jamie only read the folder.',
			$rows,
		);
	}

	public function testWritesTheDocumentsAsJson(): void {
		$tester = $this->tester($this->documents([...self::HITS, ['id' => 'none'], ['title' => 'No ID']], 12));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'invoice', '--explain' => true, '--json' => true]));

		self::assertSame([
			'user' => 'jamie',
			'term' => 'invoice',
			'count' => 12,
			'documents' => [
				['title' => 'Electricity invoice', 'id' => 412, 'verdict' => 'shown', 'path' => '/Electricity [P412].pdf', 'owner' => 'archive'],
				['title' => 'Home insurance', 'id' => 389, 'verdict' => 'not_shared', 'path' => '/Paperless/Insurance [P389].pdf', 'owner' => 'archive'],
				['title' => 'Internet invoice', 'id' => 371, 'verdict' => 'not_owned', 'path' => '/Copy [P371].pdf', 'owner' => 'sam'],
				['title' => 'Letter', 'id' => 360, 'verdict' => 'no_file', 'path' => '', 'owner' => ''],
			],
		], json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR));
	}

	/**
	 * The JSON is for people as well as for scripts: indented, with the slashes of a path
	 * and the letters of a title as they are. A term that a shell sent in another encoding
	 * than UTF-8 gets the replacement character, instead of leaving no JSON at all.
	 */
	public function testWritesJsonThatAPersonCanRead(): void {
		$tester = $this->tester($this->documents([['id' => 412, 'title' => 'Stromrechnung März']], 1));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => "M\xE4rz", '--json' => true]));

		self::assertSame(<<<JSON
			{
			    "user": "jamie",
			    "term": "M\u{FFFD}rz",
			    "count": 1,
			    "documents": [
			        {
			            "title": "Stromrechnung März",
			            "id": 412,
			            "verdict": "shown",
			            "path": "/Electricity [P412].pdf",
			            "owner": "archive"
			        }
			    ]
			}
			JSON . "\n", $tester->getDisplay());
	}

	/**
	 * A hit without the ID of a document, a whole number above 0, stands for none, as in
	 * the search; a title that isn't text shows as none.
	 */
	public function testReadsTheHitsAsTheSearchDoes(): void {
		$tester = $this->tester($this->documents([
			['id' => 0, 'title' => 'Zero'],
			['id' => -3, 'title' => 'Negative'],
			['id' => 0.5, 'title' => 'A fraction'],
			['id' => 'none', 'title' => 'Text'],
			['title' => 'No ID'],
			['id' => '412', 'title' => 'Electricity invoice'],
			['id' => '389.0', 'title' => 7],
		], 7));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'invoice']));

		self::assertSame([
			'| ID  | Title               | Verdict | File                    |',
			'| 412 | Electricity invoice | shown   | /Electricity [P412].pdf |',
			'| 389 |                     | hidden  |                         |',
			'Paperless found 7 document(s) for "invoice"; 1 of the 2 above show to jamie.',
			'Add --explain to see why the others don\'t.',
		], self::rows($tester->getDisplay()));
	}

	/**
	 * The limit counts from 1 to the 50 hits of a page of Paperless, both included.
	 *
	 * @return array<string, array{string, list<string>}>
	 */
	public static function limits(): array {
		return [
			'the first document' => ['1', [
				'| 412 | Electricity invoice | shown   | /Electricity [P412].pdf |',
				'Paperless found 12 document(s) for "invoice"; 1 of the 1 above show to jamie.',
			]],
			'a page of Paperless' => ['50', [
				'| 412 | Electricity invoice | shown   | /Electricity [P412].pdf |',
				'| 389 | Home insurance      | hidden  |                         |',
				'| 371 | Internet invoice    | hidden  |                         |',
				'| 360 | Letter              | hidden  |                         |',
				'Paperless found 12 document(s) for "invoice"; 1 of the 4 above show to jamie.',
			]],
		];
	}

	/**
	 * @param list<string> $rows
	 */
	#[DataProvider('limits')]
	public function testGoesThroughAsManyDocumentsAsTheLimitSays(string $limit, array $rows): void {
		$tester = $this->tester($this->documents(self::HITS, 12));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'invoice', '--limit' => $limit]));

		self::assertSame((int)$limit, $this->requests[0][1]['query']['page_size']);
		self::assertSame($rows, array_slice(self::rows($tester->getDisplay()), 1, count($rows)));
	}

	/**
	 * Titles from Paperless and names of files are text, not markup of the console.
	 */
	public function testShowsTitlesAsText(): void {
		$tester = $this->tester($this->documents([['id' => 412, 'title' => '<error>Invoice</error>']], 1));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => '<info>']));

		self::assertSame([
			'| ID  | Title                  | Verdict | File                    |',
			'| 412 | <error>Invoice</error> | shown   | /Electricity [P412].pdf |',
			'Paperless found 1 document(s) for "<info>"; 1 of the 1 above show to jamie.',
		], self::rows($tester->getDisplay()));
	}

	public function testSaysWhenPaperlessFindsNothing(): void {
		$tester = $this->tester($this->documents([], 0));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'nothing']));

		self::assertSame(['Paperless found no document for "nothing".'], self::rows($tester->getDisplay()));
	}

	/**
	 * A term such as like:389 answers only a user who may see document 389 (#403), and
	 * jamie's search finds nothing: the command says so, and why 389 doesn't show, instead of
	 * the similar documents that jamie could open, and Paperless isn't asked for them.
	 */
	public function testExplainsWhyDocumentsLikeOneThatTheUserMayNotSeeFindNothing(): void {
		$tester = $this->tester($this->source(389));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'like:[P389]', '--explain' => true]));

		self::assertSame([
			'| ID  | Title | Verdict    | File                                                              |',
			'| 389 |       | not shared | /Paperless/Insurance [P389].pdf of archive, not shared with jamie |',
			'"like:[P389]" finds nothing for jamie: the documents similar to one tell something about it, so they show only to a user whom that document shows to as well, and document 389 doesn\'t show to jamie.',
			'Not shared (389): the archive account archive has the file, but hasn\'t shared it with jamie. Share the file, or a folder that holds it, read-only with jamie.',
		], self::rows($tester->getDisplay()));
		self::assertSame([['id__in' => '389', 'page' => 1, 'page_size' => 1, 'fields' => 'id,owner,tags']], array_column(array_column($this->requests, 1), 'query'));
	}

	public function testSaysThatDocumentsLikeOneThatTheUserMayNotSeeFindNothing(): void {
		$tester = $this->tester($this->source(389));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'like:389']));

		self::assertSame([
			'| ID  | Title | Verdict | File |',
			'| 389 |       | hidden  |      |',
			'"like:389" finds nothing for jamie: the documents similar to one tell something about it, so they show only to a user whom that document shows to as well, and document 389 doesn\'t show to jamie.',
			'Add --explain to see why it doesn\'t.',
		], self::rows($tester->getDisplay()));
	}

	public function testWritesTheDocumentThatHidesTheSimilarOnesAsJson(): void {
		$tester = $this->tester($this->source(389));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'like:389', '--explain' => true, '--json' => true]));

		self::assertSame([
			'user' => 'jamie',
			'term' => 'like:389',
			'count' => 0,
			'documents' => [],
			'hiddenSource' => ['id' => 389, 'verdict' => 'not_shared', 'path' => '/Paperless/Insurance [P389].pdf', 'owner' => 'archive'],
		], json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR));
	}

	/**
	 * jamie may see 412, so the search for documents like it finds those that Paperless
	 * ranks, as any search does.
	 */
	public function testListsTheDocumentsLikeOneThatTheUserMaySee(): void {
		$tester = $this->tester($this->source(412), $this->documents([self::HITS[1]], 1));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'like:412', '--json' => true]));

		$answer = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame([['title' => 'Home insurance', 'id' => 389, 'verdict' => 'hidden', 'path' => '', 'owner' => '']], $answer['documents']);
		self::assertArrayNotHasKey('hiddenSource', $answer);
		self::assertSame('412', $this->requests[1][1]['query']['more_like_id']);
	}

	/**
	 * The marker of a document asks about that one alone, whatever its words.
	 */
	public function testExplainsADocumentByItsMarker(): void {
		$tester = $this->tester($this->documents([self::HITS[1]], 1), $this->documents([]));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => '[p389]', '--explain' => true]));
		self::assertStringContainsString('Paperless found 1 document(s) for "[p389]"; 0 of the 1 above show to jamie.', $tester->getDisplay());
		self::assertStringContainsString('Not shared (389):', $tester->getDisplay());
		self::assertSame('389', $this->requests[0][1]['query']['id__in']);

		self::assertSame(Command::FAILURE, $tester->execute(['user' => 'jamie', 'term' => '[P7]']));
		self::assertSame("The account of the API token finds no document [P7] in Paperless, so it shows to nobody: it was deleted there, or belongs to a user of Paperless who doesn't let that account view it.\n", $tester->getDisplay());
	}

	public function testSaysThatAFileFailedToAnswer(): void {
		$broken = $this->createStub(File::class);
		$broken->method('getName')->willReturn('Letter [P360].pdf');
		$broken->method('getPath')->willReturn('/jamie/files/Letter [P360].pdf');
		$broken->method('getOwner')->willThrowException(new RuntimeException('Storage unavailable'));
		$this->visible['jamie'][] = $broken;
		$tester = $this->tester($this->documents(self::HITS, 12));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'invoice'], ['capture_stderr_separately' => true]));

		self::assertSame("Nextcloud failed to read a file (RuntimeException), so a document without a file above may have one.\n", $tester->getErrorOutput());
	}

	/**
	 * @return array<string, array{array<string, string>, int, string}>
	 */
	public static function invalidCalls(): array {
		return [
			'a limit of 0' => [['--limit' => '0'], Command::INVALID, 'The limit is a number from 1 to 50.'],
			'a limit above a page' => [['--limit' => '51'], Command::INVALID, 'The limit is a number from 1 to 50.'],
			'a limit that is no number' => [['--limit' => 'ten'], Command::INVALID, 'The limit is a number from 1 to 50.'],
			'a limit that is no whole number' => [['--limit' => '2.5'], Command::INVALID, 'The limit is a number from 1 to 50.'],
			'an empty limit' => [['--limit' => ''], Command::INVALID, 'The limit is a number from 1 to 50.'],
			'a negative limit' => [['--limit' => '-1'], Command::INVALID, 'The limit is a number from 1 to 50.'],
			'a limit with a sign' => [['--limit' => '+5'], Command::INVALID, 'The limit is a number from 1 to 50.'],
			'an empty term' => [['term' => ''], Command::INVALID, 'Name a term to search for.'],
			'a blank term' => [['term' => ' '], Command::INVALID, 'Name a term to search for.'],
			'an account that does not exist' => [['user' => 'nobody'], Command::FAILURE, 'There is no account "nobody".'],
		];
	}

	/**
	 * @param array<string, string> $call
	 */
	#[DataProvider('invalidCalls')]
	public function testRefusesAnInvalidCall(array $call, int $status, string $message): void {
		$tester = $this->tester();

		self::assertSame($status, $tester->execute([...['user' => 'jamie', 'term' => 'invoice'], ...$call], ['capture_stderr_separately' => true]));

		self::assertSame($message . "\n", $tester->getErrorOutput());
		self::assertSame([], $this->requests);
	}

	/**
	 * @return array<string, array{array<string, string>, string}>
	 */
	public static function callsWithoutAnArgument(): array {
		return [
			'no account' => [['term' => 'invoice'], 'Not enough arguments (missing: "user").'],
			'no term' => [['user' => 'jamie'], 'Not enough arguments (missing: "term").'],
			'neither' => [[], 'Not enough arguments (missing: "user, term").'],
		];
	}

	/**
	 * Symfony refuses a call without the account or the term before the command reads them,
	 * so the command takes both as the text that occ hands over.
	 *
	 * @param array<string, string> $call
	 */
	#[DataProvider('callsWithoutAnArgument')]
	public function testRefusesACallWithoutAnArgument(array $call, string $message): void {
		$tester = $this->tester();
		$refusal = null;

		try {
			$tester->execute($call);
		} catch (MissingArguments $exception) {
			$refusal = $exception->getMessage();
		}

		self::assertSame($message, $refusal);
		self::assertSame([], $this->requests);
	}

	public function testNeedsAConnection(): void {
		unset($this->settings[AppConstants::APP_ID . '.paperless_url']);
		$tester = $this->tester();

		self::assertSame(Command::FAILURE, $tester->execute(['user' => 'jamie', 'term' => 'invoice'], ['capture_stderr_separately' => true]));

		self::assertSame("Paperless Unified Search isn't connected to Paperless yet. Connect it with occ paperless_unified_search:setup.\n", $tester->getErrorOutput());
		self::assertSame([], $this->requests);
	}

	/**
	 * occ shows an error in its colours, white on red, where the terminal shows colours.
	 */
	public function testShowsAnErrorInTheColoursOfAnError(): void {
		$tester = $this->tester();

		self::assertSame(Command::INVALID, $tester->execute(['user' => 'jamie', 'term' => 'invoice', '--limit' => '0'], ['capture_stderr_separately' => true, 'decorated' => true]));

		self::assertSame("\e[37;41mThe limit is a number from 1 to 50.\e[39;49m\n", $tester->getErrorOutput());
	}

	public function testNeedsAnArchiveAccount(): void {
		$this->settings[AppConstants::APP_ID . '.archive_owner'] = 'gone';
		$tester = $this->tester();

		self::assertSame(Command::FAILURE, $tester->execute(['user' => 'jamie', 'term' => 'invoice'], ['capture_stderr_separately' => true]));

		self::assertSame("No archive account exists, so the search shows no Paperless documents. Name the account that owns the synchronized files with occ paperless_unified_search:setup --archive-account.\n", $tester->getErrorOutput());
	}

	public function testNamesAFailureOfPaperlessWithoutTheTermAndTheToken(): void {
		$tester = $this->tester($this->answer(500, 'Server Error'));

		self::assertSame(Command::FAILURE, $tester->execute(['user' => 'jamie', 'term' => 'invoice'], [
			'capture_stderr_separately' => true,
			'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
		]));

		self::assertSame(
			"Paperless answered with an error (HTTP 500). Check its log, or try again later.\nhttp, OCA\\PaperlessUnifiedSearch\\Exception\\PaperlessRequestException: Paperless returned HTTP 500.\n",
			$tester->getErrorOutput(),
		);
	}

	public function testNamesARequestWithoutAnswer(): void {
		$error = new RuntimeException('cURL error 28: Operation timed out after 3001 ms for https://paperless.example.com/api/documents/?query=invoice');
		$tester = $this->tester($error, $error);

		self::assertSame(Command::FAILURE, $tester->execute(['user' => 'jamie', 'term' => 'invoice'], [
			'capture_stderr_separately' => true,
			'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
		]));

		self::assertSame(
			"Paperless did not answer in time. Check that it runs and is not overloaded, then try again.\ntimeout, RuntimeException: cURL error 28: Operation timed out after 3001 ms for https://paperless.example.com/api/documents/\n",
			$tester->getErrorOutput(),
		);
	}

	/**
	 * An error may repeat what the request sent, as a proxy may with its headers: the
	 * error shows without the token and the term.
	 */
	public function testNamesARequestWithoutAnswerWithoutTheTokenAndTheTerm(): void {
		$error = new RuntimeException('cURL error 56: Recv failure: the proxy refused "Authorization: Token TEST_VALUE" for invoice');
		$tester = $this->tester($error, $error);

		self::assertSame(Command::FAILURE, $tester->execute(['user' => 'jamie', 'term' => 'invoice'], [
			'capture_stderr_separately' => true,
			'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
		]));

		self::assertSame('unreachable, RuntimeException: cURL error 56: Recv failure: the proxy refused "Authorization: Token …" for …', self::rows($tester->getErrorOutput())[1]);
		self::assertStringNotContainsString('TEST_VALUE', $tester->getErrorOutput());
	}

	/**
	 * Paperless 2 refuses a query in its advanced syntax that it can't read, and has no
	 * simple mode of its search that would take it instead.
	 */
	public function testSaysWhenPaperlessRefusesTheQuery(): void {
		$tester = $this->tester($this->answer(400, '{"query":["Invalid date value"]}', ['X-Version' => '2.20.13', 'X-Api-Version' => '9']));

		self::assertSame(Command::FAILURE, $tester->execute(['user' => 'jamie', 'term' => 'created:[2026 to'], ['capture_stderr_separately' => true]));

		self::assertSame("Paperless refused the query (HTTP 400): it can't read it in its advanced syntax, as a range of dates that isn't complete, such as created:[2026 to.\n", $tester->getErrorOutput());
	}

	/**
	 * @return array<string, array{list<int>}>
	 */
	public static function documentsThatPaperlessRefuses(): array {
		return [
			'one that Paperless does not list' => [[]],
			'one that is gone by the next request' => [[412]],
		];
	}

	/**
	 * A marker that is wrong or of a document that the account may not view is no query that
	 * Paperless can't read.
	 *
	 * @param list<int> $listed the document of the term, if Paperless lists it
	 */
	#[DataProvider('documentsThatPaperlessRefuses')]
	public function testSaysWhenPaperlessRefusesTheDocumentToFindSimilarOnesOf(array $listed): void {
		$tester = $this->tester($this->source(...$listed), $this->answer(403, 'Invalid more_like_id'));

		self::assertSame(Command::FAILURE, $tester->execute(['user' => 'jamie', 'term' => 'like:[P412]'], ['capture_stderr_separately' => true]));

		self::assertSame("Paperless has no document with this ID that its account may view, so it can't find similar ones.\n", $tester->getErrorOutput());
	}

	public function testIsTheSearchOfTheApp(): void {
		$command = $this->command();

		self::assertSame('paperless_unified_search:search', $command->getName());
		self::assertSame(['user', 'term'], array_keys($command->getDefinition()->getArguments()));
		self::assertSame('10', $command->getDefinition()->getOption('limit')->getDefault());
		self::assertSame('How many documents of the ranking of Paperless to go through, up to 50', $command->getDefinition()->getOption('limit')->getDescription());
	}

	/**
	 * When Paperless Sync gives each owner an archive (decision 0013), the table and the
	 * reasons below it name the file of another user than the one of the owner, and a file
	 * that the user of the owner hasn't shared.
	 */
	public function testExplainsTheFilesOfTheUsersOfTheOwners(): void {
		$this->connected('');
		$this->settings['paperless_sync.target_user'] = 'archive';
		$this->settings['paperless_sync.ownership'] = 'per-user';
		$this->file('/jamie/files/Renamed [P502].pdf', 'jamie');
		$this->file('/sam/files/Insurance [P501].pdf', 'sam');
		$users = $this->answer(200, (string)json_encode(['count' => 1, 'next' => null, 'results' => [['id' => 6, 'username' => 'sam']]]));
		$tester = $this->tester($this->documents([['id' => 501, 'title' => 'Home insurance', 'owner' => 6], ['id' => 502, 'title' => 'Internet invoice', 'owner' => 6]], 2), $users);

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'invoice', '--explain' => true]));

		$display = $tester->getDisplay();
		self::assertStringContainsString('| other owner | /Renamed [P502].pdf of jamie', $display);
		self::assertStringContainsString('Not shared (501): the archive account archive, or the user whom Paperless Sync gives the owner of the document, has the file, but hasn\'t shared it with jamie.', $display);
		self::assertStringContainsString('Other owner (502): jamie sees a file with the marker of the document, but Paperless names another owner of it, and only the files of the archive account archive and of the user whom Paperless Sync gives that owner stand for it.', $display);
	}

	/**
	 * For a user whom Paperless Sync lets see only the documents with some tags (decision
	 * 0015), the table names a document without one of them, and the reasons below it name
	 * the tags of the user and where to change them.
	 */
	public function testExplainsTheDocumentsWithoutTheTagsOfTheUser(): void {
		$this->settings['paperless_sync.user_tags'] = 'jamie = Robin, Household';
		$this->file('/jamie/files/Paperless/Electricity [P412].pdf');
		$this->file('/jamie/files/Paperless/Insurance [P389].pdf');
		$tags = $this->answer(200, (string)json_encode(['count' => 2, 'next' => null, 'results' => [['id' => 1, 'name' => 'Inbox'], ['id' => 8, 'name' => 'Robin']]]));
		$tester = $this->tester($this->documents([['id' => 412, 'title' => 'Electricity', 'tags' => [8]], ['id' => 389, 'title' => 'Insurance', 'tags' => [1]]], 2), $tags);

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'invoice', '--explain' => true]));

		$display = $tester->getDisplay();
		self::assertStringContainsString('| 389 | Insurance   | not tagged |', $display);
		self::assertStringContainsString('Not tagged (389): Paperless Sync lets jamie see only the documents with one of the tags Robin, Household, and these have none of them in Paperless. Add one to a document in Paperless, or change the tags of jamie in the setting "Tags that a user may see" of Paperless Sync.', $display);
		self::assertStringContainsString('not tagged   Paperless Sync lets the user see only the documents with some tags,', $this->command()->getHelp());
	}

	/**
	 * For a user with a saved view (decision 0646), the table and the reasons name a document
	 * that Paperless Sync hasn't put into their files, and what can keep it back.
	 */
	public function testExplainsTheDocumentsThatPaperlessSyncDidNotGiveTheUser(): void {
		$this->settings['paperless_sync.user_tags'] = 'jamie = Robin, view:3';
		$this->give('jamie', 412);
		$this->file('/jamie/files/Paperless/Electricity [P412].pdf');
		$this->file('/jamie/files/Paperless/Insurance [P389].pdf');
		$tester = $this->tester($this->documents([['id' => 412, 'title' => 'Electricity', 'tags' => []], ['id' => 389, 'title' => 'Insurance', 'tags' => [8]]], 2));

		self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'jamie', 'term' => 'invoice', '--explain' => true]));

		$display = $tester->getDisplay();
		self::assertStringContainsString('| 412 | Electricity | shown', $display);
		self::assertStringContainsString('| 389 | Insurance   | not given |', $display);
		self::assertStringContainsString('Not given (389): Paperless Sync lets jamie see only the documents of Robin, view:3, where view: stands for a saved view of Paperless, and has put no copy of these into the files of jamie. Its next run may bring them; else the tags and the saved views leave them out, or another setting of Paperless Sync, such as an excluded tag. occ paperless_sync:explain says why.', $display);
		self::assertStringContainsString('not given    Paperless Sync lets the user see a saved view of Paperless, and has', $this->command()->getHelp());
	}

	/**
	 * What Paperless answers to the question for the document of a term such as like:412,
	 * without an owner and tags, or with no document.
	 */
	private function source(int ...$ids): IResponse {
		return $this->documents(array_map(static fn (int $id): array => ['id' => $id, 'owner' => null, 'tags' => []], array_values($ids)));
	}

	private function tester(IResponse|Throwable ...$answers): CommandTester {
		return new CommandTester($this->command(...$answers));
	}

	private function command(IResponse|Throwable ...$answers): Search {
		$accounts = $this->accounts('archive', 'jamie', 'sam');
		$configService = $this->configService($accounts);
		$locator = new NextcloudFileLocator($this->rootFolder(), $this->createStub(LoggerInterface::class), trustedMounts: new TrustedMounts($this->appConfig()));

		$paperlessApi = $this->paperlessApi($configService, $this->paperless(...$answers));
		// One cache for the users and the tags of Paperless, as in Nextcloud.
		$cacheFactory = $this->memoryCacheFactory();
		$userTags = $this->userTags($paperlessApi, $configService, $cacheFactory);

		return new Search(
			$configService,
			new SearchTrial($paperlessApi, new SearchExplainer($locator, $accounts, $this->documentOwners($paperlessApi, $configService, $accounts, $cacheFactory), $userTags)),
			$accounts,
			$this->messages(),
			$userTags,
		);
	}

	/**
	 * The rows of the table and the lines below it, without its borders.
	 *
	 * @return list<string>
	 */
	private static function rows(string $output): array {
		return array_values(array_filter(
			array_map('rtrim', explode("\n", $output)),
			static fn (string $line): bool => $line !== '' && !str_starts_with($line, '+'),
		));
	}
}
