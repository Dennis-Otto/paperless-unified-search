<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use DateTime;
use OCA\PaperlessUnifiedSearch\Service\CustomFields;
use OCP\IDateTimeFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The custom fields of a document, from the raw values and the definitions that Paperless-ngx
 * sends to what the tab in the sidebar of Files shows.
 */
final class CustomFieldsTest extends TestCase {
	/**
	 * @return array<string, array{mixed, array<string, mixed>, ?array<string, mixed>}>
	 */
	public static function values(): array {
		$select = ['data_type' => 'select', 'extra_data' => ['select_options' => ['none', ['id' => 'a1', 'label' => 'Garden'], ['id' => 'b2', 'label' => ' Household '], ['id' => 'c3']]]];

		return [
			'a text' => ['E-2026', ['data_type' => 'string'], ['kind' => 'text', 'value' => 'E-2026']],
			'a long text keeps its lines' => ["First\nSecond ", ['data_type' => 'longtext'], ['kind' => 'text', 'value' => "First\nSecond"]],
			'a text without an end' => [str_repeat('ä', 1999) . ' more', ['data_type' => 'longtext'], ['kind' => 'text', 'value' => str_repeat('ä', 1999) . '…']],
			'a text that just fits' => [str_repeat('ä', 2000), ['data_type' => 'longtext'], ['kind' => 'text', 'value' => str_repeat('ä', 2000)]],
			'a date' => ['2026-09-02', ['data_type' => 'date'], ['kind' => 'text', 'value' => '2 September 2026']],
			'yes' => [true, ['data_type' => 'boolean'], ['kind' => 'flag', 'value' => true]],
			'no, which is a value as well' => [false, ['data_type' => 'boolean'], ['kind' => 'flag', 'value' => false]],
			'a flag that is none' => ['true', ['data_type' => 'boolean'], null],
			'a number' => [0, ['data_type' => 'integer'], ['kind' => 'number', 'value' => 0]],
			'a decimal number' => [12.5, ['data_type' => 'float'], ['kind' => 'number', 'value' => 12.5]],
			'a number that is none' => ['12', ['data_type' => 'integer'], null],
			'an amount with its currency' => ['USD-12.30', ['data_type' => 'monetary', 'extra_data' => ['default_currency' => 'EUR']], ['kind' => 'money', 'value' => '-12.30', 'currency' => 'USD']],
			'an amount in the currency of the field' => ['12.30', ['data_type' => 'monetary', 'extra_data' => ['default_currency' => 'EUR']], ['kind' => 'money', 'value' => '12.30', 'currency' => 'EUR']],
			'an amount without a currency' => ['12.30', ['data_type' => 'monetary', 'extra_data' => null], ['kind' => 'money', 'value' => '12.30', 'currency' => '']],
			'an amount as a number' => [12.5, ['data_type' => 'monetary'], ['kind' => 'money', 'value' => '12.5', 'currency' => '']],
			'an amount that is none' => ['about 12', ['data_type' => 'monetary'], ['kind' => 'text', 'value' => 'about 12']],
			'an option by its label' => ['b2', $select, ['kind' => 'text', 'value' => 'Household']],
			'an option without a label' => ['c3', $select, null],
			'an option that is gone' => ['z9', $select, null],
			'options that are none' => ['a1', ['data_type' => 'select', 'extra_data' => ['select_options' => 'none']], null],
			'a link' => ['https://example.com/a?b=c', ['data_type' => 'url'], ['kind' => 'link', 'value' => 'https://example.com/a?b=c']],
			'a link in capitals' => ['HTTPS://EXAMPLE.COM/', ['data_type' => 'url'], ['kind' => 'link', 'value' => 'HTTPS://EXAMPLE.COM/']],
			'a link behind another text' => ['see https://example.com/', ['data_type' => 'url'], ['kind' => 'text', 'value' => 'see https://example.com/']],
			'a link that a browser would run' => ['javascript:alert(1)', ['data_type' => 'url'], ['kind' => 'text', 'value' => 'javascript:alert(1)']],
			// Which of them the user may know, only their files tell.
			'links to other documents' => [[7, 8], ['data_type' => 'documentlink'], null],
			'links to documents that the user may see' => [[8, 41, 'x', 40, 40], ['data_type' => 'documentlink'], ['kind' => 'documents', 'value' => [['title' => 'Contract', 'file' => 410], ['title' => 'Meter', 'file' => 400]]]],
			'links that are none' => ['40', ['data_type' => 'documentlink'], null],
			'a type of a coming Paperless' => ['value', ['data_type' => 'hologram'], null],
			'a field without a type' => ['value', [], null],
			'a value that is no text' => [['a' => 1], ['data_type' => 'string'], null],
		];
	}

