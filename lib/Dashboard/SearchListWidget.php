<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Dashboard;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessQueryRejected;
use OCA\PaperlessUnifiedSearch\Model\DashboardSearch;
use OCA\PaperlessUnifiedSearch\Search\PaperlessSearchProvider;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\CreatedDate;
use OCA\PaperlessUnifiedSearch\Service\DashboardSearches;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\RecentDocuments;
use OCA\PaperlessUnifiedSearch\Service\UserTags;
use OCA\PaperlessUnifiedSearch\Service\WidgetDocuments;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IConditionalWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IReloadableWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItems;
use OCP\Files\File;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One of the searches of a user as a list on their dashboard, on the web and in the apps for
 * phones, such as tag:unpaid as Unpaid bills: the documents that it finds and that the user can
 * open, the latest first, each with the preview of its file, its date, its correspondent, its
 * type and its tags. The user chooses the searches and their titles in the personal settings,
 * to which the first list leads while there is none. As in the search, a user sees only the
 * documents whose file of the archive account they can open.
 *
 * To Nextcloud, a widget is a class with one ID, so the app has a class for each of the
 * DashboardSearches::MOST lists, which differ in nothing but their place among the searches.
 */
abstract class SearchListWidget implements IReloadableWidget, IIconWidget, IButtonWidget, IConditionalWidget {
	/** The ID of the first list; the others add their number, such as -2. */
	public const ID = AppConstants::APP_ID . '-search';

	/**
	 * The seconds after which the dashboard asks Paperless for no further page, and keeps
	 * what it found: as long as one request may take.
	 */
	private const PAGING_SECONDS = 5;

