<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Search\PaperlessSearchProvider;
use OCA\PaperlessUnifiedSearch\Search\SearchCursors;
use OCA\PaperlessUnifiedSearch\Service\AlwaysSearch;
use OCA\PaperlessUnifiedSearch\Service\DocumentDetails;
use OCA\PaperlessUnifiedSearch\Service\FilePictures;
use OCA\PaperlessUnifiedSearch\Service\SearchRest;
use OCA\PaperlessUnifiedSearch\Service\TrustedMounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\DocumentArchive;
use OCA\PaperlessUnifiedSearch\Tests\Unit\KeyedCrypto;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Mounts;
use OCP\Config\IUserConfig;
use OCP\Files\File;
use OCP\Files\IMimeTypeDetector;
use OCP\IConfig;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IPreview;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Search\ISearchQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * What the tab in the sidebar of Files tells a user about a file: the document that it stands
 * for by the rules of the search, and for every other file, whatever the reason, the same
 * nothing.
 */
final class DocumentDetailsTest extends TestCase {
	use DocumentArchive;
	use Mounts;

	private const NONE = ['state' => DocumentDetails::NONE];

	private const AWAY = ['state' => DocumentDetails::AWAY];

	protected function setUp(): void {
		$this->filledArchive();
	}

	/**
	 * Unless an administrator chooses more, the tab shows what a result of the search shows,
	 * and Paperless isn't even asked for the rest.
	 */
	public function testAFileOfTheArchiveShowsItsDocument(): void {
		$file = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');

		self::assertSame(['state' => 'document', 'document' => [
			'id' => 412,
			'title' => 'Electricity invoice',
			'created' => '12 August 2026',
			'correspondent' => 'Northstar Energy',
			'documentType' => 'Invoice',
			'link' => '',
		]], $this->tab($file));
		self::assertSame([
			'documents' => ['id__in' => '412', 'page' => 1, 'page_size' => 1, 'fields' => 'id,title,created,correspondent,document_type,tags,owner'],
			'correspondents' => ['id__in' => '3', 'page_size' => 1],
			'document_types' => ['id__in' => '1', 'page_size' => 1],
		], $this->asked());
	}

	/**
	 * An update must not show anybody more than before: every value of the tab is in the result
	 * that the search shows the same user of the same document. With the choice of the
	 * administrators for more, the rest appears.
	 */
	public function testWithoutTheChoiceForMoreTheTabHoldsNoValueThatTheSearchResultLacks(): void {
		$file = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');

		$entries = $this->search('invoice');
		self::assertCount(1, $entries);
		$result = $entries[0]['title'] . ' ' . $entries[0]['subline'];
		$document = $this->tab($file)['document'];
		unset($document['id']);
		$shown = array_filter($document);
		self::assertSame(['title', 'created', 'correspondent', 'documentType'], array_keys($shown));
		foreach ($shown as $value) {
			self::assertStringContainsString($value, $result);
		}

		$this->settings[AppConstants::APP_ID . '.document_tab_complete'] = true;
		$all = $this->tab($file)['document'];
		self::assertSame([
			'archiveNumber' => 1287,
			// Without the tag of the inbox, as everywhere, and without a color that is none.
			'tags' => [['name' => 'unpaid', 'color' => '#e31a1c'], ['name' => 'Robin', 'color' => '']],
			'fields' => [['name' => 'Amount', 'kind' => 'money', 'value' => '84.30', 'currency' => 'EUR']],
		], array_diff_key($all, $document, ['id' => true]));
		self::assertStringNotContainsString('1287', $result);
		self::assertStringNotContainsString('84.30', $result);
		// Without a field that links documents, Paperless isn't asked for any.
		self::assertNotContains('id,title,owner,tags', array_map(static fn (array $request): ?string => $request[1]['query']['fields'] ?? null, $this->requests));
	}

