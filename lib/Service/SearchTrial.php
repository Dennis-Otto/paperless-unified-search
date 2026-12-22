<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use Closure;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessQueryRejected;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Model\TriedSearch;
use OCA\PaperlessUnifiedSearch\Model\Verdict;
use OCP\IUser;
use Throwable;

/**
 * The search of a user as an administrator tries it, with occ paperless_unified_search:search
 * or with Try a search of the settings: it asks Paperless what the search of the user asks,
 * and SearchExplainer says of each document whether it shows to them. The search itself
 * leaves out a document without a file that the user can open without a trace.
 */
final class SearchTrial {
	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private PaperlessApiService $paperlessApi,
		private SearchExplainer $explainer,
	) {
	}

	/**
	 * The documents that Paperless ranks first for the term, as many as $limit, each with
	 * whether it shows to the user.
	 *
	 * A term such as like:412 finds documents only for a user who may see document 412, as in
	 * the search (#403): for anyone else there are none, and the answer says why that one
	 * doesn't show to them, instead of listing documents that their search never shows.
	 *
	 * A term such as [P412] asks for document 412 alone, so an answer without it says that
	 * Paperless has none that its account may view, rather than that a search found nothing.
	 *
	 * @param bool $explain whether each document that doesn't show names its reason, which
	 *                      costs a search of the file cache per question
	 * @throws PaperlessQueryRejected when Paperless refuses the term, or has no document of
	 *                                the ID in it that its account may view
	 * @throws PaperlessRequestException when a request to Paperless failed, also one without
	 *                                   an answer
	 * @throws Throwable the error of a search of the files that failed
	 */
	public function run(IUser $user, string $term, int $limit, string $archiveOwner, bool $explain = true): TriedSearch {
		$similarTo = PaperlessApiService::similarTo($term);
		if ($similarTo !== null) {
			$source = self::asked(fn (): ?array => $this->paperlessApi->findSimilarSource($similarTo));
			if ($source === null) {
				throw new PaperlessQueryRejected(403, refusedDocument: true);
			}
			$tried = $this->tried($user, 0, [$source], $archiveOwner, $explain);
			foreach ($tried->explanations as $explanation) {
				if ($explanation->verdict !== Verdict::Shown) {
					return new TriedSearch(0, [], [], $tried->fileError, $explanation);
				}
			}
		}

		$response = self::asked(fn (): array => $this->paperlessApi->searchDocuments($term, 1, $limit));
		if ($response['results'] === [] && PaperlessApiService::documentNamedBy($term) !== null) {
			throw new PaperlessQueryRejected(404, refusedDocument: true);
		}

		return $this->tried($user, $response['count'], array_slice($response['results'], 0, $limit), $archiveOwner, $explain);
	}

	/**
	 * These documents of Paperless, each once as it first sent it, with whether they show.
	 *
	 * @param list<array<array-key, mixed>> $documents
	 */
	private function tried(IUser $user, int $count, array $documents, string $archiveOwner, bool $explain): TriedSearch {
		// An ID is a number, as in the search; the explainer leaves out one below 1, which no
		// document has.
		$hits = [];
		foreach ($documents as $document) {
			if (isset($document['id']) && is_numeric($document['id'])) {
				$hits[(int)$document['id']] ??= $document;
			}
		}

		[$explanations, $fileError] = $explain
			? $this->explainer->explain($user, array_keys($hits), $archiveOwner, $hits)
			: $this->explainer->verdicts($user, array_keys($hits), $archiveOwner, $hits);

		return new TriedSearch($count, $hits, $explanations, $fileError);
	}

	/**
	 * The answer of Paperless to a request, whose failure names its cause also when Paperless
	 * gave no answer.
	 *
	 * @template T
	 * @param Closure(): T $request
	 * @return T
	 * @throws PaperlessRequestException
	 */
	private static function asked(Closure $request): mixed {
		try {
			return $request();
		} catch (PaperlessRequestException $exception) {
			throw $exception;
		} catch (Throwable $error) {
			throw PaperlessRequestException::unanswered($error);
		}
	}
}
