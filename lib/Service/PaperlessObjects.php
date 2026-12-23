<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Exception\RequestFailure;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The tags of Paperless with their colors and the definitions of its custom fields, which the
 * tab in the sidebar of Files needs beyond the names of PaperlessNames, and by the same
 * rules: from the distributed cache of Nextcloud for ten minutes, and the others with one
 * request per list. They only add to a document: a lookup that fails leaves them out, and a
 * list that Paperless refuses or doesn't answer rests for a while, until the settings are
 * saved (forget()). The cache holds what Paperless calls its tags and its fields, never a
 * document or what a document has in a field.
 */
final class PaperlessObjects {
	/** The list of the tags in the API of Paperless. */
	public const TAGS = 'tags';

	/** The list of the definitions of the custom fields in the API of Paperless. */
	public const CUSTOM_FIELDS = 'custom_fields';

	/** The fields that the app reads of the objects of each list, the only ones that the cache keeps. */
	private const FIELDS = [
		self::TAGS => ['name', 'color', 'is_inbox_tag'],
		self::CUSTOM_FIELDS => ['name', 'data_type', 'extra_data'],
	];

	/** The seconds that the cache keeps an object, and a list that Paperless refused. */
	private const TTL = 600;

	/** The seconds that a list rests after a request without answer. */
	private const UNANSWERED_TTL = 60;

	private ?LookupCache $cache = null;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private PaperlessApiService $paperlessApi,
		private ConfigService $configService,
		private ICacheFactory $cacheFactory,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * The tags and the custom fields with these IDs, as far as Paperless names them.
	 *
	 * @param array<self::TAGS|self::CUSTOM_FIELDS, list<int>> $wanted the IDs, by list
	 * @return array<string, array<int, array<array-key, mixed>>> the objects by list and by
	 *                                                            ID, in the order of the IDs;
	 *                                                            one that Paperless doesn't
	 *                                                            name is missing
	 */
	public function of(array $wanted): array {
		$objects = [];
		$answers = true;
		foreach ($wanted as $list => $ids) {
			$objects[$list] = [];
			try {
				// After a request without answer, Paperless isn't asked for the other list: it
				// isn't worth a second wait.
				[$objects[$list], $answers] = $this->find($list, $ids, $answers);
			} catch (Throwable $error) {
				// Such as a cache that fails: the document shows without them.
				$this->logger->warning('The {list} of a document of Paperless could not be looked up ({errorType})', [
					'app' => AppConstants::APP_ID,
					'list' => $list,
					'errorType' => $error::class,
				]);
			}
		}

		return $objects;
	}

	/**
	 * Forgets that Paperless refused or didn't answer the lists for the server and the token
	 * of the settings, as PaperlessNames::forget() does: after a save of the settings, as when
	 * an administrator gave the account the permission View for Custom Fields.
	 */
	public function forget(): void {
		try {
			foreach (array_keys(self::FIELDS) as $list) {
				$this->getCache()->remove($this->restingKey($list));
			}
		} catch (Throwable $error) {
			$this->logger->warning('The lists of the tags and custom fields that Paperless refused could not be removed from the cache, so a refusal may count for up to ten minutes more ({errorType})', [
				'app' => AppConstants::APP_ID,
				'errorType' => $error::class,
			]);
		}
	}

	/**
	 * @param self::TAGS|self::CUSTOM_FIELDS $list
	 * @param list<int> $ids
	 * @param bool $ask whether to ask Paperless for those that the cache doesn't hold
	 * @return array{array<int, array<array-key, mixed>>, bool} the objects, and whether Paperless answered
	 */
	private function find(string $list, array $ids, bool $ask): array {
		$known = [];
		$missing = [];
		foreach ($ids as $id) {
			/** @psalm-suppress MixedAssignment The cache holds what set() left, checked below. */
			$object = $this->getCache()->get($this->objectKey($list, $id));
			if (is_array($object)) {
				$known[$id] = $object;
			} else {
				$missing[] = $id;
			}
		}
		if ($missing !== [] && $ask && $this->getCache()->get($this->restingKey($list)) !== true) {
			[$found, $ask] = $this->lookUp($list, $missing);
			$known += $found;
		}

		$objects = [];
		foreach ($ids as $id) {
			// An empty one stands for an object that Paperless doesn't name.
			if (($known[$id] ?? []) !== []) {
				$objects[$id] = $known[$id];
			}
		}

		return [$objects, $ask];
	}

	/**
	 * These objects of a list of Paperless, which the cache keeps, also that it has none.
	 *
	 * @param self::TAGS|self::CUSTOM_FIELDS $list
	 * @param list<int> $ids
	 * @return array{array<int, array<array-key, mixed>>, bool} the objects by ID, empty for one
	 *                                                          that Paperless doesn't name, and
	 *                                                          whether Paperless answered
	 */
	private function lookUp(string $list, array $ids): array {
		try {
			$found = $this->paperlessApi->findObjects($list, $ids);
		} catch (Throwable $error) {
			$answered = $error instanceof PaperlessRequestException;
			$refused = $answered && $error->reason === RequestFailure::Unauthorized;
			if ($refused || !$answered) {
				$this->getCache()->set($this->restingKey($list), true, $refused ? self::TTL : self::UNANSWERED_TTL);
			}
			$this->logger->info('Paperless gave no {list} for a document ({error})', [
				'app' => AppConstants::APP_ID,
				'list' => $list,
				'error' => $answered ? $error->getMessage() : $error::class,
			]);

			return [[], $answered];
		}

		$objects = [];
		foreach ($ids as $id) {
			$objects[$id] = array_intersect_key($found[$id] ?? [], array_flip(self::FIELDS[$list]));
			$this->getCache()->set($this->objectKey($list, $id), $objects[$id], self::TTL);
		}

		return [$objects, true];
	}

	/**
	 * The key of an object in the cache, with the server and the token of the settings, as in
	 * PaperlessNames: another token may view other objects.
	 */
	private function objectKey(string $list, int $id): string {
		return 'object-' . $list . '-' . $this->server() . '-' . $id;
	}

	private function restingKey(string $list): string {
		return 'objects-resting-' . $list . '-' . $this->server();
	}

	private function server(): string {
		return hash('sha256', $this->configService->getUrl() . ' ' . $this->configService->getToken());
	}

	private function getCache(): LookupCache {
		return $this->cache ??= new LookupCache($this->cacheFactory->createDistributed(AppConstants::APP_ID));
	}
}
