<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCA\PaperlessUnifiedSearch\Exception\InvalidSettingException;
use OCA\PaperlessUnifiedSearch\Exception\SettingProblem;
use OCA\PaperlessUnifiedSearch\Model\DocumentTab;
use OCP\IGroupManager;
use OCP\IUser;

/**
 * The choices for the tab Paperless in the sidebar of Files: checks what an administrator
 * enters, for the settings and occ alike, gives the link to a document in Paperless to the
 * users whom the choices name, and knows such a link again that somebody pasted.
 */
final class DocumentTabs {
	/**
	 * The path of a document in Paperless behind the address of the settings: the page of the
	 * document with any of its tabs, such as /documents/412/details, or its file, as the
	 * browser shows it in a tab of its own, such as /api/documents/412/preview/.
	 */
	private const DOCUMENT_PATH = '~^(?:/api)?/documents/([1-9]\d*)(?:/|$)~';

	/**
	 * The path of a document by its archive serial number, such as /asn/1287, from which
	 * Paperless leads to the page of the document: the link of a QR code on the paper.
	 */
	private const ARCHIVE_NUMBER_PATH = '~^/asn/(\d{1,10})/?$~';

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private IGroupManager $groupManager,
	) {
	}

	/**
	 * The choices to store for what an administrator entered: null keeps the stored one, so
	 * that a script that doesn't know the tab changes nothing about it.
	 *
	 * @throws InvalidSettingException when the address is none of the web, or no such group exists
	 */
	public function choose(?bool $shown, ?bool $complete, ?string $publicUrl, ?string $linkGroup, ?bool $notes = null): DocumentTab {
		$stored = $this->configService->getDocumentTab();
		$group = $linkGroup === null ? $stored->linkGroup : trim($linkGroup);
		if ($group !== '' && $group !== $stored->linkGroup && !$this->groupManager->groupExists($group)) {
			throw new InvalidSettingException(SettingProblem::UnknownLinkGroup, 'The group does not exist.');
		}

		return new DocumentTab(
			$shown ?? $stored->shown,
			$complete ?? $stored->complete,
			$publicUrl === null ? $stored->publicUrl : $this->publicUrlOf($publicUrl),
			$group,
			$notes ?? $stored->notes,
		);
	}

	/**
	 * The address of a document in Paperless for the browser of this user, or null for a user
	 * who gets no link: without an address in the settings, or outside their group.
	 */
	public function linkFor(IUser $user, int $documentId): ?string {
		$tab = $this->configService->getDocumentTab();
		if ($tab->publicUrl === '' || ($tab->linkGroup !== '' && !$this->groupManager->isInGroup($user->getUID(), $tab->linkGroup))) {
			return null;
		}

		return $tab->publicUrl . '/documents/' . $documentId . '/details';
	}

	/**
	 * The ID of the document that a link into Paperless leads to, or null for any other link,
	 * and for every link without an address in the settings, which says which links are meant.
	 */
	public function documentIdIn(string $link): ?int {
		return preg_match(self::DOCUMENT_PATH, $this->pathIn($link), $match) === 1 ? PaperlessApiService::documentIdOf($match[1]) : null;
	}

	/**
	 * The archive serial number of the document that a link into Paperless leads to, under the
	 * same terms, or null for any other link, such as one with the ID of the document.
	 */
	public function archiveNumberIn(string $link): ?int {
		return preg_match(self::ARCHIVE_NUMBER_PATH, $this->pathIn($link), $match) === 1 ? PaperlessApiService::archiveNumberOf($match[1]) : null;
	}

	/**
	 * The path of a link behind the address of the settings, such as /documents/412/details, or
	 * '' for a link that leads somewhere else.
	 */
	private function pathIn(string $link): string {
		$publicUrl = $this->configService->getDocumentTab()->publicUrl;
		if ($publicUrl === '' || $this->configService->originOf($link) !== $this->configService->originOf($publicUrl)) {
			return '';
		}

		$folder = (string)parse_url($publicUrl, PHP_URL_PATH);
		$path = (string)parse_url($link, PHP_URL_PATH);

		return str_starts_with($path, $folder) ? substr($path, strlen($folder)) : '';
	}

	/**
	 * The address in the form that the URL of Paperless is stored in, '' for none.
	 *
	 * @throws InvalidSettingException when it is no address of the web, or carries more
	 */
	private function publicUrlOf(string $url): string {
		if (trim($url) === '') {
			return '';
		}

		try {
			return $this->configService->normalizeUrl($url);
		} catch (InvalidSettingException) {
			throw new InvalidSettingException(SettingProblem::InvalidPublicUrl, 'Enter a valid address of Paperless in the browser.');
		}
	}
}