	/**
	 * The notes are a choice of their own, beside the one for everything else, and Paperless is
	 * asked for them only then. Whoever can open the file reads them, and nobody else learns of
	 * them, by a file that they gave the name of the document or in the preview of a link.
	 */
	public function testTheNotesShowOnceTheAdministratorsChooseThemToWhoeverCanOpenTheFile(): void {
		$file = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$this->settings[AppConstants::APP_ID . '.document_tab_complete'] = true;
		self::assertArrayNotHasKey('notes', $this->tab($file)['document']);
		self::assertStringNotContainsString('notes', $this->asked()['documents']['fields']);

		$this->settings[AppConstants::APP_ID . '.document_tab_complete'] = false;
		$this->settings[AppConstants::APP_ID . '.document_tab_notes'] = true;
		$this->requests = [];
		$document = $this->tab($file)['document'];
		self::assertSame('id,title,created,correspondent,document_type,tags,owner,notes', $this->asked()['documents']['fields']);
		self::assertSame(['id', 'title', 'created', 'correspondent', 'documentType', 'link', 'notes'], array_keys($document));
		self::assertSame([
			['text' => "Paid,\nby transfer.", 'author' => 'jamie', 'created' => '2 September 2026'],
			['text' => 'Ask about the meter.', 'author' => 'Sam Example', 'created' => '14 August 2026'],
		], $document['notes']);

		$renamed = $this->file('/sam/files/My notes [P412].pdf', 'sam');
		self::assertSame(['state' => 'none'], $this->details()->of($this->user('sam'), $renamed->getId()));
		self::assertStringNotContainsString('transfer', serialize($this->details()->ofDocument($this->user('jamie'), 412)[0] ?? null));
	}

	/**
	 * @return array<string, array{array<string, mixed>, array<string, mixed>}>
	 */
	public static function sparseDocuments(): array {
		$nothing = ['created' => '', 'correspondent' => '', 'documentType' => '', 'link' => '', 'archiveNumber' => null, 'tags' => [], 'fields' => []];

		return [
			'nothing but an ID' => [[], ['title' => 'Invoice [P412].pdf'] + $nothing],
			'a blank title' => [['title' => "  \n"], ['title' => 'Invoice [P412].pdf'] + $nothing],
			'values of other types' => [
				['title' => 7, 'created' => 20260812, 'correspondent' => 'ACME', 'document_type' => [1], 'tags' => 'unpaid', 'archive_serial_number' => '12', 'custom_fields' => 'none'],
				['title' => 'Invoice [P412].pdf'] + $nothing,
			],
		];
	}

	/**
	 * @param array<string, mixed> $document
	 * @param array<string, mixed> $expected
	 */
	#[DataProvider('sparseDocuments')]
	public function testADocumentThatPaperlessKnowsLittleAboutShowsTheNameOfItsFile(array $document, array $expected): void {
		$this->settings[AppConstants::APP_ID . '.document_tab_complete'] = true;
		$this->archive = [['id' => 412] + $document];

		self::assertEquals(['id' => 412] + $expected, $this->tab($this->file('/jamie/files/Paperless/Invoice [P412].pdf'))['document']);
	}

	/**
	 * A tag of Paperless without a name that fits leaves only itself out.
	 */
	public function testATagWithoutANameIsLeftOut(): void {
		$this->settings[AppConstants::APP_ID . '.document_tab_complete'] = true;
		$this->instead['tags'] = $this->answer(200, '{"results":[{"id":2,"name":7},{"id":4,"name":"Robin","color":null}]}');

		self::assertSame([['name' => 'Robin', 'color' => '']], $this->tab($this->file('/jamie/files/Paperless/Invoice [P412].pdf'))['document']['tags']);
	}

	/**
	 * A file that only has the marker of a document in its name says nothing about it: the
	 * answer is the same whether Paperless has the document or not, and Paperless isn't even
	 * asked.
	 */
	public function testAMarkerInTheNameOfOnesOwnFileRevealsNothing(): void {
		$renamed = $this->file('/jamie/files/My notes [P412].pdf', 'jamie');
		$unknown = $this->file('/jamie/files/My notes [P999].pdf', 'jamie');
		// Also with the file of the archive beside it, which shows the document itself.
		$this->file('/jamie/files/Paperless/Invoice [P412].pdf');

		self::assertSame(self::NONE, $this->tab($renamed));
		self::assertSame(self::NONE, $this->tab($unknown));
		// Nor where Paperless Sync writes the whole archive into the files of one account.
		$this->settings['paperless_sync.target_user'] = 'archive';
		self::assertSame(self::NONE, $this->tab($renamed));
		self::assertSame([], $this->requests);
	}

