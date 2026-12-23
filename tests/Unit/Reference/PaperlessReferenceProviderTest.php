<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Reference;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Reference\PaperlessReferenceProvider;
use OCA\PaperlessUnifiedSearch\Search\PaperlessSearchProvider;
use OCA\PaperlessUnifiedSearch\Service\FilePictures;
use OCA\PaperlessUnifiedSearch\Tests\Unit\DocumentArchive;
use OCP\Collaboration\Reference\IPublicReferenceProvider;
use OCP\Collaboration\Reference\ISearchableReferenceProvider;
use OCP\Collaboration\Reference\Reference;
use OCP\Files\File;
use OCP\Files\IMimeTypeDetector;
use OCP\IL10N;
use OCP\IPreview;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The entry of the app in the smart picker, and the preview of a link to a document in Paperless
 * for each reader: ask() stands for a request of theirs to a Nextcloud whose cache of previews
 * serves everybody.
 */
final class PaperlessReferenceProviderTest extends TestCase {
	use DocumentArchive;

	private const FILE_LINK = 'https://cloud.example.com/index.php/f/4711';

	private const LINK = 'https://dms.example.com/documents/412/details';

	/** @var array<string, array<string, mixed>> the cache of the previews of Nextcloud, for all users */
	private array $previews = [];

	private int $fromCache = 0;

	protected function setUp(): void {
		$this->filledArchive();
		$this->settings[AppConstants::APP_ID . '.paperless_public_url'] = 'https://dms.example.com';
	}

	public function testThePickerListsTheDocumentsUnderTheNameOfTheSearch(): void {
		$provider = $this->provider(null);

		self::assertSame('paperless_unified_search-documents', $provider->getId());
		self::assertSame(AppConstants::APP_ID . '-documents', PaperlessReferenceProvider::ID);
		self::assertSame('Paperless-Dokumente', $provider->getTitle());
		self::assertSame(40, $provider->getOrder());
	}

	public function testTheIconIsTheAbsoluteUrlOfTheDarkIconOfThePicker(): void {
		self::assertSame(
			'https://cloud.example.com/custom_apps/paperless_unified_search/img/picker-dark.svg',
			$this->provider(null)->getIconUrl(),
		);
	}

	public function testThePickerSearchesThroughTheSearchProviderOfTheApp(): void {
		$provider = $this->provider(null);

		self::assertInstanceOf(ISearchableReferenceProvider::class, $provider);
		self::assertSame(['paperless_unified_search_documents'], $provider->getSupportedSearchProviderIds());
		self::assertSame([PaperlessSearchProvider::ID], $provider->getSupportedSearchProviderIds());
	}

	public function testDescribesItselfToThePickerAsNextcloudSendsIt(): void {
		// The answer of /ocs/v2.php/references/providers, from which the picker builds its menu.
		self::assertSame([
			'id' => 'paperless_unified_search-documents',
			'title' => 'Paperless-Dokumente',
			'icon_url' => 'https://cloud.example.com/custom_apps/paperless_unified_search/img/picker-dark.svg',
			'order' => 40,
			'search_providers_ids' => ['paperless_unified_search_documents'],
		], $this->provider(null)->jsonSerialize());
	}

	/**
	 * Nextcloud's own provider of file links renders the link of a result with the
	 * permissions of whoever reads it, so this one matches and resolves none.
	 */
	public function testLeavesTheLinkOfAResultToTheProviderOfFileLinks(): void {
		$this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$provider = $this->provider('jamie');

		self::assertFalse($provider->matchReference(self::FILE_LINK));
		self::assertNull($provider->resolveReference(self::FILE_LINK));
		self::assertSame([[], []], [$this->requests, $this->warnings]);
	}

