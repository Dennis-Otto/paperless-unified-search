<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCP\Files\File;
use OCP\Files\IMimeTypeDetector;
use OCP\IPreview;
use OCP\IURLGenerator;

/**
 * The picture of the file of a document, which a result of the search and an entry of
 * the dashboard show: both link the same preview, which the browser loads only once. And the
 * larger one below a link to the document.
 */
final class FilePictures {
	/**
	 * The size of the preview of a file in pixels: twice the size at which Nextcloud's
	 * search shows it, for screens of twice the density, and about twice the size of an
	 * entry of the dashboard.
	 */
	public const PREVIEW_SIZE = 64;

	/**
	 * The size of the preview of a file below a link to its document, the one that Nextcloud
	 * gives a link to a file, so that it draws the picture once for both.
	 */
	private const LINK_WIDTH = 1600;
	private const LINK_HEIGHT = 630;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private IPreview $previewManager,
		private IMimeTypeDetector $mimeTypeDetector,
		private IURLGenerator $urlGenerator,
	) {
	}

	/**
	 * The picture of a file, as an absolute URL, which the apps for phones load as well:
	 * its preview, for a type of file of which Nextcloud draws previews, as its search of
	 * files shows it, or else the icon of the type; the icon of the app only when Nextcloud
	 * has none. Should a preview fail, Nextcloud answers with the icon of the type.
	 */
	public function urlOf(File $file): string {
		if ($this->previewManager->isMimeSupported($file->getMimetype())) {
			return $this->previewOf($file, self::PREVIEW_SIZE, self::PREVIEW_SIZE);
		}

		$icon = $this->mimeTypeDetector->mimeTypeIcon($file->getMimetype());
		if ($icon === '') {
			$icon = $this->urlGenerator->imagePath(AppConstants::APP_ID, 'app.svg');
		}

		return $this->urlGenerator->getAbsoluteURL($icon);
	}

	/**
	 * The preview of a file for a link to its document, as an absolute URL, or null for a file
	 * of which Nextcloud draws none, such as a PDF unless an administrator enabled it, or a file
	 * in an external storage without previews: the icon of the type would fill two fifths of the
	 * space and say nothing.
	 */
	public function forLinkTo(File $file): ?string {
		return $this->previewManager->isAvailable($file) ? $this->previewOf($file, self::LINK_WIDTH, self::LINK_HEIGHT) : null;
	}

	private function previewOf(File $file, int $width, int $height): string {
		return $this->urlGenerator->linkToRouteAbsolute('core.Preview.getPreviewByFileId', [
			'x' => $width,
			'y' => $height,
			'fileId' => $file->getId(),
			'mimeFallback' => true,
		]);
	}
}
