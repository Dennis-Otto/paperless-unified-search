<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit;

use OCA\PaperlessUnifiedSearch\Service\ConnectedServices;
use OCP\IL10N;
use OCP\L10N\IFactory;
use OCP\ServerVersion;
use PHPUnit\Framework\TestCase;

/**
 * A Nextcloud of a major version, for the tests of what depends on it: how its search names
 * what asks the connected services.
 */
trait NextcloudVersion {
	private function connectedServices(int $major = 35): ConnectedServices {
		$core = $this->createStub(IL10N::class);
		$core->method('t')->willReturnCallback(static fn (string $text): string => 'core: ' . $text);
		$factory = $this->createStub(IFactory::class);
		$factory->method('get')->willReturnCallback(static function (string $app) use ($core): IL10N {
			TestCase::assertSame('core', $app);

			return $core;
		});
		$version = $this->createStub(ServerVersion::class);
		$version->method('getMajorVersion')->willReturn($major);

		return new ConnectedServices($factory, $version);
	}
}
