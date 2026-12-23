<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Model\DashboardSearch;
use OCP\Config\IUserConfig;

/**
 * The searches whose documents the dashboard of each user lists, as they chose them in their
 * personal settings: a preference of the user, stored only while there is one, which
 * Nextcloud removes with the account. Their terms go to Paperless without the switch Search
 * connected services, by the choice of the user, as with Always search my Paperless
 * documents, so the same option of the administrators allows both (decision 0008).
 */
final class DashboardSearches {
	/** The most searches of a user, one for each class of SearchListWidget. */
	public const MOST = 5;

	/** The preference of a user, a lazy value: only the settings and the dashboard read it. */
	public const PREFERENCE = 'dashboard_search';

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private IUserConfig $userConfig,
	) {
	}

	public function areAllowed(): bool {
		return $this->configService->isPersonalAlwaysSearchAllowed();
	}

	/**
	 * The searches of the user in their order, at most MOST. The preference holds the first
	 * where it was while there could be only one, with its term and its title, and the others
	 * beside it in more.
	 *
	 * @return list<DashboardSearch> each with a term
	 */
	public function of(string $userId): array {
		$stored = $this->userConfig->getValueArray($userId, AppConstants::APP_ID, self::PREFERENCE, lazy: true);
		/** @psalm-suppress MixedAssignment The others are checked in searchesOf(). */
		$more = $stored['more'] ?? null;

		return array_slice(self::searchesOf([$stored, ...(is_array($more) ? $more : [])]), 0, self::MOST);
	}

	/**
	 * The searches with a term that a list holds, as the page sends them or as the preference
	 * stores them, each as an array with a term and a title.
	 *
	 * @param array<array-key, mixed> $entries
	 * @return list<DashboardSearch>
	 */
	public static function searchesOf(array $entries): array {
		$searches = [];
		/** @psalm-suppress MixedAssignment Each part is checked by DashboardSearch. */
		foreach ($entries as $entry) {
			$search = is_array($entry) ? DashboardSearch::of($entry['term'] ?? null, $entry['title'] ?? null) : new DashboardSearch();
			if ($search->term !== '') {
				$searches[] = $search;
			}
		}

		return $searches;
	}

	/**
	 * @param list<DashboardSearch> $searches as searchesOf() finds them, none to take them back
	 */
	public function choose(string $userId, array $searches): void {
		$stored = array_map(static fn (DashboardSearch $search): array => $search->jsonSerialize(), $searches);
		$first = array_shift($stored);
		if ($first === null) {
			$this->userConfig->deleteUserConfig($userId, AppConstants::APP_ID, self::PREFERENCE);
		} else {
			$this->userConfig->setValueArray($userId, AppConstants::APP_ID, self::PREFERENCE, $first + ($stored === [] ? [] : ['more' => $stored]), lazy: true);
		}
	}
}
