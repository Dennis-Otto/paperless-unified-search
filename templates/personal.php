<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * @var array{connectedServices: string, syntaxHelp: string, alwaysSearchAllowed: bool, alwaysSearch: bool, trusted: bool, saveUrl: string, alertsAllowed: bool, everyDocument: bool, terms: string, mostTerms: int, alertsUrl: string, dashboardSearchAllowed: bool, dashboardSearches: list<array{term: string, title: string}>, dashboardUrl: string, tags: list<string>, seesAView: bool} $_
 */

use OCA\PaperlessUnifiedSearch\Model\DashboardSearch;
use OCA\PaperlessUnifiedSearch\Service\DashboardSearches;
use OCA\PaperlessUnifiedSearch\Service\SavedSearches;

script('paperless_unified_search', 'personal');
// The styles of the administration settings, whose classes this section shares.
style('paperless_unified_search', 'settings');

// A search is words, or a field of Paperless: how, the page Search of the documentation says.
$syntaxHelp = static function () use ($_, $l): void {
	?><a class="paperless-unified-search-link" href="<?php p($_['syntaxHelp']); ?>" target="_blank" rel="noreferrer noopener"><?php p($l->t('How to search in Paperless')); ?><span aria-hidden="true"> ↗</span></a><?php
};
?>

