<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Reference;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Search\PaperlessSearchProvider;
use OCA\PaperlessUnifiedSearch\Service\DocumentDetails;
use OCA\PaperlessUnifiedSearch\Service\DocumentTabs;
use OCA\PaperlessUnifiedSearch\Service\FilePictures;
use OCA\PaperlessUnifiedSearch\Service\PlainText;
use OCP\Collaboration\Reference\ADiscoverableReferenceProvider;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\ISearchableReferenceProvider;
use OCP\Collaboration\Reference\Reference;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * "Paperless documents" in Nextcloud's smart picker, the menu that "/" opens in Talk,
 * Text, Collectives, Deck and Mail. The picker searches through the search provider of
 * the app, with the same rules of who sees which document, and inserts the link of the
 * chosen result: the Files link of its synchronized file, which Nextcloud's own provider of
 * file links renders with the permissions of whoever reads it.
 *
 * And the preview of a link to a document in Paperless that somebody pasted there, once the
 * administrators named the address of Paperless in the browser: the file of the document, for
 * a reader who can open it, by the rules of the search (DocumentDetails). For everyone else the
 * provider doesn't take the link at all, so that Nextcloud shows it as it does without the app,
 * whether Paperless has the document or not. The provider is none for public pages, whose
 * readers Nextcloud doesn't know.
 *
 * @psalm-import-type Facts from DocumentDetails
 */
final class PaperlessReferenceProvider extends ADiscoverableReferenceProvider implements ISearchableReferenceProvider {
	public const ID = AppConstants::APP_ID . '-documents';

	/**
	 * What this request found for each link of each user, null for one without a preview:
	 * Nextcloud asks several times about the same link.
	 *
	 * @var array<string, array<string, ?IReference>>
	 */
	private array $previews = [];

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private IL10N $l10n,
		private IURLGenerator $urlGenerator,
		private DocumentTabs $tabs,
		private DocumentDetails $details,
		private FilePictures $pictures,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
	}

	public function getId(): string {
		return self::ID;
	}

	public function getTitle(): string {
		return $this->l10n->t('Paperless documents');
	}

	/**
	 * The place in the picker: the one of the search provider in Nextcloud's search.
	 */
	public function getOrder(): int {
		return 40;
	}

	/**
	 * A dark icon, as the picker expects it: its dark theme inverts the icons of the
	 * providers, which would turn the colors of the icon of the app into others.
	 */
	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL(
			$this->urlGenerator->imagePath(AppConstants::APP_ID, 'picker-dark.svg'),
		);
	}

	/**
	 * @return list<string>
	 */
	public function getSupportedSearchProviderIds(): array {
		return [PaperlessSearchProvider::ID];
	}

	/**
	 * Whether the text is a link to a document in Paperless, by its ID or by its archive serial
	 * number, of which the reader can open a file. The provider takes no other link, so that
	 * every other reader sees what Nextcloud shows of it without the app. The link of a result
	 * of the picker leads to its file, which Nextcloud's own provider takes.
	 */
	public function matchReference(string $referenceText): bool {
		return $this->previewOf($referenceText) !== null;
	}

	public function resolveReference(string $referenceText): ?IReference {
		return $this->previewOf($referenceText);
	}

	public function getCachePrefix(string $referenceId): string {
		return self::ID;
	}

	/**
	 * The key under which Nextcloud keeps a preview for an hour: the reader, and all that the
	 * preview shows. Nextcloud asks for it with every request, so the app decides every time
	 * anew what this reader may see, and the cache can only give back what they would get now:
	 * never the preview of someone else, nor one from before a share was taken back.
	 */
	public function getCacheKey(string $referenceId): string {
		$preview = $this->previewOf($referenceId);

		return $this->reader() . ' ' . hash('sha256', serialize($preview === null ? null : Reference::toCache($preview)));
	}

	private function reader(): string {
		return $this->userSession->getUser()?->getUID() ?? '';
	}

	/**
	 * The preview of the link for the reader, or null for a link that none belongs to, or
	 * whose document has no file that the reader can open. One that fails has none either, so
	 * that it doesn't take the previews of the other links of a text with it.
	 */
	private function previewOf(string $link): ?IReference {
		$reader = $this->reader();
		if (!array_key_exists($link, $this->previews[$reader] ?? [])) {
			$this->previews[$reader][$link] = $this->lookUp($link);
		}

		return $this->previews[$reader][$link];
	}

	private function lookUp(string $link): ?IReference {
		$documentId = $this->tabs->documentIdIn($link);
		$archiveNumber = $this->tabs->archiveNumberIn($link);
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		try {
			$found = match (true) {
				$documentId !== null => $this->details->ofDocument($user, $documentId),
				$archiveNumber !== null => $this->details->ofArchiveNumber($user, $archiveNumber),
				default => null,
			};

			return $found === null ? null : $this->describe($link, ...$found);
		} catch (Throwable $error) {
			$this->logger->warning('The preview of a link to a document of Paperless failed ({errorType})', [
				'app' => AppConstants::APP_ID,
				'errorType' => $error::class,
			]);

			return null;
		}
	}

	/**
	 * The preview as a result of the search shows the document: its title, and a line with its
	 * date, its correspondent and its type, or else the name of the file, and the picture of the
	 * file where Nextcloud draws one. It opens the file in Nextcloud.
	 *
	 * @param Facts $facts
	 */
	private function describe(string $link, array $facts, File $file): IReference {
		$line = array_filter([$facts['created'], $facts['correspondent'], $facts['documentType']], static fn (string $fact): bool => $fact !== '');
		$preview = new Reference($link);
		$preview->setTitle($facts['title']);
		$preview->setDescription(PlainText::withoutMarkup($line === [] ? $file->getName() : implode(' · ', $line)));
		$preview->setImageUrl($this->pictures->forLinkTo($file));
		$preview->setUrl($this->urlGenerator->linkToRouteAbsolute('files.view.showFile', ['fileid' => $file->getId()]));

		return $preview;
	}
}
