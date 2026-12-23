<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit;

use OCP\IL10N;

/**
 * A template of the app as Nextcloud renders it (lib/private/Template/Base.php): with $_, $l
 * and inc(), which gives a part of the page the parameters of the page and more.
 */
final class TemplatePage {
	/**
	 * @param array<string, mixed> $parameters
	 */
	public function __construct(
		private array $parameters,
		private IL10N $l10n,
	) {
	}

	/**
	 * @param array<string, mixed> $additional
	 */
	public function inc(string $file, array $additional = []): string {
		$_ = $additional + $this->parameters;
		$l = $this->l10n;
		ob_start();
		try {
			require __DIR__ . '/../../templates/' . $file . '.php';

			return (string)ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}
}