<div
	id="paperless-unified-search-personal"
	class="section paperless-unified-search-settings"
	data-connected-services="<?php p($_['connectedServices']); ?>"
	data-save-url="<?php p($_['saveUrl']); ?>"
	data-alerts-url="<?php p($_['alertsUrl']); ?>"
	data-dashboard-url="<?php p($_['dashboardUrl']); ?>">
	<h2><?php p($l->t('Paperless')); ?></h2>

	<?php if ($_['tags'] !== []) { ?>
		<p id="paperless-unified-search-personal-tags">
			<?php if ($_['seesAView']) { ?>
				<?php p($l->t('Your administrator lets you find only the documents with these tags or in these saved views of Paperless, once Paperless Sync has put them into your files: %s.', [implode(', ', $_['tags'])])); ?>
			<?php } else { ?>
				<?php p($l->t('Your administrator lets you find only the documents that have one of these tags in Paperless: %s.', [implode(', ', $_['tags'])])); ?>
			<?php } ?>
		</p>
	<?php } ?>

	<?php if ($_['alwaysSearchAllowed']) { ?>
		<?php print_unescaped($this->inc('always-search')); ?>
	<?php } ?>

	<?php if ($_['alertsAllowed']) { ?>
		<h3><?php p($l->t('Notify me about new documents')); ?></h3>

		<p class="settings-hint">
			<?php p($l->t('Nextcloud notifies you when Paperless adds a document that you ask for here, as soon as its file has arrived and you can open it. A document that you can’t open never reaches you.')); ?>
		</p>

		<div class="paperless-unified-search-option">
			<input
				id="paperless-unified-search-personal-every-document"
				type="checkbox"
				<?php if ($_['everyDocument']) {
					print_unescaped('checked');
				} ?>>
			<label for="paperless-unified-search-personal-every-document">
				<?php p($l->t('Every new document that I can open')); ?>
			</label>
		</div>

		<p>
			<label for="paperless-unified-search-personal-terms">
				<?php p($l->t('Or only those that these searches find, one per line')); ?>
			</label>
			<textarea
				id="paperless-unified-search-personal-terms"
				rows="4"
				spellcheck="false"
				aria-describedby="paperless-unified-search-personal-terms-hint"
				placeholder="<?php p($l->t('correspondent:"tax office"') . "\n" . $l->t('tag:unpaid')); ?>"
				<?php if ($_['everyDocument']) {
					print_unescaped('disabled');
				} ?>><?php p($_['terms']); ?></textarea>
		</p>

		<p id="paperless-unified-search-personal-terms-hint" class="settings-hint">
			<?php p($l->t('Up to %s searches, words or fields of Paperless as in the search of Nextcloud. They stay stored with your account, and a background job of this Nextcloud sends them to the Paperless server of this Nextcloud whenever it has added documents.', [$_['mostTerms']])); ?>
			<?php p($l->t('Saving sends each new search to that server once, too, so that Paperless says whether it can read it.')); ?>
				<?php $syntaxHelp(); ?>
		</p>

		<div class="paperless-unified-search-actions">
			<button id="paperless-unified-search-personal-alerts-save" type="button" class="primary">
				<?php p($l->t('Save')); ?>
			</button>
		</div>

		<p id="paperless-unified-search-personal-alerts-status" class="paperless-unified-search-status" role="status" aria-live="polite"></p>
	<?php } ?>

	<?php if ($_['dashboardSearchAllowed']) { ?>
		<h3><?php p($l->t('My Paperless searches on the dashboard')); ?></h3>

		<p id="paperless-unified-search-personal-dashboard-hint" class="settings-hint">
			<?php p($l->t('Lists on your dashboard with the documents that searches of yours find and that you can open, the latest first, such as your unpaid bills. Save up to %s searches here, then add each list to your dashboard with “Customize”.', [(string)DashboardSearches::MOST])); ?>
			<?php p($l->t('Your dashboard sends each search to the Paperless server of this Nextcloud whenever it shows its list, without “%s”.', [$_['connectedServices']])); ?>
		</p>

		<p id="paperless-unified-search-personal-dashboard-term-hint" class="settings-hint">
			<?php p($l->t('Words such as “electricity 2026”, or a field of Paperless such as tag:unpaid.')); ?>
			<?php $syntaxHelp(); ?>
		</p>

		<?php // Every list that a user can have is on the page, the unused ones hidden until personal.js shows them.
		for ($number = 1; $number <= DashboardSearches::MOST; $number++) {
			$list = 'paperless-unified-search-personal-dashboard-list-' . $number;
			$search = $_['dashboardSearches'][$number - 1] ?? ['term' => '', 'title' => '']; ?>
			<fieldset id="<?php p($list); ?>" class="paperless-unified-search-list"
				<?php if ($number > max(1, count($_['dashboardSearches']))) {
					print_unescaped('hidden');
				} ?>>
				<legend><?php p($l->t('List %s', [(string)$number])); ?></legend>
				<p>
					<label for="<?php p($list); ?>-term"><?php p($l->t('Search')); ?></label>
					<input
						id="<?php p($list); ?>-term"
						type="text"
						autocomplete="off"
						spellcheck="false"
						maxlength="<?php p((string)SavedSearches::LONGEST_TERM); ?>"
						aria-describedby="paperless-unified-search-personal-dashboard-hint paperless-unified-search-personal-dashboard-term-hint"
						placeholder="<?php p($l->t('tag:unpaid')); ?>"
						value="<?php p($search['term']); ?>">
				</p>
				<p>
					<label for="<?php p($list); ?>-title"><?php p($l->t('Title of the list')); ?></label>
					<input
						id="<?php p($list); ?>-title"
						type="text"
						autocomplete="off"
						maxlength="<?php p((string)DashboardSearch::LONGEST_TITLE); ?>"
						placeholder="<?php p($l->t('My Paperless search') . ($number === 1 ? '' : ' ' . $number)); ?>"
						value="<?php p($search['title']); ?>">
				</p>
				<p id="<?php p($list); ?>-finds" class="settings-hint" aria-live="polite"></p>
				<button id="<?php p($list); ?>-remove" type="button" <?php if (count($_['dashboardSearches']) < 2) {
					print_unescaped('hidden');
				} ?>>
					<?php p($l->t('Remove this list')); ?>
				</button>
			</fieldset>
		<?php } ?>

		<div class="paperless-unified-search-actions">
			<button id="paperless-unified-search-personal-dashboard-save" type="button" class="primary">
				<?php p($l->t('Save')); ?>
			</button>
			<button id="paperless-unified-search-personal-dashboard-add" type="button" <?php if (count($_['dashboardSearches']) >= DashboardSearches::MOST) {
				print_unescaped('hidden');
			} ?>>
				<?php p($l->t('Add a list')); ?>
			</button>
		</div>

		<p id="paperless-unified-search-personal-dashboard-status" class="paperless-unified-search-status" role="status" aria-live="polite"></p>
	<?php } ?>
</div>
