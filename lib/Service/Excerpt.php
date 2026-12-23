<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

/**
 * The words around the term that Paperless found in a document, as one line of text that
 * begins just before the place that shows the most of them: Nextcloud's search shows a
 * single line of about 50 characters below the title, and a sentence of Paperless begins up
 * to a hundred characters before the word that it is about.
 *
 * Paperless marks the words of the term with tags, <b> in Paperless-ngx 3 and
 * <span class="match"> in 2, and escapes the text of the document as HTML around them: the
 * tags go, then the entities become characters again. What looks like a tag after that, such
 * as <GmbH>, is text of the document, for which PlainText has a rule.
 */
final class Excerpt {
	/** The most characters of an excerpt, without the mark at its start. */
	private const LENGTH = 180;

	/**
	 * The most characters in front of the first marked word of the excerpt, and up to how many
	 * it begins with the text itself, as cutting them would win little.
	 */
	private const BEFORE = 24;
	private const NEAR_THE_START = 36;

	/** How many characters of the excerpt a line of the search shows at least. */
	private const IN_VIEW = 60;

	/** A tag with which Paperless marks the start of a word of the term. */
	private const MARK = '/<(?:b|span|em|mark)\b[^>]*>/i';

	/**
	 * The excerpt of the highlights of a document, or '' without any text.
	 *
	 * @param mixed $highlights the text of Paperless, or several of them
	 */
	public static function of(mixed $highlights): string {
		if (is_array($highlights)) {
			$highlights = implode(' ', array_filter($highlights, 'is_string'));
		}
		if (!is_string($highlights)) {
			return '';
		}

		// The text in front of the first mark, then the text from each mark to the next.
		$parts = array_map(self::plain(...), preg_split(self::MARK, $highlights) ?: []);
		$text = '';
		$marks = [];
		foreach ($parts as $index => $part) {
			if ($index > 0) {
				$marks[] = mb_strlen($text);
			}
			$text .= $part;
		}

		$start = self::startOf($text, self::bestOf($text, $marks));
		$shown = PlainText::oneLine(mb_substr($text, $start));

		return ($start > 0 && $shown !== '' ? '… ' : '') . mb_strimwidth($shown, 0, self::LENGTH, '…', 'UTF-8');
	}

	/**
	 * A part of the highlights as text, with its white space as single spaces, also the one
	 * at its ends, which keeps it apart from the parts around it.
	 */
	private static function plain(string $part): string {
		return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($part), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
	}

	/**
	 * The marked word at which a line that begins there shows the most different words of the
	 * term, the first of them for a draw: "Rechnung zu stellen: … Zahnarzt" rather than the
	 * year in the date above it. The start of the text without a mark.
	 *
	 * @param list<int> $marks where each marked word begins, in characters
	 */
	private static function bestOf(string $text, array $marks): int {
		$best = 0;
		$most = 0;
		foreach ($marks as $mark) {
			$words = [];
			foreach ($marks as $other) {
				if ($other >= $mark && $other < $mark + self::IN_VIEW) {
					$words[mb_strtolower(self::wordAt($text, $other))] = true;
				}
			}
			if (count($words) > $most) {
				$most = count($words);
				$best = $mark;
			}
		}

		return $best;
	}

	private static function wordAt(string $text, int $place): string {
		return preg_match('/^[\p{L}\p{M}\p{N}]+/u', mb_substr($text, $place, self::IN_VIEW), $match) === 1 ? $match[0] : '';
	}

	/**
	 * Where the excerpt begins: at the start of a word a little before the marked one, so that
	 * it reads as part of its sentence, or at the start of the text when that is as near.
	 */
	private static function startOf(string $text, int $mark): int {
		if ($mark <= self::NEAR_THE_START) {
			return 0;
		}

		$before = mb_substr($text, $mark - self::BEFORE, self::BEFORE);
		$space = mb_strpos($before, ' ');

		return $space === false ? $mark : $mark - self::BEFORE + $space + 1;
	}
}
