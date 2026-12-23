<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Model;

use JsonSerializable;
use OCA\PaperlessUnifiedSearch\Service\PlainText;

/**
 * The search of a user whose documents their dashboard lists, such as tag:unpaid, and the
 * title that they gave the list, such as Unpaid bills.
 */
final class DashboardSearch implements JsonSerializable {
	/** The most characters of a title, about as many as the head of a widget has room for. */
	public const LONGEST_TITLE = 60;

	/**
	 * @param string $term the search in the syntax of Paperless, '' for none
	 * @param string $title the title of the list, '' for the one of the app
	 */
	public function __construct(
		public readonly string $term = '',
		public readonly string $title = '',
	) {
	}

	/**
	 * A search as a user entered it or as a preference stores it, each part as one line; a
	 * longer title than LONGEST_TITLE is cut, and one without a search is none.
	 */
	public static function of(mixed $term, mixed $title): self {
		$term = is_string($term) ? PlainText::oneLine($term) : '';
		$title = is_string($title) ? trim(mb_substr(PlainText::oneLine($title), 0, self::LONGEST_TITLE)) : '';

		return $term === '' ? new self() : new self($term, $title);
	}

	/**
	 * @return array{term: string, title: string}
	 */
	public function jsonSerialize(): array {
		return ['term' => $this->term, 'title' => $this->title];
	}
}
