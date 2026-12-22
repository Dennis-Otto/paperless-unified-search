<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit;

use OCP\Files\Mount\IMountManager;
use OCP\Files\Mount\IMountPoint;
use OCP\Files\Mount\ISystemMountPoint;

/**
 * The mounts of the archive account, by the path in which Nextcloud looks for them.
 *
 * @psalm-require-extends \PHPUnit\Framework\TestCase
 */
trait Mounts {
	/** @var array<string, list<IMountPoint>> the mounts below a path, such as /archive/files/ */
	private array $mounts = [];

	private function mountManager(): IMountManager {
		$manager = $this->createStub(IMountManager::class);
		$manager->method('findIn')->willReturnCallback(fn (string $path): array => $this->mounts[$path] ?? []);

		return $manager;
	}

	private function teamFolder(int $id): IMountPoint {
		$mount = $this->createStub(TeamFolderMount::class);
		$mount->method('getMountType')->willReturn('group');
		$mount->method('getFolderId')->willReturn($id);

		return $mount;
	}

	private function externalStorage(int $id): IMountPoint {
		$mount = $this->createStub(ISystemMountPoint::class);
		$mount->method('getMountType')->willReturn('external');
		$mount->method('getMountId')->willReturn($id);

		return $mount;
	}
}
