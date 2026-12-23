<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Dashboard;

use DateTimeImmutable;
use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Dashboard\FifthSearchWidget;
use OCA\PaperlessUnifiedSearch\Dashboard\FourthSearchWidget;
use OCA\PaperlessUnifiedSearch\Dashboard\OwnSearchWidget;
use OCA\PaperlessUnifiedSearch\Dashboard\SearchListWidget;
use OCA\PaperlessUnifiedSearch\Dashboard\SecondSearchWidget;
use OCA\PaperlessUnifiedSearch\Dashboard\ThirdSearchWidget;
use OCA\PaperlessUnifiedSearch\Service\DashboardSearches;
use OCA\PaperlessUnifiedSearch\Service\RecentDocuments;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppServices;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Files;
use OCA\PaperlessUnifiedSearch\Tests\Unit\MemoryCache;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Owners;
use OCA\PaperlessUnifiedSearch\Tests\Unit\UserPreferences;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Widgets;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The search of jamie on the dashboard, tag:unpaid as Unpaid bills: jamie may open the file
 * of 412, no file stands for 999, the archive account keeps the file of 389 to itself, and
 * the file of 371 belongs to another account than the archive account.
 */
final class OwnSearchWidgetTest extends TestCase {
	use Accounts;
	use AppServices;
	use Files;
	use Owners;
	use UserPreferences;
	use Widgets;

	private const SEARCH = 'jamie.' . AppConstants::APP_ID . '.dashboard_search';

	private const NOTHING = 'Your search finds no document that you can open.';
	private const DOWN = 'Paperless can\'t be reached right now.';

	private const DOCUMENTS = [
		['id' => 412, 'title' => 'Electricity invoice', 'created' => '2026-08-12', 'correspondent' => 3, 'document_type' => 1, 'tags' => [2]],
		['id' => 999, 'title' => 'Not synchronized yet', 'created' => '2026-08-01', 'tags' => [2]],
		['id' => 389, 'title' => 'Not shared', 'created' => '2026-07-21', 'tags' => [2]],
		['id' => 371, 'title' => 'Renamed by jamie', 'created' => '2026-07-03', 'tags' => [2]],
	];

	protected function setUp(): void {
		$this->cache = new MemoryCache(static fn (): int => 1791500000);
		$this->connected('archive');
		$this->preferences[self::SEARCH] = ['term' => 'tag:unpaid', 'title' => 'Unpaid bills'];
		$this->file('/archive/files/Paperless/Electricity invoice [P412].pdf');
		$this->file('/jamie/files/Paperless/Electricity invoice [P412].pdf');
		$this->file('/archive/files/Paperless/Not shared [P389].pdf');
		$this->file('/jamie/files/Renamed [P371].pdf', 'jamie');
	}

	public function testDescribesItselfToTheDashboard(): void {
		$widget = $this->widget($this->paperless());

		self::assertSame('paperless_unified_search-search', $widget->getId());
		self::assertSame('Unpaid bills', $widget->getTitle());
		self::assertSame(31, $widget->getOrder());
		self::assertSame('icon-files-dark', $widget->getIconClass());
		self::assertSame('https://cloud.example.com/apps/paperless_unified_search/img/app-dark.svg', $widget->getIconUrl());
		self::assertNull($widget->getUrl());
		self::assertSame(300, $widget->getReloadInterval());
		$widget->load();
		self::assertSame([], $this->requests);
	}

	/**
	 * Without a title, without a search, and for nobody, as in occ, the title is the one of
	 * the app.
	 */
	public function testHasATitleOfTheAppWithoutOneOfTheUser(): void {
		$this->preferences[self::SEARCH] = ['term' => 'tag:unpaid', 'title' => ''];
		self::assertSame('My Paperless search', $this->widget($this->paperless())->getTitle());
		self::assertSame('My Paperless search', $this->widget($this->paperless(), userId: null)->getTitle());

		$this->preferences = [];
		self::assertSame('My Paperless search', $this->widget($this->paperless())->getTitle());
	}

