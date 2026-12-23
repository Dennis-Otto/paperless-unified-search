<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Templates;

use DOMDocument;
use DOMElement;
use DOMXPath;
use OCA\PaperlessUnifiedSearch\Model\DocumentTab;
use OCA\PaperlessUnifiedSearch\Model\PublicConfig;
use OCA\PaperlessUnifiedSearch\Model\SearchEvent;
use OCA\PaperlessUnifiedSearch\Model\Verdict;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use TemplateAssets;

require_once __DIR__ . '/../../stubs/template-functions.php';

/**
 * templates/settings.php, the HTML of the administration settings, rendered as Nextcloud renders it for
 * each state of the settings and of the history of the problems of the search, with values
 * that would break out of the page if they weren't escaped.
 */
final class SettingsTemplateTest extends TestCase {
	private const HOSTILE = '"><script>alert(1)</script>';
	private const HOSTILE_TAG = '<img src=x onerror=1>';
	private const STORED = 'https://paperless.example.com';

	protected function setUp(): void {
		TemplateAssets::$loaded = [];
	}

	public function testAFreshInstallAsksForEverythingAndKeepsDisconnectOff(): void {
		[$html, $page] = $this->render(new PublicConfig('', false, false));

		self::assertSame(['script paperless_unified_search/settings', 'style paperless_unified_search/settings'], TemplateAssets::$loaded);
		$root = $this->element($page, 'paperless-unified-search-settings');
		self::assertSame('false', $root->getAttribute('data-token-configured'));
		self::assertSame('/settings/save', $root->getAttribute('data-save-url'));
		self::assertSame('/settings/reset', $root->getAttribute('data-reset-url'));
		self::assertSame('/settings/diagnostics', $root->getAttribute('data-clear-diagnostics-url'));
		self::assertSame('', $this->element($page, 'paperless-unified-search-url')->getAttribute('value'));
		$token = $this->element($page, 'paperless-unified-search-token');
		self::assertTrue($token->hasAttribute('required'));
		self::assertSame('Required', $token->getAttribute('placeholder'));
		self::assertSame('User ID of the account that owns the synchronized files', $this->element($page, 'paperless-unified-search-archive-owner')->getAttribute('placeholder'));
		self::assertFalse($this->element($page, 'paperless-unified-search-allow-local')->hasAttribute('checked'));
		self::assertFalse($this->element($page, 'paperless-unified-search-always-search')->hasAttribute('checked'));
		// Users may choose to include Paperless in every search of their own by default.
		$personal = $this->element($page, 'paperless-unified-search-users-always-search');
		self::assertTrue($personal->hasAttribute('checked'));
		self::assertSame('personalAlwaysSearch', $personal->getAttribute('name'));
		// Users may ask for notifications only where the settings say so.
		$alerts = $this->element($page, 'paperless-unified-search-new-document-alerts');
		self::assertFalse($alerts->hasAttribute('checked'));
		self::assertSame('newDocumentAlerts', $alerts->getAttribute('name'));
		// Nothing stored, nothing to disconnect.
		self::assertTrue($this->element($page, 'paperless-unified-search-reset')->hasAttribute('disabled'));
		self::assertSame('', $this->text($this->element($page, 'paperless-unified-search-token-unreadable')));
		self::assertSame('', $this->text($this->element($page, 'paperless-unified-search-archive-owner-missing')));
		self::assertFalse($this->element($page, 'paperless-unified-search-per-user-archives')->hasChildNodes());
		self::assertSame('', $this->text($this->element($page, 'paperless-unified-search-status')));
		self::assertSame('No problem recorded.', $this->text($this->element($page, 'paperless-unified-search-diagnostics')));
		self::assertNull($page->getElementById('paperless-unified-search-clear-diagnostics'));
		self::assertStringContainsString('The history keeps the latest 20 problems', $html);
	}