	/**
	 * @param array<string, mixed> $definition
	 * @param ?array<string, mixed> $expected
	 */
	#[DataProvider('values')]
	public function testAValueShowsByTheTypeOfItsField(mixed $value, array $definition, ?array $expected): void {
		$fields = CustomFields::of(['custom_fields' => [['value' => $value, 'field' => 3]]], [3 => ['name' => 'Field'] + $definition], $this->formatter(), [40 => ['title' => 'Meter', 'file' => 400], 41 => ['title' => 'Contract', 'file' => 410]]);

		self::assertSame($expected === null ? [] : [['name' => 'Field'] + $expected], $fields);
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function documentsWithoutFields(): array {
		return [
			'no custom fields' => [['custom_fields' => []]],
			'no such field of the document' => [[]],
			'custom fields that are none' => [['custom_fields' => 'none']],
			'fields without a value' => [['custom_fields' => [['value' => null, 'field' => 1], ['value' => ' ', 'field' => 2], ['value' => [], 'field' => 3], ['field' => 4], 'none', ['value' => 'text', 'field' => '5']]]],
		];
	}

	/**
	 * @param array<string, mixed> $document
	 */
	#[DataProvider('documentsWithoutFields')]
	public function testAFieldWithoutAValueIsNone(array $document): void {
		self::assertSame([], CustomFields::idsOf($document));
		self::assertSame([], CustomFields::of($document, [1 => ['name' => 'Field', 'data_type' => 'string']], $this->formatter()));
	}

	/**
	 * In the order of Paperless, with names on one line, and without those that it doesn't name.
	 */
	public function testTheFieldsKeepTheirOrderAndNeedAName(): void {
		$document = ['custom_fields' => [['value' => 'b', 'field' => 9], ['value' => 'a', 'field' => 2], ['value' => 'c', 'field' => 5], ['value' => 'd', 'field' => 6]]];
		$definitions = [2 => ['name' => "Two\nlines", 'data_type' => 'string'], 6 => ['name' => null, 'data_type' => 'string'], 9 => ['name' => 'Nine', 'data_type' => 'string']];

		self::assertSame([9, 2, 5, 6], CustomFields::idsOf($document));
		self::assertSame([
			['name' => 'Nine', 'kind' => 'text', 'value' => 'b'],
			['name' => 'Two lines', 'kind' => 'text', 'value' => 'a'],
		], CustomFields::of($document, $definitions, $this->formatter()));
	}

	/**
	 * The documents that all fields of the type Document link name, each once, and no more of
	 * them than one request should ask for.
	 */
	public function testTheLinkedDocumentsOfAllFieldsAreLookedUpOnce(): void {
		$link = ['name' => 'Link', 'data_type' => 'documentlink'];
		$document = ['custom_fields' => [['value' => [7, '6', 8], 'field' => 1], ['value' => [9], 'field' => 2], ['value' => [8, 5], 'field' => 3], ['value' => [1], 'field' => 4]]];

		self::assertSame([7, 8, 5], CustomFields::linkedIdsOf($document, [1 => $link, 2 => ['data_type' => 'string'] + $link, 3 => $link]));
		self::assertSame(range(1, 100), CustomFields::linkedIdsOf(['custom_fields' => [['value' => range(1, 150), 'field' => 1]]], [1 => $link]));
		self::assertSame([], CustomFields::linkedIdsOf([], [1 => $link]));
	}

	private function formatter(): IDateTimeFormatter {
		$formatter = $this->createStub(IDateTimeFormatter::class);
		$formatter->method('formatDate')->willReturnCallback(static fn (DateTime $date): string => $date->format('j F Y'));

		return $formatter;
	}
}
