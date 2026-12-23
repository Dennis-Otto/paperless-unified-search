<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use Closure;
use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Model\FoundFiles;
use OCP\Files\File;
use OCP\IDateTimeFormatter;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * What Paperless knows about the document of one file, for the tab in the sidebar of Files, and
 * about the document of a link that somebody pasted, for its preview.
 * The file decides, by the rules of the search (NextcloudFileLocator): one that the user can
 * open and that stands for the document, which its owner or its place says, never its name
 * alone. A file that stands for none gets the same answer whatever the reason, so that a name
 * with the marker of a document tells nothing about it, not even whether it exists, and so
 * does a link to a document without such a file.
 *
 * Unless the administrators let the tab show everything, it shows what a result of the search
 * shows the same user of the same document and nothing else (DocumentTab). The app
 * keeps nothing of a document in a cache: every answer is made for the user who asks, from an
 * answer of Paperless of that moment. Nextcloud itself keeps the preview of a link, under a key
 * that only the same answer for the same user has (PaperlessReferenceProvider).
 *
 * @psalm-import-type Field from CustomFields
 * @psalm-import-type LinkedDocument from CustomFields
 * @psalm-import-type Note from DocumentNotes
 * @psalm-type Facts = array{id: int, title: string, created: string, correspondent: string, documentType: string}
 * @psalm-type Document = array{id: int, title: string, created: string, correspondent: string, documentType: string, link: string, archiveNumber?: ?int, tags?: list<array{name: string, color: string}>, fields?: list<Field>, notes?: list<Note>}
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

	/** The ID of no document of Paperless, for an archive serial number that none has. */
	private const NO_DOCUMENT = PHP_INT_MAX;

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
		$tab = $this->configService->getDocumentTab();
		$found = $tab->shown
			? $this->find($user, fn (string $archiveOwner, ?array $documentUsers): FoundFiles => $this->fileLocator->findByFileId($user, $fileId, $archiveOwner, $documentUsers), $tab->complete, $tab->notes)
			: self::NONE;
		if (is_string($found)) {
			return ['state' => $found];
		}

		[$documentId, $document, $file] = $found;
		$details = $this->factsOf($documentId, $document, $file);
		$details['link'] = $this->tabs->linkFor($user, $documentId) ?? '';

		if ($tab->complete) {
			$details += $this->more($user, $document);
		}
		if ($tab->notes) {
			$details['notes'] = DocumentNotes::of($document, $this->dateTimeFormatter);
		}

		return ['state' => self::DOCUMENT, 'document' => $details];
	}

	/**
	 * What a result of the search shows of the document with this ID, and the file of the user
	 * that stands for it, for the preview of a link to the document; whether the tab shows, and
	 * whether it shows more, doesn't matter here. Null for a document without such a file,
	 * whatever the reason, as for one that Paperless doesn't have, and while Paperless doesn't
	 * answer.
	 *
	 * @return ?array{Facts, File}
	 * @throws Throwable the error of the file, when it fails to answer
	 */
	public function ofDocument(IUser $user, int $documentId): ?array {
		$found = $this->find($user, fn (string $archiveOwner, ?array $documentUsers): FoundFiles => $this->fileLocator->findAllForUser($user, [$documentId], $archiveOwner, $documentUsers), false, false);

		return is_string($found) ? null : [$this->factsOf(...$found), $found[2]];
	}

	/**
	 * The same for the document with this archive serial number. Here only Paperless knows
	 * which document is meant, so it is asked first, for every number and for every user alike:
	 * a number that no document has then takes the same steps as the one of a document that the
	 * user may not see.
	 *
	 * @return ?array{Facts, File}
	 * @throws Throwable the error of the file, when it fails to answer
	 */
	public function ofArchiveNumber(IUser $user, int $number): ?array {
		$archiveOwner = $this->archiveOwner();
		if ($archiveOwner === null) {
			return null;
		}
		$documents = $this->ask(fn (): array => $this->paperlessApi->findDocumentByArchiveNumber($number));
		if (!is_array($documents)) {
			return null;
		}

		$documentId = array_key_first($documents) ?? self::NO_DOCUMENT;
		$found = $this->shownTo($user, $documentId, $documents[$documentId] ?? null, fn (array $documentUsers): FoundFiles => $this->fileLocator->findAllForUser($user, [$documentId], $archiveOwner, $documentUsers));

		return is_string($found) ? null : [$this->factsOf(...$found), $found[2]];
	}

	/**
	 * The document of the files that a lookup finds for the user, of several documents the last
	 * one: its ID, what Paperless sends of it, and its file, or why there is none.
	 *
	 * @param Closure(string, ?array<int, string>): FoundFiles $lookup the files by the archive
	 *                                                                 account and the users of the
	 *                                                                 documents, as
	 *                                                                 NextcloudFileLocator takes them
	 * @param bool $complete as PaperlessApiService::findDocument() takes it
	 * @param bool $notes the same
	 * @return array{int, array<array-key, mixed>, File}|self::NONE|self::AWAY
	 * @throws Throwable the error of the file, when it fails to answer
	 */
	private function find(IUser $user, Closure $lookup, bool $complete, bool $notes): array|string {
		$archiveOwner = $this->archiveOwner();
		if ($archiveOwner === null) {
			return self::NONE;
		}

		// First without Paperless, which most files with a marker that somebody gave them, and
		// most links that somebody else can follow, don't even reach. Only where the owner of
		// the document, its tags or a saved view let the files of other accounts than the
		// archive account stand for it does Paperless have to say more.
		$othersCount = $this->configService->hasArchivesOfEachOwner() || ($this->userTags->restricts($user->getUID()) && $this->configService->isSyncArchive());
		$found = $lookup($archiveOwner, $othersCount ? null : []);
		$documentId = array_key_last(self::filesOf($found));
		if ($documentId === null) {
			return self::NONE;
		}

		$document = $this->ask(fn (): ?array => $this->paperlessApi->findDocument($documentId, $complete, $notes));

		return is_string($document)
			? $document
			: $this->shownTo($user, $documentId, $document, static fn (array $documentUsers): FoundFiles => $othersCount ? $lookup($archiveOwner, $documentUsers) : $found);
	}

	/**
	 * The archive account, or null while the search can show nothing: without one, or without a
	 * Paperless to ask.
	 */
	private function archiveOwner(): ?string {
		$archiveOwner = $this->configService->getArchiveOwner();

		return $archiveOwner === '' || !$this->configService->isConfigured() ? null : $archiveOwner;
	}

	/**
	 * What Paperless answers to the question for a document, or that it doesn't answer, in which
	 * case it rests with the search.
	 *
	 * @template TAnswer of ?array
	 * @param Closure(): TAnswer $question
	 * @return TAnswer|self::AWAY
	 */
	private function ask(Closure $question): array|string|null {
		$url = $this->configService->getUrl();
		if ($this->rest->isResting($url)) {
			return self::AWAY;
		}

		try {
			return $question();
		} catch (Throwable $error) {
			$this->logger->warning('Paperless did not answer for the tab in the sidebar of Files or the preview of a link ({errorType})', [
				'app' => AppConstants::APP_ID,
				'errorType' => $error::class,
			]);
			$this->rest->restAfter($url, $error);

			return self::AWAY;
		}
	}

	/**
	 * A document with the file of the user that stands for it, by what Paperless says of its
	 * owner and its tags, or that there is none. A document that Paperless doesn't have takes the
	 * same steps as one of somebody else, so that the time to the answer tells the two apart no
	 * more than the answer does.
	 *
	 * @param ?array<array-key, mixed> $document what Paperless sent of it, null for nothing
	 * @param Closure(array<int, string>): FoundFiles $lookup the files by the users of the
	 *                                                        documents, as NextcloudFileLocator
	 *                                                        takes them
	 * @return array{int, array<array-key, mixed>, File}|self::NONE
	 * @throws Throwable the error of the file, when it fails to answer
	 */
	private function shownTo(IUser $user, int $documentId, ?array $document, Closure $lookup): array|string {
		[$visibleIds, $documentUsers] = $this->documentOwners->forUser($user, [$documentId], [$document ?? ['id' => $documentId, 'owner' => self::NOBODY, 'tags' => []]]);
		if ($visibleIds === []) {
			return self::NONE;
		}
		$file = self::filesOf($lookup($documentUsers))[$documentId] ?? null;

		return $document === null || $file === null ? self::NONE : [$documentId, $document, $file];
	}

	/**
	 * The files of a lookup by the ID of the document that each stands for.
	 *
	 * @return array<int, File>
	 * @throws Throwable the error of the first file that failed to answer, when no other one was found
	 */
	private static function filesOf(FoundFiles $found): array {
		if ($found->files === [] && $found->error !== null) {
			throw $found->error;
		}

		return $found->files;
	}

	/**
	 * What a result of the search shows of the document.
	 *
	 * @param array<array-key, mixed> $document
	 * @return Facts
	 */
	private function factsOf(int $documentId, array $document, File $file): array {
		$names = $this->names->of([$document], array_diff_key(PaperlessNames::FIELDS, PaperlessNames::TAGS));

		return [
			'id' => $documentId,
			'title' => self::titleOf($document, $file),
			'created' => CreatedDate::of($document, $this->dateTimeFormatter),
			'correspondent' => PaperlessNames::namesOf($document, PaperlessNames::CORRESPONDENT, $names)[0] ?? '',
			'documentType' => PaperlessNames::namesOf($document, PaperlessNames::DOCUMENT_TYPE, $names)[0] ?? '',
		];
	}

	/**
	 * The title of the document, or the name of its file for one without a title.
	 *
	 * @param array<array-key, mixed> $document
	 */
	private static function titleOf(array $document, File $file): string {
		$title = isset($document['title']) && is_string($document['title']) ? trim($document['title']) : '';

		return $title === '' ? $file->getName() : $title;
	}

	/**
	 * What no result of the search shows of a document: its archive serial number, every tag
	 * with its color but the one of the inbox, which says nothing about the document
	 * (PaperlessApiService::findNames()), and its custom fields.
	 *
	 * @param array<array-key, mixed> $document
	 * @return array{archiveNumber: ?int, tags: list<array{name: string, color: string}>, fields: list<Field>}
	 */
	private function more(IUser $user, array $document): array {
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
		$definitions = $objects[PaperlessObjects::CUSTOM_FIELDS] ?? [];

		return [
			'archiveNumber' => is_int($number) ? $number : null,
			'tags' => $tags,
			'fields' => CustomFields::of($document, $definitions, $this->dateTimeFormatter, $this->linked($user, CustomFields::linkedIdsOf($document, $definitions))),
		];
	}

	/**
	 * Those of the documents that custom fields link of which the user can open a file, by the
	 * rule of the search, each with its title and the ID of the file. Whether Paperless has
	 * another one takes the same request and says the same, nothing. The links only add to the
	 * document: a lookup that fails leaves them out.
	 *
	 * @param list<int> $documentIds
	 * @return array<int, LinkedDocument> by the ID of the document
	 */
	private function linked(IUser $user, array $documentIds): array {
		if ($documentIds === []) {
			return [];
		}

		$linked = [];
		try {
			$documents = $this->paperlessApi->findLinkedDocuments($documentIds);
			[$visibleIds, $documentUsers] = $this->documentOwners->forUser($user, array_keys($documents), $documents);
			foreach ($this->fileLocator->findAllForUser($user, $visibleIds, $this->configService->getArchiveOwner(), $documentUsers)->files as $documentId => $file) {
				$linked[$documentId] = ['title' => self::titleOf($documents[$documentId], $file), 'file' => $file->getId()];
			}
		} catch (Throwable $error) {
			$this->logger->warning('The documents that a document of Paperless links could not be looked up ({errorType})', [
				'app' => AppConstants::APP_ID,
				'errorType' => $error::class,
			]);
		}

		return $linked;
	}
}
