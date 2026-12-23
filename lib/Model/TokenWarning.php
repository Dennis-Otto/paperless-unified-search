<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Model;

/**
 * What the account of the API token may do in Paperless beyond what the search needs, or
 * may not do of what the results show, as Paperless names it in its answer to
 * /api/ui_settings/. The search only reads: it needs to view documents, to view
 * correspondents, document types and tags for their names in the results, to view notes
 * for the words of a note that a result matched, to view users for the archives that
 * Paperless Sync gives each owner, and to view custom fields for the tab in the sidebar of
 * Files once it shows them. A token that may do more lets whoever gets hold of it
 * do the same; one that may do less shows results without the names or the words of
 * their notes. Each is a warning, never an error: the search works either way.
 */
enum TokenWarning: string {
	/** A superuser of Paperless, who may change and delete every document. */
	case Superuser = 'superuser';
	/** A staff account of Paperless, which may also read the logs of Paperless. */
	case Staff = 'staff';
	/**
	 * An account that may add, change or delete documents, or that may give itself or a
	 * new account of its own that permission.
	 */
	case ChangesDocuments = 'changes_documents';
	/** An account that may not view correspondents, so results show without them. */
	case HidesCorrespondents = 'hides_correspondents';
	/** An account that may not view document types, so results show without them. */
	case HidesDocumentTypes = 'hides_document_types';
	/** An account that may not view tags, so results show without them. */
	case HidesTags = 'hides_tags';
	/**
	 * The same account while Paperless Sync lets some users see only the documents with some
	 * tags: these users find no document at all, as the search can't tell the IDs of their
	 * tags (decision 0015). The app shows it in place of HidesTags then
	 * (ConfigService::shownTokenWarnings()); of() never finds it, and the settings never
	 * store it.
	 */
	case HidesTagsOfUsers = 'hides_tags_of_users';
	/**
	 * An account that may view correspondents, document types and tags, but not all of those of
	 * the newest documents, which another user owns, so results show without them. The
	 * test of the connection finds it by asking for their names, not in
	 * /api/ui_settings/, which of() reads: the permission is there.
	 */
	case HidesNamesOfOthers = 'hides_names_of_others';
	/**
	 * An account that may not view users, so that the search can't tell whom Paperless Sync
	 * gives the documents of each owner, and shows only the files of the archive account
	 * (decision 0013). Only the archives of each owner need it, and only then does the app
	 * show it (ConfigService::shownTokenWarnings()).
	 */
	case HidesUsers = 'hides_users';
	/**
	 * An account that may not view notes, so that a result that only its note matched, as
	 * for notes:transfer, shows without the words of its note: Paperless-ngx 3.6.2 and
	 * newer send them only to an account that may view notes (paperless-ngx#15077), and
	 * find the document by its note all the same.
	 */
	case HidesNotes = 'hides_notes';
	/**
	 * An account that may not view custom fields, so that the tab in the sidebar of Files shows
	 * a document without them. Only once the administrators let the tab show everything does
	 * the app show it (ConfigService::shownTokenWarnings()): the search needs no custom field.
	 */
	case HidesCustomFields = 'hides_custom_fields';

	/**
	 * The permissions of Django on documents beyond viewing them, as Paperless names them
	 * without the label of their app, and the ones that lead to them: Paperless-ngx keeps
	 * an account that may add or change users or change groups only from making users
	 * superusers or staff, so it may grant its own account, its own group or a new account
	 * the permission to change documents.
	 */
	private const CHANGING_DOCUMENTS = ['add_document', 'change_document', 'delete_document', 'add_user', 'change_user', 'change_group'];

	/**
	 * The warnings of an answer of /api/ui_settings/: the user of the token, with whether it
	 * is a superuser or staff, and the permissions of the account and its groups, such as
	 * view_document, as Paperless-ngx 2 and 3 send them. A superuser may do everything,
	 * so it gets that warning alone.
	 *
	 * @return ?list<self> null when the answer doesn't say, as one without the user or the
	 *                     permissions of the account
	 */
	public static function of(mixed $uiSettings): ?array {
		// An answer that isn't an object says as little as an empty one.
		$uiSettings = is_array($uiSettings) ? $uiSettings : [];
		/** @psalm-suppress MixedAssignment The answer of Paperless, checked before use. */
		$user = $uiSettings['user'] ?? null;
		/** @psalm-suppress MixedAssignment The same. */
		$permissions = $uiSettings['permissions'] ?? null;
		if (!is_array($user) || !is_array($permissions)) {
			return null;
		}
		if (($user['is_superuser'] ?? false) === true) {
			return [self::Superuser];
		}

		// The permissions as the keys of a set, which only texts name.
		$granted = [];
		/** @psalm-suppress MixedAssignment Each permission is checked before use. */
		foreach ($permissions as $permission) {
			if (is_string($permission)) {
				$granted[$permission] = true;
			}
		}
		$warnings = [];
		if (($user['is_staff'] ?? false) === true) {
			$warnings[] = self::Staff;
		}
		if (array_intersect_key($granted, array_flip(self::CHANGING_DOCUMENTS)) !== []) {
			$warnings[] = self::ChangesDocuments;
		}
		if (!isset($granted['view_correspondent'])) {
			$warnings[] = self::HidesCorrespondents;
		}
		if (!isset($granted['view_documenttype'])) {
			$warnings[] = self::HidesDocumentTypes;
		}
		if (!isset($granted['view_tag'])) {
			$warnings[] = self::HidesTags;
		}
		if (!isset($granted['view_user'])) {
			$warnings[] = self::HidesUsers;
		}
		if (!isset($granted['view_note'])) {
			$warnings[] = self::HidesNotes;
		}
		if (!isset($granted['view_customfield'])) {
			$warnings[] = self::HidesCustomFields;
		}

		return $warnings;
	}

	/**
	 * The warnings that the app stored, as values separated by commas, without a value
	 * that no warning has any longer.
	 *
	 * @return list<self>
	 */
	public static function fromStored(string $stored): array {
		$warnings = [];
		foreach (explode(',', $stored) as $value) {
			$warning = self::tryFrom($value);
			if ($warning !== null) {
				$warnings[] = $warning;
			}
		}

		return $warnings;
	}

	/**
	 * The warnings as the app stores them.
	 *
	 * @param list<self> $warnings
	 */
	public static function toStored(array $warnings): string {
		return implode(',', array_map(static fn (self $warning): string => $warning->value, $warnings));
	}
}
