<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * @var array{state: array{connection: array{level: string, text: string}, archive: array{level: string, text: string}, searches: ?array{level: string, text: string}}, stateUrl: string, usersUrl: string, groupsUrl: string, connectedServices: string, config: \OCA\PaperlessUnifiedSearch\Model\PublicConfig, tokenWarnings: list<string>, perUserArchives: string, perUserArchivesHelp: string, saveUrl: string, resetUrl: string, clearDiagnosticsUrl: string, tryUrl: string, accountUrl: string, syncUrl: string, syncAllowLocal: bool, history: ?array{since: string, failed: int, retried: int, lastFailure: string, recovery: string, events: list<array{time: string, kind: string, step: string, error: string, advice: string, durationMs: int}>}, shares: ?array{summary: string, warnings: list<string>}, trustedMounts: ?string, userTags: array<string, list<string>>} $_
 */

script('paperless_unified_search', 'settings');
style('paperless_unified_search', 'settings');

$config = $_['config'];
$history = $_['history'];
$shares = $_['shares'];
// The archive account in use: the one of the settings, or else that of Paperless Sync.
$archiveAccount = $config->archiveOwner !== '' ? $config->archiveOwner : $config->syncAccount;
// The warning that Paperless Sync gives each user an archive of their own, with a link to
// what to do, below the archive account and with the result of Try a search.
$perUserArchives = static function () use ($_, $l): void {
	?><span><?php p($_['perUserArchives']); ?> <a href="<?php p($_['perUserArchivesHelp']); ?>" target="_blank" rel="noreferrer noopener"><?php p($l->t('What you can do')); ?><span aria-hidden="true"> ↗</span></a></span><?php
};
// The parts of the state at a glance, each with a link to where the page has more of it.
$stateLinks = ['connection' => 'connection-heading', 'archive' => 'archive-heading', 'searches' => 'diagnostics-heading'];
?>

