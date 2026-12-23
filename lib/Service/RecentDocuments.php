<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use Closure;
use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessQueryRejected;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The documents that the dashboard lists: those that Paperless added last, and those that
 * the own search of a user finds. They are the same for every user, since every request to
 * Paperless carries the token of the settings: the distributed cache of Nextcloud keeps each
 * page of them for a minute, for all users, and each user sees those whose file they can
 * open. A list that Paperless didn't send rests for a minute as well, so that no dashboard
 * waits for it again meanwhile.
 */
final class RecentDocuments {
	/**
	 * How many documents Paperless sends on a page, newest first: as many as on a page of
	 * its own, of which a user may open only a few.
	 */
	public const COUNT = 25;

	/**
	 * How many pages of the newest documents the dashboard of a user asks for at most, while
	 * fewer of them than it shows have a file that the user can open: the 100 newest.
	 */
	public const MOST_PAGES = 4;

	/** The seconds that the cache keeps the documents, and a Paperless that sent none. */
	private const TTL = 60;

	private ?ICache $cache = null;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private PaperlessApiService $paperlessApi,
		private ConfigService $configService,
		private ICacheFactory $cacheFactory,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * A page of the newest documents of Paperless, newest first, with the fields that the
	 * dashboard shows and whether Paperless has older ones on a further page, or null when
	 * Paperless didn't send it, now or within the last minute: of all documents, or with the
	 * IDs of some tags only of those with at least one of them, for the users who may see
	 * only those (decision 0015), which the cache keeps apart, as it keeps each page.
	 *
	 * @param ?list<int> $tagIds
	 * @param int $page the page, from 1, with as many documents as COUNT
	 * @return ?array{documents: list<array<array-key, mixed>>, more: bool}
	 */
	public function find(?array $tagIds = null, int $page = 1): ?array {
		return $this->page(
			sprintf('%s page %d', self::tagsIn($tagIds), $page),
			$page,
			fn (): array => $this->paperlessApi->findRecentDocuments(self::COUNT, self::withTags($tagIds), $page),
		);
	}

	/**
	 * A page of the documents that a term finds, the latest first, as find() has it: for the
	 * dashboard of a user with a search of their own. The cache keeps it for every user with
	 * the same term and the same tags.
	 *
	 * @param ?list<int> $tagIds
	 * @param int $page the page, from 1, with as many documents as COUNT
	 * @return ?array{documents: list<array<array-key, mixed>>, more: bool}
	 * @throws PaperlessQueryRejected when Paperless refuses the term, or the document that it
	 *                                asks for similar ones of
	 */
	public function findBySearch(string $term, ?array $tagIds, int $page = 1): ?array {
		return $this->page(
			sprintf('search %s page %d %s', self::tagsIn($tagIds), $page, $term),
			$page,
			fn (): array => $this->paperlessApi->findListedDocuments($term, self::COUNT, self::withTags($tagIds), $page),
		);
	}

	/**
	 * The tags that a list is about, in its key of the cache: no user with some tags gets the
	 * documents that the cache keeps for others.
	 *
	 * @param ?list<int> $tagIds
	 */
	private static function tagsIn(?array $tagIds): string {
		return $tagIds === null ? 'all' : 'tags ' . implode(',', $tagIds);
	}

	/**
	 * The filter of Paperless for the documents with at least one of these tags, none for a
	 * user who may see every document.
	 *
	 * @param ?list<int> $tagIds
	 * @return array<string, string>
	 */
	private static function withTags(?array $tagIds): array {
		return $tagIds === null ? [] : [PaperlessApiService::TAGS_ANY => implode(',', $tagIds)];
	}

