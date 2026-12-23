<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit;

use DateTime;
use OCA\PaperlessUnifiedSearch\Service\DocumentDetails;
use OCA\PaperlessUnifiedSearch\Service\NextcloudFileLocator;
use OCA\PaperlessUnifiedSearch\Service\SearchRest;
use OCA\PaperlessUnifiedSearch\Service\TrustedMounts;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IResponse;
use OCP\ICacheFactory;
use OCP\IDateTimeFormatter;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A Paperless with a document, and a Nextcloud whose users see the files of its archive, for
 * the tests of what the app tells a user about a document. The Paperless answers as a real one:
 * only the documents that a request asks for, with only the fields that it names.
 *
 * @psalm-require-extends \PHPUnit\Framework\TestCase
 */
trait DocumentArchive {
	use Accounts;
	use AppServices;
	use Files;
	use Owners;
	use TabServices;

	/** The document 412 of the archive, whose owner in Paperless is sam, as Paperless holds it. */
	private const INVOICE = [
		'id' => 412,
		'title' => 'Electricity invoice',
		'created' => '2026-08-12',
		'correspondent' => 3,
		'document_type' => 1,
		'tags' => [1, 2, 4],
		'owner' => 5,
		'content' => 'The whole text of the document.',
		'archive_serial_number' => 1287,
		'custom_fields' => [['value' => 'EUR84.30', 'field' => 6], ['value' => null, 'field' => 7]],
		'notes' => [
			['id' => 1, 'note' => 'Ask about the meter.', 'created' => '2026-08-14T09:00:00.120000+02:00', 'user' => ['id' => 5, 'username' => 'sam', 'first_name' => 'Sam', 'last_name' => 'Example']],
			['id' => 2, 'note' => "Paid,\nby transfer.", 'created' => '2026-09-02T18:30:00+02:00', 'user' => ['id' => 6, 'username' => 'jamie', 'first_name' => '', 'last_name' => '']],
		],
	];

	/** What Paperless names beside its documents, by the list and the ID. */
	private const LISTS = [
		'correspondents' => [3 => ['name' => 'Northstar Energy']],
		'document_types' => [1 => ['name' => 'Invoice']],
		'tags' => [
			1 => ['name' => 'Inbox', 'color' => '#a6cee3', 'is_inbox_tag' => true],
			2 => ['name' => 'unpaid', 'color' => '#e31a1c', 'is_inbox_tag' => false],
			4 => ['name' => 'Robin', 'color' => 'red;x', 'is_inbox_tag' => false],
		],
		'custom_fields' => [
			6 => ['name' => 'Amount', 'data_type' => 'monetary', 'extra_data' => null],
			7 => ['name' => 'Belongs to', 'data_type' => 'documentlink', 'extra_data' => null],
		],
		'users' => [5 => ['username' => 'sam'], 6 => ['username' => 'jamie']],
	];

	/** @var list<array<string, mixed>> the documents of Paperless */
	private array $archive = [self::INVOICE];

	/** @var array<string, IResponse|RuntimeException> what Paperless answers instead to the requests of a list or of the documents, by its path, or as linked to the request for the documents that a custom field links */
	private array $instead = [];

	private MemoryCache $cache;

	/** @var list<array{string, array<string, mixed>}> the warnings of the app in the log so far */
	private array $warnings = [];

	private function filledArchive(): void {
		$this->connected();
		$this->cache = new MemoryCache(static fn (): int => 1791500000);
	}

	private function details(): DocumentDetails {
		$configService = $this->configService($accounts = $this->accounts('archive', 'jamie', 'sam'));
		$api = $this->paperlessApi($configService, $this->server());
		$cacheFactory = $this->cacheFactory();

		return new DocumentDetails(
			$configService,
			$api,
			$this->locator(),
			$this->documentOwners($api, $configService, $accounts, $cacheFactory),
			$this->userTags($api, $configService, $cacheFactory),
			$this->paperlessNames($api, $configService, $cacheFactory),
			$this->paperlessObjects($api, $configService, $cacheFactory),
			$this->documentTabs($configService),
			new SearchRest($cacheFactory, $this->createStub(LoggerInterface::class)),
			$this->formatter(),
			$this->logger(),
		);
	}

	private function logger(): LoggerInterface {
		$logger = $this->createStub(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message, array $context): void {
			$this->warnings[] = [$message, $context];
		});

		return $logger;
	}

	private function locator(): NextcloudFileLocator {
		return new NextcloudFileLocator($this->rootFolder(), $this->createStub(LoggerInterface::class), trustedMounts: new TrustedMounts($this->appConfig()));
	}

	private function cacheFactory(): ICacheFactory {
		$factory = $this->createStub(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($this->cache);

		return $factory;
	}

	private function formatter(): IDateTimeFormatter {
		$formatter = $this->createStub(IDateTimeFormatter::class);
		$formatter->method('formatDate')->willReturnCallback(static fn (DateTime $date): string => $date->format('j F Y'));

		return $formatter;
	}

	/**
	 * A Paperless with $this->archive and LISTS, which sends the objects of the IDs that a
	 * request asks for, a document with the fields that it names alone, and $this->instead of
	 * what it would answer. The requests land in $this->requests.
	 */
	private function server(): IClient {
		$client = $this->createStub(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options): IResponse {
			$this->requests[] = [$url, $options];
			$list = basename(rtrim($url, '/'));
			$linked = ($options['query']['fields'] ?? null) === 'id,title,owner,tags';
			$instead = $this->instead[$linked ? 'linked' : $list] ?? null;
			if ($instead instanceof RuntimeException) {
				throw $instead;
			}
			if ($instead !== null) {
				return $instead;
			}

			$query = $options['query'];
			$number = $query['archive_serial_number'] ?? null;
			$ids = isset($query['id__in']) ? array_map('intval', explode(',', $query['id__in'])) : null;
			$fields = $list === 'documents' ? array_flip(explode(',', $query['fields'])) : null;
			$found = [];
			foreach ($list === 'documents' ? array_column($this->archive, null, 'id') : self::LISTS[$list] as $id => $object) {
				if (($ids === null || in_array($id, $ids, true)) && ($number === null || ($object['archive_serial_number'] ?? null) === $number)) {
					$found[] = $fields === null ? ['id' => $id] + $object : array_intersect_key($object, $fields);
				}
			}

			return $this->documents($found);
		});

		return $client;
	}
}
