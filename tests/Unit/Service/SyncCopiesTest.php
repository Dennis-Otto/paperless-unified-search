<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use OCA\PaperlessUnifiedSearch\Service\SyncCopies;
use OCA\PaperlessUnifiedSearch\Tests\Unit\SyncTable;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The copies that Paperless Sync notes for each user, as the search reads them from its table:
 * of the user alone, with one question for a page of hits, which reads no more than it needs.
 */
final class SyncCopiesTest extends TestCase {
	use SyncTable;

	public function testReadsTheNewestCopiesOfTheUser(): void {
		$this->give('robin', 7, 412, 389);
		$this->give('sam', 500);
		$this->give('12345', 6);
		$copies = $this->syncCopies();

		self::assertSame([412, 389], $copies->newestOf('robin', 2));
		self::assertSame([412, 389, 7], $copies->newestOf('robin', 501));
		self::assertSame([6], $copies->newestOf('12345', 501));
		self::assertSame([], $copies->newestOf('Robin', 501));
		self::assertSame([4, 4], [$this->questions, $this->closed]);
	}

	public function testReadsOnlyTheRowsOfTheDocumentsInQuestion(): void {
		$this->give('robin', ...range(1, 900));
		$copies = $this->syncCopies();

		self::assertSame([3, 1], $copies->among('robin', [3, 901, 1]));
		self::assertSame([1, 3], $this->lastAnswer);
		self::assertSame([], $copies->among('robin', []));
		self::assertSame(1, $this->questions);
		// Three questions of at most 500, 500 and 1 documents.
		self::assertSame(range(1, 900), $copies->among('robin', range(1, 1001)));
		self::assertSame([], $this->lastAnswer);
		self::assertSame(4, $this->questions);
	}

	/**
	 * A row without the ID of a document as a number counts for none.
	 */
	public function testARowWithoutANumberCountsForNoDocument(): void {
		$result = $this->createStub(IResult::class);
		$result->method('fetchFirstColumn')->willReturn(['412', null, 7, 'none']);
		$query = $this->createStub(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy', 'setMaxResults'] as $method) {
			$query->method($method)->willReturn($query);
		}
		$query->method('expr')->willReturn($this->createStub(IExpressionBuilder::class));
		$query->method('executeQuery')->willReturn($result);
		$connection = $this->createStub(IDBConnection::class);
		$connection->method('getQueryBuilder')->willReturn($query);

		self::assertSame([412, 7], (new SyncCopies($connection, $this->createStub(LoggerInterface::class)))->newestOf('robin', 5));
	}
}