	/**
	 * Where Paperless Sync gives each owner an archive, only Paperless knows whether the owner
	 * of the document is the user of the file: another user's document and one that Paperless
	 * doesn't have answer the same, after the same requests, which take the same time.
	 */
	public function testAMarkerOfAnotherOwnerRevealsNoMoreThanOneOfNoDocument(): void {
		$this->settings['paperless_sync.target_user'] = 'archive';
		$this->settings['paperless_sync.ownership'] = 'per-user';

		self::assertSame(self::NONE, $this->tab($this->file('/jamie/files/My notes [P412].pdf', 'jamie')));
		$asked = array_keys($this->asked());
		self::assertSame(['documents', 'users'], $asked);
		$this->requests = [];
		$this->cache->clear();
		self::assertSame(self::NONE, $this->tab($this->file('/jamie/files/My notes [P999].pdf', 'jamie')));
		self::assertSame($asked, array_keys($this->asked()));
		// Nor does a file of the archive say more about a document that Paperless doesn't have.
		self::assertSame(self::NONE, $this->tab($this->file('/jamie/files/Paperless/Gone [P999].pdf')));
		// sam's own file stands for sam's document, also for whoever sam shares it with.
		self::assertSame('Electricity invoice', $this->tab($this->file('/sam/files/Invoice [P412].pdf', 'sam'), 'sam')['document']['title']);
		self::assertSame('Electricity invoice', $this->tab($this->file('/jamie/files/From sam/Invoice [P412].pdf', 'sam'))['document']['title']);
	}

	/**
	 * @return array<string, array{string, string, bool}>
	 */
	public static function filesThatStandForNothing(): array {
		return [
			'a file of the archive that the user may change' => ['/jamie/files/Inbox/Invoice [P412].pdf', 'archive', true],
			'a file that another user shares' => ['/jamie/files/From sam/Invoice [P412].pdf', 'sam', false],
			'a file without a marker' => ['/jamie/files/Paperless/Invoice.pdf', 'archive', false],
			'a marker with a zero in front' => ['/jamie/files/Paperless/Invoice [P0412].pdf', 'archive', false],
			'the marker of no document' => ['/jamie/files/Paperless/Invoice [P0].pdf', 'archive', false],
		];
	}

	#[DataProvider('filesThatStandForNothing')]
	public function testAFileThatTheSearchDoesNotCountShowsNothing(string $path, string $owner, bool $writable): void {
		self::assertSame(self::NONE, $this->tab($this->file($path, $owner, $writable)));
		self::assertSame([], $this->requests);
	}

	/**
	 * A file of someone else, whose ID a user guesses, and a folder, are no files of theirs.
	 */
	public function testAFileThatTheUserCanNotOpenShowsNothing(): void {
		$file = $this->file('/sam/files/Paperless/Invoice [P412].pdf');
		$folder = $this->folder('/jamie/files/Folder [P412]');
		$folder->method('getId')->willReturn(77);

		self::assertSame(self::NONE, $this->tab($file));
		self::assertSame(self::NONE, $this->details()->of($this->user('jamie'), 77));
		self::assertSame([], $this->requests);
	}

	/**
	 * A file in a Team folder that the administrator trusts stands for its document for whoever
	 * may only read it there, as in the search.
	 */
	public function testAFileInATrustedTeamFolderShowsItsDocument(): void {
		$file = $this->file('/jamie/files/Team/Invoice [P412].pdf', 'jamie', mount: $this->teamFolder(3));
		$writable = $this->file('/jamie/files/Team/Copy [P412].pdf', 'jamie', true, $this->teamFolder(3));

		self::assertSame(self::NONE, $this->tab($file));
		$this->settings[AppConstants::APP_ID . '.' . TrustedMounts::KEY] = 'team:3';
		self::assertSame('Electricity invoice', $this->tab($file)['document']['title']);
		self::assertSame(self::NONE, $this->tab($writable));
	}

	/**
	 * A user whom Paperless Sync lets see only the documents with some tags learns nothing of
	 * another one, whatever file they can open, and sees their own copies of the others.
	 */
	public function testAUserWithTagsSeesOnlyTheDocumentsWithOneOfThem(): void {
		$this->settings['paperless_sync.target_user'] = 'archive';
		$this->settings['paperless_sync.user_tags'] = 'jamie = robin';
		$this->archive[] = ['id' => 413, 'title' => 'Tax notice', 'tags' => [2]];

		self::assertSame('Electricity invoice', $this->tab($this->file('/jamie/files/Paperless/Invoice [P412].pdf', 'jamie'))['document']['title']);
		self::assertSame(self::NONE, $this->tab($this->file('/jamie/files/Paperless/Tax notice [P413].pdf', 'jamie')));
		self::assertSame(self::NONE, $this->tab($this->file('/jamie/files/Archive/Tax notice [P413].pdf')));
	}

