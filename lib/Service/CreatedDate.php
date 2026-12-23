<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use DateTime;
use DateTimeZone;
use Exception;
use OCP\IDateTimeFormatter;

/**
 * The date of a document of Paperless as a user reads it, below a result of the search and
 * on the dashboard, and a moment of it, such as the one that Paperless added it.
 */
final class CreatedDate {
	/**
	 * A date as Paperless sends it: the day, and a time with it from API versions before
	 * 9 and from Paperless-ngx 1, such as 2026-08-12T00:00:00+02:00.
	 */
	private const PATTERN = '/^(\d{4}-\d{2}-\d{2})(?:T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/';

	/** A moment as Paperless sends it, such as 2026-08-27T14:00:00.123456+02:00. */
	private const MOMENT_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?$/';

	/**
	 * The date of a document in the language of the user, such as Aug 12, 2026 in
	 * English and 12.08.2026 in German. It is the day that Paperless names, in no other
	 * timezone: with a time, Paperless names the day in its own timezone, which the time
	 * would shift into the one of the user. Any other text stays as it is, and a document
	 * without a date has none.
	 *
	 * @param array<array-key, mixed> $document
	 */
	public static function of(array $document, IDateTimeFormatter $formatter): string {
		/** @psalm-suppress MixedAssignment The date is checked before use. */
		$created = $document['created'] ?? null;

		return is_string($created) ? self::format($created, $formatter) : '';
	}

	/**
	 * A date as Paperless sends it, in the language of the user, as of() says: also the one of
	 * a custom field.
	 */
	public static function format(string $created, IDateTimeFormatter $formatter): string {
		if (preg_match(self::PATTERN, $created, $match) !== 1) {
			return $created;
		}

		$utc = new DateTimeZone('UTC');
		$day = DateTime::createFromFormat('!Y-m-d', $match[1], $utc);
		// No such day, as 2026-02-30, which PHP would turn into March 2.
		if ($day === false || $day->format('Y-m-d') !== $match[1]) {
			return $created;
		}

		return $formatter->formatDate($day, 'medium', $utc);
	}

	/**
	 * A moment as Paperless writes it, in the timezone that it names, or null for any
	 * other text, also for a day that doesn't exist, such as 2026-02-30, which PHP would
	 * turn into March 2.
	 */
	public static function momentOf(string $text): ?DateTime {
		if (preg_match(self::MOMENT_PATTERN, $text) !== 1) {
			return null;
		}

		try {
			$moment = new DateTime($text);
		} catch (Exception) {
			return null;
		}

		return $moment->format('Y-m-d') === substr($text, 0, 10) ? $moment : null;
	}
}
