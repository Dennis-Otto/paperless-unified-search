<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCP\IDateTimeFormatter;

/**
 * What a document of Paperless has in its custom fields, as the tab in the sidebar of Files
 * shows it: only the fields with a value, in the order of Paperless, each with its name and
 * its value in a kind that the browser writes in the language of the user. Paperless sends
 * the ID of the field and a raw value with the document, and what both mean with the
 * definition of the field, the same in Paperless-ngx 2 and 3.
 *
 * @psalm-type LinkedDocument = array{title: string, file: int}
 * @psalm-type Field = array{name: string, kind: 'text'|'link'|'flag'|'number'|'money'|'documents', value: string|int|float|bool|non-empty-list<LinkedDocument>, currency?: string}
 */
final class CustomFields {
	/** The most characters of a text that the tab shows; a field of the type Long text has no end. */
	private const LONGEST_TEXT = 2000;

	/** The most documents that the tab looks up for the links of a document, all its fields together. */
	private const MOST_LINKED = 100;

	/** The type of a field that links other documents, by their IDs. */
	private const DOCUMENT_LINK = 'documentlink';

	/**
	 * An amount of money as Paperless stores it: with the code of its currency in front, such
	 * as EUR123.45, or without one.
	 */
	private const AMOUNT = '/^([A-Z]{3})?(-?\d+(?:\.\d+)?)$/';

	/**
	 * The IDs of the custom fields in which a document has something, each once, in the order
	 * of Paperless.
	 *
	 * @param array<array-key, mixed> $document with its field custom_fields
	 * @return list<int>
	 */
	public static function idsOf(array $document): array {
		return array_keys(self::valuesOf($document));
	}

	/**
	 * The IDs of the other documents that the custom fields of a document link, each once.
	 *
	 * @param array<array-key, mixed> $document with its field custom_fields
	 * @param array<int, array<array-key, mixed>> $definitions as Paperless sends them, by the ID of the field
	 * @return list<int>
	 */
	public static function linkedIdsOf(array $document, array $definitions): array {
		$linkedIds = [];
		/** @psalm-suppress MixedAssignment linkedIdsIn() checks the value. */
		foreach (self::valuesOf($document) as $id => $value) {
			if (($definitions[$id]['data_type'] ?? null) === self::DOCUMENT_LINK) {
				$linkedIds += self::linkedIdsIn($value);
			}
		}

		return array_slice($linkedIds, 0, self::MOST_LINKED);
	}

	/**
	 * The custom fields of a document with their names and values, without those that
	 * Paperless doesn't name. Of the documents that a field links, it shows only those that
	 * the user may see, which only their files tell (DocumentDetails), and says nothing about
	 * the others: a field that links no other shows as little as an empty one.
	 *
	 * @param array<array-key, mixed> $document with its field custom_fields
	 * @param array<int, array<array-key, mixed>> $definitions as Paperless sends them, by the ID of the field
	 * @param array<int, LinkedDocument> $linked the linked documents that the user may see, by ID
	 * @return list<Field>
	 */
	public static function of(array $document, array $definitions, IDateTimeFormatter $formatter, array $linked = []): array {
		$fields = [];
		/** @psalm-suppress MixedAssignment Each value is checked by its type. */
		foreach (self::valuesOf($document) as $id => $value) {
			$definition = $definitions[$id] ?? [];
			$name = PlainText::oneLine(self::textOf($definition['name'] ?? null));
			$shown = $name === '' ? null : self::shown($value, $definition, $formatter, $linked);
			if ($shown !== null) {
				$fields[] = ['name' => $name] + $shown;
			}
		}

		return $fields;
	}

	/**
	 * The values of the custom fields of a document that hold something, by the ID of the field.
	 *
	 * @param array<array-key, mixed> $document
	 * @return array<int, mixed>
	 */
	private static function valuesOf(array $document): array {
		$values = [];
		/** @psalm-suppress MixedAssignment The fields are checked before use. */
		$fields = $document['custom_fields'] ?? null;
		/** @psalm-suppress MixedAssignment The same. */
		foreach (is_array($fields) ? $fields : [] as $field) {
			$id = is_array($field) ? ($field['field'] ?? null) : null;
			$value = is_array($field) ? ($field['value'] ?? null) : null;
			if (is_int($id) && !in_array(is_string($value) ? trim($value) : $value, [null, '', []], true)) {
				$values[$id] = $value;
			}
		}

		return $values;
	}

