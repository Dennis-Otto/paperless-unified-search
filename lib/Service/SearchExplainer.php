<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCA\PaperlessUnifiedSearch\Model\Explanation;
use OCA\PaperlessUnifiedSearch\Model\Verdict;
use OCP\Files\File;
use OCP\IUser;
use OCP\IUserManager;
use Throwable;

/**
 * Why a document that Paperless found shows to a user in the search or not, for
 * occ paperless_unified_search:search --explain. The search itself looks only for the
 * files of the archive account that the user can open, in one search of the file cache;
 * a document without one is left out without a trace. The explanation looks further, with
 * a search of the file cache each, and only for the documents that are still unexplained:
 *
 * 1. a file of the archive account that the user can open: the document shows, as for a
 *    file of the user whom Paperless Sync gives the owner of the document (decision 0013);
 * 2. such a file that the user may also write: it is shared with write permission, which
 *    the same search finds, or lies in a Team folder or an external storage that the
 *    administrator trusts (decision 0019), where the user may write;
 * 3. a file of the archive account in its own folders, or of the owner's user in theirs:
 *    it isn't shared with the user;
 * 4. a file with the marker that the user can see, of another account: it doesn't count,
 *    and of another user than the owner's when Paperless names one, it belongs to them;
 * 5. otherwise no file of the archive account carries the marker: it isn't synchronized.
 *
 * Before all of them, a document without one of the tags of a user with tags is explained
 * as such (decision 0015): no file stands for it, whoever has one.
 */
