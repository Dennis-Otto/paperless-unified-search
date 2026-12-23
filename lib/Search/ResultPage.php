<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Search;

use OCA\PaperlessUnifiedSearch\Model\SearchEvent;
use OCP\Search\SearchResultEntry;
use Throwable;

/**
 * A page of results while the search fills it from the pages of Paperless: what it holds so
 * far, where in the ranking of Paperless the search is, and what failed on the way.
 */
final class ResultPage {
	/** @var list<SearchResultEntry> one more than the page holds, once a next page follows */
	public array $entries = [];

	/** The pages of Paperless that the search has asked for. */
	public int $asked = 0;

	/** How many documents the ranking that the search went through last holds. */
	public int $found = 0;

	/** Whether the search went through that ranking to its end. */
	public bool $ended = false;

	/** Where the next page of results starts, once the search found a result for it. */
	public ?PaperlessPager $next = null;

	/** The step that the search is at, for the history of its problems. */
	public string $step = SearchEvent::STEP_PAPERLESS;

	/** How many results their files cost, and the error of the first of them. */
	public int $leftOut = 0;
	public ?Throwable $entryError = null;

	/** The error of the first file that failed, also of one that only looks for documents. */
	public ?Throwable $fileError = null;

	/**
	 * @param PaperlessPager $pager where in the ranking the search is
	 * @param bool $insideWords whether that ranking is the one of the documents that hold the
	 *                          words of the term inside longer ones (decision 0631)
	 * @param int $budget the pages of Paperless that the search asks for at most once it has a
	 *                    result
	 */
	public function __construct(
		public PaperlessPager $pager,
		public bool $insideWords,
		public readonly int $budget,
	) {
	}

	/**
	 * How many more results the search looks for: one more than the page holds, which makes
	 * the next page (decision 0016).
	 */
	public function wanted(): int {
		return $this->pager->limit + 1 - count($this->entries);
	}

	/**
	 * Goes on in the ranking of the documents that hold the words inside longer ones, from
	 * its start, behind every document that the words themselves found.
	 */
	public function goOnInsideWords(): void {
		$this->pager = PaperlessPager::at(0, $this->pager->limit);
		$this->insideWords = true;
		$this->ended = false;
	}

	/**
	 * The results that the page holds.
	 *
	 * @return list<SearchResultEntry>
	 */
	public function results(): array {
		return array_slice($this->entries, 0, $this->pager->limit);
	}
}
