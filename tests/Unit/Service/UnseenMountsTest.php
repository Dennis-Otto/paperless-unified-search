<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Service\TrustedMounts;
use OCA\PaperlessUnifiedSearch\Service\UnseenMounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\MemoryAppConfig;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Mounts;
use OCP\Files\Mount\IMountManager;
use OCP\Files\Mount\IMountPoint;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class UnseenMountsTest extends TestCase {
	use Mounts;

	private MemoryAppConfig $config;

	protected function setUp(): void {
		$this->config = new MemoryAppConfig();
		$this->config->seed(AppConstants::APP_ID, TrustedMounts::KEY, 'team:3 external:7 team:33');
	}

	/**
	 * Of the trusted mounts, those that the archive account sees go without a word, whichever
	 * app makes them, and every other one is named; its other mounts, such as its shares,
	 * don't matter.
	 */
	public function testNamesTheTrustedMountsThatTheArchiveAccountDoesNotSee(): void {
		$this->mounts['/archive/files/'] = [$this->createStub(IMountPoint::class), $this->teamFolder(3), $this->externalStorage(8)];

		self::assertSame(
			'The archive account archive sees nothing of external:7, team:33. Check the ID with occ groupfolders:list or occ files_external:list; when it is right, let the archive account see the mount as well, or its new documents bring no notification.',
			$this->unseen()->warning('archive'),
		);

		$this->mounts['/archive/files/'] = [$this->teamFolder(33), $this->externalStorage(7), $this->teamFolder(3)];
		self::assertNull($this->unseen()->warning('archive'));
	}

	public function testSaysNothingWithoutAMountOrAnAccount(): void {
		self::assertNull($this->unseen()->warning(''));

		$this->config = new MemoryAppConfig();
		self::assertNull($this->unseen()->warning('archive'));
	}

	/**
	 * A broken storage of the account says nothing about the IDs.
	 */
	public function testSaysNothingWhenTheMountsCannotBeTold(): void {
		$manager = $this->createStub(IMountManager::class);
		$manager->method('findIn')->willThrowException(new RuntimeException('The storage is broken.'));

		self::assertNull($this->unseen($manager)->warning('archive'));
	}

	private function unseen(?IMountManager $manager = null): UnseenMounts {
		return new UnseenMounts(new TrustedMounts($this->config), $manager ?? $this->mountManager());
	}
}
