<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Listener;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Listener\LoadSidebarListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LoadSidebarListenerTest extends TestCase {
	use PageScripts;

	/**
	 * The event of Files, by its name, which every app with the sidebar dispatches.
	 */
	public function testTheListenerIsForTheEventThatLoadsTheSidebar(): void {
		self::assertSame('OCA\Files\Event\LoadSidebar', LoadSidebarListener::EVENT);
	}

	/**
	 * The tab and the dialog of the similar documents that it opens, also in an app whose page
	 * doesn't load the scripts of Files.
	 */
	public function testAUserOfASetUpSearchGetsTheTabAndTheDialog(): void {
		$this->listener()->handle(new Event());

		self::assertSame(['paperless_unified_search/js/files', 'paperless_unified_search/js/sidebar'], array_values(array_filter(
			self::initScripts(),
			static fn (string $script): bool => !str_contains($script, '/l10n/'),
		)));
		self::assertSame(['paperless_unified_search/files', 'paperless_unified_search/sidebar'], \OC_Util::$styles);
	}

	public function testAPageWithoutAUserGetsNothing(): void {
		$this->signedIn = false;

		$this->listener()->handle(new Event());

		self::assertSame([], self::initScripts());
	}

	/**
	 * Without the tab, the sidebar stays as it was; so it does while the search can find nothing.
	 */
	#[TestWith(['document_tab', false])]
	#[TestWith(['paperless_url', ''])]
	#[TestWith(['archive_owner', ''])]
	public function testATabThatIsOffOrCouldShowNothingAddsNothing(string $key, string|bool $value): void {
		$this->settings[AppConstants::APP_ID . '.' . $key] = $value;

		$this->listener()->handle(new Event());

		self::assertSame([], self::initScripts());
		self::assertSame([], \OC_Util::$styles);
	}

	private function listener(): LoadSidebarListener {
		return new LoadSidebarListener($this->configService(), $this->session());
	}
}