	/**
	 * A user with a saved view (decision 0644) sees the documents that Paperless Sync has put
	 * into their files, in the tab and in the preview of a link by the ID and by the archive
	 * serial number, whatever their tags; of any other they learn nothing, whatever file they
	 * have of it.
	 */
	public function testAUserWithASavedViewSeesTheirCopies(): void {
		$this->settings['paperless_sync.target_user'] = 'archive';
		$this->settings['paperless_sync.user_tags'] = "jamie = robin, view:3\nsam = view:3";
		$this->give('jamie', 413);
		$this->archive[] = ['id' => 413, 'title' => 'Tax notice', 'tags' => [2], 'archive_serial_number' => 1290];
		$given = $this->file('/jamie/files/Paperless/Tax notice [P413].pdf', 'jamie');
		$renamed = $this->file('/jamie/files/Paperless/Renamed [P412].pdf', 'jamie');
		$ofSam = $this->file('/sam/files/Renamed [P413].pdf', 'sam');

		self::assertSame('Tax notice', $this->tab($given)['document']['title']);
		self::assertSame($given, $this->details()->ofDocument($this->user('jamie'), 413)[1] ?? null);
		self::assertSame($given, $this->details()->ofArchiveNumber($this->user('jamie'), 1290)[1] ?? null);
		self::assertSame(self::NONE, $this->tab($renamed));
		self::assertNull($this->details()->ofDocument($this->user('jamie'), 412));
		self::assertNull($this->details()->ofArchiveNumber($this->user('jamie'), 1287));
		self::assertSame(self::NONE, $this->details()->of($this->user('sam'), $ofSam->getId()));
		self::assertNull($this->details()->ofDocument($this->user('sam'), 413));
	}

	/**
	 * A custom field that links other documents shows those whose files the user can open, by
	 * the rule of the search, and says nothing about the others: neither about one of somebody
	 * else, nor about one that only a file with such a name stands for, nor that Paperless has
	 * no such document.
	 */
	public function testAFieldLinksOnlyTheDocumentsWhoseFilesTheUserCanOpen(): void {
		$this->settings[AppConstants::APP_ID . '.document_tab_complete'] = true;
		$this->linkedFrom(412, [413, 414, 415, 416, 999]);
		$this->archive[] = ['id' => 413, 'title' => 'Meter reading', 'owner' => null, 'tags' => [], 'content' => 'The whole text.'];
		$this->archive[] = ['id' => 414, 'title' => 'Salary of August', 'owner' => null, 'tags' => []];
		$this->archive[] = ['id' => 415, 'title' => ' ', 'owner' => null, 'tags' => []];
		$this->archive[] = ['id' => 416, 'title' => 'Medical report', 'owner' => null, 'tags' => []];
		$invoice = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$meter = $this->file('/jamie/files/Paperless/Meter [P413].pdf');
		$scan = $this->file('/jamie/files/Paperless/Scan [P415].pdf');
		$this->file('/jamie/files/My notes [P416].pdf', 'jamie');
		$this->file('/jamie/files/Paperless/Gone [P999].pdf');
		$this->file('/sam/files/Paperless/Salary [P414].pdf');
		$this->file('/sam/files/Paperless/Invoice [P412].pdf');

		$answer = $this->tab($invoice);

		self::assertSame(
			['name' => 'Belongs to', 'kind' => 'documents', 'value' => [['title' => 'Meter reading', 'file' => $meter->getId()], ['title' => 'Scan [P415].pdf', 'file' => $scan->getId()]]],
			$answer['document']['fields'][1],
		);
		foreach (['Salary', '414', 'Medical', '416', '999'] as $secret) {
			self::assertStringNotContainsString($secret, (string)json_encode($answer));
		}
		// One request for them all, with nothing but what decides who may see them.
		self::assertContains(['id__in' => '413,414,415,416,999', 'page' => 1, 'page_size' => 5, 'fields' => 'id,title,owner,tags'], array_map(static fn (array $request): array => $request[1]['query'], $this->requests));

		// For somebody who can open none of them, the field is as an empty one.
		$this->linkedFrom(412, [413, 415, 999]);
		self::assertSame(['Amount'], array_column($this->details()->of($this->user('sam'), $this->visible['sam'][1]->getId())['document']['fields'], 'name'));
	}

