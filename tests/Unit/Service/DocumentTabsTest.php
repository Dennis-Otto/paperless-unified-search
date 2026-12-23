<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\InvalidSettingException;
use OCA\PaperlessUnifiedSearch\Exception\SettingProblem;
use OCA\PaperlessUnifiedSearch\Model\DocumentTab;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppServices;
use OCA\PaperlessUnifiedSearch\Tests\Unit\TabServices;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The choices of the administrators for the tab in the sidebar of Files, from what they enter
 * to what the settings store.
 */
final class DocumentTabsTest extends TestCase {
	use Accounts;
	use AppServices;
	use TabServices;

	/**
	 * A save of a script that doesn't know the tab stores nothing about it.
	 */
	public function testWhatIsLeftOutStaysAsItIs(): void {
		$tab = $this->documentTabs($this->config())->choose(null, null, null, null);
		self::assertEquals(new DocumentTab(), $tab);
		$this->config()->saveOptions(false, '', true, null, $tab);
		self::assertSame([], $this->tabSettings());

		$chosen = $this->documentTabs($this->config())->choose(false, true, ' https://dms.example.com/ ', ' office ', true);
		$this->config()->saveOptions(false, '', true, null, $chosen);
		self::assertSame(['document_tab' => false, 'document_tab_complete' => true, 'document_tab_notes' => true, 'paperless_public_url' => 'https://dms.example.com', 'paperless_link_group' => 'office'], $this->tabSettings());
		self::assertEquals($chosen, $this->documentTabs($this->config())->choose(null, null, null, null));

		$this->config()->saveOptions(false, '', true, null, $this->documentTabs($this->config())->choose(true, false, ' ', '', false));
		self::assertSame(['document_tab' => true, 'document_tab_complete' => false, 'document_tab_notes' => false], $this->tabSettings());
	}

	/**
	 * Only a tab that shows, and shows everything, needs a permission of Paperless more than
	 * the search.
	 */
	public function testOnlyATabThatShowsEverythingNeedsTheCustomFields(): void {
		self::assertFalse((new DocumentTab())->needsCustomFields());
		self::assertTrue((new DocumentTab(true, true))->needsCustomFields());
		self::assertFalse((new DocumentTab(false, true))->needsCustomFields());
	}

	#[TestWith(['dms.example.com'])]
	#[TestWith(['javascript:alert(1)'])]
	#[TestWith(['https://user:secret@dms.example.com'])]
	#[TestWith(['https://dms.example.com/?a=b'])]
	public function testTheLinkNeedsAnAddressOfTheWeb(string $url): void {
		self::assertSame(SettingProblem::InvalidPublicUrl, $this->problemOf($url, ''));
	}

	/**
	 * A group that is gone since it was chosen keeps the settings savable, and nobody gets the
	 * link then.
	 */
	public function testTheGroupHasToExistWhenItIsChosen(): void {
		self::assertSame(SettingProblem::UnknownLinkGroup, $this->problemOf('', 'gone'));

		$this->settings[AppConstants::APP_ID . '.paperless_link_group'] = 'gone';
		$this->settings[AppConstants::APP_ID . '.paperless_public_url'] = 'https://dms.example.com';
		self::assertSame('gone', $this->documentTabs($this->config())->choose(null, null, null, 'gone')->linkGroup);
		$user = $this->accounts('jamie')->get('jamie');
		self::assertNotNull($user);
		self::assertNull($this->documentTabs($this->config())->linkFor($user, 412));
	}

	/**
	 * A link leads to a document when it goes to the address of the settings, whatever tab of the
	 * document it opens and however the browser wrote the address.
	 */
	#[TestWith(['https://dms.example.com/paperless/documents/412/details', 412])]
	#[TestWith(['https://dms.example.com/paperless/documents/412', 412])]
	#[TestWith(['https://dms.example.com/paperless/documents/412/?view=3', 412])]
	#[TestWith(['https://dms.example.com/paperless/documents/412#notes', 412])]
	#[TestWith(['HTTPS://DMS.example.com:443/paperless/documents/412/notes', 412])]
	#[TestWith(['https://dms.example.com/paperless/api/documents/412/preview/', 412])]
	#[TestWith(['https://dms.example.com/paperless/documents/2147483647/', 2147483647])]
	#[TestWith(['https://dms.example.com/paperless/documents/2147483648/', null], 'an ID that no document can have')]
	#[TestWith(['https://dms.example.com/paperless/documents/0412/', null])]
	#[TestWith(['https://dms.example.com/paperless/documents/412x/', null])]
	#[TestWith(['https://dms.example.com/paperless/documents?query=412', null])]
	#[TestWith(['https://dms.example.com/paperless/dashboard', null])]
	#[TestWith(['https://dms.example.com/paperless/view/3/documents/412', null])]
	#[TestWith(['https://dms.example.com/paperless', null])]
	#[TestWith(['https://dms.example.com/documents/412/details', null], 'outside the folder of Paperless')]
	#[TestWith(['https://dms.example.com/paperless-old/documents/412/details', null], 'another folder')]
	#[TestWith(['http://dms.example.com/paperless/documents/412/details', null], 'another scheme')]
	#[TestWith(['https://dms.example.com:8443/paperless/documents/412/details', null], 'another port')]
	#[TestWith(['https://dms.example.com@evil.example/paperless/documents/412/details', null], 'another host')]
	#[TestWith(['https://dms.example.com.evil.example/paperless/documents/412/details', null], 'another host that begins with it')]
	#[TestWith(['https:///paperless/documents/412', null], 'no address at all')]
	#[TestWith(['412', null])]
	#[TestWith(['', null])]
	public function testALinkToADocumentNamesItsId(string $link, ?int $documentId): void {
		$this->settings[AppConstants::APP_ID . '.paperless_public_url'] = 'https://dms.example.com/paperless';

		$tabs = $this->documentTabs($this->config());
		self::assertSame($documentId, $tabs->documentIdIn($link));
		self::assertNull($tabs->archiveNumberIn($link));
	}

