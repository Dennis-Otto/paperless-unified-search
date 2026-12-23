<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Templates;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use OCA\PaperlessUnifiedSearch\Tests\Unit\TemplatePage;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TemplateAssets;

require_once __DIR__ . '/../../stubs/template-functions.php';

/**
 * templates/personal.php, the section Paperless of the personal settings, rendered as
 * Nextcloud renders it for each choice of the user and the trusted-service mode of the
 * administrators.
 */
final class PersonalTemplateTest extends TestCase {
	private const CHECKBOX = 'paperless-unified-search-personal-always-search';
	private const EVERY = 'paperless-unified-search-personal-every-document';
	private const TERMS = 'paperless-unified-search-personal-terms';
	private const DASHBOARD = 'paperless-unified-search-personal-dashboard';

	protected function setUp(): void {
		TemplateAssets::$loaded = [];
	}

	public function testTheSectionLoadsItsScriptAndTheStylesOfTheSettings(): void {
		$page = $this->render(false, false, '/apps/paperless_unified_search/personal?a="b"&c');

		self::assertSame(['script paperless_unified_search/personal', 'style paperless_unified_search/settings'], TemplateAssets::$loaded);
		$root = $this->element($page, 'paperless-unified-search-personal');
		// The classes of the administration settings bring their styles.
		self::assertSame('section paperless-unified-search-settings', $root->getAttribute('class'));
		self::assertSame('/apps/paperless_unified_search/personal?a="b"&c', $root->getAttribute('data-save-url'));
		self::assertSame('Paperless', $this->text($page->getElementsByTagName('h2')->item(0)));
		self::assertSame('More from <b>services</b>', $root->getAttribute('data-connected-services'));
		self::assertSame('Nextcloud searches your Paperless documents only once you select “More from <b>services</b>” in the search, on every page anew.', $this->text($this->query($page, '//p[@class="settings-hint"]')));
	}

	/**
	 * @return array<string, array{bool, bool, bool, bool, string}>
	 */
	public static function states(): array {
		return [
			// chosen, trusted mode, checked, disabled, the start of the hint
			'not chosen' => [false, false, false, false, 'Every search of yours then includes Paperless by itself. The terms that you search for then go to the Paperless server'],
			'chosen' => [true, false, true, false, 'Every search of yours then includes Paperless by itself.'],
			'trusted mode' => [false, true, true, true, 'Your administrator includes Paperless in every search of every user'],
			'chosen, and trusted mode' => [true, true, true, true, 'Your administrator includes Paperless in every search of every user'],
		];
	}

	/**
	 * The checkbox shows the choice of the user, and while the administrators include
	 * Paperless in every search of every user, it is ticked and can't be changed, with
	 * the hint that says why.
	 */
	#[DataProvider('states')]
	public function testTheCheckboxShowsTheChoiceUnlessTheAdministratorsTrustPaperless(bool $chosen, bool $trusted, bool $checked, bool $disabled, string $hint): void {
		$page = $this->render($chosen, $trusted);

		$checkbox = $this->element($page, self::CHECKBOX);
		self::assertSame('checkbox', $checkbox->getAttribute('type'));
		self::assertSame($checked, $checkbox->hasAttribute('checked'));
		self::assertSame($disabled, $checkbox->hasAttribute('disabled'));
		self::assertSame(self::CHECKBOX . '-hint', $checkbox->getAttribute('aria-describedby'));
		self::assertStringStartsWith($hint, $this->text($this->element($page, self::CHECKBOX . '-hint')));
		self::assertSame('Always search my Paperless documents', $this->text($this->query($page, '//label[@for="' . self::CHECKBOX . '"]')));
	}

