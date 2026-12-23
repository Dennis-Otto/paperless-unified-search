<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Listener;

use OC;
use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppSettings;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Util;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * A page of Nextcloud whose scripts and styles a listener of the app adds to, for a user who
 * reads German, in a Nextcloud with the search set up.
 *
 * @psalm-require-extends \PHPUnit\Framework\TestCase
 */
trait PageScripts {
	use Accounts;
	use AppSettings;

	private bool $signedIn = true;

	protected function setUp(): void {
		$this->settings[AppConstants::APP_ID . '.paperless_url'] = 'https://paperless.example.test';
		$this->settings[AppConstants::APP_ID . '.archive_owner'] = 'archive';
		$this->storedToken = 'TEST_VALUE';
		// The language of the translations that come before the script.
		$factory = $this->createStub(IFactory::class);
		$factory->method('findLanguage')->willReturn('de');
		OC::$server = new class($factory) {
			public function __construct(
				private IFactory $factory,
			) {
			}

			public function get(string $serviceName): IFactory {
				TestCase::assertSame(IFactory::class, $serviceName);

				return $this->factory;
			}
		};
		self::initScripts([]);
		\OC_Util::$styles = [];
	}

	protected function tearDown(): void {
		self::initScripts([]);
		\OC_Util::$styles = [];
		OC::$server = null;
	}

	private function configService(): ConfigService {
		return new ConfigService($this->appConfig(), $this->credentialsManager(), $this->accounts('archive'), $this->createStub(LoggerInterface::class), $this->createStub(IConfig::class));
	}

	private function session(): IUserSession {
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->signedIn ? $this->createStub(IUser::class) : null);

		return $session;
	}

	/**
	 * The init scripts of the page, which OCP\Util keeps in a private property; with $scripts,
	 * set to them first.
	 *
	 * @param list<string>|null $scripts
	 * @return list<string>
	 */
	private static function initScripts(?array $scripts = null): array {
		$property = new ReflectionProperty(Util::class, 'scriptsInit');
		if ($scripts !== null) {
			$property->setValue(null, $scripts);
		}
		/** @var list<string> */
		return $property->getValue();
	}
}