	/**
	 * The first page of the newest documents that these users of Paperless own, as find()
	 * has it: for the dashboard of a user whose own files stand for their documents (decision
	 * 0013), once the newest documents of all hold too few that the user can open.
	 *
	 * @param list<int> $ownerIds
	 * @return ?array{documents: list<array<array-key, mixed>>, more: bool}
	 */
	public function findOwnedBy(array $ownerIds): ?array {
		return $this->page(
			'owners ' . implode(',', $ownerIds),
			1,
			fn (): array => $this->paperlessApi->findRecentDocuments(self::COUNT, [PaperlessApiService::OWNERS_ANY => implode(',', $ownerIds)]),
		);
	}

	/**
	 * A page of a list of documents, from the cache or from Paperless, under the key of the
	 * server, the token and $variant.
	 *
	 * @param Closure(): array{count: int, next: ?string, results: list<array<array-key, mixed>>} $request
	 * @return ?array{documents: list<array<array-key, mixed>>, more: bool}
	 * @throws PaperlessQueryRejected when Paperless refuses the term of a search
	 */
	private function page(string $variant, int $page, Closure $request): ?array {
		$list = $this->listOf($variant);
		$cached = self::pageOf($this->getCache()->get(self::documentsKey($list)));
		if ($cached !== null) {
			return $cached;
		}
		if ($this->getCache()->get(self::restingKey($list)) === true) {
			return null;
		}

		try {
			$found = $request();
		} catch (Throwable $error) {
			// Paperless refuses a page past the last one with 404. A page before it, cached a
			// little earlier, can still name a further page when documents went meanwhile:
			// that is the end of the list, not a Paperless that can't be reached.
			if ($page > 1 && $error instanceof PaperlessRequestException && $error->status === 404) {
				$documents = ['documents' => [], 'more' => false];
				$this->getCache()->set(self::documentsKey($list), $documents, self::TTL);

				return $documents;
			}
			// What the user searches for, which no rest changes, and no failure of Paperless.
			if ($error instanceof PaperlessQueryRejected) {
				throw $error;
			}
			$this->getCache()->set(self::restingKey($list), true, self::TTL);
			$this->logger->warning('Paperless sent the dashboard no documents ({error})', [
				'app' => AppConstants::APP_ID,
				'error' => $error instanceof PaperlessRequestException ? $error->getMessage() : $error::class,
			]);

			return null;
		}

		$documents = ['documents' => $found['results'], 'more' => $found['next'] !== null];
		$this->getCache()->set(self::documentsKey($list), $documents, self::TTL);

		return $documents;
	}

	/**
	 * The page that the cache holds, or null for anything else, such as nothing or the list
	 * of documents alone that an older version of the app kept.
	 *
	 * @return ?array{documents: list<array<array-key, mixed>>, more: bool}
	 */
	private static function pageOf(mixed $cached): ?array {
		if (!is_array($cached) || !isset($cached['more'], $cached['documents']) || !is_bool($cached['more']) || !is_array($cached['documents']) || !array_is_list($cached['documents'])) {
			return null;
		}

		$documents = [];
		/** @psalm-suppress MixedAssignment Every document is checked before use. */
		foreach ($cached['documents'] as $document) {
			if (!is_array($document)) {
				return null;
			}
			$documents[] = $document;
		}

		return ['documents' => $documents, 'more' => $cached['more']];
	}

	/**
	 * The key of a list of the server and the token of the settings in the cache. The token is
	 * part of it, as for the names (PaperlessNames): once the administrator saves one that
	 * works, no dashboard waits for the rest of the one before. The hash gives every list a key
	 * of one length, however many tags or owners it names: Memcached keeps nothing under a
	 * key of more than 250 characters.
	 */
	private function listOf(string $variant): string {
		return hash('sha256', $this->configService->getUrl() . ' ' . $this->configService->getToken() . ' ' . $variant);
	}

	private function getCache(): ICache {
		return $this->cache ??= $this->cacheFactory->createDistributed(AppConstants::APP_ID);
	}

	private static function documentsKey(string $list): string {
		return 'recent-documents-' . $list;
	}

	private static function restingKey(string $list): string {
		return 'recent-documents-resting-' . $list;
	}
}