	public function testWithoutAChoiceTheNotificationsOfferBothWays(): void {
		$page = $this->render(false, false);

		self::assertSame('/personal/alerts', $this->element($page, 'paperless-unified-search-personal')->getAttribute('data-alerts-url'));
		self::assertSame('Notify me about new documents', $this->text($this->query($page, '(//h3)[1]')));
		$every = $this->element($page, self::EVERY);
		self::assertSame('checkbox', $every->getAttribute('type'));
		self::assertFalse($every->hasAttribute('checked'));
		self::assertSame('Every new document that I can open', $this->text($this->query($page, '//label[@for="' . self::EVERY . '"]')));
		$terms = $this->element($page, self::TERMS);
		self::assertFalse($terms->hasAttribute('disabled'));
		self::assertSame('', $terms->textContent);
		self::assertSame(self::TERMS . '-hint', $terms->getAttribute('aria-describedby'));
		self::assertSame("correspondent:\"tax office\"\ntag:unpaid", $terms->getAttribute('placeholder'));
		self::assertSame('Or only those that these searches find, one per line', $this->text($this->query($page, '//label[@for="' . self::TERMS . '"]')));
		// It says that the searches go to Paperless, which is what the user agrees to.
		self::assertStringStartsWith('Up to 10 searches, words or fields of Paperless as in the search of Nextcloud.', $this->text($this->element($page, self::TERMS . '-hint')));
		self::assertStringContainsString('sends them to the Paperless server', $this->text($this->element($page, self::TERMS . '-hint')));
		self::assertStringEndsWith('Saving sends each new search to that server once, too, so that Paperless says whether it can read it. How to search in Paperless ↗', $this->text($this->element($page, self::TERMS . '-hint')));
		$status = $this->element($page, 'paperless-unified-search-personal-alerts-status');
		self::assertSame('status', $status->getAttribute('role'));
		self::assertSame('polite', $status->getAttribute('aria-live'));
		self::assertSame('Save', $this->text($this->element($page, 'paperless-unified-search-personal-alerts-save')));
	}

	public function testTheFieldShowsTheSavedSearchesAndKeepsThemAsText(): void {
		$page = $this->render(false, false, alerts: ['terms' => "tag:unpaid\n<b>tax</b>"]);

		self::assertSame("tag:unpaid\n<b>tax</b>", $this->element($page, self::TERMS)->textContent);
		self::assertSame(0, $this->element($page, self::TERMS)->getElementsByTagName('b')->length);
	}

	public function testEveryDocumentIsTickedAndTheSearchesRestMeanwhile(): void {
		$page = $this->render(false, false, alerts: ['everyDocument' => true, 'terms' => 'tag:unpaid']);

		self::assertTrue($this->element($page, self::EVERY)->hasAttribute('checked'));
		self::assertTrue($this->element($page, self::TERMS)->hasAttribute('disabled'));
		self::assertSame('tag:unpaid', $this->element($page, self::TERMS)->textContent);
	}

	/**
	 * The searches of the dashboard and their titles show as text, each list in a frame of its
	 * own with labels of its own, and the hint says that the searches go to Paperless, which is
	 * what the user agrees to.
	 */
	public function testTheSearchesOfTheDashboardShowWithTheirTitles(): void {
		$page = $this->render(false, false, alerts: ['dashboardSearches' => [['term' => 'correspondent:"tax office"', 'title' => 'Tax <b>2026</b>'], ['term' => 'tag:unpaid', 'title' => '']]]);

		self::assertSame('/personal/dashboard', $this->element($page, 'paperless-unified-search-personal')->getAttribute('data-dashboard-url'));
		self::assertStringContainsString('Save up to 5 searches here', $this->text($this->element($page, self::DASHBOARD . '-hint')));
		self::assertStringContainsString('Your dashboard sends each search to the Paperless server', $this->text($this->element($page, self::DASHBOARD . '-hint')));
		$help = $this->query($page, '//*[@id="' . self::DASHBOARD . '-term-hint"]/a');
		self::assertInstanceOf(DOMElement::class, $help);
		self::assertSame('https://example.com/usage.html?a=1&b=2#search', $help->getAttribute('href'));
		self::assertSame('_blank', $help->getAttribute('target'));

		$values = [];
		foreach ([1, 2, 3, 4, 5] as $number) {
			$list = self::DASHBOARD . '-list-' . $number;
			$term = $this->element($page, $list . '-term');
			$title = $this->element($page, $list . '-title');
			$values[] = [$term->getAttribute('value'), $title->getAttribute('value'), $title->getAttribute('placeholder'), $this->element($page, $list)->hasAttribute('hidden')];
			self::assertSame('500', $term->getAttribute('maxlength'));
			self::assertSame(self::DASHBOARD . '-hint ' . self::DASHBOARD . '-term-hint', $term->getAttribute('aria-describedby'));
			self::assertSame('tag:unpaid', $term->getAttribute('placeholder'));
			self::assertSame('60', $title->getAttribute('maxlength'));
			self::assertSame('List ' . $number, $this->text($this->query($page, '//fieldset[@id="' . $list . '"]/legend')));
			self::assertSame('Search', $this->text($this->query($page, '//label[@for="' . $list . '-term"]')));
			self::assertSame('Title of the list', $this->text($this->query($page, '//label[@for="' . $list . '-title"]')));
			self::assertSame('Remove this list', $this->text($this->element($page, $list . '-remove')));
			self::assertFalse($this->element($page, $list . '-remove')->hasAttribute('hidden'));
			self::assertSame('polite', $this->element($page, $list . '-finds')->getAttribute('aria-live'));
		}
		self::assertSame([
			['correspondent:"tax office"', 'Tax <b>2026</b>', 'My Paperless search', false],
			['tag:unpaid', '', 'My Paperless search 2', false],
			['', '', 'My Paperless search 3', true],
			['', '', 'My Paperless search 4', true],
			['', '', 'My Paperless search 5', true],
		], $values);
		self::assertNull($page->getElementById(self::DASHBOARD . '-list-6'));
		self::assertSame('Save', $this->text($this->element($page, self::DASHBOARD . '-save')));
		self::assertSame('Add a list', $this->text($this->element($page, self::DASHBOARD . '-add')));
		self::assertFalse($this->element($page, self::DASHBOARD . '-add')->hasAttribute('hidden'));
		self::assertSame('status', $this->element($page, self::DASHBOARD . '-status')->getAttribute('role'));
	}

