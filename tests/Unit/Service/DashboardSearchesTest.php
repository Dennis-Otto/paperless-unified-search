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

	public function testKeepsTheSearchOfAUserWhileThereIsOne(): void {
		$searches = $this->searches();
		self::assertSame(['term' => '', 'title' => ''], $searches->of('jamie')->jsonSerialize());

		$searches->choose('jamie', DashboardSearch::of('tag:unpaid', 'Unpaid bills'));
		self::assertSame(['term' => 'tag:unpaid', 'title' => 'Unpaid bills'], $this->preferences[self::KEY]);
		self::assertSame(['term' => 'tag:unpaid', 'title' => 'Unpaid bills'], $searches->of('jamie')->jsonSerialize());
		self::assertSame('', $searches->of('dennis')->term);

		$searches->choose('jamie', new DashboardSearch());
		self::assertSame([], $this->preferences);
	}

	/**
	 * Nextcloud loads a lazy value only when somebody asks for it, not with every page.
	 */
	public function testKeepsItAsALazyValue(): void {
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

	private function searches(): DashboardSearches {
		return new DashboardSearches($this->configService($this->accounts()), $this->userConfig());
	}
}