<div
	id="paperless-unified-search-settings"
	class="section paperless-unified-search-settings"
	data-save-url="<?php p($_['saveUrl']); ?>"
	data-reset-url="<?php p($_['resetUrl']); ?>"
	data-clear-diagnostics-url="<?php p($_['clearDiagnosticsUrl']); ?>"
	data-try-url="<?php p($_['tryUrl']); ?>"
	data-state-url="<?php p($_['stateUrl']); ?>"
	data-users-url="<?php p($_['usersUrl']); ?>"
	data-groups-url="<?php p($_['groupsUrl']); ?>"
	data-account-url="<?php p($_['accountUrl']); ?>"
	data-sync-url="<?php p($_['syncUrl']); ?>"
	data-sync-allow-local="<?php p($_['syncAllowLocal'] ? 'true' : 'false'); ?>"
	data-token-configured="<?php p($config->tokenConfigured ? 'true' : 'false'); ?>">
	<h2><?php p($l->t('Paperless Unified Search')); ?></h2>

	<p class="settings-hint">
		<?php p($l->t('Use Paperless-ngx OCR and full-text search from Nextcloud. Results open the matching synchronized file in Nextcloud.')); ?>
	</p>

	<section aria-labelledby="paperless-unified-search-state-heading" class="paperless-unified-search-state">
		<h3 id="paperless-unified-search-state-heading"><?php p($l->t('At a glance')); ?></h3>
		<ul>
			<?php foreach ($_['state'] as $name => $part) { ?>
				<li id="paperless-unified-search-state-<?php p($name); ?>" class="paperless-unified-search-state__part paperless-unified-search-state__part--<?php p($part['level'] ?? 'pending'); ?>"<?php if ($part === null) {
					print_unescaped(' hidden');
				} ?>>
					<a href="#paperless-unified-search-<?php p($stateLinks[$name]); ?>"><?php p(match ($name) {
						'connection' => $l->t('Paperless'),
						'archive' => $l->t('Archive'),
						'searches' => $l->t('Searches'),
					}); ?></a>
					<span id="paperless-unified-search-state-<?php p($name); ?>-text" <?php if ($name === 'connection') {
						print_unescaped('role="status"');
					} ?>><?php p($part['text'] ?? ''); ?></span>
				</li>
			<?php } ?>
		</ul>
	</section>

	<form id="paperless-unified-search-form">
		<section aria-labelledby="paperless-unified-search-connection-heading" class="paperless-unified-search-group">
			<h3 id="paperless-unified-search-connection-heading" tabindex="-1"><?php p($l->t('Connection to Paperless')); ?></h3>
			<p>
				<label for="paperless-unified-search-url"><?php p($l->t('Paperless URL')); ?></label>
				<input
					id="paperless-unified-search-url"
					name="url"
					type="url"
					value="<?php p($config->url); ?>"
					placeholder="https://paperless.example.com"
					aria-describedby="paperless-unified-search-url-error"
					required>
			</p>
			<p id="paperless-unified-search-url-error" class="paperless-unified-search-warning paperless-unified-search-field-error"></p>

			<div class="paperless-unified-search-option">
				<input
					id="paperless-unified-search-allow-local"
					name="allowLocal"
					type="checkbox"
					aria-describedby="paperless-unified-search-allow-local-error paperless-unified-search-allow-local-hint"
					<?php if ($config->allowLocal) {
						print_unescaped('checked');
					} ?>>
				<label for="paperless-unified-search-allow-local">
					<?php p($l->t('Paperless runs in my local network')); ?>
				</label>
				<p id="paperless-unified-search-allow-local-hint" class="settings-hint">
					<?php p($l->t('Select this when Nextcloud reaches Paperless at an address of your local network or by the name of its Docker service, such as http://192.168.1.20:8000 or http://paperless:8000. It allows this one address, without redirects; every other app keeps Nextcloud\'s protection.')); ?>
				</p>
			</div>
			<p id="paperless-unified-search-allow-local-error" class="paperless-unified-search-warning paperless-unified-search-field-error"></p>

			<p>
				<label for="paperless-unified-search-token"><?php p($l->t('Paperless API token')); ?></label>
				<input
					id="paperless-unified-search-token"
					name="token"
					type="password"
					autocomplete="new-password"
					aria-describedby="paperless-unified-search-token-error paperless-unified-search-token-unreadable paperless-unified-search-token-warnings paperless-unified-search-token-hint"
					placeholder="<?php p($config->tokenConfigured ? $l->t('Configured — leave blank to keep it') : $l->t('Required')); ?>"
					<?php if (!$config->tokenConfigured) {
						print_unescaped('required');
					} ?>>
			</p>

			<p id="paperless-unified-search-token-error" class="paperless-unified-search-warning paperless-unified-search-field-error"></p>

			<p id="paperless-unified-search-token-unreadable" class="paperless-unified-search-warning"><?php if ($config->tokenUnreadable) {
				p($l->t('The stored API token can\'t be decrypted, for example because the secret in config.php changed. Enter it again.'));
			} ?></p>

			<p id="paperless-unified-search-token-warnings" class="paperless-unified-search-warning"><?php p(implode(' ', $_['tokenWarnings'])); ?></p>

			<p id="paperless-unified-search-token-hint" class="settings-hint">
				<?php p($l->t('Use a dedicated, read-only Paperless account. The token is encrypted by Nextcloud and is never returned to the browser. It is only sent to the server it was saved for, so another server needs it entered again.')); ?>
			</p>

			<?php /* With the token of a superuser, which serves these requests alone (decision 0012). */ ?>
			<details id="paperless-unified-search-account" class="paperless-unified-search-account">
				<summary><?php p($l->t('No token yet? Create the search account in Paperless')); ?></summary>
				<p id="paperless-unified-search-account-hint" class="settings-hint">
					<?php p($l->t('Creates the user %s in Paperless, which is neither Superuser nor Admin and may only view documents, correspondents, document types, tags, notes, users and its UI settings, and saves the settings with its token. The token of a superuser that you enter here only sets up the account: it is neither stored nor logged.', [\OCA\PaperlessUnifiedSearch\Service\SearchAccountSetup::USERNAME])); ?>
				</p>
				<p>
					<label for="paperless-unified-search-superuser-token"><?php p($l->t('API token of a superuser of Paperless')); ?></label>
					<input
						id="paperless-unified-search-superuser-token"
						type="password"
						autocomplete="off"
						aria-describedby="paperless-unified-search-superuser-token-error paperless-unified-search-account-hint">
				</p>
				<p id="paperless-unified-search-superuser-token-error" class="paperless-unified-search-warning paperless-unified-search-field-error"></p>
				<div class="paperless-unified-search-option">
					<input
						id="paperless-unified-search-view-new"
						type="checkbox"
						aria-describedby="paperless-unified-search-view-new-hint"
						checked>
					<label for="paperless-unified-search-view-new">
						<?php p($l->t('Let it view each new document')); ?>
					</label>
					<p id="paperless-unified-search-view-new-hint" class="settings-hint">
						<?php p($l->t('Adds the workflow “%s” to Paperless: when Paperless adds a document, it assigns the account the permission to view it.', [\OCA\PaperlessUnifiedSearch\Service\SearchAccountSetup::WORKFLOW])); ?>
					</p>
				</div>
				<div class="paperless-unified-search-option">
					<input
						id="paperless-unified-search-view-existing"
						type="checkbox"
						aria-describedby="paperless-unified-search-view-existing-hint"
						checked>
					<label for="paperless-unified-search-view-existing">
						<?php p($l->t('Let it view what Paperless has')); ?>
					</label>
					<p id="paperless-unified-search-view-existing-hint" class="settings-hint">
						<?php p($l->t('Adds the account to the permission to view of every document, correspondent, document type and tag that Paperless has. Everyone who may view or change them keeps it.')); ?>
					</p>
				</div>
				<div class="paperless-unified-search-actions">
					<button id="paperless-unified-search-create-account" type="button">
						<?php p($l->t('Create the search account and save')); ?>
					</button>
				</div>
			</details>

			<div class="paperless-unified-search-actions">
				<button id="paperless-unified-search-reset" type="button" <?php if (!$config->tokenConfigured && $config->url === '') {
					print_unescaped('disabled');
				} ?>>
					<?php p($l->t('Disconnect')); ?>
				</button>
			</div>
		</section>

		<section aria-labelledby="paperless-unified-search-archive-heading" class="paperless-unified-search-group">
			<h3 id="paperless-unified-search-archive-heading" tabindex="-1"><?php p($l->t('Archive in Nextcloud')); ?></h3>
			<p>
				<label for="paperless-unified-search-archive-owner"><?php p($l->t('Archive account')); ?></label>
				<input
					id="paperless-unified-search-archive-owner"
					name="archiveOwner"
					type="text"
					list="paperless-unified-search-archive-owner-users"
					autocomplete="off"
					value="<?php p($config->archiveOwner); ?>"
					aria-describedby="paperless-unified-search-archive-owner-error paperless-unified-search-archive-owner-missing paperless-unified-search-per-user-archives paperless-unified-search-archive-owner-hint"
					placeholder="<?php p($config->syncAccount !== '' ? $l->t('Paperless Sync: %s — leave blank to use it', [$config->syncAccount]) : $l->t('User ID of the account that owns the synchronized files')); ?>">
			</p>
			<datalist id="paperless-unified-search-archive-owner-users"></datalist>

			<p id="paperless-unified-search-archive-owner-error" class="paperless-unified-search-warning paperless-unified-search-field-error"></p>

			<p id="paperless-unified-search-archive-owner-missing" class="paperless-unified-search-warning"><?php if ($config->archiveOwnerMissing) {
				p($l->t('The archive account %s does not exist.', [$archiveAccount]));
			} ?></p>

			<p id="paperless-unified-search-per-user-archives" class="paperless-unified-search-warning"><?php if ($config->perUserArchives) {
				$perUserArchives();
			} ?></p>
			<template id="paperless-unified-search-per-user-archives-text"><?php $perUserArchives(); ?></template>

			<p id="paperless-unified-search-archive-owner-hint" class="settings-hint">
				<?php p($l->t('The Nextcloud account that owns the files of the Paperless documents. Users find the documents whose files it shares with them: share them read-only. Without an archive account, the search shows no Paperless documents.')); ?>
			</p>

			<details class="paperless-unified-search-more">
				<summary><?php p($l->t('How a file stands for a document')); ?></summary>
				<p class="settings-hint">
					<?php p($l->t('A Paperless document is shown only when the user can open a file whose name contains its unique marker, for example [P123], and that belongs to the archive account or, when Paperless Sync puts the documents of each user into their own files, to the document\'s owner.')); ?>
				</p>
			</details>

			<div id="paperless-unified-search-shares" class="paperless-unified-search-shares"<?php if ($shares === null) {
				print_unescaped(' hidden');
			} ?>>
				<p id="paperless-unified-search-shares-summary"><?php p($shares['summary'] ?? ''); ?></p>
				<ul id="paperless-unified-search-shares-warnings" class="paperless-unified-search-shares-warnings">
					<?php foreach ($shares['warnings'] ?? [] as $warning) { ?>
						<li class="paperless-unified-search-warning"><?php p($warning); ?></li>
					<?php } ?>
				</ul>
			</div>

			<?php if ($_['trustedMounts'] !== null) { ?>
				<p id="paperless-unified-search-trusted-mounts" class="paperless-unified-search-shares"><?php p($_['trustedMounts']); ?></p>
			<?php } ?>

			<?php if ($_['userTags'] !== []) { ?>
				<div id="paperless-unified-search-user-tags" class="paperless-unified-search-shares">
					<p><?php p($l->t('Paperless Sync lets these users see only the documents with one of their tags or in one of their saved views of Paperless, and the search shows them no other. Change them in the setting "Tags that a user may see" of Paperless Sync.')); ?></p>
					<ul class="paperless-unified-search-user-tags">
						<?php foreach ($_['userTags'] as $user => $tags) { ?>
							<li><strong><?php p((string)$user); ?></strong>: <?php p(implode(', ', $tags)); ?></li>
						<?php } ?>
					</ul>
				</div>
			<?php } ?>
		</section>

		<section aria-labelledby="paperless-unified-search-users-heading" class="paperless-unified-search-group">
			<h3 id="paperless-unified-search-users-heading" tabindex="-1"><?php p($l->t('What users can do')); ?></h3>
			<p class="settings-hint">
				<?php p($l->t('By default, the search of Nextcloud asks Paperless only once a user selects “%s” in it, on every page anew: someone who doesn\'t know that finds no Paperless documents.', [$_['connectedServices']])); ?>
			</p>

			<div class="paperless-unified-search-option">
				<input
					id="paperless-unified-search-users-always-search"
					name="personalAlwaysSearch"
					type="checkbox"
					aria-describedby="paperless-unified-search-users-always-search-hint"
					<?php if ($config->personalAlwaysSearch) {
						print_unescaped('checked');
					} ?>>
				<label for="paperless-unified-search-users-always-search">
					<?php p($l->t('Let users include Paperless in all their searches')); ?>
				</label>
				<p id="paperless-unified-search-users-always-search-hint" class="settings-hint">
					<?php p($l->t('Each user can then choose in their personal settings, in the section Paperless, that every search of their own includes Paperless by itself. Turned off, the personal settings don’t offer it and the search ignores what users chose.')); ?>
					<?php p($l->t('The same goes for a search of their own whose documents their dashboard lists.')); ?>
				</p>
			</div>

			<div class="paperless-unified-search-option">
				<input
					id="paperless-unified-search-new-document-alerts"
					name="newDocumentAlerts"
					type="checkbox"
					aria-describedby="paperless-unified-search-new-document-alerts-hint"
					<?php if ($config->newDocumentAlerts) {
						print_unescaped('checked');
					} ?>>
				<label for="paperless-unified-search-new-document-alerts">
					<?php p($l->t('Let users ask for notifications about new documents')); ?>
				</label>
				<p id="paperless-unified-search-new-document-alerts-hint" class="settings-hint">
					<?php p($l->t('Each user can then save searches in their personal settings, in the section Paperless, and be notified about the new documents that they find and that the user can open. A background job asks Paperless for new documents every five minutes, and looks through the files of those users while documents wait for their files. Until you choose, this is on only where Nextcloud has a memory cache.')); ?>
				</p>
			</div>

			<div class="paperless-unified-search-option">
				<input
					id="paperless-unified-search-always-search"
					name="alwaysSearch"
					type="checkbox"
					aria-describedby="paperless-unified-search-always-search-hint"
					<?php if ($config->alwaysSearch) {
						print_unescaped('checked');
					} ?>>
				<label for="paperless-unified-search-always-search">
					<?php p($l->t('Always include Paperless in global search')); ?>
				</label>
				<p id="paperless-unified-search-always-search-hint" class="settings-hint">
					<?php p($l->t('Every search term of every user then goes to Paperless by itself, without “%s”, also when they look for a file or a contact. Turn it on for a Paperless server that you trust. Users reload Nextcloud once after a change.', [$_['connectedServices']])); ?>
				</p>
			</div>
		</section>

		<section aria-labelledby="paperless-unified-search-document-tab-heading" class="paperless-unified-search-group">
			<h3 id="paperless-unified-search-document-tab-heading" tabindex="-1"><?php p($l->t('Tab in the sidebar of Files')); ?></h3>
			<p class="settings-hint">
				<?php p($l->t('Whoever opens the details of a file that stands for a Paperless document sees there what Paperless knows about it, by the same rules as in the search. A file that only has a number such as [P123] in its name shows nothing.')); ?>
			</p>

			<div class="paperless-unified-search-option">
				<input
					id="paperless-unified-search-document-tab"
					name="documentTab"
					type="checkbox"
					aria-describedby="paperless-unified-search-document-tab-hint"
					<?php if ($config->documentTab->shown) {
						print_unescaped('checked');
					} ?>>
				<label for="paperless-unified-search-document-tab">
					<?php p($l->t('Show the tab Paperless in the sidebar of Files')); ?>
				</label>
				<p id="paperless-unified-search-document-tab-hint" class="settings-hint">
					<?php p($l->t('It shows what a result of the search shows: the title, the date, the correspondent and the type of the document. From there, users also find similar documents.')); ?>
				</p>
			</div>

			<div class="paperless-unified-search-option">
				<input
					id="paperless-unified-search-document-tab-complete"
					name="documentTabComplete"
					type="checkbox"
					aria-describedby="paperless-unified-search-document-tab-complete-hint"
					<?php if ($config->documentTab->complete) {
						print_unescaped('checked');
					} ?>>
				<label for="paperless-unified-search-document-tab-complete">
					<?php p($l->t('Also show the tags, the archive serial number and the custom fields there')); ?>
				</label>
				<p id="paperless-unified-search-document-tab-complete-hint" class="settings-hint">
					<?php p($l->t('Everybody who can open the file then sees them, also someone with whom only this one file is shared.')); ?>
					<?php p($l->t('For the custom fields, the account of the API token needs the permission View for Custom Fields in Paperless. The test of the connection says when it lacks it, and a search account that you create while this is selected gets it.')); ?>
				</p>
			</div>

			<div class="paperless-unified-search-option">
				<input
					id="paperless-unified-search-document-tab-notes"
					name="documentTabNotes"
					type="checkbox"
					aria-describedby="paperless-unified-search-document-tab-notes-hint"
					<?php if ($config->documentTab->notes) {
						print_unescaped('checked');
					} ?>>
				<label for="paperless-unified-search-document-tab-notes">
					<?php p($l->t('Also show the notes of the document there')); ?>
				</label>
				<p id="paperless-unified-search-document-tab-notes-hint" class="settings-hint">
					<?php p($l->t('Everybody who can open the file then reads them, with their dates, and with their authors where the account of the API token may view users in Paperless. Notes are written for those with an account there, so ask them before you turn this on.')); ?>
				</p>
			</div>
		</section>

		<section aria-labelledby="paperless-unified-search-links-heading" class="paperless-unified-search-group">
			<h3 id="paperless-unified-search-links-heading" tabindex="-1"><?php p($l->t('Links to documents in Paperless')); ?></h3>
			<p>
				<label for="paperless-unified-search-public-url"><?php p($l->t('Address of Paperless in the browser')); ?></label>
				<input
					id="paperless-unified-search-public-url"
					name="publicUrl"
					type="url"
					value="<?php p($config->documentTab->publicUrl); ?>"
					placeholder="https://paperless.example.com"
					aria-describedby="paperless-unified-search-public-url-error paperless-unified-search-public-url-hint">
			</p>
			<p id="paperless-unified-search-public-url-error" class="paperless-unified-search-warning paperless-unified-search-field-error"></p>
			<p id="paperless-unified-search-public-url-hint" class="settings-hint">
				<?php p($l->t('With this address, the tab in the sidebar of Files has a link that opens the document in Paperless. And the preview of a link to a document in Paperless, such as in a conversation of Talk or a note, shows its file to everyone who can open it, with the title, the date, the correspondent and the type. Everyone else sees the link as before. Leave it blank for neither.')); ?>
			</p>

			<p>
				<label for="paperless-unified-search-link-group"><?php p($l->t('Group that gets the link in the tab')); ?></label>
				<input
					id="paperless-unified-search-link-group"
					name="linkGroup"
					type="text"
					list="paperless-unified-search-link-group-groups"
					autocomplete="off"
					value="<?php p($config->documentTab->linkGroup); ?>"
					placeholder="<?php p($l->t('Every user')); ?>"
					aria-describedby="paperless-unified-search-link-group-error paperless-unified-search-link-group-hint">
			</p>
			<datalist id="paperless-unified-search-link-group-groups"></datalist>
			<p id="paperless-unified-search-link-group-error" class="paperless-unified-search-warning paperless-unified-search-field-error"></p>
			<p id="paperless-unified-search-link-group-hint" class="settings-hint">
				<?php p($l->t('The ID of a group whose members have an account in Paperless: everyone else would only reach its login page. Leave it blank to give every user the link.')); ?>
			</p>
		</section>

		<?php /* In view however far the page is scrolled, with the result of the last action: a new installation needs only the first two parts. */ ?>
		<div class="paperless-unified-search-save-bar">
			<button id="paperless-unified-search-save" type="submit" class="primary">
				<?php p($l->t('Test connection and save')); ?>
			</button>
			<p id="paperless-unified-search-status" class="paperless-unified-search-status" role="status" aria-live="polite"></p>
		</div>
	</form>

	<section aria-labelledby="paperless-unified-search-try-heading" class="paperless-unified-search-try">
		<h3 id="paperless-unified-search-try-heading" tabindex="-1"><?php p($l->t('Try a search')); ?></h3>
		<p id="paperless-unified-search-try-hint" class="settings-hint">
			<?php p($l->t('See which Paperless documents a user finds for a term, and why the others don\'t show to them. The answer lists the first %s documents that Paperless ranks for the term, by their titles and tags, without their content. The audit log of Nextcloud records who tried a search as whom.', [(string)\OCA\PaperlessUnifiedSearch\Controller\SettingsController::TRY_LIMIT])); ?>
			<?php p($l->t('To ask about one document alone, enter the marker in the name of its file, such as [P123].')); ?>
		</p>
		<form id="paperless-unified-search-try-form">
			<p>
				<label for="paperless-unified-search-try-term"><?php p($l->t('Search term')); ?></label>
				<input
					id="paperless-unified-search-try-term"
					name="term"
					type="search"
					autocomplete="off"
					aria-describedby="paperless-unified-search-try-hint"
					required>
			</p>
			<p>
				<label for="paperless-unified-search-try-user"><?php p($l->t('Search as the user')); ?></label>
				<input
					id="paperless-unified-search-try-user"
					name="user"
					type="text"
					list="paperless-unified-search-try-user-users"
					autocomplete="off"
					placeholder="<?php p($l->t('User ID')); ?>"
					required>
			</p>
			<datalist id="paperless-unified-search-try-user-users"></datalist>
			<div class="paperless-unified-search-actions">
				<button id="paperless-unified-search-try" type="submit">
					<?php p($l->t('Try a search')); ?>
				</button>
			</div>
		</form>
		<p id="paperless-unified-search-try-status" class="paperless-unified-search-status" role="status" aria-live="polite"></p>
		<div id="paperless-unified-search-try-result"></div>
		<details id="paperless-unified-search-try-reasons" class="paperless-unified-search-more">
			<summary><?php p($l->t('Why a document doesn\'t show')); ?></summary>
			<ul class="paperless-unified-search-reasons">
				<li data-verdict="writable"><?php p($l->t('Shared with write permission: the user may change the file of the archive account, or add files to its folder, so its name proves nothing. Share it read-only with the user.')); ?></li>
				<li data-verdict="writable_mount"><?php p($l->t('Writable in a trusted folder: the file lies in a Team folder or an external storage that the administrator trusts with the archive, but the user may change it there, or add files to its folder, so its name proves nothing. Let the user only read the folder.')); ?></li>
				<li data-verdict="not_shared"><?php p($l->t('Not shared: the archive account has the file of the document, but hasn\'t shared it with the user. Share the file, or a folder that holds it, read-only with the user.')); ?></li>
				<li data-verdict="not_owned"><?php p($l->t('Not a file of the archive account: the user sees a file with the marker of the document, but only the files of the archive account stand for documents, and, when Paperless Sync puts the documents of each user into their own files, those of each document\'s owner.')); ?></li>
				<li data-verdict="other_owner"><?php p($l->t('Owned in Paperless by another user: Paperless Sync puts the documents of each user into their own files, and the user sees a file with the marker of the document that belongs to someone else than its owner in Paperless. Only the files of its owner and of the archive account stand for it.')); ?></li>
				<li data-verdict="no_file"><?php p($l->t('No file: no file of the archive account has the marker of the document, such as [P123], in its name. The synchronization hasn\'t written it yet, or names files without it.')); ?></li>
				<li data-verdict="not_tagged"><?php p($l->t('Not among the tags that the user may see: Paperless Sync lets the user see only the documents with some tags of Paperless, and the document has none of them. Add one of them to the document in Paperless, or change the tags of the user in the setting "Tags that a user may see" of Paperless Sync.')); ?></li>
				<li data-verdict="not_given"><?php p($l->t('Paperless Sync gave the user no copy: the setting "Tags that a user may see" of Paperless Sync names a saved view of Paperless for the user, who then finds the documents that Paperless Sync has put into their files, and this one is not among them. Its next run may bring it; else the tags and the saved views of the user leave it out, or another setting of Paperless Sync, such as an excluded tag.')); ?></li>
			</ul>
		</details>
	</section>

	<section aria-labelledby="paperless-unified-search-diagnostics-heading" class="paperless-unified-search-diagnostics">
		<h3 id="paperless-unified-search-diagnostics-heading" tabindex="-1"><?php p($l->t('Search problems')); ?></h3>
		<div id="paperless-unified-search-diagnostics">
			<?php if ($history === null) { ?>
				<p><?php p($l->t('No problem recorded.')); ?></p>
			<?php } else { ?>
				<table class="paperless-unified-search-summary">
					<tbody>
						<tr>
							<th scope="row"><?php p($l->t('Recorded since')); ?></th>
							<td><?php p($history['since']); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php p($l->t('Failed searches')); ?></th>
							<td><?php p((string)$history['failed']); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php p($l->t('Answered on the second try')); ?></th>
							<td><?php p((string)$history['retried']); ?></td>
						</tr>
						<?php if ($history['lastFailure'] !== '') { ?>
							<tr>
								<th scope="row"><?php p($l->t('Last failed search')); ?></th>
								<td><?php p($history['lastFailure']); ?></td>
							</tr>
							<tr>
								<th scope="row"><?php p($l->t('Searches work again since')); ?></th>
								<td><?php p($history['recovery'] !== '' ? $history['recovery'] : $l->t('No search has worked since.')); ?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
				<?php
				// On a phone, each row is a card whose cells name their column (data-label).
				// The roles keep it a table for screen readers, which some browsers no
				// longer see in a table whose parts the style displays as blocks.
				$columns = [
					'time' => $l->t('Time'),
					'event' => $l->t('Event'),
					'step' => $l->t('Step'),
					'error' => $l->t('Error'),
					'duration' => $l->t('Duration'),
				];
				?>
				<table class="paperless-unified-search-events" role="table">
					<caption><?php p($l->t('The latest problems, newest first')); ?></caption>
					<thead role="rowgroup">
						<tr role="row">
							<?php foreach ($columns as $column) { ?>
								<th scope="col" role="columnheader"><?php p($column); ?></th>
							<?php } ?>
						</tr>
					</thead>
					<tbody role="rowgroup">
						<?php foreach ($history['events'] as $event) { ?>
							<tr role="row">
								<td role="cell" data-label="<?php p($columns['time']); ?>"><?php p($event['time']); ?></td>
								<td role="cell" data-label="<?php p($columns['event']); ?>"><?php p($event['kind'] === \OCA\PaperlessUnifiedSearch\Model\SearchEvent::KIND_FAILED ? $l->t('Search failed') : $l->t('Second try answered')); ?></td>
								<td role="cell" data-label="<?php p($columns['step']); ?>"><?php p($event['step'] === \OCA\PaperlessUnifiedSearch\Model\SearchEvent::STEP_FILES ? $l->t('Looking for the files in Nextcloud') : $l->t('Asking Paperless')); ?></td>
								<td role="cell" data-label="<?php p($columns['error']); ?>">
									<?php if ($event['advice'] === '') { ?>
										<?php p($event['error']); ?>
									<?php } else { ?>
										<?php /* One box for both: on a phone, the cell lays out the name of its column and one box beside it. */ ?>
										<div>
											<?php p($event['advice']); ?>
											<span class="paperless-unified-search-event-detail"><?php p($event['error']); ?></span>
										</div>
									<?php } ?>
								</td>
								<td role="cell" data-label="<?php p($columns['duration']); ?>"><?php p($l->t('%s ms', [(string)$event['durationMs']])); ?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
				<button id="paperless-unified-search-clear-diagnostics" type="button">
					<?php p($l->t('Clear history')); ?>
				</button>
			<?php } ?>
		</div>
		<p class="settings-hint">
			<?php p($l->t('A failed search shows the users no Paperless documents and no error. When a request to Paperless gets no answer, the app sends it a second time. The history keeps the latest %s problems without the API token and the search term; Disconnect and Clear history forget it.', [(string)\OCA\PaperlessUnifiedSearch\Model\DiagnosticsHistory::SIZE])); ?>
		</p>
	</section>
</div>