	/**
	 * One list is there from the start, without a button to remove it, and after the last one
	 * that a user can have, none can be added.
	 */
	public function testTheButtonsShowWhereTheyDoSomething(): void {
		$page = $this->render(false, false);
		self::assertFalse($this->element($page, self::DASHBOARD . '-list-1')->hasAttribute('hidden'));
		self::assertTrue($this->element($page, self::DASHBOARD . '-list-2')->hasAttribute('hidden'));
		self::assertTrue($this->element($page, self::DASHBOARD . '-list-1-remove')->hasAttribute('hidden'));
		self::assertFalse($this->element($page, self::DASHBOARD . '-add')->hasAttribute('hidden'));

		$page = $this->render(false, false, alerts: ['dashboardSearches' => array_fill(0, 5, ['term' => 'tax', 'title' => ''])]);
		self::assertFalse($this->element($page, self::DASHBOARD . '-list-5')->hasAttribute('hidden'));
		self::assertTrue($this->element($page, self::DASHBOARD . '-add')->hasAttribute('hidden'));
	}

	/**
	 * Each part shows while the administrators let users choose it.
	 */
	public function testOnlyWhatTheAdministratorsAllowShows(): void {
		$onlyAlerts = $this->render(false, false, alerts: ['alwaysSearchAllowed' => false, 'dashboardSearchAllowed' => false]);
		self::assertNull($onlyAlerts->getElementById(self::CHECKBOX));
		self::assertNull($onlyAlerts->getElementById(self::DASHBOARD . '-list-1-term'));
		self::assertNull($onlyAlerts->getElementById('paperless-unified-search-personal-status'));
		self::assertNotNull($onlyAlerts->getElementById(self::EVERY));
		self::assertStringNotContainsString('Nextcloud searches your Paperless documents', (string)$onlyAlerts->textContent);

		$onlySearch = $this->render(false, false, alerts: ['alertsAllowed' => false]);
		self::assertNotNull($onlySearch->getElementById(self::CHECKBOX));
		self::assertNull($onlySearch->getElementById(self::EVERY));
		self::assertNull($onlySearch->getElementById(self::TERMS));
		self::assertSame(['My Paperless searches on the dashboard'], array_map($this->text(...), iterator_to_array($onlySearch->getElementsByTagName('h3'))));
	}

	/**
	 * A user whom Paperless Sync lets see only the documents with some tags reads which,
	 * escaped, at the top of the section, even with neither choice allowed; every other user
	 * reads nothing of it (#412).
	 */
	public function testAUserWithTagsReadsWhichTagsTheSearchShows(): void {
		$tagged = $this->render(false, false, alerts: ['alwaysSearchAllowed' => false, 'alertsAllowed' => false, 'dashboardSearchAllowed' => false, 'tags' => ['Robin', '<b>Household</b>']]);

		$line = $this->element($tagged, 'paperless-unified-search-personal-tags');
		self::assertSame('Your administrator lets you find only the documents that have one of these tags in Paperless: Robin, <b>Household</b>.', $this->text($line));
		self::assertSame(0, $line->getElementsByTagName('b')->length);
		self::assertSame('h2', $this->query($tagged, '//*[@id="paperless-unified-search-personal-tags"]/preceding-sibling::*[1]')->nodeName);
		self::assertNull($tagged->getElementById(self::CHECKBOX));
		self::assertNull($tagged->getElementById(self::EVERY));

		self::assertNull($this->render(false, false)->getElementById('paperless-unified-search-personal-tags'));
	}

