<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit;

use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\DocumentTabs;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\PaperlessObjects;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;

/**
 * The services of the tab in the sidebar of Files, for the tests of everything that saves its
 * settings.
 *
 * @psalm-require-extends \PHPUnit\Framework\TestCase
 */
trait TabServices {
	/**
	 * The choices for the tab in the sidebar of Files, in a Nextcloud with the group $group,
	 * whose only member is $member.
	 */
	private function documentTabs(ConfigService $configService, string $group = 'office', string $member = 'jamie'): DocumentTabs {
		$groups = $this->createStub(IGroupManager::class);
		$groups->method('groupExists')->willReturnCallback(static fn (string $id): bool => $id === $group);
		$groups->method('isInGroup')->willReturnCallback(static fn (string $user, string $id): bool => $user === $member && $id === $group);

		return new DocumentTabs($configService, $groups);
	}

	private function paperlessObjects(PaperlessApiService $paperlessApi, ConfigService $configService, ?ICacheFactory $cacheFactory = null, ?LoggerInterface $logger = null): PaperlessObjects {
		return new PaperlessObjects($paperlessApi, $configService, $cacheFactory ?? $this->createStub(ICacheFactory::class), $logger ?? $this->createStub(LoggerInterface::class));
	}
}
