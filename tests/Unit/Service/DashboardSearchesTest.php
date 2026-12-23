<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Model\DashboardSearch;
use OCA\PaperlessUnifiedSearch\Service\DashboardSearches;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppServices;
use OCA\PaperlessUnifiedSearch\Tests\Unit\UserPreferences;
use OCP\Config\IUserConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DashboardSearchesTest extends TestCase {
	use Accounts;
	use AppServices;
	use UserPreferences;

	private const KEY = 'jamie.' . AppConstants::APP_ID . '.dashboard_search';

	public function testKeepsTheSearchesOfAUserWhileThereIsOne(): void {
		$searches = $this->searches();
		self::assertSame([], $searches->of('jamie'));

		$searches->choose('jamie', [DashboardSearch::of('tag:unpaid', 'Unpaid bills')]);
		self::assertSame(['term' => 'tag:unpaid', 'title' => 'Unpaid bills'], $this->preferences[self::KEY]);
		self::assertSame([['tag:unpaid', 'Unpaid bills']], $this->shown($searches->of('jamie')));
		self::assertSame([], $searches->of('dennis'));

		$searches->choose('jamie', [DashboardSearch::of('tag:unpaid', 'Unpaid bills'), DashboardSearch::of('tax', ''), DashboardSearch::of('tag:inbox', 'New')]);
		self::assertSame([
			'term' => 'tag:unpaid',
			'title' => 'Unpaid bills',
			'more' => [['term' => 'tax', 'title' => ''], ['term' => 'tag:inbox', 'title' => 'New']],
		], $this->preferences[self::KEY]);
		self::assertSame([['tag:unpaid', 'Unpaid bills'], ['tax', ''], ['tag:inbox', 'New']], $this->shown($searches->of('jamie')));

		$searches->choose('jamie', []);
		self::assertSame([], $this->preferences);
	}

	/**
	 * What something else stored counts for nothing, and never for more lists than there are.
	 */
	public function testReadsOnlySearches(): void {
		$searches = $this->searches();
		$this->preferences[self::KEY] = ['term' => ' ', 'more' => [['title' => 'Without a search'], 'tax', ['term' => 'tax'], ['term' => 7]]];
		self::assertSame([['tax', '']], $this->shown($searches->of('jamie')));

		$this->preferences[self::KEY] = ['term' => 'tax', 'more' => 'tag:unpaid'];
		self::assertSame([['tax', '']], $this->shown($searches->of('jamie')));

		$this->preferences[self::KEY] = ['term' => '1', 'more' => array_map(static fn (int $number): array => ['term' => (string)$number], range(2, 9))];
		self::assertSame(['1', '2', '3', '4', '5'], array_column($this->shown($searches->of('jamie')), 0));
	}

	/**
	 * Nextcloud loads a lazy value only when somebody asks for it, not with every page.
	 */
	public function testKeepsThemAsALazyValue(): void {
		$config = $this->createMock(IUserConfig::class);
		$config->expects(self::once())->method('getValueArray')->with('jamie', AppConstants::APP_ID, 'dashboard_search', [], true)->willReturn(['term' => 'tax']);
		$config->expects(self::once())->method('setValueArray')->with('jamie', AppConstants::APP_ID, 'dashboard_search', ['term' => 'tax', 'title' => ''], true);
		$searches = new DashboardSearches($this->configService($this->accounts()), $config);

		$searches->choose('jamie', $searches->of('jamie'));
	}

	/**
	 * The same option as for Paperless in every search of a user: both send terms to
	 * Paperless without the switch of the search.
	 */
	public function testTheOptionForEverySearchAllowsIt(): void {
		self::assertTrue($this->searches()->areAllowed());

		$this->settings[AppConstants::APP_ID . '.personal_always_search'] = false;
		self::assertFalse($this->searches()->areAllowed());
	}

	/**
	 * @return array<string, array{mixed, mixed, string, string}>
	 */
	public static function entries(): array {
		return [
			'as typed' => ["  tag:unpaid \n type:bill ", " Unpaid\tbills ", 'tag:unpaid type:bill', 'Unpaid bills'],
			'without a title' => ['tag:unpaid', null, 'tag:unpaid', ''],
			'a title without a search' => ['  ', 'Unpaid bills', '', ''],
			'something else' => [['tag:unpaid'], 5, '', ''],
			'a long title' => ['tax', str_repeat('ü', 59) . ' more', 'tax', str_repeat('ü', 59)],
		];
	}

	#[DataProvider('entries')]
	public function testASearchIsOneLineWithAShortTitle(mixed $term, mixed $title, string $expectedTerm, string $expectedTitle): void {
		$search = DashboardSearch::of($term, $title);

		self::assertSame([$expectedTerm, $expectedTitle], [$search->term, $search->title]);
	}

	/**
	 * @param list<DashboardSearch> $searches
	 * @return list<array{string, string}>
	 */
	private function shown(array $searches): array {
		return array_map(static fn (DashboardSearch $search): array => [$search->term, $search->title], $searches);
	}

	private function searches(): DashboardSearches {
		return new DashboardSearches($this->configService($this->accounts()), $this->userConfig());
	}
}
