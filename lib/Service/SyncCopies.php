<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Which documents Paperless Sync has put into the files of a user, as it notes them itself:
 * its table paperless_sync_export has a row for each document of each user, with the path of
 * the copy, from the run that writes the copy to the one that takes it away. For the users who
 * may see a saved view of Paperless (decision 0646): which documents the view shows, and which of
 * them an excluded tag, the inbox or another setting keeps back all the same, Paperless Sync
 * has decided in its last run, and nobody but that run writes the table, unlike the name of a file.
 *
 * Only the columns owner_uid, document_id and path count, which the table has had since the first
 * version of Paperless Sync; the demo reads them from its release (bash demo/seed.sh
 * --check-access). A table that can't be read gives nobody a document.
 */
final class SyncCopies {
	private const TABLE = 'paperless_sync_export';

	/** How many documents one question to the database names at most: Oracle takes 1000. */
	private const MOST_NAMED = 500;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private IDBConnection $connection,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * The IDs of the documents that the user has a copy of, the highest first, which are the
	 * ones that Paperless added last, at most as many as asked for.
	 *
	 * @return list<int>
	 */
	public function newestOf(string $userId, int $most): array {
		return $this->read($userId, static function (IQueryBuilder $query) use ($most): void {
			$query->orderBy('document_id', 'DESC')->setMaxResults($most);
		});
	}

	/**
	 * Those of the documents that the user has a copy of, in their order.
	 *
	 * @param list<int> $documentIds
	 * @return list<int>
	 */
	public function among(string $userId, array $documentIds): array {
		$copied = [];
		foreach (array_chunk($documentIds, self::MOST_NAMED) as $some) {
			$copied += array_flip($this->read($userId, static function (IQueryBuilder $query) use ($some): void {
				$query->andWhere($query->expr()->in('document_id', $query->createNamedParameter($some, IQueryBuilder::PARAM_INT_ARRAY)));
			}));
		}

		return array_values(array_filter($documentIds, static fn (int $id): bool => isset($copied[$id])));
	}

	/**
	 * @param callable(IQueryBuilder): void $narrow what else the question asks for
	 * @return list<int>
	 */
	private function read(string $userId, callable $narrow): array {
		try {
			$query = $this->connection->getQueryBuilder();
			$query->select('document_id')
				->from(self::TABLE)
				->where($query->expr()->eq('owner_uid', $query->createNamedParameter($userId)))
				->andWhere($query->expr()->nonEmptyString('path'));
			$narrow($query);
			$result = $query->executeQuery();
			$ids = [];
			/** @psalm-suppress MixedAssignment Some databases give a number as text. */
			foreach ($result->fetchFirstColumn() as $id) {
				if (is_numeric($id)) {
					$ids[] = (int)$id;
				}
			}
			$result->closeCursor();

			return $ids;
		} catch (Throwable $error) {
			// Such as a Paperless Sync that is gone with its table: never more than the lines allow.
			$this->logger->warning('The copies of Paperless Sync could not be read, so the users with a saved view meet no document ({errorType})', [
				'app' => AppConstants::APP_ID,
				'errorType' => $error::class,
			]);

			return [];
		}
	}
}
