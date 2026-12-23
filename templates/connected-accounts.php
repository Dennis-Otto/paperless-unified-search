<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * @var array{alwaysSearch: bool, connectedServices: string, saveUrl: string, settingsUrl: string} $_
 */

script('paperless_unified_search', 'personal');
// The styles of the administration settings, whose classes this section shares.
style('paperless_unified_search', 'settings');
?>

<div
	id="paperless-unified-search-personal"
	class="section paperless-unified-search-settings"
	data-connected-services="<?php p($_['connectedServices']); ?>"
	data-save-url="<?php p($_['saveUrl']); ?>">
	<h2><?php p($l->t('Paperless')); ?></h2>

	<?php print_unescaped($this->inc('always-search', ['trusted' => false])); ?>

	<p>
		<a class="paperless-unified-search-link" href="<?php p($_['settingsUrl']); ?>"><?php p($l->t('More settings for Paperless')); ?></a>
	</p>
</div>
