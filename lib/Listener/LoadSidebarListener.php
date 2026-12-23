<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Listener;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use OCP\Util;

/**
 * Brings the tab Paperless into the sidebar of a file, wherever Nextcloud shows one: in Files,
 * and from Nextcloud 35 on in other apps too. js/sidebar.js registers the tab and shows the
 * document, and js/files.js has the dialog of the similar documents, which the tab opens.
 * Only for a user, while the search can find documents at all, as for the action of Files
 * (LoadAdditionalScriptsListener), and unless the administrators turned the tab off.
 *
 * @template-implements IEventListener<Event>
 */
final class LoadSidebarListener implements IEventListener {
	/** The event of Files, by its name, as LoadAdditionalScriptsListener::EVENT. */
	public const EVENT = 'OCA\Files\Event\LoadSidebar';

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private IUserSession $userSession,
	) {
	}

	public function handle(Event $event): void {
		if ($this->userSession->getUser() === null
			|| !$this->configService->isConfigured()
			|| $this->configService->getArchiveOwner() === ''
			|| !$this->configService->getDocumentTab()->shown) {
			return;
		}
		foreach (['files', 'sidebar'] as $script) {
			Util::addInitScript(AppConstants::APP_ID, $script);
			Util::addStyle(AppConstants::APP_ID, $script);
		}
	}
}
