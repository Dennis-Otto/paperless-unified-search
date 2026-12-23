<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Model\ShareOverview;
use OCP\IDateTimeFormatter;
use OCP\IL10N;

/**
 * The state of the search at a glance, for the top of the administration settings: whether
 * Paperless answers, whether an archive account shares files that stand for its documents,
 * and whether searches work. Each part has a text and a level, by which the page picks its
 * colour and its icon: ok, warning, error, todo for a step of the set-up that is still to
 * be done, and pending while the page asks Paperless.
 */
final class SettingsState {
	public const OK = 'ok';
	public const WARNING = 'warning';
	public const ERROR = 'error';
	public const TODO = 'todo';
	public const PENDING = 'pending';

	/** @var array<string, ShareOverview> the shares of an account, which a page asks for twice */
	private array $overviews = [];

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private PaperlessApiService $paperlessApi,
		private SearchDiagnostics $diagnostics,
		private ArchiveShares $archiveShares,
		private SettingsMessages $messages,
		private IDateTimeFormatter $dateTimeFormatter,
		private IL10N $l10n,
	) {
	}

	/**
	 * The state as the settings and the shares tell it. With $asking, Paperless says itself
	 * whether it answers, in the test of the connection that occ runs as well; without, the
	 * page has yet to ask, so that it loads as fast while Paperless is down.
	 *
	 * @return array{connection: array{level: string, text: string}, archive: array{level: string, text: string}, searches: ?array{level: string, text: string}}
	 */
	public function get(bool $asking): array {
		return [
			'connection' => $this->connection($asking),
			'archive' => $this->archive(),
			'searches' => $this->searches(),
		];
	}

	/**
	 * How the archive account shares its files, as the page shows it below the field of the
	 * account, with a warning for each share that allows changes, or null without an
	 * archive account.
	 *
	 * @return ?array{summary: string, warnings: list<string>}
	 */
	public function shares(): ?array {
		$archiveOwner = $this->configService->getArchiveOwner();
		if ($archiveOwner === '') {
			return null;
		}

		$overview = $this->sharesOf($archiveOwner);

		return [
			'summary' => $this->archiveShares->summarize($overview),
			'warnings' => $this->archiveShares->warnings($overview),
		];
	}

	/**
	 * @return array{level: string, text: string}
	 */
	private function connection(bool $asking): array {
		if ($this->configService->isTokenUnreadable()) {
			return self::part(self::ERROR, $this->messages->forUnreadableToken());
		}
		if (!$this->configService->isConfigured()) {
			return self::part(self::TODO, $this->l10n->t('Paperless is not connected yet. Enter its URL and an API token below, or let the settings create the search account.'));
		}
		if (!$asking) {
			return self::part(self::PENDING, $this->l10n->t('Asking Paperless whether it answers…'));
		}

		try {
			$status = $this->paperlessApi->probeTheSettings();
		} catch (PaperlessRequestException $exception) {
			return self::part(self::ERROR, $this->messages->forFailure($exception));
		}

		$url = $this->configService->getUrl();
		$answers = $status->version === null
			? $this->l10n->t('Paperless answers at %s.', [$url])
			: $this->l10n->t('Paperless-ngx %1$s answers at %2$s.', [$status->version->version, $url]);

		return $status->documents === 0
			? self::part(self::WARNING, $answers . ' ' . $this->l10n->t('The account of the API token may view no document there, so the search finds none. Let it view the documents in Paperless.'))
			: self::part(self::OK, $answers . ' ' . $this->l10n->n('The account of the API token may view %n document.', 'The account of the API token may view %n documents.', $status->documents));
	}

	/**
	 * @return array{level: string, text: string}
	 */
	private function archive(): array {
		$account = $this->configService->getArchiveOwner();
		if ($account === '') {
			$named = $this->configService->getArchiveOwnerSetting();
			$named = $named !== '' ? $named : $this->configService->getSyncAccount();

			return $named === ''
				? self::part(self::TODO, $this->l10n->t('No archive account yet. Name the Nextcloud account that owns the files of the documents below.'))
				: self::part(self::ERROR, $this->l10n->t('The archive account %s does not exist.', [$named]));
		}

		$overview = $this->sharesOf($account);
		$text = $this->l10n->t('The files of %s stand for the documents.', [$account]) . ' ' . $this->archiveShares->summarize($overview);
		$writable = count($overview->writable());
		if ($writable > 0) {
			return self::part(self::WARNING, $text . ' ' . $this->l10n->n('%n share allows changes, which hides the documents in it.', '%n shares allow changes, which hides the documents in them.', $writable));
		}

		// With an archive of each owner, the files of the users stand for documents as well.
		return self::part($overview->shares === [] && !$this->configService->hasArchivesOfEachOwner() ? self::WARNING : self::OK, $text);
	}

	/**
	 * Whether searches work, or null before Paperless is connected.
	 *
	 * @return ?array{level: string, text: string}
	 */
	private function searches(): ?array {
		if (!$this->configService->isConfigured()) {
			return null;
		}

		$history = $this->diagnostics->getHistory();
		$last = $history->events[0] ?? null;
		if ($history === null || $last === null) {
			return self::part(self::OK, $this->l10n->t('No search has failed.'));
		}
		if ($history->awaitsRecovery()) {
			return self::part(self::ERROR, $this->l10n->t('The last search failed on %s. The search problems below say why.', [$this->formatTime($history->lastFailureAt ?? $last->time)]));
		}

		return self::part(self::OK, $this->l10n->t('Searches work. The last problem was on %s.', [$this->formatTime($last->time)]));
	}

	private function sharesOf(string $account): ShareOverview {
		return $this->overviews[$account] ??= $this->archiveShares->of($account);
	}

	private function formatTime(int $timestamp): string {
		return $this->dateTimeFormatter->formatDateTime($timestamp, 'short', 'short');
	}

	/**
	 * @return array{level: string, text: string}
	 */
	private static function part(string $level, string $text): array {
		return ['level' => $level, 'text' => $text];
	}
}