	/**
	 * A user with a saved view reads that they find the documents that Paperless Sync has put
	 * into their files.
	 */
	public function testAUserWithASavedViewReadsWhatTheSearchShows(): void {
		$page = $this->render(false, false, alerts: ['tags' => ['Taxes', 'saved view <b>2026</b>'], 'seesAView' => true]);

		self::assertSame(
			'Your administrator lets you find only the documents with these tags or in these saved views of Paperless, once Paperless Sync has put them into your files: Taxes, saved view <b>2026</b>.',
			$this->text($this->element($page, 'paperless-unified-search-personal-tags')),
		);
	}

	/**
	 * The page of the connected accounts has the choice alone, with the script and the message
	 * of the section Paperless, and a link to the rest.
	 */
	public function testTheConnectedAccountsHaveTheChoiceAndALinkToTheRest(): void {
		$page = $this->render(true, false, template: 'connected-accounts');

		self::assertSame(['script paperless_unified_search/personal', 'style paperless_unified_search/settings'], TemplateAssets::$loaded);
		self::assertSame('/personal', $this->element($page, 'paperless-unified-search-personal')->getAttribute('data-save-url'));
		self::assertTrue($this->element($page, self::CHECKBOX)->hasAttribute('checked'));
		self::assertFalse($this->element($page, self::CHECKBOX)->hasAttribute('disabled'));
		$this->element($page, 'paperless-unified-search-personal-status');
		$link = $this->query($page, '//a');
		self::assertInstanceOf(DOMElement::class, $link);
		self::assertSame('/settings/user/paperless_unified_search', $link->getAttribute('href'));
		self::assertSame('More settings for Paperless', $this->text($link));
		self::assertNull($page->getElementById(self::EVERY));
	}

	public function testTheMessageAfterAChangeIsReadOut(): void {
		$status = $this->element($this->render(false, false), 'paperless-unified-search-personal-status');

		self::assertSame('status', $status->getAttribute('role'));
		self::assertSame('polite', $status->getAttribute('aria-live'));
		self::assertSame('paperless-unified-search-status', $status->getAttribute('class'));
		self::assertSame('', $this->text($status));
	}

	/**
	 * @param array<string, mixed> $alerts what differs from a user without a choice
	 */
	private function render(bool $alwaysSearch, bool $trusted, string $saveUrl = '/personal', array $alerts = [], string $template = 'personal'): DOMDocument {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters),
		);
		$parameters = $alerts + [
			'connectedServices' => 'More from <b>services</b>',
			'syntaxHelp' => 'https://example.com/usage.html?a=1&b=2#search',
			'settingsUrl' => '/settings/user/paperless_unified_search',
			'alwaysSearchAllowed' => true,
			'alwaysSearch' => $alwaysSearch,
			'trusted' => $trusted,
			'saveUrl' => $saveUrl,
			'alertsAllowed' => true,
			'everyDocument' => false,
			'terms' => '',
			'mostTerms' => 10,
			'alertsUrl' => '/personal/alerts',
			'dashboardSearchAllowed' => true,
			'dashboardSearches' => [],
			'dashboardUrl' => '/personal/dashboard',
			'tags' => [],
			'seesAView' => false,
		];

		$html = (new TemplatePage($parameters, $l10n))->inc($template);

		$page = new DOMDocument();
		$errors = libxml_use_internal_errors(true);
		try {
			self::assertTrue($page->loadHTML('<?xml encoding="UTF-8"?><!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NONET));
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($errors);
		}

		return $page;
	}

	private function element(DOMDocument $page, string $id): DOMElement {
		$element = $page->getElementById($id);
		self::assertNotNull($element, "The page has no element {$id}.");

		return $element;
	}

	private function query(DOMDocument $page, string $path): DOMNode {
		$node = (new DOMXPath($page))->query($path)?->item(0);
		self::assertNotNull($node, "The page has nothing at {$path}.");

		return $node;
	}

	private function text(?DOMNode $node): string {
		self::assertNotNull($node);

		return trim((string)preg_replace('/\s+/u', ' ', $node->textContent));
	}
}
