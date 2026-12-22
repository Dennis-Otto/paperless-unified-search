<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use Closure;
use OCP\ICache;

/**
 * What the app looked up in Paperless, such as its users, its tags and the names of its
 * correspondents, in the distributed cache of Nextcloud, and in the memory of this process
 * where that cache keeps nothing: on a Nextcloud without a memory cache, and in cron and occ
 * where the web has APCu alone and apc.enable_cli is off. Otherwise every page of a search
 * and every user of the notifications would ask Paperless for the same list again.
 *
 * The memory forgets after the same time as the cache, since a process can live for hours,
 * as that of occ background-job:worker does.
 */
final class LookupCache {
	/** Whether the distributed cache keeps what it gets, null until the first value tells. */
	private ?bool $keeps = null;

	/** @var array<string, array{mixed, int}> the values of this process and the moments when they expire, by key */
	private array $values = [];

	/**
	 * @param ?Closure(): int $clock the seconds of now, null for those of PHP
	 */
	public function __construct(
		private ICache $cache,
		private ?Closure $clock = null,
	) {
	}

	/**
	 * The value of the key, or null for none.
	 */
	public function get(string $key): mixed {
		if (isset($this->values[$key])) {
			$kept = $this->values[$key];
			if ($this->now() < $kept[1]) {
				return $kept[0];
			}
			unset($this->values[$key]);
		}

		return $this->cache->get($key);
	}

	/**
	 * Keeps a value other than null for these seconds.
	 */
	public function set(string $key, mixed $value, int $ttl): void {
		$this->cache->set($key, $value, $ttl);
		$this->keeps ??= $this->cache->get($key) !== null;
		if (!$this->keeps) {
			$this->values[$key] = [$value, $this->now() + $ttl];
		}
	}

	public function remove(string $key): void {
		unset($this->values[$key]);
		$this->cache->remove($key);
	}

	private function now(): int {
		return $this->clock === null ? time() : ($this->clock)();
	}
}
