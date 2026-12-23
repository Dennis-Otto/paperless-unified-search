<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use Closure;
use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Files\File;
use OCP\IURLGenerator;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The documents of the widgets of the dashboard: of those that Paperless sends, the ones
 * whose file the user can open, by the rule of the search, and their items, each with the
 * preview of its file and what Paperless knows of the document. Every widget goes through
 * here, so that none shows a document that the search wouldn't.
 */
final class WidgetDocuments {
	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private IURLGenerator $urlGenerator,
		private NextcloudFileLocator $fileLocator,
		private PaperlessNames $names,
		private FilePictures $pictures,
		private LoggerInterface $logger,
		private DocumentOwners $documentOwners,
	) {
	}

	/**
	 * The documents whose file the user can open, each with that file, by their IDs.
	 *
	 * @param list<array<array-key, mixed>> $documents
	 * @param bool $filesFailed becomes true when a file failed to answer, which may have been
	 *                          one that the user can open
	 * @return array<int, array{array<array-key, mixed>, File}>
	 */
	public function openable(IUser $user, string $archiveOwner, array $documents, bool &$filesFailed): array {
		$ids = [];
		foreach ($documents as $document) {
			$id = self::idOf($document);
			if ($id !== null) {
				$ids[] = $id;
			}
		}
		[$visibleIds, $documentUsers] = $this->documentOwners->forUser($user, $ids, $documents);
		$found = $this->fileLocator->findAllForUser($user, $visibleIds, $archiveOwner, $documentUsers);
		$filesFailed = $filesFailed || $found->error !== null;

		$openable = [];
		foreach ($documents as $document) {
			$id = self::idOf($document);
			if ($id !== null && isset($found->files[$id])) {
				$openable[$id] = [$document, $found->files[$id]];
			}
		}

		return $openable;
	}

	/**
	 * The items of these documents, in their order, with the names of their correspondents,
	 * types and tags. A file that fails to answer costs only its own item.
	 *
	 * @param list<array{array<array-key, mixed>, File}> $shown the documents, each with its file
	 * @param Closure(array<array-key, mixed>): array{string, string} $moment the day that the
	 *                                                                        line of a document begins with, as the user reads it, or '' for none, and its
	 *                                                                        sinceId, by which a client asks for the items after it
	 * @return list<WidgetItem>
	 */
	public function itemsOf(array $shown, Closure $moment): array {
		$names = $this->names->of(array_column($shown, 0));

		$items = [];
		$leftOut = 0;
		$firstError = null;
		foreach ($shown as [$document, $file]) {
			try {
				[$day, $sinceId] = $moment($document);
				$items[] = $this->itemOf($document, $file, $names, $day, $sinceId);
			} catch (Throwable $error) {
				$leftOut++;
				$firstError ??= $error;
			}
		}

		if ($firstError !== null) {
			$this->logger->warning('The dashboard left out {count} Paperless document(s) whose files failed to answer ({errorType})', [
				'app' => AppConstants::APP_ID,
				'count' => $leftOut,
				'errorType' => $firstError::class,
			]);
		}

		return $items;
	}

	/**
	 * The item of a document: its title, a line with its day, its correspondent, its type
	 * and its tags, such as "Aug 27, 2026 · ACME Energy · Invoice · unpaid", the link of its
	 * file in Files, and the preview of the file.
	 *
	 * @param array<array-key, mixed> $document
	 * @param array<string, array<int, string>> $names the names of correspondents, types and tags, as PaperlessNames finds them
	 */
	private function itemOf(array $document, File $file, array $names, string $day, string $sinceId): WidgetItem {
		/** @psalm-suppress MixedAssignment The title is checked before use. */
		$title = $document['title'] ?? null;
		$title = is_string($title) ? PlainText::oneLine($title) : '';
		if ($title === '') {
			$title = $file->getName();
		}

		return new WidgetItem(
			$title,
			PlainText::withoutMarkup(implode(' · ', [...($day === '' ? [] : [$day]), ...PaperlessNames::shownOf($document, $names)])),
			$this->urlGenerator->linkToRouteAbsolute('files.view.showFile', ['fileid' => $file->getId()]),
			$this->pictures->urlOf($file),
			$sinceId,
		);
	}

	/**
	 * @param array<array-key, mixed> $document
	 */
	private static function idOf(array $document): ?int {
		/** @psalm-suppress MixedAssignment The ID is checked before use. */
		$id = $document['id'] ?? null;

		return is_int($id) ? $id : null;
	}
}
