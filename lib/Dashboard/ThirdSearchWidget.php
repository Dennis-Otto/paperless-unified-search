<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Dashboard;

/**
 * The third of the searches of a user on their dashboard.
 */
final class ThirdSearchWidget extends SearchListWidget {
	protected function place(): int {
		return 2;
	}
}
