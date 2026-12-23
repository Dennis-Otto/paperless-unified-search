<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Controller;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Controller\SearchStateController;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Model\SearchEvent;
use OCA\PaperlessUnifiedSearch\Service\SearchRest;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppServices;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Owners;
use OCP\ICacheFactory;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Whether searches fail now, which the dialog of the similar documents asks after an empty
 * page of results.
 */
final class SearchStateControllerTest extends TestCase {
	use Accounts;
	use AppServices;
	use Owners;

	public function testTellsWhetherTheLastSearchFailed(): void {
		$this->connected();
		self::assertSame(['fails' => false], $this->state());

		$this->diagnostics()->recordFailure(SearchEvent::STEP_PAPERLESS, new RuntimeException('Refused'), 10, []);
		self::assertSame(['fails' => true], $this->state());

		$this->diagnostics()->recordSuccess();
		self::assertSame(['fails' => false], $this->state());
	}

	/**
	 * While searches rest after one that got no answer, they find nothing without asking, also
	 * when the history doesn't hold the failure, as after Clear history.
	 */
	public function testTellsThatSearchesRest(): void {
		$this->connected();
		$cacheFactory = $this->memoryCacheFactory();
		(new SearchRest($cacheFactory, $this->createStub(LoggerInterface::class)))
			->restAfter('https://paperless.example.com', PaperlessRequestException::unanswered(new RuntimeException('cURL error 28: Operation timed out')));

		self::assertSame(['fails' => true], $this->state($cacheFactory));

		$this->settings[AppConstants::APP_ID . '.paperless_url'] = 'https://other.example.com';
		self::assertSame(['fails' => false], $this->state($cacheFactory));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function state(?ICacheFactory $cacheFactory = null): array {
		$controller = new SearchStateController(
			AppConstants::APP_ID,
			$this->createStub(IRequest::class),
			$this->configService($this->accounts('archive')),
			$this->diagnostics(),
			new SearchRest($cacheFactory ?? $this->createStub(ICacheFactory::class), $this->createStub(LoggerInterface::class)),
		);

		return json_decode($controller->show()->render(), true, 512, JSON_THROW_ON_ERROR);
	}
}