	/**
	 * The IDs of the documents in the value of a field that links documents.
	 *
	 * @return array<int, int> the IDs, each by itself
	 */
	private static function linkedIdsIn(mixed $value): array {
		$ids = array_filter(is_array($value) ? $value : [], is_int(...));

		return array_combine($ids, $ids);
	}

	/**
	 * A value as the tab shows it, by the type of its field, or null for one that it leaves
	 * out: links to documents that the user may not see alone, a type that this version
	 * doesn't know, and a value that isn't one of its type.
	 *
	 * @param array<array-key, mixed> $definition
	 * @param array<int, LinkedDocument> $linked
	 * @return ?array{kind: 'text'|'link'|'flag'|'number'|'money'|'documents', value: string|int|float|bool|non-empty-list<LinkedDocument>, currency?: string}
	 */
	private static function shown(mixed $value, array $definition, IDateTimeFormatter $formatter, array $linked): ?array {
		/** @psalm-suppress MixedAssignment The definition is checked before use. */
		$extra = $definition['extra_data'] ?? null;
		$extra = is_array($extra) ? $extra : [];
		$text = trim(self::textOf($value));

		return match ($definition['data_type'] ?? null) {
			'boolean' => is_bool($value) ? ['kind' => 'flag', 'value' => $value] : null,
			'integer', 'float' => is_int($value) || is_float($value) ? ['kind' => 'number', 'value' => $value] : null,
			'monetary' => self::amount($text, self::textOf($extra['default_currency'] ?? null)),
			'date' => self::text(CreatedDate::format($text, $formatter)),
			'select' => self::text(self::optionOf($text, $extra)),
			'url' => preg_match('/^https?:\/\//i', $text) === 1 ? ['kind' => 'link', 'value' => $text] : self::text($text),
			'string', 'longtext' => self::text($text),
			self::DOCUMENT_LINK => self::documents(self::linkedIdsIn($value), $linked),
			default => null,
		};
	}

	/**
	 * Those of the linked documents that the user may see, in the order of the field.
	 *
	 * @param array<int, int> $ids
	 * @param array<int, LinkedDocument> $linked
	 * @return ?array{kind: 'documents', value: non-empty-list<LinkedDocument>}
	 */
	private static function documents(array $ids, array $linked): ?array {
		$documents = [];
		foreach ($ids as $id) {
			if (isset($linked[$id])) {
				$documents[] = $linked[$id];
			}
		}

		return $documents === [] ? null : ['kind' => 'documents', 'value' => $documents];
	}

	/**
	 * An amount with its currency, the one of the field when the amount names none, or the
	 * text as it is for anything else.
	 *
	 * @return ?array{kind: 'text'|'money', value: string, currency?: string}
	 */
	private static function amount(string $text, string $defaultCurrency): ?array {
		if (preg_match(self::AMOUNT, $text, $match) !== 1) {
			return self::text($text);
		}

		return ['kind' => 'money', 'value' => $match[2], 'currency' => $match[1] !== '' ? $match[1] : $defaultCurrency];
	}

	/**
	 * The label of the option that a document has in a field of the type Select, by its ID.
	 *
	 * @param array<array-key, mixed> $extra
	 */
	private static function optionOf(string $id, array $extra): string {
		/** @psalm-suppress MixedAssignment The options are checked before use. */
		$options = $extra['select_options'] ?? null;
		/** @psalm-suppress MixedAssignment The same. */
		foreach (is_array($options) ? $options : [] as $option) {
			if (is_array($option) && ($option['id'] ?? null) === $id) {
				return trim(self::textOf($option['label'] ?? null));
			}
		}

		return '';
	}

	/**
	 * @return ?array{kind: 'text', value: string}
	 */
	private static function text(string $text): ?array {
		return $text === '' ? null : [
			'kind' => 'text',
			'value' => mb_strlen($text) > self::LONGEST_TEXT ? rtrim(mb_substr($text, 0, self::LONGEST_TEXT)) . '…' : $text,
		];
	}

	private static function textOf(mixed $value): string {
		return is_string($value) || is_int($value) || is_float($value) ? (string)$value : '';
	}
}
