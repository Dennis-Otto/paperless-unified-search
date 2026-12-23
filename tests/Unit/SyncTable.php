<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit;

use OCA\PaperlessUnifiedSearch\Service\SyncCopies;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The table paperless_sync_export of Paperless Sync in memory, in which it notes the copies that
 * it has put into the files of each user: it answers the questions of SyncCopies from the
 * conditions that these name, so a question without one of them gives the rows of others.
 */
trait SyncTable {
	/** @var array<array-key, array<int, string>> the path of the copy of each document, by its ID, by the user */
	private array $copies = [];

	/** The error of the database, instead of its answers. */
	private ?Throwable $databaseError = null;

	/** The questions to the table so far, and how many of their answers were closed. */
	private int $questions = 0;
	private int $closed = 0;

	/** @var list<int> the documents of the last answer */
	private array $lastAnswer = [];

	/**
	 * Notes a copy of each of these documents in the files of the user, as a run of Paperless Sync does.
	 */
	private function give(string $userId, int ...$documentIds): void {
		foreach ($documentIds as $id) {
			$this->copies[$userId][$id] = 'Paperless/Archive/Document [P' . $id . '].pdf';
		}
	}

	private function syncCopies(?LoggerInterface $logger = null): SyncCopies {
		$connection = $this->createStub(IDBConnection::class);
		$connection->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->question());

		return new SyncCopies($connection, $logger ?? $this->createStub(LoggerInterface::class));
	}

	private function question(): IQueryBuilder {
		/** @var array<string, mixed> $values the values of the parameters, by their names */
		$values = [];
		/** @var list<string> $conditions */
		$conditions = [];
		/** @var array{table: string, columns: list<string>, order: list<string>, most: ?int} $asked */
		$asked = ['table' => '', 'columns' => [], 'order' => [], 'most' => null];

		$expression = $this->createStub(IExpressionBuilder::class);
		$expression->method('eq')->willReturnCallback(static fn (string $column, string $value): string => $column . ' = ' . $value);
		$expression->method('in')->willReturnCallback(static fn (string $column, string $value): string => $column . ' IN ' . $value);
		$expression->method('nonEmptyString')->willReturnCallback(static fn (string $column): string => $column . ' <> ""');

		$query = $this->createStub(IQueryBuilder::class);
		$query->method('expr')->willReturn($expression);
		$query->method('createNamedParameter')->willReturnCallback(static function (mixed $value) use (&$values): string {
			$name = ':v' . count($values);
			$values[$name] = $value;

			return $name;
		});
		$query->method('select')->willReturnCallback(static function (string ...$columns) use ($query, &$asked): IQueryBuilder {
			$asked['columns'] = array_values($columns);

			return $query;
		});
		$query->method('from')->willReturnCallback(static function (string $table) use ($query, &$asked): IQueryBuilder {
			$asked['table'] = $table;

			return $query;
		});
		$query->method('orderBy')->willReturnCallback(static function (string $column, ?string $order = null) use ($query, &$asked): IQueryBuilder {
			$asked['order'] = [$column, (string)$order];

			return $query;
		});
		$query->method('setMaxResults')->willReturnCallback(static function (?int $most) use ($query, &$asked): IQueryBuilder {
			$asked['most'] = $most;

			return $query;
		});
		foreach (['where', 'andWhere'] as $method) {
			$query->method($method)->willReturnCallback(static function (string $condition) use ($query, &$conditions): IQueryBuilder {
				$conditions[] = $condition;

				return $query;
			});
		}
		$query->method('executeQuery')->willReturnCallback(function () use (&$asked, &$conditions, &$values): IResult {
			$this->questions++;
			if ($this->databaseError !== null) {
				throw $this->databaseError;
			}
			self::assertSame(['paperless_sync_export', ['document_id']], [$asked['table'], $asked['columns']]);

			return $this->answerOf($conditions, $values, $asked['order'], $asked['most']);
		});

		return $query;
	}

	/**
	 * @param list<string> $conditions
	 * @param array<string, mixed> $values
	 * @param list<string> $order
	 */
	private function answerOf(array $conditions, array $values, array $order, ?int $most): IResult {
		$ids = [];
		foreach ($this->copies as $userId => $copies) {
			foreach ($copies as $id => $path) {
				$holds = true;
				foreach ($conditions as $condition) {
					[$column, $operator, $name] = explode(' ', $condition);
					$holds = $holds && match ($column . ' ' . $operator) {
						'owner_uid =' => $values[$name] === (string)$userId,
						'document_id IN' => in_array($id, $values[$name], true),
						'path <>' => $path !== '',
					};
				}
				if ($holds) {
					$ids[] = $id;
				}
			}
		}
		if ($order === ['document_id', 'DESC']) {
			rsort($ids);
		}

		$this->lastAnswer = array_slice($ids, 0, $most);
		$result = $this->createStub(IResult::class);
		// Some databases give a number as text.
		$result->method('fetchFirstColumn')->willReturn(array_map(strval(...), $this->lastAnswer));
		$result->method('closeCursor')->willReturnCallback(function (): bool {
			$this->closed++;

			return true;
		});

		return $result;
	}
}
