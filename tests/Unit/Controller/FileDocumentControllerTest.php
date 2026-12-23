<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Controller;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Controller\FileDocumentController;
use OCA\PaperlessUnifiedSearch\Service\DocumentDetails;
use OCA\PaperlessUnifiedSearch\Service\NextcloudFileLocator;
use OCA\PaperlessUnifiedSearch\Service\SearchRest;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppServices;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Files;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Owners;
use OCA\PaperlessUnifiedSearch\Tests\Unit\TabServices;
use OCP\ICacheFactory;
use OCP\IDateTimeFormatter;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The route that the tab in the sidebar of Files asks about a file.
 */
final class FileDocumentControllerTest extends TestCase {
	use Accounts;
	use AppServices;
	use Files;
	use Owners;
	use TabServices;

	public function testTheRouteTellsTheUserAboutTheirFile(): void {
		$this->connected();
		$file = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');

		$response = $this->controller('jamie')->show($file->getId());

		self::assertSame(200, $response->getStatus());
		self::assertSame('Electricity invoice', json_decode($response->render(), true, 512, JSON_THROW_ON_ERROR)['document']['title']);
	}

	public function testARequestWithoutALoginLearnsNothing(): void {
		$this->connected();
		$file = $this->file('/jamie/files/Paperless/Invoice [P412].pdf');

		$response = $this->controller(null)->show($file->getId());

		self::assertSame(401, $response->getStatus());
		self::assertSame('{"state":"none"}', $response->render());
		self::assertSame([], $this->requests);
	}

	private function controller(?string $user): FileDocumentController {
		$configService = $this->configService($accounts = $this->accounts('archive', 'jamie'));
		$api = $this->paperlessApi($configService, $this->paperless($this->documents([['id' => 412, 'title' => 'Electricity invoice']])));
		$logger = $this->createStub(LoggerInterface::class);
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user === null ? null : $accounts->get($user));

		return new FileDocumentController(
			AppConstants::APP_ID,
			$this->createStub(IRequest::class),
			new DocumentDetails(
				$configService,
				$api,
				new NextcloudFileLocator($this->rootFolder(), $logger),
				$this->documentOwners($api, $configService, $accounts),
				$this->userTags($api, $configService),
				$this->paperlessNames($api, $configService),
				$this->paperlessObjects($api, $configService),
				$this->documentTabs($configService),
				new SearchRest($this->createStub(ICacheFactory::class), $logger),
				$this->createStub(IDateTimeFormatter::class),
				$logger,
			),
			$session,
		);
	}
}
