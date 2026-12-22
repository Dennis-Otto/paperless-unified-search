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
 * The search whose documents the dashboard of each user lists, as they chose it in their
 * personal settings: a preference of the user, stored only while there is one, which
 * Nextcloud removes with the account. Its term goes to Paperless without the switch Search
 * connected services, by the choice of the user, as with Always search my Paperless
 * documents, so the same option of the administrators allows both (decision 0008).
 */
final class DashboardSearches {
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

	public function of(string $userId): DashboardSearch {
		$stored = $this->userConfig->getValueArray($userId, AppConstants::APP_ID, self::PREFERENCE, lazy: true);

		return DashboardSearch::of($stored['term'] ?? null, $stored['title'] ?? null);
	}

	public function choose(string $userId, DashboardSearch $search): void {
		if ($search->term === '') {
			$this->userConfig->deleteUserConfig($userId, AppConstants::APP_ID, self::PREFERENCE);
		} else {
			$this->userConfig->setValueArray($userId, AppConstants::APP_ID, self::PREFERENCE, $search->jsonSerialize(), lazy: true);
		}
	}
}
