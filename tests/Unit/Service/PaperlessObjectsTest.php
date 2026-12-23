<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Service\PaperlessObjects;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppServices;
use OCA\PaperlessUnifiedSearch\Tests\Unit\MemoryCache;
use OCA\PaperlessUnifiedSearch\Tests\Unit\TabServices;
use OCP\Http\Client\IResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The tags with their colors and the definitions of the custom fields, which the cache of
 * Nextcloud keeps for ten minutes, and what a list costs that Paperless doesn't give.
 */
final class PaperlessObjectsTest extends TestCase {
	use Accounts;
	use AppServices;
	use TabServices;

	private const TAGS = '{"results":[{"id":2,"name":"unpaid","color":"#e31a1c","is_inbox_tag":false,"match":"secret","owner":3},{"id":4,"name":"paid","color":"#33a02c"},{"name":"no ID"},7]}';

	/** The seconds of the clock of the cache. */
	private int $time = 1791500000;

	private ICache $cache;

	private int $openedCaches = 0;

	/** @var list<array{string, array<string, mixed>}> what the log got so far, whatever the level */
	private array $logged = [];

	protected function setUp(): void {
		$this->connected();
		$this->cache = new MemoryCache(fn (): int => $this->time);
	}

	/**
	 * Of an object, only what the app reads goes on and into the cache, which also remembers
	 * the one that Paperless doesn't name.
	 */
	public function testAnObjectCostsOneRequestInTenMinutes(): void {
		$objects = $this->objects($this->answer(200, self::TAGS), $this->answer(200, self::TAGS));
		$expected = ['tags' => [4 => ['name' => 'paid', 'color' => '#33a02c'], 2 => ['name' => 'unpaid', 'color' => '#e31a1c', 'is_inbox_tag' => false]]];

		self::assertSame($expected, $objects->of(['tags' => [4, 9, 2]]));
		self::assertSame($expected, $objects->of(['tags' => [4, 9, 2]]));
		self::assertCount(1, $this->requests);
		self::assertSame('https://paperless.example.com/api/tags/', $this->requests[0][0]);
		self::assertSame(['id__in' => '4,9,2', 'page_size' => 3], $this->requests[0][1]['query']);

		$this->time += 600;
		self::assertSame($expected, $objects->of(['tags' => [4, 9, 2]]));
		self::assertCount(2, $this->requests);
		self::assertSame(1, $this->openedCaches);
	}

	/**
	 * Paperless is asked for the objects alone that the cache doesn't hold, by a key that no
	 * other list, server or token has.
	 */
	public function testTheCacheHoldsEachObjectByItself(): void {
		self::assertInstanceOf(MemoryCache::class, $this->cache);
		$objects = $this->objects($this->answer(200, '{"results":[{"id":4,"name":"paid"}]}'), $this->answer(200, '{"results":[{"id":2,"name":"unpaid"}]}'), $this->answer(403, '{}'));

		$objects->of(['tags' => [4]]);
		self::assertSame(['tags' => [4 => ['name' => 'paid'], 2 => ['name' => 'unpaid']], 'custom_fields' => []], $objects->of(['tags' => [4, 2], 'custom_fields' => [2]]));
		self::assertSame('2', $this->requests[1][1]['query']['id__in']);
		$server = hash('sha256', 'https://paperless.example.com TEST_VALUE');
		self::assertEqualsCanonicalizing(['object-tags-' . $server . '-4', 'object-tags-' . $server . '-2', 'objects-resting-custom_fields-' . $server], array_keys($this->cache->values()));
	}

	public function testNoIdsCostNoRequest(): void {
		self::assertSame(['tags' => [], 'custom_fields' => []], $this->objects()->of(['tags' => [], 'custom_fields' => []]));
		self::assertSame([], $this->requests);
	}

	/**
	 * An account that may not view custom fields costs one request in ten minutes, or until a
	 * save of the settings, as after it got the permission.
	 */
	public function testARefusedListRestsUntilTheSettingsAreSaved(): void {
		$refused = $this->answer(403, '{"detail":"You do not have permission to perform this action."}');
		$objects = $this->objects($refused, $refused, $this->answer(200, '{"results":[{"id":6,"name":"Amount","data_type":"monetary","extra_data":null,"document_count":4}]}'));

		self::assertSame(['custom_fields' => []], $objects->of(['custom_fields' => [6]]));
		self::assertSame([['Paperless gave no {list} for a document ({error})', ['app' => AppConstants::APP_ID, 'list' => 'custom_fields', 'error' => 'Paperless returned HTTP 403.']]], $this->logged);
		$this->time += 599;
		self::assertSame(['custom_fields' => []], $objects->of(['custom_fields' => [6]]));
		self::assertCount(1, $this->requests);
		$this->time += 1;
		$objects->of(['custom_fields' => [6]]);
		self::assertCount(2, $this->requests);

		$objects->forget();
		self::assertSame(['custom_fields' => [6 => ['name' => 'Amount', 'data_type' => 'monetary', 'extra_data' => null]]], $objects->of(['custom_fields' => [6]]));
	}

