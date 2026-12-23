<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The choice of a user to include Paperless in every search of their own, for the section
 * Paperless and for the section of the connected accounts.
 *
 * @var array{trusted: bool, alwaysSearch: bool, connectedServices: string} $_
 */

// While the administrators trust Paperless, every search includes it, whatever the user chose.
$trusted = $_['trusted'];
?>
<?php if (!$trusted) { ?>
	<p class="settings-hint">
		<?php p($l->t('Nextcloud searches your Paperless documents only once you select “%s” in the search, on every page anew.', [$_['connectedServices']])); ?>
	</p>
<?php } ?>

<div class="paperless-unified-search-option">
	<input
		id="paperless-unified-search-personal-always-search"
		type="checkbox"
		aria-describedby="paperless-unified-search-personal-always-search-hint"
		<?php if ($trusted || $_['alwaysSearch']) {
			print_unescaped('checked');
		} ?>
		<?php if ($trusted) {
			print_unescaped('disabled');
		} ?>>
	<label for="paperless-unified-search-personal-always-search">
		<?php p($l->t('Always search my Paperless documents')); ?>
	</label>
	<p id="paperless-unified-search-personal-always-search-hint" class="settings-hint">
		<?php p($trusted
			? $l->t('Your administrator includes Paperless in every search of every user, so your searches always include it.')
			: $l->t('Every search of yours then includes Paperless by itself. The terms that you search for then go to the Paperless server of this Nextcloud, also when you look for something else, such as a file or a contact.')); ?>
	</p>
</div>

<p id="paperless-unified-search-personal-status" class="paperless-unified-search-status" role="status" aria-live="polite"></p>