	/**
	 * A link to a document shows its file as a result of the search does, and opens it in
	 * Nextcloud, not in Paperless.
	 */
	public function testALinkToADocumentShowsItsFile(): void {
		$file = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');

		self::assertSame([
			'richObjectType' => 'open-graph',
			'richObject' => $preview = [
				'id' => self::LINK,
				'name' => 'Electricity invoice',
				'description' => '12 August 2026 · Northstar Energy · Invoice',
				'thumb' => 'https://cloud.example.com/core.Preview.getPreviewByFileId?x=1600&y=630&fileId=' . $file->getId() . '&mimeFallback=1',
				'link' => 'https://cloud.example.com/files.view.showFile?fileid=' . $file->getId(),
			],
			'openGraphObject' => $preview,
			'accessible' => true,
		], $this->ask('jamie'));
	}

	/**
	 * So does one by the archive serial number, which leads to the same file, for nobody else.
	 */
	public function testALinkByTheArchiveSerialNumberShowsTheSameFile(): void {
		$this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$link = 'https://dms.example.com/asn/1287';
		$byId = $this->ask('jamie')['richObject'] ?? null;
		self::assertNotNull($byId);

		self::assertSame(['id' => $link] + $byId, $this->ask('jamie', $link)['richObject'] ?? null);
		self::assertNull($this->ask('sam', $link));
		self::assertNull($this->ask('jamie', 'https://dms.example.com/asn/1288'));
	}

	/**
	 * A document that Paperless knows little about shows the name of its file, and no text of
	 * Paperless reaches a client as a tag of HTML.
	 */
	public function testAPreviewIsText(): void {
		$this->file('/jamie/files/Paperless/Scan [P412].pdf');
		$this->archive = [['id' => 412]];
		self::assertSame(['Scan [P412].pdf', 'Scan [P412].pdf'], [$this->ask('jamie')['richObject']['name'] ?? null, $this->ask('jamie')['richObject']['description'] ?? null]);

		$this->archive = [['id' => 412, 'created' => 'at <b>noon</b>']];
		self::assertSame('at < b>noon< /b>', $this->ask('jamie')['richObject']['description'] ?? null);
	}

	/**
	 * The preview of one reader never reaches another, although one cache serves all: neither
	 * somebody who can't open a file of the document, for whom the link is as one to a document
	 * that Paperless doesn't have, nor somebody whose own file it is.
	 */
	public function testNoReaderGetsThePreviewOfAnother(): void {
		$this->file('/jamie/files/Paperless/Invoice [P412].pdf');
		$own = $this->file('/sam/files/Shared/Invoice [P412].pdf');
		$this->file('/robin/files/My notes [P412].pdf', 'robin');

		self::assertNotNull($this->ask('jamie'));
		self::assertNull($this->ask('robin'));
		self::assertNull($this->ask('robin', 'https://dms.example.com/documents/999/details'));
		self::assertNull($this->ask('alex'));
		self::assertNull($this->ask(null));
		self::assertSame('https://cloud.example.com/files.view.showFile?fileid=' . $own->getId(), $this->ask('sam')['richObject']['link'] ?? null);
		self::assertSame(0, $this->fromCache);
		self::assertCount(2, $this->previews);
	}

	/**
	 * Nextcloud keeps a preview for an hour, but asks for its key every time, which the app
	 * makes from what the reader may see now: after a share is taken back, or a new title, the
	 * preview from before is out of reach.
	 */
	public function testThePreviewFromBeforeAChangeIsOutOfReach(): void {
		$this->file('/jamie/files/Paperless/Invoice [P412].pdf');

		$first = $this->ask('jamie');
		self::assertSame($first, $this->ask('jamie'));
		self::assertSame(1, $this->fromCache);

		$this->archive[0]['title'] = 'Corrected invoice';
		self::assertSame('Corrected invoice', $this->ask('jamie')['richObject']['name'] ?? null);

		$this->visible['jamie'] = [];
		self::assertNull($this->ask('jamie'));
		self::assertSame(1, $this->fromCache);
	}

	/**
	 * Without the address in the settings, or for a link to another place, Nextcloud asks
	 * nobody, and shows the link as it does without the app.
	 */
	public function testOnlyTheAddressOfTheSettingsHasPreviews(): void {
		$this->file('/jamie/files/Paperless/Invoice [P412].pdf');

		self::assertNull($this->ask('jamie', 'https://example.com/documents/412/details'));
		$this->settings[AppConstants::APP_ID . '.paperless_public_url'] = '';
		self::assertNull($this->ask('jamie'));
		self::assertSame([], $this->requests);
		self::assertSame([], $this->searches);
	}

