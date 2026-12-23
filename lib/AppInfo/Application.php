<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\AppInfo;

use OCA\PaperlessUnifiedSearch\Dashboard\FifthSearchWidget;
use OCA\PaperlessUnifiedSearch\Dashboard\FourthSearchWidget;
use OCA\PaperlessUnifiedSearch\Dashboard\OwnSearchWidget;
use OCA\PaperlessUnifiedSearch\Dashboard\RecentDocumentsWidget;
use OCA\PaperlessUnifiedSearch\Dashboard\SecondSearchWidget;
use OCA\PaperlessUnifiedSearch\Dashboard\ThirdSearchWidget;
use OCA\PaperlessUnifiedSearch\Listener\LoadAdditionalScriptsListener;
use OCA\PaperlessUnifiedSearch\Listener\LoadSidebarListener;
use OCA\PaperlessUnifiedSearch\Notification\Notifier;
use OCA\PaperlessUnifiedSearch\Reference\PaperlessReferenceProvider;
use OCA\PaperlessUnifiedSearch\Search\PaperlessSearchProvider;
use OCA\PaperlessUnifiedSearch\SetupCheck\PaperlessSetupCheck;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

final class Application extends App implements IBootstrap {
	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct() {
		parent::__construct(AppConstants::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerSearchProvider(PaperlessSearchProvider::class);
		// "Paperless documents" in the smart picker, which searches through the provider above.
		$context->registerReferenceProvider(PaperlessReferenceProvider::class);
		// The state of the search in the overview of the administration settings.
		$context->registerSetupCheck(PaperlessSetupCheck::class);
		// "New in Paperless" on the dashboard, which offers itself only once the
		// app is set up: Nextcloud asks the widget, as it builds the dashboard.
		$context->registerDashboardWidget(RecentDocumentsWidget::class);
		// The searches of a user on their dashboard, such as their unpaid bills, each as a list:
		// as many as DashboardSearches::MOST.
		$context->registerDashboardWidget(OwnSearchWidget::class);
		$context->registerDashboardWidget(SecondSearchWidget::class);
		$context->registerDashboardWidget(ThirdSearchWidget::class);
		$context->registerDashboardWidget(FourthSearchWidget::class);
		$context->registerDashboardWidget(FifthSearchWidget::class);
		// The words of the notifications about new documents, which Nextcloud asks for as a
		// client fetches them, in the language of the user.
		$context->registerNotifierService(Notifier::class);
		// "Find similar documents in Paperless" in the menu of a file in Files, by the name of
		// the event of Files, which isn't part of the public API.
		$context->registerEventListener(LoadAdditionalScriptsListener::EVENT, LoadAdditionalScriptsListener::class);
		// The tab Paperless in the sidebar of a file, by the name of the event as well.
		$context->registerEventListener(LoadSidebarListener::EVENT, LoadSidebarListener::class);
	}

	public function boot(IBootContext $context): void {
	}
}