	/**
	 * The dashboard offers a further list once its user saved a search for it, and to nobody
	 * else; the lists keep the order of the searches.
	 */
	public function testAFurtherListIsOfferedToWhomeverSavedASearchForIt(): void {
		$lists = [OwnSearchWidget::class, SecondSearchWidget::class, ThirdSearchWidget::class, FourthSearchWidget::class, FifthSearchWidget::class];
		self::assertCount(DashboardSearches::MOST, $lists);
		$this->preferences[self::SEARCH] += ['more' => [['term' => 'tag:inbox', 'title' => 'New'], ['term' => 'tax']]];

		$shown = [];
		foreach ($lists as $class) {
			$widget = $this->widget($this->paperless(), class: $class);
			$shown[] = [$widget->getId(), $widget->getTitle(), $widget->getOrder(), $widget->isEnabled(), $widget->getWidgetButtons('jamie')[0]->getText()];
			self::assertSame($class === OwnSearchWidget::class, $this->widget($this->paperless(), userId: 'dennis', class: $class)->isEnabled());
		}
		self::assertSame([
			['paperless_unified_search-search', 'Unpaid bills', 31, true, 'Change the search'],
			['paperless_unified_search-search-2', 'New', 32, true, 'Change the search'],
			['paperless_unified_search-search-3', 'My Paperless search 3', 33, true, 'Change the search'],
			['paperless_unified_search-search-4', 'My Paperless search 4', 34, false, 'Choose a search'],
			['paperless_unified_search-search-5', 'My Paperless search 5', 35, false, 'Choose a search'],
		], $shown);

		$this->settings[AppConstants::APP_ID . '.personal_always_search'] = false;
		self::assertFalse($this->widget($this->paperless(), class: SecondSearchWidget::class)->isEnabled());
	}

	/**
	 * A further list asks for its own search, and shows each user only the documents whose file
	 * they can open, as the first one does.
	 */
	public function testAFurtherListFollowsTheRulesOfTheSearch(): void {
		$this->preferences[self::SEARCH] += ['more' => [['term' => 'tag:inbox', 'title' => 'New']]];
		$this->preferences['dennis.' . AppConstants::APP_ID . '.dashboard_search'] = ['term' => 'tax', 'more' => [['term' => 'tag:inbox']]];
		$this->file('/dennis/files/Not shared [P389].pdf');
		$client = $this->paperless($this->documents([['id' => 412, 'title' => 'One'], ['id' => 389, 'title' => 'Two'], ['id' => 999, 'title' => 'Three']]));

		self::assertSame(['One'], $this->titles($this->widget($client, class: SecondSearchWidget::class)));
		self::assertSame(['Two'], $this->titles($this->widget($client, class: SecondSearchWidget::class), 'dennis'));
		self::assertSame(['tag:inbox'], array_map(static fn (array $request): ?string => $request[1]['query']['query'] ?? null, $this->requests));
		self::assertSame([], $this->titles($this->widget($this->paperless(), class: ThirdSearchWidget::class)));
	}

