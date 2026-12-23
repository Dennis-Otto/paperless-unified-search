<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit;

use OCA\PaperlessUnifiedSearch\Service\ArchiveShares;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\SearchDiagnostics;
use OCA\PaperlessUnifiedSearch\Service\SettingsMessages;
use OCA\PaperlessUnifiedSearch\Service\SettingsState;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\Share\IManager;

/**
 * The state at a glance of an archive without a share, for the tests of the routes that build
 * the controller of the settings; SettingsStateTest has its own.
 */
trait SettingsStates {
	private function settingsState(ConfigService $configService, PaperlessApiService $paperlessApi, SearchDiagnostics $diagnostics, SettingsMessages $messages, IL10N $l10n): SettingsState {
		$formatter = $this->createStub(IDateTimeFormatter::class);
		$formatter->method('formatDateTime')->willReturn('then');

		return new SettingsState(
			$configService,
			$paperlessApi,
			$diagnostics,
			new ArchiveShares($this->createStub(IManager::class), $this->createStub(ITimeFactory::class), $l10n),
			$messages,
			$formatter,
			$l10n,
		);
	}
}
