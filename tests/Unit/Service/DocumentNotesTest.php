<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use DateTime;
use OCA\PaperlessUnifiedSearch\Service\DocumentNotes;
use OCP\IDateTimeFormatter;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What the tab in the sidebar of Files makes of the notes that Paperless sends of a document.
 */
final class DocumentNotesTest extends TestCase {
	private const NOTE = ['id' => 1, 'note' => 'Paid.', 'created' => '2026-09-02T18:30:00+02:00', 'user' => ['id' => 6, 'username' => 'jamie', 'first_name' => 'Jamie', 'last_name' => 'Example']];

	/**
	 * Something else than a note shows nothing, and a note shows without what it lacks: before
	 * version 8 of its API, Paperless named the user by the ID alone.
	 *
	 * @param list<array{text: string, author: string, created: string}> $expected
	 */
	#[TestWith([[], []])]
	#[TestWith([['notes' => null], []])]
	#[TestWith([['notes' => 'Paid.'], []])]
	#[TestWith([['notes' => ['Paid.', ['note' => " \n"], ['note' => 7], [], ['note' => 'The last one.']]], [['text' => 'The last one.', 'author' => '', 'created' => '']]])]
	#[TestWith([['notes' => [['note' => ' Paid. ']]], [['text' => 'Paid.', 'author' => '', 'created' => '']]])]
	#[TestWith([['notes' => [['note' => 'Paid.', 'created' => 'yesterday', 'user' => 6]]], [['text' => 'Paid.', 'author' => '', 'created' => '']]])]
	#[TestWith([['notes' => [['note' => 'Paid.', 'user' => ['username' => 'jamie', 'first_name' => ' ', 'last_name' => null]]]], [['text' => 'Paid.', 'author' => 'jamie', 'created' => '']]])]
	#[TestWith([['notes' => [['note' => 'Paid.', 'user' => ['username' => 'jamie', 'last_name' => 'Example']]]], [['text' => 'Paid.', 'author' => 'Example', 'created' => '']]])]
	#[TestWith([['notes' => [self::NOTE]], [['text' => 'Paid.', 'author' => 'Jamie Example', 'created' => '2 September 2026']]])]
	public function testANoteShowsWhatPaperlessSendsOfIt(array $document, array $expected): void {
		self::assertSame($expected, DocumentNotes::of($document, $this->formatter()));
	}

	/**
	 * The newest note comes first, whatever the order and the timezones of Paperless, also of two
	 * within a second, and a note without a moment last.
	 */
	public function testTheNewestNoteComesFirst(): void {
		$notes = [];
		foreach (['without', '1969-12-31T00:00:00Z', '2026-09-02T17:00:00.250Z', '2026-09-02T18:30:00+02:00', '2026-09-02T17:00:00Z', '2026-08-01T09:00:00Z'] as $created) {
			$notes[] = ['note' => $created, 'created' => $created];
		}

		self::assertSame(['2026-09-02T17:00:00.250Z', '2026-09-02T17:00:00Z', '2026-09-02T18:30:00+02:00', '2026-08-01T09:00:00Z', '1969-12-31T00:00:00Z', 'without'], array_column(DocumentNotes::of(['notes' => $notes], $this->formatter()), 'text'));
	}

	/**
	 * The tab stays short: of a hundred notes the newest fifty, and of one without an end the
	 * beginning.
	 */
	public function testLongAndManyNotesAreCut(): void {
		$notes = array_map(static fn (int $minute): array => ['note' => 'Note ' . $minute, 'created' => sprintf('2026-09-02T%02d:%02d:00Z', intdiv($minute, 60), $minute % 60)], range(1, 100));
		$shown = array_column(DocumentNotes::of(['notes' => $notes], $this->formatter()), 'text');
		self::assertSame(array_map(static fn (int $minute): string => 'Note ' . $minute, range(100, 51)), $shown);

		foreach ([str_repeat('ä', 2000) => str_repeat('ä', 2000), str_repeat('ä', 1999) . ' öö' => str_repeat('ä', 1999) . '…'] as $text => $expected) {
			self::assertSame($expected, DocumentNotes::of(['notes' => [['note' => $text]]], $this->formatter())[0]['text']);
		}
	}

	private function formatter(): IDateTimeFormatter {
		$formatter = $this->createStub(IDateTimeFormatter::class);
		$formatter->method('formatDate')->willReturnCallback(static fn (DateTime $date, string $format): string => $format === 'medium' ? $date->format('j F Y') : $format);

		return $formatter;
	}
}
