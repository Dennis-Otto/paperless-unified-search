<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCP\L10N\IFactory;
use OCP\ServerVersion;

/**
 * What the user selects in the search of this Nextcloud so that it asks the connected
 * services, Paperless among them: a switch up to Nextcloud 34, a button below the results
 * from Nextcloud 35 on. The settings name it as the search does, in the words and the
 * translation of Nextcloud, so that nobody looks for a switch that their search doesn't have.
 */
final class ConnectedServices {
	/** The first Nextcloud whose search has the button. */
	private const BUTTON_SINCE = 35;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private IFactory $l10nFactory,
		private ServerVersion $serverVersion,
	) {
	}

	/**
	 * The label of the switch or the button, in the language of the user.
	 */
	public function label(): string {
		// Texts of Nextcloud, which its own catalogs translate.
		$core = $this->l10nFactory->get('core');

		return $this->serverVersion->getMajorVersion() >= self::BUTTON_SINCE
			? $core->t('More from connected services')
			: $core->t('Search connected services');
	}
}
