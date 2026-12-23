<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit;

use DateTime;
use DateTimeZone;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\FilePictures;
use OCA\PaperlessUnifiedSearch\Service\NextcloudFileLocator;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\PaperlessNames;
use OCA\PaperlessUnifiedSearch\Service\WidgetDocuments;
use OCP\Files\IMimeTypeDetector;
use OCP\Files\IRootFolder;
use OCP\ICacheFactory;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IPreview;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * What the widgets of the dashboard need of Nextcloud: its URLs, its dates for a user in
 * Berlin in English, a cache in memory, and the documents of a widget with the files of
 * Files. For a test that uses AppServices, Files and Owners as well.
 *
 * @psalm-require-extends \PHPUnit\Framework\TestCase
 */
trait Widgets {
	private MemoryCache $cache;

	/** @var list<array{DateTime, string, ?DateTimeZone}> each date that the dashboard formatted, with its format and timezone */
	private array $formatted = [];

	private function cacheFactory(): ICacheFactory {
		$cacheFactory = $this->createStub(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->cache);

		return $cacheFactory;
	}

	private function widgetTexts(): IL10N {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		return $l10n;
	}

	private function widgetUrls(): IURLGenerator {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$urlGenerator->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $parameters): string => match ($route) {
				'files.view.showFile' => 'https://cloud.example.com/f/' . $parameters['fileid'],
				'files.view.indexView' => 'https://cloud.example.com/apps/files/' . $parameters['view'],
				'core.Preview.getPreviewByFileId' => 'https://cloud.example.com/index.php/core/preview?' . http_build_query($parameters),
				'settings.PersonalSettings.index' => 'https://cloud.example.com/settings/user/' . $parameters['section'],
			},
		);
		$urlGenerator->method('imagePath')->willReturnCallback(static fn (string $app, string $image): string => '/apps/' . $app . '/img/' . $image);
		$urlGenerator->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => 'https://cloud.example.com' . $url);

		return $urlGenerator;
	}

	/**
	 * Nextcloud's formatter of dates for a user in Berlin, in English.
	 */
	private function widgetDates(): IDateTimeFormatter {
		$dateTimeFormatter = $this->createStub(IDateTimeFormatter::class);
		$dateTimeFormatter->method('formatDate')->willReturnCallback(
			function (DateTime $date, string $format = 'long', ?DateTimeZone $timeZone = null): string {
				$this->formatted[] = [$date, $format, $timeZone];

				return (clone $date)->setTimezone($timeZone ?? new DateTimeZone('Europe/Berlin'))->format('M j, Y');
			},
		);

		return $dateTimeFormatter;
	}

	private function widgetDocuments(PaperlessApiService $paperlessApi, ConfigService $configService, IUserManager $accounts, LoggerInterface $logger, ?IRootFolder $root = null): WidgetDocuments {
		$urlGenerator = $this->widgetUrls();
		$previewManager = $this->createStub(IPreview::class);
		$previewManager->method('isMimeSupported')->willReturn(true);

		return new WidgetDocuments(
			$urlGenerator,
			new NextcloudFileLocator($root ?? $this->rootFolder(), $logger),
			new PaperlessNames($paperlessApi, $configService, $this->cacheFactory(), $logger),
			new FilePictures($previewManager, $this->createStub(IMimeTypeDetector::class), $urlGenerator),
			$logger,
			$this->documentOwners($paperlessApi, $configService, $accounts, $this->cacheFactory()),
		);
	}
}
