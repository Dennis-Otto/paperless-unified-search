<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Model;

/**
 * What the administrators chose for the tab Paperless in the sidebar of Files: whether it
 * shows at all, whether it shows more of a document than a result of the search does, whether
 * it shows its notes, and where its link to Paperless leads and who gets it.
 */
final class DocumentTab {
	/**
	 * @param bool $shown whether the sidebar has the tab
	 * @param bool $complete whether it also shows what no result of the search shows: every
	 *                       tag, the archive serial number and the custom fields
	 * @param string $publicUrl the address of Paperless in the browser of a user, without a
	 *                          slash at its end, '' for no link; a pasted link to a document
	 *                          below it shows the file of the document
	 * @param string $linkGroup the ID of the group whose members get the link, '' for every user
	 * @param bool $notes whether it shows the notes of the document, which people write for
	 *                    those with an account in Paperless: a choice of its own, so that none
	 *                    shows because of an earlier one
	 */
	public function __construct(
		public readonly bool $shown = true,
		public readonly bool $complete = false,
		public readonly string $publicUrl = '',
		public readonly string $linkGroup = '',
		public readonly bool $notes = false,
	) {
	}

	public function equals(self $other): bool {
		return get_object_vars($this) === get_object_vars($other);
	}

	/**
	 * Whether the tab shows the custom fields, which the account of the API token has to be
	 * allowed to view for it.
	 */
	public function needsCustomFields(): bool {
		return $this->shown && $this->complete;
	}
}
