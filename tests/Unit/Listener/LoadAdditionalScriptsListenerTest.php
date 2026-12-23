<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Listener;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Listener\LoadAdditionalScriptsListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

final class LoadAdditionalScriptsListenerTest extends TestCase {
	use PageScripts;

	/** The event of Files, by its name, which Application registers the listener for. */
	public function testTheListenerIsForTheEventOfFilesThatLoadsTheScriptsOfApps(): void {
		self::assertSame('OCA\Files\Event\LoadAdditionalScriptsEvent', LoadAdditionalScriptsListener::EVENT);
	}

	/** The translations come first, as the script translates its action when Files shows it. */
	public function testAUserOfASetUpSearchGetsTheScriptAndItsStyles(): void {
		$this->listener()->handle(new Event());

		self::assertSame(['paperless_unified_search/l10n/de', 'paperless_unified_search/js/files'], self::initScripts());
		self::assertSame(['paperless_unified_search/files'], \OC_Util::$styles);
	}

	/** A page without a user, such as a public share, gets nothing. */
	public function testAPageWithoutAUserGetsNothing(): void {
		$this->signedIn = false;

		$this->listener()->handle(new Event());

		self::assertSame([], self::initScripts());
		self::assertSame([], \OC_Util::$styles);
	}

	/**
	 * Without Paperless, its token or an archive account the search finds nothing, so Files
	 * offers nothing either.
	 */
	public function testASearchThatCanFindNothingAddsNothing(): void {
		foreach (['paperless_url', 'archive_owner'] as $key) {
			$saved = $this->settings[AppConstants::APP_ID . '.' . $key];
			$this->settings[AppConstants::APP_ID . '.' . $key] = '';

			$this->listener()->handle(new Event());

			$this->settings[AppConstants::APP_ID . '.' . $key] = $saved;
		}
		$this->storedToken = null;
		$this->listener()->handle(new Event());

		self::assertSame([], self::initScripts());
		self::assertSame([], \OC_Util::$styles);
	}

	/** The listener as Nextcloud builds it for a page of Files, with the settings as they are now. */
	private function listener(): LoadAdditionalScriptsListener {
		return new LoadAdditionalScriptsListener($this->configService(), $this->session());
	}
}