	public function testAConfiguredAppKeepsItsTokenAndOffersDisconnect(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, true, 'archive', 'sync', allowLocal: true));

		self::assertSame('true', $this->element($page, 'paperless-unified-search-settings')->getAttribute('data-token-configured'));
		self::assertSame(self::STORED, $this->element($page, 'paperless-unified-search-url')->getAttribute('value'));
		$token = $this->element($page, 'paperless-unified-search-token');
		self::assertFalse($token->hasAttribute('required'));
		self::assertSame('Configured — leave blank to keep it', $token->getAttribute('placeholder'));
		self::assertSame('archive', $this->element($page, 'paperless-unified-search-archive-owner')->getAttribute('value'));
		self::assertTrue($this->element($page, 'paperless-unified-search-allow-local')->hasAttribute('checked'));
		self::assertTrue($this->element($page, 'paperless-unified-search-always-search')->hasAttribute('checked'));
		self::assertFalse($this->element($page, 'paperless-unified-search-reset')->hasAttribute('disabled'));
	}

	public function testTheSettingsShowWhenUsersMayNotAlwaysSearchPaperless(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, personalAlwaysSearch: false, newDocumentAlerts: true));
		self::assertTrue($this->element($page, 'paperless-unified-search-new-document-alerts')->hasAttribute('checked'));

		self::assertFalse($this->element($page, 'paperless-unified-search-users-always-search')->hasAttribute('checked'));
		$label = (new DOMXPath($page))->query('//label[@for="paperless-unified-search-users-always-search"]')?->item(0);
		self::assertInstanceOf(DOMElement::class, $label);
		self::assertSame('Let users include Paperless in all their searches', $this->text($label));
	}

	/**
	 * The button that saves is in a bar that css/settings.css keeps in view, with the result of
	 * the last action: the parts for later may take three screens, and a new administrator needs
	 * only the first two. What deletes the connection stands with the connection, not in the bar.
	 */
	public function testTheButtonThatSavesStaysInViewWithTheResult(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false));

		$bar = $this->element($page, 'paperless-unified-search-save')->parentNode;
		self::assertInstanceOf(DOMElement::class, $bar);
		self::assertSame('paperless-unified-search-save-bar', $bar->getAttribute('class'));
		self::assertSame($bar, $this->element($page, 'paperless-unified-search-status')->parentNode);
		self::assertSame('paperless-unified-search-form', $bar->parentNode instanceof DOMElement ? $bar->parentNode->getAttribute('id') : '', 'It sticks to the window along the whole form.');
		$styles = (string)file_get_contents(__DIR__ . '/../../../css/settings.css');
		self::assertMatchesRegularExpression('/^\.paperless-unified-search-save-bar \{[^}]*\bposition: sticky;/m', $styles);

		$connection = (new DOMXPath($page))->query('//section[@aria-labelledby="paperless-unified-search-connection-heading"]//*[@id="paperless-unified-search-reset"]');
		self::assertNotFalse($connection);
		self::assertCount(1, $connection);
	}

	public function testAStoredUrlWithoutTokenCanBeDisconnected(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, false, false));

		self::assertTrue($this->element($page, 'paperless-unified-search-token')->hasAttribute('required'));
		self::assertFalse($this->element($page, 'paperless-unified-search-reset')->hasAttribute('disabled'));
	}

	public function testTheArchiveAccountOfPaperlessSyncIsTheDefault(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, '', 'sync', archiveOwnerMissing: true));

		self::assertSame('Paperless Sync: sync — leave blank to use it', $this->element($page, 'paperless-unified-search-archive-owner')->getAttribute('placeholder'));
		self::assertSame('The archive account sync does not exist.', $this->text($this->element($page, 'paperless-unified-search-archive-owner-missing')));
	}

	public function testTheWarningsNameWhatToCorrect(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, 'gone', 'sync', tokenUnreadable: true, archiveOwnerMissing: true));

		self::assertSame(
			'The stored API token can\'t be decrypted, for example because the secret in config.php changed. Enter it again.',
			$this->text($this->element($page, 'paperless-unified-search-token-unreadable')),
		);
		self::assertSame('The archive account gone does not exist.', $this->text($this->element($page, 'paperless-unified-search-archive-owner-missing')));
	}

	/**
	 * Below the archive account, the page warns when Paperless Sync gives each user the
	 * documents of their user of Paperless as files of their own, which the search doesn't
	 * show (#338), with a link to what to do in a tab of its own. The script shows the same
	 * after a test of the connection that finds them, and with the result of Try a search,
	 * from the template of the warning; without them, the paragraph is empty, so that the
	 * field isn't described by it and the style hides it.
	 */
	public function testTheArchivesForEachUserShowBelowTheArchiveAccountWithALinkToWhatToDo(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, perUserArchives: true));

		$warning = $this->element($page, 'paperless-unified-search-per-user-archives');
		self::assertSame('paperless-unified-search-warning', $warning->getAttribute('class'));
		self::assertSame('Paperless Sync puts <b>documents</b> into their own files. What you can do ↗', $this->text($warning));
		$links = $warning->getElementsByTagName('a');
		self::assertCount(1, $links);
		$link = $links->item(0);
		self::assertInstanceOf(DOMElement::class, $link);
		self::assertSame('https://example.com/help?a=1&b=2#archive', $link->getAttribute('href'));
		self::assertSame('_blank', $link->getAttribute('target'));
		self::assertSame('noreferrer noopener', $link->getAttribute('rel'));
		$arrow = $link->getElementsByTagName('span')->item(0);
		self::assertInstanceOf(DOMElement::class, $arrow);
		self::assertSame('true', $arrow->getAttribute('aria-hidden'));
		$template = $this->element($page, 'paperless-unified-search-per-user-archives-text');
		self::assertSame('template', $template->tagName);
		self::assertSame($page->saveHTML($warning->firstChild), $page->saveHTML($template->firstChild));

		[, $page] = $this->render(new PublicConfig(self::STORED, true, false));
		self::assertFalse($this->element($page, 'paperless-unified-search-per-user-archives')->hasChildNodes());
		self::assertSame('Paperless Sync puts <b>documents</b> into their own files. What you can do ↗', $this->text($this->element($page, 'paperless-unified-search-per-user-archives-text')));
	}

	/**
	 * The warnings that the last test of the connection found about the account of the
	 * token show next to the token, one after the other, and nothing without them.
	 */
	public function testTheWarningsAboutTheTokenShowNextToIt(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false), tokenWarnings: ['A Superuser <b>token</b>.', 'No correspondents.']);
		self::assertSame('A Superuser <b>token</b>. No correspondents.', $this->text($this->element($page, 'paperless-unified-search-token-warnings')));

		[, $page] = $this->render(new PublicConfig(self::STORED, true, false));
		self::assertSame('', $this->text($this->element($page, 'paperless-unified-search-token-warnings')));
	}

	/**
	 * Screen readers read the hint of a field with the field, among them the hint that the
	 * trusted mode sends every search term to Paperless.
	 */
	public function testEveryFieldIsDescribedByItsHintsAndWarnings(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false));

		$described = [];
		foreach ((new DOMXPath($page))->query('//*[@aria-describedby]') ?: [] as $field) {
			self::assertInstanceOf(DOMElement::class, $field);
			$ids = explode(' ', $field->getAttribute('aria-describedby'));
			foreach ($ids as $id) {
				self::assertNotNull($page->getElementById($id), "{$field->getAttribute('id')} is described by {$id}, which is missing.");
			}
			$described[$field->getAttribute('id')] = $ids;
		}

		self::assertSame([
			'paperless-unified-search-url' => ['paperless-unified-search-url-error'],
			'paperless-unified-search-allow-local' => ['paperless-unified-search-allow-local-error', 'paperless-unified-search-allow-local-hint'],
			'paperless-unified-search-token' => ['paperless-unified-search-token-error', 'paperless-unified-search-token-unreadable', 'paperless-unified-search-token-warnings', 'paperless-unified-search-token-hint'],
			'paperless-unified-search-superuser-token' => ['paperless-unified-search-superuser-token-error', 'paperless-unified-search-account-hint'],
			'paperless-unified-search-view-new' => ['paperless-unified-search-view-new-hint'],
			'paperless-unified-search-view-existing' => ['paperless-unified-search-view-existing-hint'],
			'paperless-unified-search-archive-owner' => ['paperless-unified-search-archive-owner-error', 'paperless-unified-search-archive-owner-missing', 'paperless-unified-search-per-user-archives', 'paperless-unified-search-archive-owner-hint'],
			'paperless-unified-search-users-always-search' => ['paperless-unified-search-users-always-search-hint'],
			'paperless-unified-search-new-document-alerts' => ['paperless-unified-search-new-document-alerts-hint'],
			'paperless-unified-search-always-search' => ['paperless-unified-search-always-search-hint'],
			'paperless-unified-search-document-tab' => ['paperless-unified-search-document-tab-hint'],
			'paperless-unified-search-document-tab-complete' => ['paperless-unified-search-document-tab-complete-hint'],
			'paperless-unified-search-document-tab-notes' => ['paperless-unified-search-document-tab-notes-hint'],
			'paperless-unified-search-public-url' => ['paperless-unified-search-public-url-error', 'paperless-unified-search-public-url-hint'],
			'paperless-unified-search-link-group' => ['paperless-unified-search-link-group-error', 'paperless-unified-search-link-group-hint'],
			'paperless-unified-search-try-term' => ['paperless-unified-search-try-hint'],
		], $described);
		self::assertStringStartsWith(
			'Every search term of every user then goes to Paperless by itself, without “More from <b>services</b>”,',
			$this->text($this->element($page, 'paperless-unified-search-always-search-hint')),
		);
	}

	/**
	 * Who already uses the app sees what the search shows them and no more: the tab is on, and
	 * what goes beyond a result of the search is off, with who would see it and which permission
	 * it needs right below it.
	 */
	public function testTheTabInTheSidebarShowsNoMoreThanTheSearchUntilAnAdministratorChoosesTo(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false));

		self::assertTrue($this->element($page, 'paperless-unified-search-document-tab')->hasAttribute('checked'));
		self::assertFalse($this->element($page, 'paperless-unified-search-document-tab-complete')->hasAttribute('checked'));
		$hint = $this->text($this->element($page, 'paperless-unified-search-document-tab-complete-hint'));
		self::assertStringContainsString('Everybody who can open the file then sees them', $hint);
		self::assertStringContainsString('needs the permission View for Custom Fields in Paperless', $hint);
		self::assertFalse($this->element($page, 'paperless-unified-search-document-tab-notes')->hasAttribute('checked'));
		self::assertStringContainsString('Everybody who can open the file then reads them', $this->text($this->element($page, 'paperless-unified-search-document-tab-notes-hint')));
		self::assertSame('', $this->element($page, 'paperless-unified-search-public-url')->getAttribute('value'));

		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, documentTab: new DocumentTab(false, true, 'https://paperless.example.com', 'office', true)));
		self::assertFalse($this->element($page, 'paperless-unified-search-document-tab')->hasAttribute('checked'));
		self::assertTrue($this->element($page, 'paperless-unified-search-document-tab-complete')->hasAttribute('checked'));
		self::assertTrue($this->element($page, 'paperless-unified-search-document-tab-notes')->hasAttribute('checked'));
		self::assertSame('https://paperless.example.com', $this->element($page, 'paperless-unified-search-public-url')->getAttribute('value'));
		self::assertSame('office', $this->element($page, 'paperless-unified-search-link-group')->getAttribute('value'));
	}

	/**
	 * Below the token, a closed box creates the search account with the token of a
	 * superuser, which no field of the form takes over and no browser fills in or keeps:
	 * it says which user it creates, what that user may do and what each choice, both on
	 * at first, changes in Paperless.
	 */
	public function testTheSearchAccountIsCreatedBelowTheToken(): void {
		[, $page] = $this->render(new PublicConfig('', false, false));

		self::assertSame('/settings/account', $this->element($page, 'paperless-unified-search-settings')->getAttribute('data-account-url'));
		$box = $this->element($page, 'paperless-unified-search-account');
		self::assertSame('details', $box->tagName);
		self::assertFalse($box->hasAttribute('open'));
		self::assertSame('No token yet? Create the search account in Paperless', $this->text($box->getElementsByTagName('summary')->item(0) ?? $box));
		self::assertStringStartsWith('Creates the user nextcloud-search in Paperless, which is neither Superuser nor Admin', $this->text($this->element($page, 'paperless-unified-search-account-hint')));
		self::assertStringEndsWith('it is neither stored nor logged.', $this->text($this->element($page, 'paperless-unified-search-account-hint')));
		$token = $this->element($page, 'paperless-unified-search-superuser-token');
		self::assertSame('password', $token->getAttribute('type'));
		self::assertSame('off', $token->getAttribute('autocomplete'));
		self::assertFalse($token->hasAttribute('name'));
		self::assertTrue($this->element($page, 'paperless-unified-search-view-new')->hasAttribute('checked'));
		self::assertTrue($this->element($page, 'paperless-unified-search-view-existing')->hasAttribute('checked'));
		self::assertSame('Adds the workflow “Nextcloud search: view new documents” to Paperless: when Paperless adds a document, it assigns the account the permission to view it.', $this->text($this->element($page, 'paperless-unified-search-view-new-hint')));
		$button = $this->element($page, 'paperless-unified-search-create-account');
		self::assertSame('button', $button->getAttribute('type'));
		self::assertSame('Create the search account and save', $this->text($button));
		// The URL of Paperless Sync is only offered while the settings name none.
		self::assertSame('', $this->element($page, 'paperless-unified-search-settings')->getAttribute('data-sync-url'));
		self::assertSame('false', $this->element($page, 'paperless-unified-search-settings')->getAttribute('data-sync-allow-local'));
	}

	public function testTheEmptyFormNamesThePaperlessOfPaperlessSync(): void {
		[, $page] = $this->render(new PublicConfig('', false, false), syncUrl: 'http://paperless:8000', syncAllowLocal: true);

		$root = $this->element($page, 'paperless-unified-search-settings');
		self::assertSame('http://paperless:8000', $root->getAttribute('data-sync-url'));
		self::assertSame('true', $root->getAttribute('data-sync-allow-local'));
		// The page fills in the field, which keeps no stored URL.
		self::assertSame('', $this->element($page, 'paperless-unified-search-url')->getAttribute('value'));
	}

	/**
	 * Try a search follows the form, with its route, a field for the term and
	 * one for the user, and says that the audit log records who tried a search as whom.
	 */
	public function testTrySearchAsksForATermAndAUser(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false));

		self::assertSame('/settings/try', $this->element($page, 'paperless-unified-search-settings')->getAttribute('data-try-url'));
		foreach (['term' => 'search', 'user' => 'text'] as $field => $type) {
			$input = $this->element($page, "paperless-unified-search-try-{$field}");
			self::assertSame($type, $input->getAttribute('type'));
			self::assertTrue($input->hasAttribute('required'), "The {$field} of Try a search is not required.");
		}
		self::assertStringContainsString('The answer lists the first 20 documents', $this->text($this->element($page, 'paperless-unified-search-try-hint')));
		self::assertStringContainsString('The audit log of Nextcloud records who tried a search as whom.', $this->text($this->element($page, 'paperless-unified-search-try-hint')));
		self::assertSame('', $this->text($this->element($page, 'paperless-unified-search-try-result')));
		// The reasons stay folded up until a document doesn't show.
		self::assertFalse($this->element($page, 'paperless-unified-search-try-reasons')->hasAttribute('open'));
		self::assertSame('status', $this->element($page, 'paperless-unified-search-try-status')->getAttribute('role'));
	}

	/**
	 * Below the archive account, the page says how it shares its files, and names what is
	 * wrong with each share that allows changes; without an archive account the block is
	 * hidden, for the shares of one that the administrator names.
	 */
	public function testTheSharesOfTheArchiveShowBelowItsAccount(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, 'archive'), shares: [
			'summary' => 'Shared: 1 user, 1 group.',
			'warnings' => ['/Paperless is shared with the user sam with write permission.', '/Inbox has a public link that allows uploads or changes.'],
		]);

		self::assertSame('Shared: 1 user, 1 group.', $this->text($this->element($page, 'paperless-unified-search-shares-summary')));
		$warnings = [];
		foreach ($this->element($page, 'paperless-unified-search-shares-warnings')->getElementsByTagName('li') as $warning) {
			self::assertSame('paperless-unified-search-warning', $warning->getAttribute('class'));
			$warnings[] = $this->text($warning);
		}
		self::assertSame(['/Paperless is shared with the user sam with write permission.', '/Inbox has a public link that allows uploads or changes.'], $warnings);
		self::assertFalse($this->element($page, 'paperless-unified-search-shares')->hasAttribute('hidden'));

		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, 'archive'), shares: ['summary' => 'Shared read-only: 2 groups.', 'warnings' => []]);

		self::assertSame('Shared read-only: 2 groups.', $this->text($this->element($page, 'paperless-unified-search-shares-summary')));
		self::assertSame(0, $this->element($page, 'paperless-unified-search-shares-warnings')->getElementsByTagName('li')->length);

		[, $page] = $this->render(new PublicConfig(self::STORED, true, false));

		self::assertTrue($this->element($page, 'paperless-unified-search-shares')->hasAttribute('hidden'));
	}

	/**
	 * The reasons below Try a search name each verdict that it shows, in its order.
	 */
	public function testTheReasonsNameEachVerdict(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false));

		$reasons = [];
		foreach ((new DOMXPath($page))->query('//ul[@class="paperless-unified-search-reasons"]/li') ?: [] as $reason) {
			$reasons[] = explode(':', $this->text($reason))[0];
		}
		self::assertSame(['Shared with write permission', 'Writable in a trusted folder', 'Not shared', 'Not a file of the archive account', 'Owned in Paperless by another user', 'No file', 'Not among the tags that the user may see', 'Paperless Sync gave the user no copy'], $reasons);
		// A new verdict needs its reason here: every one but Shown, and Hidden, which Try a
		// search always explains further.
		self::assertCount(count(Verdict::cases()) - 2, $reasons);
		// The script shows those that a search names, by the verdict of its answer.
		$verdicts = [];
		foreach ((new DOMXPath($page))->query('//ul[@class="paperless-unified-search-reasons"]/li/@data-verdict') ?: [] as $verdict) {
			$verdicts[] = $verdict->nodeValue;
		}
		$expected = array_diff(array_column(Verdict::cases(), 'value'), ['shown', 'hidden']);
		sort($expected);
		$sorted = $verdicts;
		sort($sorted);
		self::assertSame($expected, $sorted);
		self::assertSame(['writable', 'writable_mount', 'not_shared', 'not_owned', 'other_owner', 'no_file', 'not_tagged', 'not_given'], $verdicts);
	}

	/**
	 * Below the shares of the archive account, the page names the Team folders and external
	 * storages whose files stand for documents too (decision 0019), as text; without them,
	 * it says nothing about them.
	 */
	public function testNamesTheTrustedMountsBelowTheShares(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, 'archive'), shares: ['summary' => 'Shared read-only: 1 user.', 'warnings' => []], trustedMounts: 'Trusted: <b>team:3</b>.');

		$block = $this->element($page, 'paperless-unified-search-trusted-mounts');
		self::assertSame('Trusted: <b>team:3</b>.', $this->text($block));
		self::assertSame('paperless-unified-search-shares', $block->previousElementSibling?->getAttribute('id'));

		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, 'archive'));

		self::assertNull($page->getElementById('paperless-unified-search-trusted-mounts'));
	}

	/**
	 * Below the shares of the archive account, the page names the users whom Paperless Sync
	 * lets see only the documents with some tags, with their tags, as text, and where to
	 * change them (decision 0015); without such users, it says nothing about them.
	 */
	public function testNamesTheUsersWithTags(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, 'archive'), shares: ['summary' => 'Shared read-only: 1 user.', 'warnings' => []], userTags: ['robin' => ['Robin', 'Household'], '<b>12345</b>' => ['<i>Tax</i>']]);

		$block = $this->element($page, 'paperless-unified-search-user-tags');
		self::assertSame('paperless-unified-search-shares', $block->previousElementSibling?->getAttribute('id'));
		self::assertStringContainsString('Tags that a user may see', $this->text($block));
		$users = [];
		foreach ((new DOMXPath($page))->query('//ul[@class="paperless-unified-search-user-tags"]/li') ?: [] as $user) {
			$users[] = $this->text($user);
		}
		self::assertSame(['robin: Robin, Household', '<b>12345</b>: <i>Tax</i>'], $users);

		[, $page] = $this->render(new PublicConfig(self::STORED, true, false));

		self::assertNull($page->getElementById('paperless-unified-search-user-tags'));
	}

	/**
	 * At its top, the page says how the search stands: a line for each part, with its level as
	 * a class, a link to where the page has more of it, and the one that the script asks for
	 * read out as it changes. Before Paperless is connected, no search has anything to say.
	 */
	public function testTheStateAtAGlanceLeadsToItsParts(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false), state: [
			'connection' => ['level' => 'pending', 'text' => 'Asking <b>Paperless</b>…'],
			'archive' => ['level' => 'warning', 'text' => 'Shared with nobody.'],
			'searches' => ['level' => 'error', 'text' => 'The last search failed.'],
		]);

		foreach (['connection' => ['pending', 'Paperless Asking <b>Paperless</b>…', 'connection'], 'archive' => ['warning', 'Archive Shared with nobody.', 'archive'], 'searches' => ['error', 'Searches The last search failed.', 'diagnostics']] as $name => [$level, $text, $heading]) {
			$part = $this->element($page, "paperless-unified-search-state-{$name}");
			self::assertSame("paperless-unified-search-state__part paperless-unified-search-state__part--{$level}", $part->getAttribute('class'));
			self::assertSame($text, $this->text($part));
			self::assertFalse($part->hasAttribute('hidden'));
			$link = $part->getElementsByTagName('a')->item(0);
			self::assertInstanceOf(DOMElement::class, $link);
			self::assertSame("#paperless-unified-search-{$heading}-heading", $link->getAttribute('href'));
			self::assertSame('h3', $this->element($page, "paperless-unified-search-{$heading}-heading")->tagName);
		}
		self::assertSame('status', $this->element($page, 'paperless-unified-search-state-connection-text')->getAttribute('role'));

		[, $page] = $this->render(new PublicConfig('', false, false), state: ['connection' => ['level' => 'todo', 'text' => 'Not connected.'], 'archive' => ['level' => 'todo', 'text' => 'No archive.'], 'searches' => null]);
		self::assertTrue($this->element($page, 'paperless-unified-search-state-searches')->hasAttribute('hidden'));
	}

	/**
	 * Administrators read here why the family finds nothing: the search asks Paperless only
	 * after a choice that this Nextcloud names in its own words.
	 */
	public function testSaysWhatUsersHaveToSelectInTheSearch(): void {
		[$html] = $this->render(new PublicConfig(self::STORED, true, false));

		self::assertStringContainsString('only once a user selects “More from &lt;b&gt;services&lt;/b&gt;” in it, on every page anew', $html);
	}

	public function testEveryIdIsUnique(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false, 'archive'), $this->history('', ''), shares: ['summary' => 'Shared: 1 user.', 'warnings' => ['One', 'Two']]);

		$ids = [];
		foreach ((new DOMXPath($page))->query('//*[@id]') ?: [] as $element) {
			self::assertInstanceOf(DOMElement::class, $element);
			$ids[] = $element->getAttribute('id');
		}
		self::assertSame(array_unique($ids), $ids);
	}

	public function testAFailureWithoutRecoverySaysThatNoSearchHasWorkedSince(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false), $this->history('10/12/26, 8:05:00 AM', ''));

		self::assertSame([
			['Recorded since', '10/12/26, 8:00:00 AM'],
			['Failed searches', '1'],
			['Answered on the second try', '1'],
			['Last failed search', '10/12/26, 8:05:00 AM'],
			['Searches work again since', 'No search has worked since.'],
		], $this->rows($page, 'paperless-unified-search-summary'));
		self::assertNotNull($page->getElementById('paperless-unified-search-clear-diagnostics'));
	}

	public function testARecoveryShowsItsTime(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false), $this->history('10/12/26, 8:05:00 AM', '10/12/26, 8:07:00 AM'));

		self::assertSame(['Searches work again since', '10/12/26, 8:07:00 AM'], $this->rows($page, 'paperless-unified-search-summary')[4]);
	}

	public function testOnlyRetriesShowNoLastFailure(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false), $this->history('', ''));

		self::assertSame([
			['Recorded since', '10/12/26, 8:00:00 AM'],
			['Failed searches', '1'],
			['Answered on the second try', '1'],
		], $this->rows($page, 'paperless-unified-search-summary'));
	}

	/**
	 * On a phone, each problem is a card whose cells name their column: each cell's
	 * data-label is the heading of its column.
	 */
	public function testEachCellOfTheProblemsNamesItsColumn(): void {
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false), $this->history('', ''));

		$xpath = new DOMXPath($page);
		$headings = [];
		foreach ($xpath->query('//table[contains(@class, "paperless-unified-search-events")]/thead/tr/th') ?: [] as $heading) {
			$headings[] = $this->text($heading);
		}
		self::assertSame(['Time', 'Event', 'Step', 'Error', 'Duration'], $headings);
		self::assertSame([
			['10/12/26, 8:05:00 AM', 'Second try answered', 'Asking Paperless', 'GuzzleHttp\\Exception\\ConnectException: timeout', '30001 ms'],
			['10/12/26, 8:00:00 AM', 'Search failed', 'Looking for the files in Nextcloud', 'RuntimeException: database gone', '12 ms'],
		], $this->rows($page, 'paperless-unified-search-events'));

		$rows = $xpath->query('//table[contains(@class, "paperless-unified-search-events")]/tbody/tr') ?: [];
		self::assertCount(2, $rows);
		foreach ($rows as $row) {
			self::assertInstanceOf(DOMElement::class, $row);
			self::assertSame('row', $row->getAttribute('role'));
			$labels = [];
			foreach ($row->getElementsByTagName('td') as $cell) {
				self::assertSame('cell', $cell->getAttribute('role'));
				$labels[] = $cell->getAttribute('data-label');
			}
			self::assertSame($headings, $labels);
		}
	}

	/**
	 * A problem whose cause the app knows says in the column Error what failed and what to
	 * do, as the test of the connection says it, and below it the error as it is, for a bug
	 * report; one without a cause shows the error alone, as before. Both stand in one box: a
	 * phone lays out a cell as the name of its column and one box beside it, and squeezed the
	 * error below that name while it was a box of its own.
	 */
	public function testAProblemWithACauseShowsItsAdviceAboveTheError(): void {
		$history = $this->history('10/12/26, 8:05:00 AM', '');
		$history['events'][0]['advice'] = 'Paperless did not answer in time. Check that it runs and is not overloaded, then try again.';
		[, $page] = $this->render(new PublicConfig(self::STORED, true, false), $history);

		$details = (new DOMXPath($page))->query('//table[contains(@class, "paperless-unified-search-events")]/tbody/tr/td[count(*) = 1 and normalize-space(text()) = ""]/div/span[contains(@class, "paperless-unified-search-event-detail")]');
		self::assertNotFalse($details);
		self::assertCount(1, $details);
		$detail = $details->item(0);
		self::assertNotNull($detail);
		self::assertSame('GuzzleHttp\\Exception\\ConnectException: timeout', $this->text($detail));
		self::assertSame([
			['10/12/26, 8:05:00 AM', 'Second try answered', 'Asking Paperless', 'Paperless did not answer in time. Check that it runs and is not overloaded, then try again. GuzzleHttp\\Exception\\ConnectException: timeout', '30001 ms'],
			['10/12/26, 8:00:00 AM', 'Search failed', 'Looking for the files in Nextcloud', 'RuntimeException: database gone', '12 ms'],
		], $this->rows($page, 'paperless-unified-search-events'));
	}

	/**
	 * Every value that an administrator or Paperless controls reaches the page escaped, in
	 * attributes and in text: none of them adds an element or an attribute.
	 */
	public function testHostileValuesAppearOnlyEscaped(): void {
		$history = [
			'since' => self::HOSTILE,
			'failed' => 1,
			'retried' => 0,
			'lastFailure' => self::HOSTILE_TAG,
			'recovery' => self::HOSTILE,
			'events' => [[
				'time' => self::HOSTILE_TAG,
				'kind' => SearchEvent::KIND_FAILED,
				'step' => SearchEvent::STEP_PAPERLESS,
				'error' => 'RuntimeException: ' . self::HOSTILE_TAG . self::HOSTILE,
				'advice' => '',
				'durationMs' => 5,
			]],
		];
		[$html, $page] = $this->render(
			new PublicConfig(self::HOSTILE, true, false, self::HOSTILE_TAG, self::HOSTILE, archiveOwnerMissing: true),
			$history,
			self::HOSTILE,
			['summary' => 'Shared: ' . self::HOSTILE_TAG, 'warnings' => [self::HOSTILE . ' is shared with ' . self::HOSTILE_TAG]],
			syncUrl: self::HOSTILE_TAG . self::HOSTILE,
		);

		self::assertStringNotContainsString('<script>alert', $html);
		self::assertStringNotContainsString(self::HOSTILE_TAG, $html);
		self::assertStringContainsString('&lt;img src=x onerror=1&gt;', $html);
		self::assertStringContainsString('&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;', $html);
		$xpath = new DOMXPath($page);
		self::assertCount(0, $xpath->query('//script | //img | //*[@onerror]') ?: []);
		// The browser reads the values back as they were.
		self::assertSame(self::HOSTILE, $this->element($page, 'paperless-unified-search-url')->getAttribute('value'));
		self::assertSame(self::HOSTILE_TAG . self::HOSTILE, $this->element($page, 'paperless-unified-search-settings')->getAttribute('data-sync-url'));
		self::assertSame(self::HOSTILE, $this->element($page, 'paperless-unified-search-settings')->getAttribute('data-save-url'));
		self::assertSame(self::HOSTILE_TAG, $this->element($page, 'paperless-unified-search-archive-owner')->getAttribute('value'));
		self::assertSame('Paperless Sync: ' . self::HOSTILE . ' — leave blank to use it', $this->element($page, 'paperless-unified-search-archive-owner')->getAttribute('placeholder'));
		self::assertSame('The archive account ' . self::HOSTILE_TAG . ' does not exist.', $this->text($this->element($page, 'paperless-unified-search-archive-owner-missing')));
		self::assertSame('Shared: ' . self::HOSTILE_TAG, $this->text($this->element($page, 'paperless-unified-search-shares-summary')));
		self::assertSame(self::HOSTILE . ' is shared with ' . self::HOSTILE_TAG, $this->text($this->element($page, 'paperless-unified-search-shares-warnings')));
		self::assertSame([
			['Recorded since', self::HOSTILE],
			['Failed searches', '1'],
			['Answered on the second try', '0'],
			['Last failed search', self::HOSTILE_TAG],
			['Searches work again since', self::HOSTILE],
		], $this->rows($page, 'paperless-unified-search-summary'));
		self::assertSame([
			[self::HOSTILE_TAG, 'Search failed', 'Asking Paperless', 'RuntimeException: ' . self::HOSTILE_TAG . self::HOSTILE, '5 ms'],
		], $this->rows($page, 'paperless-unified-search-events'));
	}

	/**
	 * A history of a failed search and of a request that only its second try answered, the
	 * newest first, as AdminSettings formats it.
	 *
	 * @return array{since: string, failed: int, retried: int, lastFailure: string, recovery: string, events: list<array{time: string, kind: string, step: string, error: string, advice: string, durationMs: int}>}
	 */
	private function history(string $lastFailure, string $recovery): array {
		return [
			'since' => '10/12/26, 8:00:00 AM',
			'failed' => 1,
			'retried' => 1,
			'lastFailure' => $lastFailure,
			'recovery' => $recovery,
			'events' => [
				[
					'time' => '10/12/26, 8:05:00 AM',
					'kind' => SearchEvent::KIND_RETRIED,
					'step' => SearchEvent::STEP_PAPERLESS,
					'error' => 'GuzzleHttp\\Exception\\ConnectException: timeout',
					'advice' => '',
					'durationMs' => 30001,
				],
				[
					'time' => '10/12/26, 8:00:00 AM',
					'kind' => SearchEvent::KIND_FAILED,
					'step' => SearchEvent::STEP_FILES,
					'error' => 'RuntimeException: database gone',
					'advice' => '',
					'durationMs' => 12,
				],
			],
		];
	}

	/**
	 * The template rendered as Nextcloud renders it, with $_ and $l, and the page that a
	 * browser reads from it.
	 *
	 * @param ?array{since: string, failed: int, retried: int, lastFailure: string, recovery: string, events: list<array{time: string, kind: string, step: string, error: string, advice: string, durationMs: int}>} $history
	 * @param ?array{summary: string, warnings: list<string>} $shares
	 * @param list<string> $tokenWarnings the warnings about the account of the API token, as AdminSettings words them
	 * @param array<string, list<string>> $userTags the tags that some users may see, by their IDs
	 * @param ?array<string, ?array{level: string, text: string}> $state the state at a glance
	 * @return array{string, DOMDocument}
	 */
	private function render(PublicConfig $config, ?array $history = null, string $saveUrl = '/settings/save', ?array $shares = null, array $tokenWarnings = [], string $syncUrl = '', bool $syncAllowLocal = false, array $userTags = [], ?string $trustedMounts = null, ?array $state = null): array {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters),
		);
		$parameters = [
			'config' => $config,
			'state' => $state ?? ['connection' => ['level' => 'pending', 'text' => 'Asking.'], 'archive' => ['level' => 'ok', 'text' => 'Shared.'], 'searches' => ['level' => 'ok', 'text' => 'No search has failed.']],
			'stateUrl' => '/settings/state',
			'usersUrl' => '/settings/users',
			'groupsUrl' => '/settings/groups',
			'connectedServices' => 'More from <b>services</b>',
			'tokenWarnings' => $tokenWarnings,
			// As AdminSettings words it, with what a value must keep out of the page.
			'perUserArchives' => 'Paperless Sync puts <b>documents</b> into their own files.',
			'perUserArchivesHelp' => 'https://example.com/help?a=1&b=2#archive',
			'saveUrl' => $saveUrl,
			'resetUrl' => '/settings/reset',
			'clearDiagnosticsUrl' => '/settings/diagnostics',
			'tryUrl' => '/settings/try',
			'accountUrl' => '/settings/account',
			'syncUrl' => $syncUrl,
			'syncAllowLocal' => $syncAllowLocal,
			'history' => $history,
			'shares' => $shares,
			'trustedMounts' => $trustedMounts,
			'userTags' => $userTags,
		];

		ob_start();
		try {
			(static function (array $_, IL10N $l): void {
				require __DIR__ . '/../../../templates/settings.php';
			})($parameters, $l10n);
			$html = (string)ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$page = new DOMDocument();
		$errors = libxml_use_internal_errors(true);
		try {
			self::assertTrue($page->loadHTML('<?xml encoding="UTF-8"?><!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NONET));
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($errors);
		}

		return [$html, $page];
	}

	private function element(DOMDocument $page, string $id): DOMElement {
		$element = $page->getElementById($id);
		self::assertNotNull($element, "The page has no element {$id}.");

		return $element;
	}

	/**
	 * The text of an element as a browser shows it, with its blanks collapsed.
	 */
	private function text(\DOMNode $node): string {
		return trim((string)preg_replace('/\s+/u', ' ', $node->textContent));
	}

	/**
	 * The texts of the cells of the rows of the body of the table with the class.
	 *
	 * @return list<list<string>>
	 */
	private function rows(DOMDocument $page, string $class): array {
		$rows = [];
		foreach ((new DOMXPath($page))->query("//table[contains(@class, '{$class}')]/tbody/tr") ?: [] as $row) {
			self::assertInstanceOf(DOMElement::class, $row);
			$cells = [];
			foreach ($row->childNodes as $cell) {
				if ($cell instanceof DOMElement) {
					$cells[] = $this->text($cell);
				}
			}
			$rows[] = $cells;
		}

		return $rows;
	}
}