	/**
	 * Nextcloud asks several times about one link, which the app looks up once in a request,
	 * also when it finds nothing.
	 */
	public function testARequestLooksEachLinkUpOnce(): void {
		$this->file('/jamie/files/Paperless/Invoice [P412].pdf');

		$this->ask('jamie');
		self::assertCount(1, $this->searches);
		self::assertCount(3, $this->requests);

		$provider = $this->provider('sam');
		self::assertFalse($provider->matchReference(self::LINK));
		self::assertNull($provider->resolveReference(self::LINK));
		self::assertStringStartsWith('sam ', $provider->getCacheKey(self::LINK));
		self::assertCount(2, $this->searches);
	}

	/**
	 * A file that fails to answer leaves the link as it is, with the previews of the other links
	 * of the same text.
	 */
	public function testAFileThatFailsLeavesTheLinkAsItIs(): void {
		$file = $this->createStub(File::class);
		$file->method('getName')->willReturn('Invoice [P412].pdf');
		$file->method('getOwner')->willThrowException(new RuntimeException('The storage is gone.'));
		$this->visible['jamie'] = [$file];

		self::assertNull($this->ask('jamie'));
		self::assertSame([['The preview of a link to a document of Paperless failed ({errorType})', ['app' => AppConstants::APP_ID, 'errorType' => RuntimeException::class]]], $this->warnings);
	}

	/**
	 * A public page has no reader whose files could say anything.
	 */
	public function testAPublicPageHasNoPreviews(): void {
		$provider = $this->provider(null);

		self::assertNotInstanceOf(IPublicReferenceProvider::class, $provider);
		self::assertFalse($provider->matchReference(self::LINK));
		self::assertStringStartsWith(' ', $provider->getCacheKey(self::LINK));
		self::assertSame([], $this->warnings);
	}

	/**
	 * What a request of the reader for the preview of the link answers, as ReferenceManager of
	 * Nextcloud does: null for a link that the provider doesn't take, which Nextcloud then shows
	 * as without the app.
	 *
	 * @return ?array{richObject: array<string, mixed>, ...<string, mixed>}
	 */
	private function ask(?string $reader, string $link = self::LINK): ?array {
		$provider = $this->provider($reader);
		if (!$provider->matchReference($link)) {
			return null;
		}

		$key = md5($provider->getCachePrefix($link)) . '-' . md5($provider->getCacheKey($link));
		if (isset($this->previews[$key])) {
			$this->fromCache++;

			return Reference::fromCache($this->previews[$key])->jsonSerialize();
		}
		$reference = $provider->resolveReference($link);
		self::assertNotNull($reference);
		$this->previews[$key] = Reference::toCache($reference);

		return $reference->jsonSerialize();
	}

	/**
	 * The provider of a request of this reader, null for a public page.
	 */
	private function provider(?string $reader): PaperlessReferenceProvider {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnMap([['Paperless documents', [], 'Paperless-Dokumente']]);
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$urlGenerator->method('imagePath')->willReturnCallback(static fn (string $app, string $image): string => '/custom_apps/' . $app . '/img/' . $image);
		$urlGenerator->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => 'https://cloud.example.com' . $url);
		$urlGenerator->method('linkToRouteAbsolute')->willReturnCallback(static fn (string $route, array $parameters): string => 'https://cloud.example.com/' . $route . '?' . http_build_query($parameters));
		$previews = $this->createStub(IPreview::class);
		$previews->method('isAvailable')->willReturn(true);
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($reader === null ? null : $this->user($reader));

		return new PaperlessReferenceProvider(
			$l10n,
			$urlGenerator,
			$this->documentTabs($this->configService($this->accounts('archive'))),
			$this->details(),
			new FilePictures($previews, $this->createStub(IMimeTypeDetector::class), $urlGenerator),
			$session,
			$this->logger(),
		);
	}
}