	/**
	 * A link by the archive serial number, as a QR code on the paper leads to, names the number,
	 * under the same terms.
	 */
	#[TestWith(['https://dms.example.com/paperless/asn/1287', 1287])]
	#[TestWith(['https://DMS.example.com:443/paperless/asn/1287/?from=paper#top', 1287])]
	#[TestWith(['https://dms.example.com/paperless/asn/0012', 12], 'as printed on a label')]
	#[TestWith(['https://dms.example.com/paperless/asn/4294967295', 4294967295])]
	#[TestWith(['https://dms.example.com/paperless/asn/4294967296', null], 'a number that no document can have')]
	#[TestWith(['https://dms.example.com/paperless/asn/00000000012', null], 'more digits than a number has')]
	#[TestWith(['https://dms.example.com/paperless/asn/1287/notes', null])]
	#[TestWith(['https://dms.example.com/paperless/asn/ASN1287', null])]
	#[TestWith(['https://dms.example.com/paperless/asn/', null])]
	#[TestWith(['https://dms.example.com/paperless/api/asn/1287', null])]
	#[TestWith(['https://dms.example.com/asn/1287', null], 'outside the folder of Paperless')]
	#[TestWith(['https://dms.example.com.evil.example/paperless/asn/1287', null], 'another host that begins with it')]
	public function testALinkByTheArchiveSerialNumberNamesIt(string $link, ?int $number): void {
		$this->settings[AppConstants::APP_ID . '.paperless_public_url'] = 'https://dms.example.com/paperless';

		$tabs = $this->documentTabs($this->config());
		self::assertSame($number, $tabs->archiveNumberIn($link));
		self::assertNull($tabs->documentIdIn($link));
	}

	/**
	 * Without a folder in the address, as most have it, and with none in the settings, which
	 * then mean no link at all.
	 */
	public function testTheAddressSaysWhichLinksAreMeant(): void {
		self::assertNull($this->documentTabs($this->config())->documentIdIn('https://dms.example.com/documents/412/details'));
		self::assertNull($this->documentTabs($this->config())->documentIdIn(''));
		self::assertNull($this->documentTabs($this->config())->archiveNumberIn('https://dms.example.com/asn/1287'));

		$this->settings[AppConstants::APP_ID . '.paperless_public_url'] = 'https://dms.example.com';
		$user = $this->accounts('jamie')->get('jamie');
		self::assertNotNull($user);
		$tabs = $this->documentTabs($this->config());
		self::assertSame(412, $tabs->documentIdIn((string)$tabs->linkFor($user, 412)));
		self::assertNull($tabs->documentIdIn('https://dms.example.com'));
	}

	private function problemOf(string $url, string $group): ?SettingProblem {
		try {
			$this->documentTabs($this->config())->choose(null, null, $url, $group);
		} catch (InvalidSettingException $exception) {
			return $exception->problem;
		}

		return null;
	}

	private function config(): ConfigService {
		return $this->configService($this->accounts('archive'));
	}

	/**
	 * The stored settings of the tab, by key.
	 *
	 * @return array<string, mixed>
	 */
	private function tabSettings(): array {
		$settings = [];
		foreach (['document_tab', 'document_tab_complete', 'document_tab_notes', 'paperless_public_url', 'paperless_link_group'] as $key) {
			if (array_key_exists(AppConstants::APP_ID . '.' . $key, $this->settings)) {
				$settings[$key] = $this->settings[AppConstants::APP_ID . '.' . $key];
			}
		}

		return $settings;
	}
}