	/**
	 * The links follow the rules of the search in the other set-ups as well: the files of each
	 * owner, and the tags that a user may see.
	 */
	public function testAFieldLinksTheDocumentsOfTheOwnerAndThoseWithATagOfTheUser(): void {
		$this->settings[AppConstants::APP_ID . '.document_tab_complete'] = true;
		$this->settings['paperless_sync.target_user'] = 'archive';
		$this->settings['paperless_sync.ownership'] = 'per-user';
		$this->linkedFrom(412, [413, 414]);
		$this->archive[] = ['id' => 413, 'title' => 'Of jamie', 'owner' => 6, 'tags' => [4]];
		$this->archive[] = ['id' => 414, 'title' => 'Of sam', 'owner' => 5, 'tags' => [2]];
		$invoice = $this->file('/jamie/files/Shared/Invoice [P412].pdf');
		$this->file('/jamie/files/Paperless/Own [P413].pdf', 'jamie');
		$this->file('/jamie/files/Renamed [P414].pdf', 'jamie');

		self::assertSame(['Of jamie'], array_column($this->tab($invoice)['document']['fields'][1]['value'], 'title'));

		$this->settings['paperless_sync.ownership'] = 'single';
		$this->settings['paperless_sync.user_tags'] = 'jamie = robin';
		self::assertSame(['Of jamie'], array_column($this->tab($this->file('/jamie/files/Paperless/Copy [P412].pdf', 'jamie'))['document']['fields'][1]['value'], 'title'));
	}

	/**
	 * The links only add to the document: without an answer to the question for them, the rest
	 * shows, and neither the tab nor the search rests for it.
	 */
	public function testALookupOfTheLinksThatFailsCostsOnlyTheLinks(): void {
		$this->settings[AppConstants::APP_ID . '.document_tab_complete'] = true;
		$this->linkedFrom(412, [413]);
		$this->archive[] = ['id' => 413, 'title' => 'Meter reading'];
		$invoice = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$this->file('/jamie/files/Paperless/Meter [P413].pdf');
		$this->instead['linked'] = new RuntimeException('cURL error 28: Operation timed out');

		self::assertSame(['Amount'], array_column($this->tab($invoice)['document']['fields'], 'name'));
		self::assertSame([['The documents that a document of Paperless links could not be looked up ({errorType})', ['app' => AppConstants::APP_ID, 'errorType' => RuntimeException::class]]], $this->warnings);
		unset($this->instead['linked']);
		self::assertSame(['Amount', 'Belongs to'], array_column($this->tab($invoice)['document']['fields'], 'name'));
	}

	/**
	 * A link to a document shows its user what a result of the search does, and the file that
	 * opens with it, whatever the administrators chose for the tab.
	 */
	public function testALinkShowsWhatTheSearchShowsAndTheFile(): void {
		$file = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		// Of another file before it, the user only gave it the name.
		$this->file('/jamie/files/A renamed one [P412].pdf', 'jamie');
		$this->settings[AppConstants::APP_ID . '.document_tab'] = false;
		$this->settings[AppConstants::APP_ID . '.document_tab_complete'] = true;

		self::assertSame([[
			'id' => 412,
			'title' => 'Electricity invoice',
			'created' => '12 August 2026',
			'correspondent' => 'Northstar Energy',
			'documentType' => 'Invoice',
		], $file], $this->details()->ofDocument($this->user('jamie'), 412));
		self::assertSame('id,title,created,correspondent,document_type,tags,owner', $this->asked()['documents']['fields']);
		// One search of the file cache is enough where the archive account alone counts.
		self::assertCount(1, $this->searches);
	}

	/**
	 * Without a file that stands for it, a link says the same about a document of Paperless as
	 * about one that it doesn't have, and Paperless isn't even asked.
	 */
	public function testALinkRevealsNothingToWhoeverCanNotOpenAFile(): void {
		$this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$this->file('/sam/files/My notes [P412].pdf', 'sam');
		$this->file('/sam/files/My notes [P999].pdf', 'sam');
		$this->file('/sam/files/Inbox/Letter [P413].pdf', writable: true);
		$this->archive[] = ['id' => 413, 'title' => 'Letter'];

		foreach ([412, 413, 999, 5000] as $documentId) {
			self::assertNull($this->details()->ofDocument($this->user('sam'), $documentId));
		}
		self::assertSame([], $this->requests);
	}

