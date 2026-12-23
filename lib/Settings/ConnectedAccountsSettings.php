<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Settings;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Service\AlwaysSearch;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\ConnectedServices;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Settings\ISettings;

/**
 * The choice to include Paperless in every search, once more on the page to which the search
 * of Nextcloud 35 leads: the gear beside its button "More from connected services" opens the
 * section connected-accounts of the personal settings, which Nextcloud itself leaves empty.
 * Someone whose search found nothing is one click away from it there. The app registers no
 * section of its own for it, so that the menu of the settings stays as it is; where an app
 * such as the integration of GitHub brings the section, the choice shows in it.
 */
final class ConnectedAccountsSettings implements ISettings {
	/** The section that the search of Nextcloud links, which several apps share. */
	private const SECTION = 'connected-accounts';

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private AlwaysSearch $alwaysSearch,
		private ConnectedServices $connectedServices,
		private IUserSession $userSession,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function getForm(): TemplateResponse {
		$userId = $this->userSession->getUser()?->getUID();

		return new TemplateResponse(AppConstants::APP_ID, 'connected-accounts', [
			'alwaysSearch' => $userId !== null && $this->alwaysSearch->isChosenBy($userId),
			'connectedServices' => $this->connectedServices->label(),
			'saveUrl' => $this->urlGenerator->linkToRoute(AppConstants::APP_ID . '.personalSettings.save'),
			'settingsUrl' => $this->urlGenerator->linkToRoute('settings.PersonalSettings.index', ['section' => AppConstants::APP_ID]),
		]);
	}

	/**
	 * Only where there is a choice: the search shows Paperless documents, the administrators
	 * let users choose, and don't include Paperless in every search anyway.
	 */
	public function getSection(): ?string {
		return $this->configService->isConfigured()
			&& $this->configService->getArchiveOwner() !== ''
			&& $this->configService->isPersonalAlwaysSearchAllowed()
			&& !$this->configService->isAlwaysSearchEnabled() ? self::SECTION : null;
	}

	public function getPriority(): int {
		return 50;
	}
}
