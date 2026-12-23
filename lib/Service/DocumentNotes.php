<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCP\IDateTimeFormatter;

/**
 * The notes of a document of Paperless, as the tab in the sidebar of Files shows them once the
 * administrators choose so: the newest first, each with its text, who wrote it and the day.
 *
 * @psalm-type Note = array{text: string, author: string, created: string}
 */
final class DocumentNotes {
	/** The most characters of a note that the tab shows; in Paperless, a note has no end. */
	private const LONGEST_NOTE = 2000;

	/** The most notes that the tab shows, the newest ones. */
	private const MOST_NOTES = 50;

	/**
	 * @param array<array-key, mixed> $document with its field notes
	 * @return list<Note>
	 */
	public static function of(array $document, IDateTimeFormatter $formatter): array {
		$notes = [];
		/** @psalm-suppress MixedAssignment The notes are checked before use. */
		$sent = $document['notes'] ?? null;
		/** @psalm-suppress MixedAssignment The same. */
		foreach (is_array($sent) ? $sent : [] as $note) {
			$text = is_array($note) ? trim(self::textOf($note['note'] ?? null)) : '';
			if (!is_array($note) || $text === '') {
				continue;
			}
			$moment = CreatedDate::momentOf(self::textOf($note['created'] ?? null));
			$notes[] = [$moment, [
				'text' => mb_strlen($text) > self::LONGEST_NOTE ? rtrim(mb_substr($text, 0, self::LONGEST_NOTE)) . '…' : $text,
				'author' => self::authorOf($note['user'] ?? null),
				'created' => $moment === null ? '' : $formatter->formatDate($moment, 'medium'),
			]];
		}
		// By the moments themselves, which tell two notes of one second apart; none is the oldest.
		usort($notes, static fn (array $first, array $second): int => $second[0] <=> $first[0]);

		return array_slice(array_column($notes, 1), 0, self::MOST_NOTES);
	}

	/**
	 * The name of the user of Paperless who wrote a note, as Paperless shows it: the first and
	 * the last name, or the username without either, and '' for a user whom Paperless doesn't
	 * name: one that is gone, and, from Paperless-ngx 3.6 on, everybody else while the account of
	 * the API token may not view users.
	 */
	private static function authorOf(mixed $user): string {
		$user = is_array($user) ? $user : [];
		$name = PlainText::oneLine(self::textOf($user['first_name'] ?? null) . ' ' . self::textOf($user['last_name'] ?? null));

		return $name === '' ? PlainText::oneLine(self::textOf($user['username'] ?? null)) : $name;
	}

	private static function textOf(mixed $value): string {
		return is_string($value) ? $value : '';
	}
}