	/**
	 * Where the files of each owner count, Paperless has to say who owns the document: then a
	 * renamed file takes the same requests whether Paperless has the document or not, and the
	 * file of the owner still wins over one that comes before it.
	 */
	public function testALinkFollowsTheOwnersAndTheTags(): void {
		$this->settings['paperless_sync.target_user'] = 'archive';
		$this->settings['paperless_sync.ownership'] = 'per-user';
		$this->file('/jamie/files/A renamed one [P412].pdf', 'jamie');
		$this->file('/jamie/files/A renamed one [P999].pdf', 'jamie');

		self::assertNull($this->details()->ofDocument($this->user('jamie'), 412));
		$asked = array_keys($this->asked());
		self::assertSame(['documents', 'users'], $asked);
		$this->requests = [];
		$this->cache->clear();
		self::assertNull($this->details()->ofDocument($this->user('jamie'), 999));
		self::assertSame($asked, array_keys($this->asked()));

		$shared = $this->file('/jamie/files/From sam/Invoice [P412].pdf', 'sam');
		self::assertSame($shared, $this->details()->ofDocument($this->user('jamie'), 412)[1] ?? null);

		// A user with tags sees their own copy of a document with one of them, and nothing of
		// one without, whatever file they can open.
		$this->settings['paperless_sync.user_tags'] = 'jamie = robin';
		$this->archive[] = ['id' => 413, 'title' => 'Tax notice', 'tags' => [2]];
		$this->file('/jamie/files/Archive/Tax notice [P413].pdf');
		self::assertNotNull($this->details()->ofDocument($this->user('jamie'), 412));
		self::assertNull($this->details()->ofDocument($this->user('jamie'), 413));
	}

	/**
	 * A link by the archive serial number shows the same as one by the ID, to the same users.
	 */
	public function testALinkByTheArchiveSerialNumberShowsTheSame(): void {
		$file = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');

		$shown = $this->details()->ofArchiveNumber($this->user('jamie'), 1287);
		self::assertSame(['archive_serial_number' => 1287, 'page' => 1, 'page_size' => 1, 'fields' => 'id,title,created,correspondent,document_type,tags,owner,archive_serial_number'], $this->asked()['documents']);
		self::assertSame($file, $shown[1] ?? null);
		self::assertSame($this->details()->ofDocument($this->user('jamie'), 412), $shown);
	}

	/**
	 * Only Paperless knows which document has a number, so everybody's link asks it. Whoever
	 * can't open a file of the document gets the same answer after the same steps as for a
	 * number that no document has: one request, and one search of their files. A file of their
	 * own with the marker of the document, or with the ID that stands for none, is no help.
	 */
	public function testAnArchiveSerialNumberRevealsNothingToWhoeverCanNotOpenAFile(): void {
		$this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$this->file('/sam/files/My notes [P412].pdf', 'sam');
		$this->file('/sam/files/My notes [P' . PHP_INT_MAX . '].pdf');
		$steps = [];
		foreach ([1287, 1288] as $number) {
			$this->requests = $this->searches = [];
			self::assertNull($this->details()->ofArchiveNumber($this->user('sam'), $number));
			$steps[] = [array_keys($this->asked()), count($this->requests), count($this->searches)];
		}

		self::assertSame([['documents'], 1, 1], $steps[0]);
		self::assertSame($steps[0], $steps[1]);
	}

	/**
	 * The owners and the tags decide about it as about any document.
	 */
	public function testAnArchiveSerialNumberFollowsTheOwnersAndTheTags(): void {
		$this->settings['paperless_sync.target_user'] = 'archive';
		$this->settings['paperless_sync.ownership'] = 'per-user';
		$shared = $this->file('/jamie/files/From sam/Invoice [P412].pdf', 'sam');
		self::assertSame($shared, $this->details()->ofArchiveNumber($this->user('jamie'), 1287)[1] ?? null);

		// jamie may see only the documents with the tag Robin, which the second one lacks, each
		// by the copy of their own.
		$this->file('/jamie/files/Archive/Invoice [P412].pdf', 'jamie');
		$this->settings['paperless_sync.user_tags'] = 'jamie = robin';
		$this->archive[] = ['id' => 413, 'title' => 'Tax notice', 'tags' => [2], 'archive_serial_number' => 1290];
		$this->file('/jamie/files/Archive/Tax notice [P413].pdf', 'jamie');
		self::assertNull($this->details()->ofArchiveNumber($this->user('jamie'), 1290));
		self::assertNotNull($this->details()->ofArchiveNumber($this->user('jamie'), 1287));
	}

