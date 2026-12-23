<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCP\Files\File;
use OCP\IDateTimeFormatter;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * What Paperless knows about the document of one file, for the tab in the sidebar of Files.
 * The file decides, by the rules of the search (NextcloudFileLocator): one that the user can
 * open and that stands for the document, which its owner or its place says, never its name
 * alone. A file that stands for none gets the same answer whatever the reason, so that a name
 * with the marker of a document tells nothing about it, not even whether it exists.
 *
 * Unless the administrators let the tab show everything, it shows what a result of the search
 * shows the same user of the same document and nothing else (DocumentTab). Nothing of a
 * document stays in a cache of Nextcloud: every answer is made for the user who asks, from an
 * answer of Paperless of that moment.
 *
 * @psalm-import-type Field from CustomFields
 * @psalm-type Document = array{id: int, title: string, created: string, correspondent: string, documentType: string, link: string, archiveNumber?: ?int, tags?: list<array{name: string, color: string}>, fields?: list<Field>}
 */
final class DocumentDetails {
	/** The file stands for no document that the user may see. */
	public const NONE = 'none';

	/** The file may stand for a document, but Paperless doesn't answer. */
	public const AWAY = 'away';

	/** The document of the file. */
	public const DOCUMENT = 'document';

	/** The ID of no user of Paperless, the owner of a document that it doesn't have. */
	private const NOBODY = PHP_INT_MAX;

	/** A color as Paperless sends it, such as #a6cee3. */
	private const COLOR = '/^#[0-9a-f]{6}$/i';

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private PaperlessApiService $paperlessApi,
		private NextcloudFileLocator $fileLocator,
		private DocumentOwners $documentOwners,
		private UserTags $userTags,
		private PaperlessNames $names,
		private PaperlessObjects $objects,
		private DocumentTabs $tabs,
		private SearchRest $rest,
		private IDateTimeFormatter $dateTimeFormatter,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * The document that this file of the user stands for: of a file with the markers of
	 * several documents the last one, as for Find similar documents in Paperless.
	 *
	 * @return array{state: self::NONE|self::AWAY}|array{state: self::DOCUMENT, document: Document}
	 * @throws Throwable the error of the file, when it fails to answer
	 */
	public function of(IUser $user, int $fileId): array {
		$archiveOwner = $this->configService->getArchiveOwner();
		if (!$this->configService->getDocumentTab()->shown || $archiveOwner === '' || !$this->configService->isConfigured()) {
			return ['state' => self::NONE];
		}

		// First without Paperless, which most files with a marker that somebody gave them don't
		// even reach. Only where the owner of the document or its tags let the files of other
		// accounts than the archive account stand for it does Paperless have to say more.
		$userId = $user->getUID();
		$othersCount = $this->configService->hasArchivesOfEachOwner() || ($this->userTags->restricts($userId) && $this->configService->isSyncArchive());
		$documentId = array_key_last($this->filesOf($user, $fileId, $archiveOwner, $othersCount ? null : []));
		if ($documentId === null) {
			return ['state' => self::NONE];
		}

		$url = $this->configService->getUrl();
		if ($this->rest->isResting($url)) {
			return ['state' => self::AWAY];
		}
		try {
			$document = $this->paperlessApi->findDocument($documentId, $this->configService->getDocumentTab()->complete);
		} catch (Throwable $error) {
			$this->logger->warning('Paperless did not answer for the tab in the sidebar of Files ({errorType})', [
				'app' => AppConstants::APP_ID,
				'errorType' => $error::class,
			]);
			$this->rest->restAfter($url, $error);

			return ['state' => self::AWAY];
		}

		// A document that Paperless doesn't have takes the same steps as one of somebody else, so
		// that the time to the answer tells the two apart no more than the answer does.
		[$visibleIds, $documentUsers] = $this->documentOwners->forUser($user, [$documentId], [$document ?? ['id' => $documentId, 'owner' => self::NOBODY, 'tags' => []]]);
		$file = $visibleIds === [] ? null : ($this->filesOf($user, $fileId, $archiveOwner, $documentUsers)[$documentId] ?? null);

		return $document === null || $file === null ? ['state' => self::NONE] : ['state' => self::DOCUMENT, 'document' => $this->describe($user, $documentId, $document, $file)];
	}

	/**
	 * The file by the ID of each document that it stands for.
	 *
	 * @param ?array<int, string> $documentUsers as NextcloudFileLocator::findByFileId() takes them
	 * @return array<int, File>
	 * @throws Throwable the error of the file, when it fails to answer
	 */
	private function filesOf(IUser $user, int $fileId, string $archiveOwner, ?array $documentUsers): array {
		$found = $this->fileLocator->findByFileId($user, $fileId, $archiveOwner, $documentUsers);
		if ($found->files === [] && $found->error !== null) {
			throw $found->error;
		}

		return $found->files;
	}

	/**
	 * What the tab shows of the document: what a result of the search shows, and with the
	 * choice of the administrators the rest.
	 *
	 * @param array<array-key, mixed> $document
	 * @return Document
	 */
	private function describe(IUser $user, int $documentId, array $document, File $file): array {
		$names = $this->names->of([$document], array_diff_key(PaperlessNames::FIELDS, PaperlessNames::TAGS));
		$title = isset($document['title']) && is_string($document['title']) ? trim($document['title']) : '';
		$details = [
			'id' => $documentId,
			'title' => $title === '' ? $file->getName() : $title,
			'created' => CreatedDate::of($document, $this->dateTimeFormatter),
			'correspondent' => PaperlessNames::namesOf($document, PaperlessNames::CORRESPONDENT, $names)[0] ?? '',
			'documentType' => PaperlessNames::namesOf($document, PaperlessNames::DOCUMENT_TYPE, $names)[0] ?? '',
			'link' => $this->tabs->linkFor($user, $documentId) ?? '',
		];

		return $this->configService->getDocumentTab()->complete ? $details + $this->more($document) : $details;
	}

	/**
	 * What no result of the search shows of a document: its archive serial number, every tag
	 * with its color but the one of the inbox, which says nothing about the document
	 * (PaperlessApiService::findNames()), and its custom fields.
	 *
	 * @param array<array-key, mixed> $document
	 * @return array{archiveNumber: ?int, tags: list<array{name: string, color: string}>, fields: list<Field>}
	 */
	private function more(array $document): array {
		$objects = $this->objects->of([
			PaperlessObjects::TAGS => array_values(PaperlessNames::idsIn([$document], 'tags')),
			PaperlessObjects::CUSTOM_FIELDS => CustomFields::idsOf($document),
		]);

		$tags = [];
		foreach ($objects[PaperlessObjects::TAGS] ?? [] as $tag) {
			$name = is_string($tag['name'] ?? null) ? PlainText::oneLine($tag['name']) : '';
			$color = is_string($tag['color'] ?? null) && preg_match(self::COLOR, $tag['color']) === 1 ? $tag['color'] : '';
			if ($name !== '' && ($tag['is_inbox_tag'] ?? null) !== true) {
				$tags[] = ['name' => $name, 'color' => $color];
			}
		}
		/** @psalm-suppress MixedAssignment The number is checked before use. */
		$number = $document['archive_serial_number'] ?? null;

		return [
			'archiveNumber' => is_int($number) ? $number : null,
			'tags' => $tags,
			'fields' => CustomFields::of($document, $objects[PaperlessObjects::CUSTOM_FIELDS] ?? [], $this->dateTimeFormatter),
		];
	}
}
