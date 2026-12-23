<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use OCA\PaperlessUnifiedSearch\Service\Excerpt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExcerptTest extends TestCase {
	/**
	 * @return array<string, array{mixed, string}>
	 */
	public static function highlights(): array {
		return [
			'nothing' => [null, ''],
			'no text' => [['id' => 1], ''],
			'an empty text' => ['', ''],
			'white space alone' => [" \n\t", ''],
			'a text without a mark' => ['Electricity for August', 'Electricity for August'],
			'a mark near the start' => ['Paid the invoice by bank <b>transfer</b> today', 'Paid the invoice by bank transfer today'],
			'a mark far from the start' => [
				'Dear Ms Example, for the treatment of March 11 we send you the following <b>invoice</b>: cleaning, 128.40 EUR',
				'… send you the following invoice: cleaning, 128.40 EUR',
			],
			'the marks of Paperless-ngx 2' => [
				'Dear Ms Example, for the treatment of March 11 we send you the following <span class="match term0">invoice</span> today',
				'… send you the following invoice today',
			],
			// The year in the date comes first, but shows only one word of three.
			'the place with the most words' => [
				'Our reference of 11.03.<b>2025</b>, which you find in every letter of our practice since the move: <b>invoice</b> 17 of your <b>dentist</b>, <b>2025</b>',
				'… since the move: invoice 17 of your dentist, 2025',
			],
			'the first of two places with as many' => [
				'<b>Invoice</b> 17 of August. ' . str_repeat('Filler. ', 12) . '<b>invoice</b> 18',
				'Invoice 17 of August. ' . trim(str_repeat('Filler. ', 12)) . ' invoice 18',
			],
			'one word again and again counts once' => [
				'<b>tax</b> <b>Tax</b> <b>TAX</b> and nothing else for a while, ' . str_repeat('filler ', 10) . 'the <b>tax</b> <b>office</b>',
				'… filler filler the tax office',
			],
			'several texts' => [['The <b>invoice</b>', 7, 'of the dentist'], 'The invoice of the dentist'],
			'a word longer than what comes before' => [
				str_repeat('x', 80) . '<b>invoice</b> 17',
				'… invoice 17',
			],
			'entities and line breaks' => ["O&#x27;Brien &amp;\n<b>Sons</b>  &lt;GmbH&gt;", "O'Brien & Sons <GmbH>"],
			'a mark without a word' => ['<b>&amp;</b> Sons', '& Sons'],
			'a long text' => ['<b>a</b>' . str_repeat('b', 300), 'a' . str_repeat('b', 178) . '…'],
			'characters of more than one byte' => [
				str_repeat('ä', 30) . ' ' . str_repeat('ö', 20) . ' <b>Übung</b> für alle',
				'… ' . str_repeat('ö', 20) . ' Übung für alle',
			],
		];
	}

	#[DataProvider('highlights')]
	public function testBeginsJustBeforeThePlaceThatShowsTheMostWords(mixed $highlights, string $excerpt): void {
		self::assertSame($excerpt, Excerpt::of($highlights));
	}
}