final class SearchExplainer {
	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private NextcloudFileLocator $fileLocator,
		private IUserManager $userManager,
		private DocumentOwners $documentOwners,
		private UserTags $userTags,
	) {
	}

	/**
	 * Whether each of these documents shows to the user, as the search decides it, in one
	 * search of the file cache: shown or hidden, in their order, each document once.
	 *
	 * @param list<int> $documentIds
	 * @param array<array-key, array<array-key, mixed>> $documents the documents as Paperless
	 *                                                             sent them, with their owners
	 *                                                             and tags
	 * @return array{list<Explanation>, ?Throwable} the verdicts, and the error of the first
	 *                                              file that failed to answer
	 */
	public function verdicts(IUser $user, array $documentIds, string $archiveOwner, array $documents = []): array {
		$explanations = $this->unexplainedOf($documentIds);
		[$visibleIds, $documentUsers] = $this->documentOwners->forUser($user, array_keys($explanations), $documents);
		$shown = $this->fileLocator->findAllForUser($user, $visibleIds, $archiveOwner, $documentUsers);
		$this->explainWith($explanations, $shown->files, Verdict::Shown, $user);

		return [$this->listOf($explanations, Verdict::Hidden), $shown->error];
	}

	/**
	 * Why each of these documents shows to the user or not, in their order, each document
	 * once.
	 *
	 * @param list<int> $documentIds
	 * @param array<array-key, array<array-key, mixed>> $documents the documents as Paperless
	 *                                                             sent them, with their owners
	 *                                                             and tags
	 * @return array{list<Explanation>, ?Throwable} the explanations, and the error of the
	 *                                              first file that failed to answer: a
	 *                                              document without a file may have had it
	 */
	public function explain(IUser $user, array $documentIds, string $archiveOwner, array $documents = []): array {
		$explanations = $this->unexplainedOf($documentIds);
		[$visibleIds, $documentUsers] = $this->documentOwners->forUser($user, array_keys($explanations), $documents);
		$hidden = $this->userTags->seesAView($user->getUID()) ? Verdict::NotGiven : Verdict::NotTagged;
		foreach (array_diff(array_keys($explanations), $visibleIds) as $documentId) {
			$explanations[$documentId] = new Explanation($documentId, $hidden);
		}
		$shown = $this->fileLocator->findAllForUser($user, $this->unexplained($explanations), $archiveOwner, $documentUsers);
		$error = $shown->error;
		$this->explainWith($explanations, $shown->files, Verdict::Shown, $user);
		$inTrustedMounts = array_filter($shown->writable, $this->isInATrustedMount(...));
		$this->explainWith($explanations, $inTrustedMounts, Verdict::WritableMount, $user);
		$this->explainWith($explanations, array_diff_key($shown->writable, $inTrustedMounts), Verdict::Writable, $user);

		// The accounts that may have a file of a document in their own folders: the archive
		// account, and for each document with one, the user of its owner.
		$holders = array_unique([...($archiveOwner !== '' ? [$archiveOwner] : []), ...$documentUsers]);
		foreach ($holders as $holder) {
			$account = $this->userManager->get($holder);
			$heldIds = $holder === $archiveOwner ? array_keys($explanations) : array_keys($documentUsers, $holder, true);
			$unexplained = array_values(array_intersect($this->unexplained($explanations), $heldIds));
			if ($account !== null && $account->getUID() !== $user->getUID() && $unexplained !== []) {
				$held = $this->fileLocator->findAllForUser($account, $unexplained, $archiveOwner, $documentUsers);
				$error ??= $held->error;
				$this->explainWith($explanations, $held->files, Verdict::NotShared, $account);
			}
		}

		$others = $this->fileLocator->findAnyForUser($user, $this->unexplained($explanations));
		$error ??= $others->error;
		// For a user with tags or saved views, their own files stand for their documents, not
		// those of the owners in Paperless.
		$owners = $this->userTags->restricts($user->getUID()) ? [] : $documentUsers;
		foreach ($others->files as $documentId => $file) {
			// A file of another user than the one of the owner that Paperless names, rather
			// than of an account whose files stand for no document at all.
			$owner = $this->ownerOf($file);
			$verdict = isset($owners[$documentId]) && $owner !== $owners[$documentId] && $owner !== $archiveOwner ? Verdict::OtherOwner : Verdict::NotOwned;
			$this->explainWith($explanations, [$documentId => $file], $verdict, $user);
		}

		return [$this->listOf($explanations, Verdict::NoFile), $error];
	}

	/**
	 * The documents with an ID, each once, none explained yet.
	 *
	 * @param list<int> $documentIds
	 * @return array<int, ?Explanation> by document ID, null while unexplained
	 */
	private function unexplainedOf(array $documentIds): array {
		$explanations = [];
		foreach ($documentIds as $documentId) {
			if ($documentId > 0) {
				$explanations[$documentId] = null;
			}
		}

		return $explanations;
	}

	/**
	 * The explanations in the order of the documents, with the verdict for those that are
	 * still unexplained.
	 *
	 * @param array<int, ?Explanation> $explanations
	 * @return list<Explanation>
	 */
	private function listOf(array $explanations, Verdict $rest): array {
		$list = [];
		foreach ($explanations as $documentId => $explanation) {
			$list[] = $explanation ?? new Explanation($documentId, $rest);
		}

		return $list;
	}

	/**
	 * @param array<int, ?Explanation> $explanations
	 * @return list<int>
	 */
	private function unexplained(array $explanations): array {
		return array_keys(array_filter($explanations, static fn (?Explanation $explanation): bool => $explanation === null));
	}

	/**
	 * Explains the documents of these files with the verdict, with the path of each file
	 * in the folders of the account that found it.
	 *
	 * @param array<int, ?Explanation> $explanations
	 * @param array<int, File> $files by document ID
	 */
	private function explainWith(array &$explanations, array $files, Verdict $verdict, IUser $account): void {
		foreach ($files as $documentId => $file) {
			$explanations[$documentId] = new Explanation(
				$documentId,
				$verdict,
				$this->pathOf($account, $file),
				$this->ownerOf($file),
			);
		}
	}

	private function pathOf(IUser $account, File $file): string {
		try {
			return $this->fileLocator->getPathForUser($account, $file);
		} catch (Throwable) {
			return '';
		}
	}

	/**
	 * Whether the file lies in a Team folder or an external storage that the administrator
	 * trusts, rather than in a share of the archive account: a file that fails to answer
	 * lies in none.
	 */
	private function isInATrustedMount(File $file): bool {
		try {
			return $this->fileLocator->trustedMountOf($file) !== null;
		} catch (Throwable) {
			return false;
		}
	}

	private function ownerOf(File $file): string {
		try {
			return $file->getOwner()?->getUID() ?? '';
		} catch (Throwable) {
			return '';
		}
	}
}