	/**
	 * After a request without answer, the other list isn't worth a second wait, nor is the same
	 * list for a minute.
	 */
	public function testARequestWithoutAnswerSparesTheOtherList(): void {
		$objects = $this->objects(new RuntimeException('cURL error 28'), $this->answer(200, self::TAGS), $this->answer(200, '{"results":[]}'));

		self::assertSame(['tags' => [], 'custom_fields' => []], $objects->of(['tags' => [2], 'custom_fields' => [6]]));
		self::assertSame([['Paperless gave no {list} for a document ({error})', ['app' => AppConstants::APP_ID, 'list' => 'tags', 'error' => RuntimeException::class]]], $this->logged);
		$this->time += 59;
		self::assertSame(['tags' => []], $objects->of(['tags' => [2]]));
		self::assertCount(1, $this->requests);
		$this->time += 1;
		self::assertSame([2], array_keys($objects->of(['tags' => [2], 'custom_fields' => [6]])['tags']));
		self::assertCount(3, $this->requests);
	}

	/**
	 * Any other answer of Paperless, such as an error, leaves the list out this once.
	 */
	public function testAnErrorOfPaperlessLeavesTheListOutOnce(): void {
		$objects = $this->objects($this->answer(500, 'Server Error'), $this->answer(200, self::TAGS));

		self::assertSame(['tags' => []], $objects->of(['tags' => [2]]));
		self::assertSame([2], array_keys($objects->of(['tags' => [2]])['tags']));
	}

	/**
	 * Another token may view other objects, so it neither sees these nor waits for a refusal.
	 */
	public function testAnotherTokenStartsAnew(): void {
		$this->objects($this->answer(200, self::TAGS))->of(['tags' => [2]]);
		$this->storedToken = 'ANOTHER_TEST_VALUE';

		self::assertSame(['tags' => []], $this->objects($this->answer(200, '{"results":[]}'))->of(['tags' => [2]]));
		self::assertCount(2, $this->requests);
	}

	/**
	 * Without the settings, as after Disconnect in another window, nobody is asked.
	 */
	public function testWithoutPaperlessNothingIsAsked(): void {
		$this->storedToken = null;

		self::assertSame(['tags' => []], $this->objects()->of(['tags' => [2]]));
		self::assertSame([], $this->requests);
	}

	public function testACacheThatFailsLeavesTheObjectsOut(): void {
		$cache = $this->createStub(ICache::class);
		$cache->method('get')->willThrowException(new RuntimeException('Redis is gone.'));
		$cache->method('remove')->willThrowException(new RuntimeException('Redis is gone.'));
		$this->cache = $cache;

		self::assertSame(['tags' => []], $this->objects()->of(['tags' => [2]]));
		$this->objects()->forget();
		self::assertSame([], $this->requests);
		self::assertSame([
			['The {list} of a document of Paperless could not be looked up ({errorType})', ['app' => AppConstants::APP_ID, 'list' => 'tags', 'errorType' => RuntimeException::class]],
			['The lists of the tags and custom fields that Paperless refused could not be removed from the cache, so a refusal may count for up to ten minutes more ({errorType})', ['app' => AppConstants::APP_ID, 'errorType' => RuntimeException::class]],
		], $this->logged);
	}

	private function objects(IResponse|Throwable ...$answers): PaperlessObjects {
		$factory = $this->createStub(ICacheFactory::class);
		$factory->method('createDistributed')->willReturnCallback(function (): ICache {
			$this->openedCaches++;

			return $this->cache;
		});
		$logger = $this->createStub(LoggerInterface::class);
		foreach (['info', 'warning'] as $level) {
			$logger->method($level)->willReturnCallback(function (string $message, array $context): void {
				$this->logged[] = [$message, $context];
			});
		}
		$configService = $this->configService($this->accounts('archive'));

		return $this->paperlessObjects($this->paperlessApi($configService, $this->paperless(...$answers)), $configService, $factory, $logger);
	}
}
