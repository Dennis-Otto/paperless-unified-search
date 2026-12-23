<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Settings;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Model\SearchEvent;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\ConnectedServices;
use OCA\PaperlessUnifiedSearch\Service\SearchDiagnostics;
use OCA\PaperlessUnifiedSearch\Service\SettingsMessages;
use OCA\PaperlessUnifiedSearch\Service\SettingsState;
use OCA\PaperlessUnifiedSearch\Service\TrustedMounts;
use OCA\PaperlessUnifiedSearch\Service\UserTags;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IDateTimeFormatter;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;

final class AdminSettings implements ISettings {
	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private IURLGenerator $urlGenerator,
		private SearchDiagnostics $diagnostics,
		private IDateTimeFormatter $dateTimeFormatter,
		private SettingsState $state,
		private ConnectedServices $connectedServices,
		private SettingsMessages $messages,
		private TrustedMounts $trustedMounts,
	) {
	}

	public function getForm(): TemplateResponse {
		$config = $this->configService->getPublicConfig();

		return new TemplateResponse(AppConstants::APP_ID, 'settings', [
			'config' => $config,
			// The state at a glance. The page asks Paperless itself once it has loaded.
			'state' => $this->state->get(false),
			'stateUrl' => $this->urlGenerator->linkToRoute(AppConstants::APP_ID . '.settings.state'),
			'usersUrl' => $this->urlGenerator->linkToRoute(AppConstants::APP_ID . '.settings.users'),
			'groupsUrl' => $this->urlGenerator->linkToRoute(AppConstants::APP_ID . '.settings.groups'),
			// What users select in the search of this Nextcloud to find Paperless documents.
			'connectedServices' => $this->connectedServices->label(),
			// What the account of the API token may do, as the last test found it.
			'tokenWarnings' => array_map($this->messages->forTokenWarning(...), $config->tokenWarnings),
			// The warning about the archives of Paperless Sync for each user, which the page
			// shows whenever they come up, also after a test of the connection.
			'perUserArchives' => $this->messages->forPerUserArchives(),
			'perUserArchivesHelp' => $this->messages->perUserArchivesHelp(),
			'saveUrl' => $this->urlGenerator->linkToRoute(AppConstants::APP_ID . '.settings.save'),
			'resetUrl' => $this->urlGenerator->linkToRoute(AppConstants::APP_ID . '.settings.reset'),
			'clearDiagnosticsUrl' => $this->urlGenerator->linkToRoute(AppConstants::APP_ID . '.settings.clearDiagnostics'),
			'tryUrl' => $this->urlGenerator->linkToRoute(AppConstants::APP_ID . '.settings.trySearch'),
			'accountUrl' => $this->urlGenerator->linkToRoute(AppConstants::APP_ID . '.settings.createAccount'),
			// The empty form starts with the Paperless of Paperless Sync.
			'syncUrl' => $config->url === '' ? $this->configService->getSyncUrl() : '',
			'syncAllowLocal' => $config->url === '' && $this->configService->isSyncLocalNetworkAllowed(),
			'history' => $this->getHistory(),
			'shares' => $this->state->shares(),
			// The Team folders and external storages whose files stand for documents too,
			// which occ changes (decision 0019).
			'trustedMounts' => $this->messages->forTrustedMounts($this->trustedMounts->names()),
			// The users whom Paperless Sync lets see only the documents with some tags or of some
			// saved views, which its own settings change (decisions 0015 and 0644).
			'userTags' => $this->userTags(),
		]);
	}

	public function getSection(): string {
		return AppConstants::APP_ID;
	}

	public function getPriority(): int {
		return 50;
	}

	/**
	 * The tags and the saved views of each user with a line in Paperless Sync, by their names.
	 *
	 * @return array<string, list<string>>
	 */
	private function userTags(): array {
		$lines = UserTags::parse($this->configService->getSyncUserTags());
		$viewNames = $this->configService->getSyncViewNames();

		return array_map(fn (array $names): array => $this->messages->forTagsAndViews($names, $viewNames), $lines);
	}

	/**
	 * The history of the diagnostics as the page shows it, with formatted times, or null
	 * when it holds no problem.
	 *
	 * @return ?array{since: string, failed: int, retried: int, lastFailure: string, recovery: string, events: list<array{time: string, kind: string, step: string, error: string, advice: string, durationMs: int}>}
	 */
	private function getHistory(): ?array {
		$history = $this->diagnostics->getHistory();
		if ($history === null || $history->events === []) {
			return null;
		}

		return [
			'since' => $this->formatTime($history->since),
			'failed' => $history->failed,
			'retried' => $history->retried,
			'lastFailure' => $history->lastFailureAt === null ? '' : $this->formatTime($history->lastFailureAt),
			'recovery' => $history->recoveredAt === null ? '' : $this->formatTime($history->recoveredAt),
			'events' => array_map(fn (SearchEvent $event): array => [
				'time' => $this->formatTime($event->time),
				'kind' => $event->kind,
				'step' => $event->step,
				'error' => $event->message === '' ? $event->error : $event->error . ': ' . $event->message,
				// What failed and what to do, in the language of the administrator, for the
				// cause of a request to Paperless; none for an error of the files or an
				// entry of before.
				'advice' => $event->reason === null ? '' : $this->messages->forCause($event->reason, $event->status),
				'durationMs' => $event->durationMs,
			], $history->events),
		];
	}

	private function formatTime(int $timestamp): string {
		return $this->dateTimeFormatter->formatDateTime($timestamp, 'short', 'medium');
	}
}
