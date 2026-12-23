<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Dashboard;

/**
 * The fourth of the searches of a user on their dashboard.
 */
final class FourthSearchWidget extends SearchListWidget {
	protected function place(): int {
		return 3;
	}
}
