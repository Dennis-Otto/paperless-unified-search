<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCP\Files\Mount\IMountManager;
use Throwable;

/**
 * The trusted Team folders and external storages (decision 0019) that the archive account
 * sees nothing of: mostly a mistyped ID, for which the search would find nothing without a
 * word, or a mount that nobody gave the archive account, whose new documents then bring no
 * notification. Nextcloud tells it through the mounts of the account alone, whichever app
 * makes them, so the app needs none of the tables of those apps.
 */
final class UnseenMounts {
	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private TrustedMounts $trustedMounts,
		private IMountManager $mountManager,
	) {
	}

	/**
	 * What occ says about them, or null when the archive account sees every trusted mount,
	 * when there is no such account, or when its mounts can't be told, as while an external
	 * storage is broken.
	 */
	public function warning(string $archiveOwner): ?string {
		$names = $this->trustedMounts->names();
		if ($names === [] || $archiveOwner === '') {
			return null;
		}

		try {
			$seen = array_map(TrustedMounts::nameOf(...), $this->mountManager->findIn('/' . $archiveOwner . '/files/'));
		} catch (Throwable) {
			return null;
		}
		$unseen = array_diff($names, $seen);

		return $unseen === [] ? null : sprintf(
			'The archive account %s sees nothing of %s. Check the ID with occ groupfolders:list or occ files_external:list; when it is right, let the archive account see the mount as well, or its new documents bring no notification.',
			$archiveOwner,
			implode(', ', $unseen),
		);
	}
}
