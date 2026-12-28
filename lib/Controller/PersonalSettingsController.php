<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Controller;

use OCA\PaperlessUnifiedSearch\Exception\PaperlessQueryRejected;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Model\AlertChoice;
use OCA\PaperlessUnifiedSearch\Model\DashboardSearch;
use OCA\PaperlessUnifiedSearch\Service\AlwaysSearch;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\DashboardSearches;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\PlainText;
use OCA\PaperlessUnifiedSearch\Service\SavedSearches;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * The routes of the personal settings, which every signed-in user reaches: they opt out of
 * Nextcloud's check of the administrator, and of no other check, such as those of the
 * login and the CSRF token; PersonalSettingsControllerRoutesTest makes sure it stays so.
 *
 * A refusal has its message, its code and what else the page needs to show it, such as the line
 * of a search.
 *
 * @psalm-type Refusal = array{message: string, code: string, ...<string, int|string>}
 */
final class PersonalSettingsController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private ConfigService $configService,
		private AlwaysSearch $alwaysSearch,
		private SavedSearches $savedSearches,
		private DashboardSearches $dashboardSearches,
		private PaperlessApiService $paperlessApi,
		private IUserSession $userSession,
		private IL10N $l10n,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Stores whether every search of the signed-in user includes Paperless, without the
	 * switch Search connected services. It is refused while the administrators don't let
	 * users choose it, and a refusal answers the message to show, in the language of the
	 * user, and a code that says why.
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{alwaysSearch: bool}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN, Refusal, array{}>
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/personal')]
	public function save(bool $alwaysSearch = false): JSONResponse {
		$user = $this->userSession->getUser();
		// Nextcloud lets no request without a login reach the route.
		if ($user === null) {
			return $this->refusal($this->l10n->t('Your session has expired. Reload the page and try again.'), 'not_signed_in', Http::STATUS_UNAUTHORIZED);
		}
		if (!$this->configService->isPersonalAlwaysSearchAllowed()) {
			return $this->refusal($this->l10n->t('Your administrator does not let users include Paperless in all their searches.'), 'not_allowed', Http::STATUS_FORBIDDEN);
		}

		$this->alwaysSearch->choose($user->getUID(), $alwaysSearch);

		return new JSONResponse(['alwaysSearch' => $alwaysSearch]);
	}

	/**
	 * Stores what the signed-in user wants to be notified about, every new document that
	 * they can open or those that their saved searches find, and answers it as stored. It is
	 * refused while the administrators don't let users choose it, for more searches, or a
	 * longer one, than SavedSearches keeps, and for a search that Paperless can't read: each
	 * one that is new among those in use goes to Paperless once, so that a mistyped one
	 * doesn't wait for documents that it never finds, with the number of its line in the
	 * refusal. When Paperless doesn't answer, the searches are stored all the same, and the
	 * answer says with checked that they could not be checked. The job of the notifications
	 * sends the searches to Paperless, which the section says above the field.
	 *
	 * @param array<array-key, mixed> $terms the searches, each as one line
	 * @return JSONResponse<Http::STATUS_OK, array{everyDocument: bool, terms: list<string>, checked: bool}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN, Refusal, array{}>
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/personal/alerts')]
	public function saveAlerts(bool $everyDocument = false, array $terms = []): JSONResponse {
		$user = $this->userSession->getUser();
		// Nextcloud lets no request without a login reach the route.
		if ($user === null) {
			return $this->refusal($this->l10n->t('Your session has expired. Reload the page and try again.'), 'not_signed_in', Http::STATUS_UNAUTHORIZED);
		}
		if (!$this->configService->isNewDocumentAlertsAllowed()) {
			return $this->refusal($this->l10n->t('Your administrator does not let users ask for notifications about new documents.'), 'not_allowed', Http::STATUS_FORBIDDEN);
		}

		$saved = SavedSearches::termsOf($terms);
		if (count($saved) > SavedSearches::MOST_TERMS) {
			return $this->refusal($this->l10n->t('Save at most %s searches.', [SavedSearches::MOST_TERMS]), 'too_many_searches', Http::STATUS_BAD_REQUEST);
		}
		foreach ($saved as $term) {
			if (mb_strlen($term) > SavedSearches::LONGEST_TERM) {
				return $this->tooLong();
			}
		}

		$stored = $this->savedSearches->of($user->getUID());
		// Every document leaves the searches unused, and the field disabled, so they are
		// checked once they count, when the user takes it back.
		[$checked, $unreadable] = $this->check($everyDocument ? [] : array_diff($saved, $stored->everyDocument ? [] : $stored->terms));
		if ($unreadable !== null) {
			return $this->unreadable(['term' => $unreadable, 'line' => self::lineOf($terms, $unreadable)]);
		}

		$choice = new AlertChoice($everyDocument, $saved);
		$this->savedSearches->choose($user->getUID(), $choice);

		return new JSONResponse($choice->jsonSerialize() + ['checked' => $checked]);
	}

	/**
	 * Stores the searches whose documents the dashboard of the signed-in user lists, each with
	 * its title, and answers them as stored; one without a term is none, and none takes the
	 * lists back. They are refused while the administrators don't let users send searches to
	 * Paperless without the switch Search connected services, for more of them than
	 * DashboardSearches keeps, and for one that Paperless can't read, as saveAlerts() has it,
	 * with the number of its list. When Paperless doesn't answer, the searches are stored all
	 * the same, and the answer says with checked that they could not be checked.
	 *
	 * A script that knows of one list alone sends its term and its title instead: that changes
	 * the first list, and leaves the others as they are.
	 *
	 * @param ?array<array-key, mixed> $searches each with a term and a title
	 * @return JSONResponse<Http::STATUS_OK, array{term: string, title: string, searches: list<DashboardSearch>, checked: bool}, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN, Refusal, array{}>
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/personal/dashboard')]
	public function saveDashboardSearches(?array $searches = null, string $term = '', string $title = ''): JSONResponse {
		$user = $this->userSession->getUser();
		// Nextcloud lets no request without a login reach the route.
		if ($user === null) {
			return $this->refusal($this->l10n->t('Your session has expired. Reload the page and try again.'), 'not_signed_in', Http::STATUS_UNAUTHORIZED);
		}
		if (!$this->dashboardSearches->areAllowed()) {
			return $this->refusal($this->l10n->t('Your administrator does not let users include Paperless in all their searches.'), 'not_allowed', Http::STATUS_FORBIDDEN);
		}

		$stored = $this->dashboardSearches->of($user->getUID());
		$entries = $searches ?? [
			['term' => $term, 'title' => $title],
			...array_map(static fn (DashboardSearch $search): array => $search->jsonSerialize(), array_slice($stored, 1)),
		];
		$chosen = DashboardSearches::searchesOf($entries);
		if (count($chosen) > DashboardSearches::MOST) {
			return $this->refusal($this->l10n->t('Save at most %s searches.', [DashboardSearches::MOST]), 'too_many_searches', Http::STATUS_BAD_REQUEST);
		}
		$terms = array_map(static fn (DashboardSearch $search): string => $search->term, $chosen);
		foreach ($terms as $each) {
			if (mb_strlen($each) > SavedSearches::LONGEST_TERM) {
				return $this->tooLong(['list' => self::placeOf($entries, $each)]);
			}
		}

		[$checked, $unreadable] = $this->check(array_diff(array_unique($terms), array_map(static fn (DashboardSearch $search): string => $search->term, $stored)));
		if ($unreadable !== null) {
			return $this->unreadable(['term' => $unreadable, 'list' => self::placeOf($entries, $unreadable)]);
		}

		$this->dashboardSearches->choose($user->getUID(), $chosen);

		return new JSONResponse(($chosen[0] ?? new DashboardSearch())->jsonSerialize() + [
			'searches' => $chosen,
			'checked' => $checked,
		]);
	}

	/**
	 * Asks Paperless whether it can read each of these new searches, each once.
	 *
	 * @param array<array-key, string> $terms
	 * @return array{bool, ?string} whether all of them could be checked, and the first one that
	 *                              Paperless can't read, null for none
	 */
	private function check(array $terms): array {
		$checked = true;
		foreach ($terms as $term) {
			try {
				$this->paperlessApi->checkSavedSearch($term);
			} catch (PaperlessQueryRejected $rejection) {
				// Whether Paperless has the document of like:412 that its account may view
				// is no matter of the syntax, and the user may not be allowed to know.
				if (!$rejection->refusesTheDocument()) {
					return [$checked, $term];
				}
			} catch (Throwable $failure) {
				$checked = false;
				// Paperless answered this term with an error, such as HTTP 500: the next
				// term may still be checked, and its answer comes as quickly. When it doesn't
				// answer, or isn't connected, each further one would only wait as long again.
				if (!$failure instanceof PaperlessRequestException || $failure->status === null) {
					break;
				}
			}
		}

		return [$checked, null];
	}

	/**
	 * The number of the list, from 1, that holds a search, as the page sent its lists.
	 *
	 * @param array<array-key, mixed> $entries
	 */
	private static function placeOf(array $entries, string $term): int {
		$place = 0;
		/** @psalm-suppress MixedAssignment Every list is checked by searchesOf(). */
		foreach ($entries as $entry) {
			$place++;
			if ((DashboardSearches::searchesOf([$entry])[0] ?? null)?->term === $term) {
				break;
			}
		}

		return $place;
	}

	/**
	 * The refusal of a search that Paperless can't read.
	 *
	 * @param array<string, int|string> $details
	 * @return JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN, Refusal, array{}>
	 */
	private function unreadable(array $details): JSONResponse {
		return $this->refusal(
			$this->l10n->t('Paperless can\'t read this term in its advanced syntax, such as a range of dates that isn\'t complete like created:[2026 to. Correct the term and try again.'),
			'query_rejected',
			Http::STATUS_BAD_REQUEST,
			$details,
		);
	}

	/**
	 * @param array<string, int|string> $details
	 * @return JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN, Refusal, array{}>
	 */
	private function tooLong(array $details = []): JSONResponse {
		return $this->refusal($this->l10n->t('A search can be at most %s characters long.', [SavedSearches::LONGEST_TERM]), 'search_too_long', Http::STATUS_BAD_REQUEST, $details);
	}

	/**
	 * The number of the line, from 1, that holds a search, as the field sent its lines.
	 *
	 * @param array<array-key, mixed> $lines
	 */
	private static function lineOf(array $lines, string $term): int {
		$line = 0;
		/** @psalm-suppress MixedAssignment Every line is checked before use. */
		foreach ($lines as $entered) {
			$line++;
			if (is_string($entered) && PlainText::oneLine($entered) === $term) {
				break;
			}
		}

		return $line;
	}

	/**
	 * @param Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_BAD_REQUEST $status
	 * @param array<string, int|string> $details what else the page needs to show the refusal
	 * @return JSONResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN, Refusal, array{}>
	 */
	private function refusal(string $message, string $code, int $status, array $details = []): JSONResponse {
		return new JSONResponse(['message' => $message, 'code' => $code] + $details, $status);
	}
}