	/**
	 * A Paperless without an answer gives no preview, and the next links don't wait for it.
	 */
	public function testALinkShowsNothingWhilePaperlessIsAwayOrNotSetUp(): void {
		$this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$this->instead['documents'] = new RuntimeException('cURL error 28: Operation timed out');

		self::assertNull($this->details()->ofDocument($this->user('jamie'), 412));
		self::assertNull($this->details()->ofDocument($this->user('jamie'), 412));
		self::assertNull($this->details()->ofArchiveNumber($this->user('jamie'), 1287));
		self::assertCount(1, $this->requests);

		$this->settings[AppConstants::APP_ID . '.archive_owner'] = '';
		self::assertNull($this->details()->ofDocument($this->user('jamie'), 412));
		$this->cache->clear();
		self::assertNull($this->details()->ofArchiveNumber($this->user('jamie'), 1287));
		self::assertCount(1, $this->requests);
	}

	/**
	 * As for Find similar documents in Paperless, the last marker of a name counts.
	 */
	public function testAFileWithSeveralMarkersShowsTheLastDocument(): void {
		$this->archive[] = ['id' => 7, 'title' => 'The older one'];

		self::assertSame(412, $this->tab($this->file('/jamie/files/Paperless/Both [P7] [P412].pdf'))['document']['id']);
		self::assertSame(7, $this->tab($this->file('/jamie/files/Paperless/Both [P412] [P7].pdf'))['document']['id']);
	}