	/** The seconds after which an open dashboard asks for the documents again. */
	private const RELOAD_SECONDS = 300;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private IL10N $l10n,
		private IURLGenerator $urlGenerator,
		private IUserManager $userManager,
		private IUserSession $userSession,
		private ConfigService $configService,
		private DashboardSearches $searches,
		private RecentDocuments $lists,
		private PaperlessApiService $paperlessApi,
		private WidgetDocuments $documents,
		private IDateTimeFormatter $dateTimeFormatter,
		private LoggerInterface $logger,
		private UserTags $userTags,
		private ITimeFactory $timeFactory,
	) {
	}

	public function getId(): string {
		return self::ID . $this->number('-');
	}

	/**
	 * The title that the user gave the list, such as Unpaid bills, or the one of the app, with
	 * its number after the first. Nextcloud asks for it as it builds the dashboard of the user
	 * of the request.
	 */
	public function getTitle(): string {
		$title = $this->ownSearch()->title ?? '';

		return $title !== '' ? $title : $this->l10n->t('My Paperless search') . $this->number(' ');
	}

	/**
	 * The place of the list among the searches of the user, from 0.
	 */
	abstract protected function place(): int;

	/**
	 * The number of the list from 1, behind a separator, or '' for the first, which has none.
	 */
	private function number(string $separator): string {
		return $this->place() === 0 ? '' : $separator . ($this->place() + 1);
	}

	/**
	 * The place among the widgets that a user adds: after the newest documents, in the order of
	 * the searches.
	 */
	public function getOrder(): int {
		return 31 + $this->place();
	}

	/**
	 * The icon of files of Nextcloud, for a client that shows no icon by its URL.
	 */
	public function getIconClass(): string {
		return 'icon-files-dark';
	}

	/**
	 * A dark icon, as the dashboard expects it, as RecentDocumentsWidget has it.
	 */
	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL(
			$this->urlGenerator->imagePath(AppConstants::APP_ID, 'app-dark.svg'),
		);
	}

	/**
	 * The app has no page of its own: a document opens in Files.
	 */
	public function getUrl(): ?string {
		return null;
	}

	public function load(): void {
	}

	/**
	 * A dashboard that stays open all day shows a bill as paid without a reload of the page.
	 */
	public function getReloadInterval(): int {
		return self::RELOAD_SECONDS;
	}

	/**
	 * Only where the search works, with a Paperless to ask and an archive account, and only
	 * while the administrators let users send Paperless searches without the switch Search
	 * connected services. The dashboard offers the first list to everybody, so that they learn
	 * of it, and each further one to those who saved a search for it.
	 */
	public function isEnabled(): bool {
		return $this->works() && ($this->place() === 0 || $this->ownSearch() !== null);
	}

	private function works(): bool {
		return $this->configService->isConfigured() && $this->configService->getArchiveOwner() !== '' && $this->searches->areAllowed();
	}

	/**
	 * The search of the user of the request for this list, or null without one.
	 */
	private function ownSearch(): ?DashboardSearch {
		$userId = $this->userSession->getUser()?->getUID();

		return $userId === null ? null : $this->searchOf($userId);
	}

	private function searchOf(string $userId): ?DashboardSearch {
		return $this->searches->of($userId)[$this->place()] ?? null;
	}

	/**
	 * The way to the personal settings, which Nextcloud's dashboard shows while the widget
	 * lists no document: to choose a search, or another one.
	 *
	 * @return list<WidgetButton>
	 */
	public function getWidgetButtons(string $userId): array {
		return [
			new WidgetButton(
				WidgetButton::TYPE_SETUP,
				$this->urlGenerator->linkToRouteAbsolute('settings.PersonalSettings.index', ['section' => AppConstants::APP_ID]),
				$this->searchOf($userId) === null ? $this->l10n->t('Choose a search') : $this->l10n->t('Change the search'),
			),
		];
	}

	/**
	 * The documents of the search of the user that they can open, at most as many as the
	 * dashboard asks for. A client that asks only for what came after an item gets them all:
	 * a document can join the list by a new tag, whatever its date, so no item has a sinceId.
	 * An empty widget says why it is empty.
	 */
	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		$user = $this->userManager->get($userId);
		$archiveOwner = $this->configService->getArchiveOwner();
		if ($user === null || !$this->works()) {
			return new WidgetItems();
		}
		$search = $this->searchOf($user->getUID());
		if ($search === null) {
			return new WidgetItems([], $this->l10n->t('Choose a search in the syntax of Paperless, such as tag:unpaid, and the documents that it finds show here.'));
		}

		$filesFailed = false;
		try {
			$shown = $this->findShown($user, $archiveOwner, $search->term, max(1, $limit), $filesFailed);
			if ($shown === null) {
				return new WidgetItems([], $this->l10n->t('Paperless can\'t be reached right now.'));
			}
			$items = $this->documents->itemsOf($shown, fn (array $document): array => [CreatedDate::of($document, $this->dateTimeFormatter), '']);
			$filesFailed = $filesFailed || count($items) < count($shown);
		} catch (PaperlessQueryRejected $rejection) {
			if (!$rejection->refusesTheDocument()) {
				return new WidgetItems([], $this->l10n->t('Paperless can\'t read your search.'));
			}
			// The document of a term such as like:412 is gone: nothing is similar to it.
			$items = [];
		} catch (Throwable $error) {
			// The requests to Paperless catch their own errors: this is one of Nextcloud, such
			// as of its files.
			$this->logger->warning('The dashboard could not show the Paperless documents of a search ({errorType})', [
				'app' => AppConstants::APP_ID,
				'errorType' => $error::class,
			]);
			$items = [];
			$filesFailed = true;
		}

		return new WidgetItems($items, match (true) {
			$items !== [] => '',
			$filesFailed => $this->l10n->t('Nextcloud could not read the files of the documents that your search finds.'),
			default => $this->l10n->t('Your search finds no document that you can open.'),
		});
	}

	/**
	 * The documents that the term finds and the user can open, in the order of Paperless, at
	 * most as many as wanted, each with its file, or null when Paperless didn't send the first
	 * page. As the search does (decision 0017), the widget looks through further pages while it
	 * has fewer than wanted, through more of them while it has none, and through none after
	 * PAGING_SECONDS. A user who may see only the documents with some tags or of some saved views
	 * gets only those, and none while there is none (decisions 0015 and 0646).
	 *
	 * @param bool $filesFailed becomes true when a file failed to answer
	 * @return ?list<array{array<array-key, mixed>, File}>
	 * @throws PaperlessQueryRejected when Paperless refuses the term
	 */
	private function findShown(IUser $user, string $archiveOwner, string $term, int $wanted, bool &$filesFailed): ?array {
		$filters = $this->userTags->filtersFor($user->getUID());
		if ($filters === null) {
			return [];
		}
		$pageBudget = PaperlessSearchProvider::pageBudgetFor($filters, $this->userTags->restricts($user->getUID()));
		$started = $this->seconds();

		// The documents similar to one tell something about it, so they show only to a user
		// whom that document shows to as well, as in the search (#403).
		$similarTo = PaperlessApiService::similarTo($term);
		if ($similarTo !== null) {
			try {
				$source = $this->paperlessApi->findSimilarSource($similarTo);
			} catch (Throwable) {
				return null;
			}
			if ($source === null || $this->documents->openable($user, $archiveOwner, [$source], $filesFailed) === []) {
				return [];
			}
		}

		$openable = [];
		$page = 1;
		do {
			$found = $this->lists->findBySearch($term, $filters, $page);
			if ($found === null && $page === 1) {
				return null;
			}
			if ($found === null) {
				break;
			}
			$openable += $this->documents->openable($user, $archiveOwner, $found['documents'], $filesFailed);
			$page++;
		} while ($found['more'] && count($openable) < $wanted
			&& $page <= ($openable === [] ? PaperlessSearchProvider::EMPTY_PAGE_BUDGET : $pageBudget)
			&& $this->seconds() - $started < self::PAGING_SECONDS);

		return array_slice($openable, 0, $wanted);
	}

	private function seconds(): float {
		return (float)$this->timeFactory->now()->format('U.u');
	}
}