	/**
	 * @return array<string, array{array<string, mixed>, bool}>
	 */
	public static function setups(): array {
		return [
			'set up' => [[], true],
			'without Paperless' => [['paperless_url' => ''], false],
			'without an archive account' => [['archive_owner' => ''], false],
			'while users may send no search without the switch' => [['personal_always_search' => false], false],
		];
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	#[DataProvider('setups')]
	public function testIsOfferedWhereTheSearchWorksAndUsersMayChoose(array $settings, bool $offered): void {
		foreach ($settings as $key => $value) {
			$this->settings[AppConstants::APP_ID . '.' . $key] = $value;
		}
		$answers = $offered ? [$this->documents([])] : [];
		$widget = $this->widget($this->paperless(...$answers));

		self::assertSame($offered, $widget->isEnabled());
		self::assertSame($offered ? self::NOTHING : '', $widget->getItemsV2('jamie')->getEmptyContentMessage());
		self::assertCount($offered ? 1 : 0, $this->requests);
	}

	/**
	 * Only the documents whose file of the archive account jamie can open, by the rule of the
	 * search: each with its date, its correspondent, its type and its tags, without a sinceId,
	 * since a new tag brings a document of any date.
	 */
	public function testListsTheDocumentsOfTheSearchThatTheUserCanOpen(): void {
		$items = $this->widget($this->paperless(
			$this->documents(self::DOCUMENTS),
			$this->answer(200, '{"next":null,"results":[{"id":3,"name":"Northstar Energy"}]}'),
			$this->answer(200, '{"next":null,"results":[{"id":1,"name":"Bill"}]}'),
			$this->answer(200, '{"next":null,"results":[{"id":2,"name":"unpaid"}]}'),
		))->getItemsV2('jamie', '2026-12-01T00:00:00Z')->jsonSerialize();

		self::assertSame('', $items['emptyContentMessage']);
		self::assertSame(['Electricity invoice'], array_column($items['items'], 'title'));
		$item = $items['items'][0];
		self::assertSame('Aug 12, 2026 · Northstar Energy · Bill · unpaid', $item['subtitle']);
		self::assertSame('', $item['sinceId']);
		self::assertStringStartsWith('https://cloud.example.com/f/', $item['link']);
		self::assertStringStartsWith('https://cloud.example.com/index.php/core/preview?', $item['iconUrl']);
		[$url, $options] = $this->requests[0];
		self::assertSame('https://paperless.example.com/api/documents/', $url);
		self::assertSame([
			'query' => 'tag:unpaid',
			'page' => 1,
			'page_size' => 25,
			'fields' => 'id,title,created,correspondent,document_type,tags,owner',
			'ordering' => '-created',
		], $options['query']);
		self::assertSame(5, $options['timeout']);
	}

	/**
	 * Two users with the same search cost one request a minute, and each sees what they can
	 * open: dennis the document that only he has a share of.
	 */
	public function testTheSameSearchOfTwoUsersCostsOneRequest(): void {
		$this->preferences['dennis.' . AppConstants::APP_ID . '.dashboard_search'] = ['term' => 'tag:unpaid'];
		$this->file('/dennis/files/Not shared [P389].pdf');
		$documents = [['id' => 412, 'title' => 'One'], ['id' => 389, 'title' => 'Two']];
		$client = $this->paperless($this->documents($documents));

		self::assertSame(['One'], $this->titles($this->widget($client)));
		self::assertSame(['Two'], $this->titles($this->widget($client), 'dennis'));
		self::assertCount(1, $this->requests);
	}

	/**
	 * A user whom Paperless Sync lets see only the documents with some tags gets only those,
	 * whatever Paperless makes of the filter, and none while Paperless has none of the tags.
	 */
	public function testAUserWithTagsGetsOnlyTheDocumentsWithOneOfThem(): void {
		$this->settings['paperless_sync.user_tags'] = 'jamie = Robin';
		$this->file('/jamie/files/Paperless/Tagged [P400].pdf');
		$tags = $this->answer(200, '{"next":null,"results":[{"id":2,"name":"unpaid"},{"id":8,"name":"Robin"}]}');
		$names = $this->answer(200, '{"next":null,"results":[]}');
		$documents = $this->documents([['id' => 412, 'title' => 'Untagged', 'tags' => [2]], ['id' => 400, 'title' => 'Tagged', 'tags' => [8]]]);

		self::assertSame(['Tagged'], $this->titles($this->widget($this->paperless($tags, $documents, $names))));
		self::assertSame('8', $this->requests[1][1]['query']['tags__id__in']);

		$this->cache->clear();
		$this->requests = [];
		$widget = $this->widget($this->paperless($this->answer(200, '{"next":null,"results":[{"id":2,"name":"unpaid"}]}')));
		self::assertSame(self::NOTHING, $widget->getItemsV2('jamie')->getEmptyContentMessage());
		self::assertCount(1, $this->requests);
	}

	/**
	 * A user with a saved view (decision 0646) gets the documents that Paperless Sync has put
	 * into their files, and Paperless is asked for these alone; without any, for nothing.
	 */
	public function testAUserWithASavedViewGetsTheirCopies(): void {
		$this->settings['paperless_sync.user_tags'] = "jamie = view:3\ndennis = view:3";
		$this->give('jamie', 400);
		$this->file('/jamie/files/Paperless/Given [P400].pdf');
		$documents = $this->documents([['id' => 412, 'title' => 'Not given'], ['id' => 400, 'title' => 'Given']]);

		self::assertSame(['Given'], $this->titles($this->widget($this->paperless($documents))));
		self::assertSame('400', $this->requests[0][1]['query']['id__in']);

		self::assertSame([], $this->titles($this->widget($this->paperless()), 'dennis'));
		self::assertCount(1, $this->requests);
	}

	/**
	 * Of a user with a saved view of more documents than one question names, the widget looks
	 * through further pages of all documents than for everybody else, as the search does.
	 */
	public function testAUserWithASavedViewOfManyDocumentsLooksFurther(): void {
		$this->settings['paperless_sync.user_tags'] = 'jamie = view:3';
		$this->give('jamie', ...range(1, 501));
		$this->file('/jamie/files/Paperless/First [P1].pdf');
		$this->file('/jamie/files/Paperless/Last [P2].pdf');
		$others = $this->page([['id' => 5000, 'title' => 'Of others']], true);

		self::assertSame(['First', 'Last'], $this->titles($this->widget($this->paperless($this->page([['id' => 1, 'title' => 'First']], true), ...array_fill(0, 18, $others), ...[$this->page([['id' => 2, 'title' => 'Last']], true)]))));
		self::assertCount(20, $this->requests);
		self::assertArrayNotHasKey('id__in', $this->requests[0][1]['query']);
	}

	/**
	 * The widget looks through further pages while it has fewer documents than it shows, up to
	 * four of them, and up to twenty while it has none, as the search does.
	 */
	public function testLooksThroughFurtherPages(): void {
		$others = $this->page([['id' => 5000, 'title' => 'Of others']], true);
		$widget = $this->widget($this->paperless($others, $others, $others, $others, $this->page([self::DOCUMENTS[1], ['id' => 412, 'title' => 'Fifth page']], true)));

		self::assertSame(['Fifth page'], $this->titles($widget));
		self::assertSame([1, 2, 3, 4, 5], array_column(array_column(array_column($this->requests, 1), 'query'), 'page'));

		$this->cache->clear();
		$this->requests = [];
		$first = $this->page([['id' => 412, 'title' => 'First page']], true);
		self::assertSame(['First page'], $this->titles($this->widget($this->paperless($first, $others, $others, $others))));
		self::assertCount(4, $this->requests);

		$this->cache->clear();
		$this->requests = [];
		self::assertSame([], $this->titles($this->widget($this->paperless(...array_fill(0, 20, $others)))));
		self::assertCount(20, $this->requests);
	}

	public function testAsksForNoFurtherPageThanItNeedsOrPaperlessHas(): void {
		$both = [['id' => 412, 'title' => 'One'], ['id' => 413, 'title' => 'Two']];
		$this->file('/jamie/files/Paperless/Two [P413].pdf');

		self::assertSame(['One', 'Two'], $this->titles($this->widget($this->paperless($this->page($both, true))), limit: 2));
		self::assertCount(1, $this->requests);
		self::assertSame(['One'], $this->titles($this->widget($this->paperless()), limit: 1));
		self::assertSame(['One'], $this->titles($this->widget($this->paperless()), limit: 0));

		$this->cache->clear();
		self::assertSame(['One', 'Two'], $this->titles($this->widget($this->paperless($this->page($both, false)))));
	}

	public function testAsksForNoFurtherPageAfterFiveSeconds(): void {
		$others = $this->page([['id' => 5000, 'title' => 'Of others']], true);

		self::assertSame([], $this->titles($this->widget($this->paperless($others, $others), clock: $this->slowClock(3))));
		self::assertCount(2, $this->requests);

		$this->cache->clear();
		$this->requests = [];
		self::assertSame([], $this->titles($this->widget($this->paperless($others), clock: $this->slowClock(5))));
		self::assertCount(1, $this->requests);
	}

	/**
	 * A client that names no number gets seven, as Nextcloud's own widgets show.
	 */
	public function testShowsSevenDocumentsUnlessAskedForMore(): void {
		$documents = [];
		foreach (range(501, 509) as $id) {
			$this->file("/jamie/files/Paperless/Bill [P{$id}].pdf");
			$documents[] = ['id' => $id, 'title' => 'Bill ' . $id];
		}

		self::assertCount(7, $this->widget($this->paperless($this->documents($documents)))->getItemsV2('jamie')->getItems());
		self::assertCount(9, $this->widget($this->paperless())->getItemsV2('jamie', null, 9)->getItems());
	}

	/**
	 * A later page that fails ends the list; without the first one, the widget says that
	 * Paperless can't be reached, and rests for a minute.
	 */
	public function testAFailureEndsTheListOrSaysSo(): void {
		$first = $this->page([['id' => 412, 'title' => 'First page']], true);
		self::assertSame(['First page'], $this->titles($this->widget($this->paperless($first, new RuntimeException('Timeout')))));

		$this->cache->clear();
		$widget = $this->widget($this->paperless(new RuntimeException('Timeout')));
		self::assertSame(self::DOWN, $widget->getItemsV2('jamie')->getEmptyContentMessage());
		self::assertSame(self::DOWN, $widget->getItemsV2('jamie')->getEmptyContentMessage());
	}

	public function testSaysThatPaperlessCannotReadTheSearch(): void {
		$widget = $this->widget($this->paperless($this->answer(400, '{"query":["Invalid date value"]}')));

		self::assertSame('Paperless can\'t read your search.', $widget->getItemsV2('jamie')->getEmptyContentMessage());
	}

	/**
	 * The documents similar to one show only to a user whom that document shows to as well
	 * (#403): jamie may see 412, but not 389, which Paperless isn't even asked about further.
	 */
	public function testListsTheDocumentsLikeOneOnlyToAUserWhoMaySeeThatOne(): void {
		$this->file('/jamie/files/Paperless/Similar [P413].pdf');
		$source = static fn (int $id): array => [['id' => $id, 'owner' => null, 'tags' => []]];

		$this->preferences[self::SEARCH] = ['term' => 'like:412'];
		self::assertSame(['Similar'], $this->titles($this->widget($this->paperless($this->documents($source(412)), $this->documents([['id' => 413, 'title' => 'Similar']])))));
		self::assertSame(['id__in' => '412', 'page' => 1, 'page_size' => 1, 'fields' => 'id,owner,tags'], $this->requests[0][1]['query']);
		self::assertSame('412', $this->requests[1][1]['query']['more_like_id']);
		// In the order of Paperless, the most similar one first.
		self::assertArrayNotHasKey('ordering', $this->requests[1][1]['query']);

		$this->requests = [];
		$this->preferences[self::SEARCH] = ['term' => 'like:389'];
		self::assertSame(self::NOTHING, $this->widget($this->paperless($this->documents($source(389))))->getItemsV2('jamie')->getEmptyContentMessage());
		self::assertCount(1, $this->requests);

		self::assertSame(self::NOTHING, $this->widget($this->paperless($this->documents([])))->getItemsV2('jamie')->getEmptyContentMessage());
		self::assertSame(self::DOWN, $this->widget($this->paperless($this->answer(500, '')))->getItemsV2('jamie')->getEmptyContentMessage());

		$this->preferences[self::SEARCH] = ['term' => 'like:412'];
		$this->cache->clear();
		self::assertSame(self::NOTHING, $this->widget($this->paperless($this->documents($source(412)), $this->answer(403, 'Invalid more_like_id')))->getItemsV2('jamie')->getEmptyContentMessage());
	}

	/**
	 * Files of Nextcloud that fail are no failure of Paperless, and no sign that the search
	 * finds nothing.
	 */
	public function testSaysThatTheFilesFailed(): void {
		$message = 'Nextcloud could not read the files of the documents that your search finds.';
		$root = $this->createStub(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new RuntimeException('The storage fails.'));
		$logged = [];
		$logger = $this->createStub(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(static function (string $text, array $context) use (&$logged): void {
			$logged[] = [$text, $context];
		});

		self::assertSame($message, $this->widget($this->paperless($this->documents(self::DOCUMENTS)), root: $root, logger: $logger)->getItemsV2('jamie')->getEmptyContentMessage());
		self::assertSame([['The dashboard could not show the Paperless documents of a search ({errorType})', ['app' => AppConstants::APP_ID, 'errorType' => RuntimeException::class]]], $logged);

		// A single file that fails to answer costs its item, and an empty list says why.
		$file = $this->createStub(File::class);
		$file->method('getName')->willReturn('Electricity invoice [P412].pdf');
		$file->method('getOwner')->willThrowException(new RuntimeException('The storage fails.'));
		$folder = $this->createStub(Folder::class);
		$folder->method('search')->willReturn([$file]);
		$one = $this->createStub(IRootFolder::class);
		$one->method('getUserFolder')->willReturn($folder);
		$this->cache->clear();
		self::assertSame($message, $this->widget($this->paperless($this->documents(self::DOCUMENTS)), root: $one)->getItemsV2('jamie')->getEmptyContentMessage());
	}

	public function testLeadsToThePersonalSettingsWithoutASearch(): void {
		$button = $this->widget($this->paperless())->getWidgetButtons('jamie')[0];
		self::assertSame([WidgetButton::TYPE_SETUP, 'https://cloud.example.com/settings/user/paperless_unified_search', 'Change the search'], [$button->getType(), $button->getLink(), $button->getText()]);

		$this->preferences = [];
		$widget = $this->widget($this->paperless());
		self::assertSame('Choose a search', $widget->getWidgetButtons('jamie')[0]->getText());
		self::assertSame('Choose a search in the syntax of Paperless, such as tag:unpaid, and the documents that it finds show here.', $widget->getItemsV2('jamie')->getEmptyContentMessage());
		self::assertSame([], $widget->getItemsV2('jamie')->getItems());
		self::assertSame('', $widget->getItemsV2('nobody')->getEmptyContentMessage());
		self::assertSame([], $this->requests);
	}

	/**
	 * @return list<string>
	 */
	private function titles(SearchListWidget $widget, string $userId = 'jamie', int $limit = 7): array {
		return array_column($widget->getItemsV2($userId, null, $limit)->jsonSerialize()['items'], 'title');
	}

	/**
	 * @param list<array<string, mixed>> $documents
	 */
	private function page(array $documents, bool $more): IResponse {
		return $this->answer(200, (string)json_encode(['count' => 1000, 'next' => $more ? 'https://paperless.example.com/api/documents/?page=9' : null, 'results' => $documents]));
	}

	/**
	 * A clock that moves on by these seconds with every look at it.
	 */
	private function slowClock(int $step): ITimeFactory {
		$seconds = 1791500000;
		$clock = $this->createStub(ITimeFactory::class);
		$clock->method('now')->willReturnCallback(static function () use (&$seconds, $step): DateTimeImmutable {
			$now = new DateTimeImmutable('@' . $seconds);
			$seconds += $step;

			return $now;
		});

		return $clock;
	}

	/**
	 * @param class-string<SearchListWidget> $class
	 */
	private function widget(IClient $client, ?LoggerInterface $logger = null, ?IRootFolder $root = null, ?ITimeFactory $clock = null, ?string $userId = 'jamie', string $class = OwnSearchWidget::class): SearchListWidget {
		$accounts = $this->accounts('archive', 'jamie', 'dennis');
		$configService = $this->configService($accounts);
		$paperlessApi = $this->paperlessApi($configService, $client);
		$logger ??= $this->createStub(LoggerInterface::class);

		return new $class(
			$this->widgetTexts(),
			$this->widgetUrls(),
			$accounts,
			$this->session($userId),
			$configService,
			new DashboardSearches($configService, $this->userConfig()),
			new RecentDocuments($paperlessApi, $configService, $this->cacheFactory(), $logger),
			$paperlessApi,
			$this->widgetDocuments($paperlessApi, $configService, $accounts, $logger, $root),
			$this->widgetDates(),
			$logger,
			$this->userTags($paperlessApi, $configService, $this->cacheFactory()),
			$clock ?? $this->clock(),
		);
	}
}
