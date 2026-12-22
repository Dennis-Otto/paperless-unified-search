<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use OCA\PaperlessUnifiedSearch\Service\LookupCache;
use OCA\PaperlessUnifiedSearch\Tests\Unit\MemoryCache;
use OCP\ICache;
use PHPUnit\Framework\TestCase;

/**
 * The cache of what the app looked up in Paperless: the distributed one of Nextcloud, and
 * the memory of the process only where that one keeps nothing.
 */
final class LookupCacheTest extends TestCase {
	private const NOW = 1794000000;

	private int $now = self::NOW;

	/**
	 * Where Nextcloud has a memory cache, the process remembers nothing on its own: what
	 * another process forgets there counts at once.
	 */
	public function testADistributedCacheThatKeepsItsValuesIsTheOnlyOne(): void {
		$distributed = new MemoryCache(fn (): int => $this->now);
		$cache = new LookupCache($distributed, fn (): int => $this->now);

		$cache->set('users', [5 => 'jamie'], 600);
		self::assertSame([5 => 'jamie'], $cache->get('users'));
		self::assertSame(['users' => [5 => 'jamie']], $distributed->values());

		$distributed->remove('users');
		self::assertNull($cache->get('users'));
	}

	/**
	 * Without a memory cache, Nextcloud hands out one that keeps nothing: the process then
	 * remembers each value for its time, and forgets it with remove().
	 */
	public function testTheProcessRemembersWhatNoCacheKeeps(): void {
		$cache = new LookupCache($this->createStub(ICache::class), fn (): int => $this->now);
		self::assertNull($cache->get('users'));

		$cache->set('users', [5 => 'jamie'], 600);
		$cache->set('resting', true, 60);
		self::assertSame([5 => 'jamie'], $cache->get('users'));

		$this->now += 59;
		self::assertTrue($cache->get('resting'));
		$this->now += 1;
		self::assertNull($cache->get('resting'));
		self::assertSame([5 => 'jamie'], $cache->get('users'));

		$cache->remove('users');
		self::assertNull($cache->get('users'));
	}

	/**
	 * Whether the distributed cache keeps its values shows with the first one: no further
	 * value costs another look, of which a page of results would need one for each name.
	 */
	public function testTheFirstValueTellsWhetherTheCacheKeepsAny(): void {
		$distributed = $this->createMock(ICache::class);
		$distributed->expects(self::exactly(3))->method('set');
		$distributed->expects(self::once())->method('get')->with('first')->willReturn('ACME Energy');
		$cache = new LookupCache($distributed);

		$cache->set('first', 'ACME Energy', 600);
		$cache->set('second', 'Harbor Mutual', 600);
		$cache->set('third', 'Example Bank', 600);
	}

	public function testTheClockOfPhpCountsByDefault(): void {
		$cache = new LookupCache($this->createStub(ICache::class));

		$cache->set('kept', 'jamie', 600);
		$cache->set('expired', 'sam', 0);

		self::assertSame('jamie', $cache->get('kept'));
		self::assertNull($cache->get('expired'));
	}
}
