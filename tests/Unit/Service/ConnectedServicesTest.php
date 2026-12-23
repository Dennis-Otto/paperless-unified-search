<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use OCA\PaperlessUnifiedSearch\Tests\Unit\NextcloudVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConnectedServicesTest extends TestCase {
	use NextcloudVersion;

	/**
	 * @return array<string, array{int, string}>
	 */
	public static function versions(): array {
		return [
			'Nextcloud 33' => [33, 'core: Search connected services'],
			'Nextcloud 34' => [34, 'core: Search connected services'],
			'Nextcloud 35' => [35, 'core: More from connected services'],
			'Nextcloud 36' => [36, 'core: More from connected services'],
		];
	}

	/**
	 * The settings said "Search connected services" in every Nextcloud, also in 35, whose
	 * search has a button of another name.
	 */
	#[DataProvider('versions')]
	public function testNamesWhatTheSearchOfThisNextcloudHas(int $major, string $label): void {
		self::assertSame($label, $this->connectedServices($major)->label());
	}
}
