<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Model;

use Throwable;

/**
 * A search as a user, tried by an administrator with occ or in the settings: the documents
 * that Paperless ranks first, and whether each shows to the user.
 */
final class TriedSearch {
	/**
	 * @param int $count how many documents Paperless found
	 * @param array<int, array<array-key, mixed>> $hits the documents that Paperless ranks
	 *                                                  first, as it sent them, by their IDs
	 *                                                  and in its order
	 * @param list<Explanation> $explanations whether each of them shows to the user, and why
	 *                                        not
	 * @param ?Throwable $fileError the error of the first file that failed to answer, so that
	 *                              a document without a file may have one
	 * @param ?Explanation $hiddenSource why the document that a term such as like:412 asks for
	 *                                   similar ones of doesn't show to the user, who then
	 *                                   finds nothing, so that there are no hits; null for
	 *                                   any other search
	 */
	public function __construct(
		public readonly int $count,
		public readonly array $hits,
		public readonly array $explanations,
		public readonly ?Throwable $fileError = null,
		public readonly ?Explanation $hiddenSource = null,
	) {
	}

	/**
	 * The title of a document as Paperless sent it, or '' without one.
	 */
	public function titleOf(int $documentId): string {
		/** @psalm-suppress MixedAssignment The title is checked before use. */
		$title = $this->hits[$documentId]['title'] ?? null;

		return is_string($title) ? trim($title) : '';
	}
}