	/**
	 * An ID that no document of Paperless can have costs no request.
	 */
	public function testAnImpossibleIdAsksPaperlessNothing(): void {
		self::assertSame(self::NONE, $this->tab($this->file('/jamie/files/Paperless/Invoice [P2147483648].pdf')));
		self::assertSame([], $this->requests);
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function offSwitches(): array {
		return [
			'the tab is off' => [[AppConstants::APP_ID . '.document_tab' => false]],
			'no archive account' => [[AppConstants::APP_ID . '.archive_owner' => '']],
			'no Paperless' => [[AppConstants::APP_ID . '.paperless_url' => '']],
		];
	}

	/**
	 * While the administrators turned the tab off, no file says anything, whoever asks the route.
	 *
	 * @param array<string, mixed> $settings
	 */
	#[DataProvider('offSwitches')]
	public function testNothingShowsWhileTheTabIsOffOrTheSearchCanFindNothing(array $settings): void {
		$this->settings = $settings + $this->settings;

		self::assertSame(self::NONE, $this->tab($this->file('/jamie/files/Paperless/Invoice [P412].pdf')));
		self::assertSame([], $this->requests);
	}

	/**
	 * Without an answer of Paperless, the tab says so, and the next files don't wait for it as
	 * long again: it rests with the search (decision 0018). A file that stands for nothing
	 * still says just that.
	 */
	public function testAPaperlessWithoutAnswerIsAway(): void {
		$file = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$renamed = $this->file('/jamie/files/My notes [P412].pdf', 'jamie');
		$this->instead['documents'] = new RuntimeException('cURL error 28: Operation timed out');

		self::assertSame(self::AWAY, $this->tab($file));
		self::assertCount(1, $this->requests);
		self::assertSame([['Paperless did not answer for the tab in the sidebar of Files or the preview of a link ({errorType})', ['app' => AppConstants::APP_ID, 'errorType' => RuntimeException::class]]], $this->warnings);
		self::assertSame(self::AWAY, $this->tab($file));
		self::assertSame(self::NONE, $this->tab($renamed));
		self::assertCount(1, $this->requests);
	}

	/**
	 * An answer that holds no documents, such as an error of Paperless, makes no rest.
	 */
	public function testAnErrorOfPaperlessIsAwayWithoutARest(): void {
		$file = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$this->instead['documents'] = $this->answer(500, 'Server Error');

		self::assertSame(self::AWAY, $this->tab($file));
		unset($this->instead['documents']);
		self::assertSame('document', $this->tab($file)['state']);
	}

	/**
	 * A file that fails to answer is no file without a document.
	 */
	public function testAFileThatFailsToAnswerFails(): void {
		$file = $this->createStub(File::class);
		$file->method('getId')->willReturn(5);
		$file->method('getOwner')->willThrowException(new RuntimeException('The storage is gone.'));
		$this->visible['jamie'] = [$file];

		$this->expectExceptionMessage('The storage is gone.');
		$this->details()->of($this->user('jamie'), 5);
	}

	/**
	 * What the cache of Nextcloud keeps serves every user: the names of Paperless, but neither
	 * a document nor what it has in a field.
	 */
	public function testNoCacheKeepsAnythingOfTheDocument(): void {
		$this->settings[AppConstants::APP_ID . '.document_tab_complete'] = true;

		$this->tab($this->file('/jamie/files/Paperless/Invoice [P412].pdf'));

		$kept = (string)json_encode($this->cache->values());
		self::assertStringContainsString('Northstar Energy', $kept);
		self::assertStringContainsString('unpaid', $kept);
		// Without the hashes of the server and the token in the keys.
		$kept = (string)preg_replace('/[0-9a-f]{64}/', '', $kept);
		foreach (['Electricity invoice', '412', '1287', '84.30', '2026-08-12', 'TEST_VALUE'] as $value) {
			self::assertStringNotContainsString($value, $kept);
		}
	}

	/**
	 * The link goes to the users whom the administrators chose, and the token to nobody.
	 */
	public function testTheLinkGoesToTheGroupThatGetsItAndTheTokenToNobody(): void {
		$jamie = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$sam = $this->file('/sam/files/Paperless/Invoice [P412].pdf');
		$this->settings[AppConstants::APP_ID . '.paperless_public_url'] = 'https://dms.example.com/paperless';

		self::assertSame('https://dms.example.com/paperless/documents/412/details', $this->tab($sam, 'sam')['document']['link']);
		$this->settings[AppConstants::APP_ID . '.paperless_link_group'] = 'office';
		self::assertSame('https://dms.example.com/paperless/documents/412/details', $this->tab($jamie)['document']['link']);
		self::assertSame('', $this->tab($sam, 'sam')['document']['link']);
		$answers = (string)json_encode([$this->tab($jamie), $this->tab($sam, 'sam')], JSON_UNESCAPED_SLASHES);
		self::assertStringNotContainsString('TEST_VALUE', $answers);
		// The address at which Nextcloud reaches Paperless is none for the browser.
		self::assertStringNotContainsString('paperless.example.com', $answers);
	}

	/**
	 * Lets a custom field of the document link the others, by their IDs.
	 *
	 * @param list<int> $linkedIds
	 */
	private function linkedFrom(int $documentId, array $linkedIds): void {
		foreach ($this->archive as $index => $document) {
			if ($document['id'] === $documentId) {
				$this->archive[$index]['custom_fields'] = [['value' => 'EUR84.30', 'field' => 6], ['value' => $linkedIds, 'field' => 7]];
			}
		}
	}

	/**
	 * What the tab tells the user about the file.
	 *
	 * @return array<string, mixed>
	 */
	private function tab(File $file, string $uid = 'jamie'): array {
		return $this->details()->of($this->user($uid), $file->getId());
	}

	/**
	 * The queries of the requests to Paperless so far, by the last part of their path.
	 *
	 * @return array<string, array<string, int|string>>
	 */
	private function asked(): array {
		$asked = [];
		foreach ($this->requests as [$url, $options]) {
			$asked[basename(rtrim($url, '/'))] = $options['query'];
		}

		return $asked;
	}

	/**
	 * The results of the search of jamie for a term, from the same Paperless and the same files.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function search(string $term): array {
		$configService = $this->configService($accounts = $this->accounts('archive', 'jamie', 'sam'));
		$api = $this->paperlessApi($configService, $this->server());
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$mimeTypes = $this->createStub(IMimeTypeDetector::class);
		$mimeTypes->method('mimeTypeIcon')->willReturn('/core/img/filetypes/application-pdf.svg');
		$cacheFactory = $this->cacheFactory();
		$provider = new PaperlessSearchProvider(
			$api,
			$this->locator(),
			$l10n,
			$this->createStub(IURLGenerator::class),
			$this->createStub(IRequest::class),
			$this->createStub(LoggerInterface::class),
			$configService,
			$this->diagnostics(),
			$this->clock(),
			$this->paperlessNames($api, $configService, $cacheFactory),
			new FilePictures($this->createStub(IPreview::class), $mimeTypes, $this->createStub(IURLGenerator::class)),
			$this->formatter(),
			$this->createStub(IDateTimeZone::class),
			new AlwaysSearch($configService, $this->createStub(IUserConfig::class)),
			$this->createStub(IUserSession::class),
			$this->documentOwners($api, $configService, $accounts, $cacheFactory),
			$this->userTags($api, $configService, $cacheFactory),
			new SearchCursors(new KeyedCrypto(), $this->createStub(IConfig::class)),
			new SearchRest($cacheFactory, $this->createStub(LoggerInterface::class)),
		);
		$query = $this->createStub(ISearchQuery::class);
		$query->method('getTerm')->willReturn($term);
		$query->method('getLimit')->willReturn(5);
		$query->method('getCursor')->willReturn(null);

		return json_decode((string)json_encode($provider->search($this->user('jamie'), $query)), true, 512, JSON_THROW_ON_ERROR)['entries'];
	}
}
