<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Model\DiagnosticsHistory;
use OCA\PaperlessUnifiedSearch\Model\SearchEvent;
use OCA\PaperlessUnifiedSearch\Service\SettingsMessages;
use OCA\PaperlessUnifiedSearch\Service\SettingsState;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppServices;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Shares;
use OCP\Constants;
use OCP\Http\Client\IResponse;
use OCP\IDateTimeFormatter;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * The state of the search at a glance, as the top of the administration settings shows it.
 */
final class SettingsStateTest extends TestCase {
	use Accounts;
	use AppServices;
	use Shares;

	private const FAILED = 1791496720;

	public function testBeforeTheSetUpItNamesWhatIsToDo(): void {
		self::assertSame([
			'connection' => ['level' => 'todo', 'text' => 'Paperless is not connected yet. Enter its URL and an API token below, or let the settings create the search account.'],
			'archive' => ['level' => 'todo', 'text' => 'No archive account yet. Name the Nextcloud account that owns the files of the documents below.'],
			'searches' => null,
		], $this->state()->get(true));
		self::assertSame([], $this->requests);
		self::assertNull($this->state()->shares());
	}

	/**
	 * The page loads without a request to Paperless, which a Paperless that is down would hold
	 * up for seconds, and asks afterwards.
	 */
	public function testThePageLoadsBeforeItAsksPaperless(): void {
		$this->connected();
		$this->share(IShare::TYPE_USER, 'jamie', '/Paperless');

		self::assertSame([
			'connection' => ['level' => 'pending', 'text' => 'Asking Paperless whether it answers…'],
			'archive' => ['level' => 'ok', 'text' => 'The files of archive stand for the documents. Shared read-only: 1 user.'],
			'searches' => ['level' => 'ok', 'text' => 'No search has failed.'],
		], $this->state()->get(false));
		self::assertSame([], $this->requests);
	}

	/**
	 * @return array<string, array{int, array<string, string>, string, string}>
	 */
	public static function answers(): array {
		return [
			'many documents' => [1234, self::VERSION_HEADERS, 'ok', 'Paperless-ngx 3.3.0 answers at https://paperless.example.com. The account of the API token may view 1234 documents.'],
			'one document, without a version' => [1, [], 'ok', 'Paperless answers at https://paperless.example.com. The account of the API token may view 1 document.'],
			// The token works, and still nobody finds anything.
			'no document' => [0, self::VERSION_HEADERS, 'warning', 'Paperless-ngx 3.3.0 answers at https://paperless.example.com. The account of the API token may view no document there, so the search finds none. Let it view the documents in Paperless.'],
		];
	}

	/**
	 * @param array<string, string> $headers
	 */
	#[DataProvider('answers')]
	public function testSaysWhatPaperlessAnswers(int $documents, array $headers, string $level, string $text): void {
		$this->connected();

		self::assertSame(['level' => $level, 'text' => $text], $this->state($this->documents($documents === 0 ? [] : [['id' => 1]], $documents, headers: $headers), $this->documents([]))->get(true)['connection']);
	}

	public function testSaysWhatIsWrongWithTheConnection(): void {
		$this->connected();
		$error = new RuntimeException('cURL error 7: Failed to connect');

		self::assertSame(
			['level' => 'error', 'text' => 'Nextcloud could not reach Paperless at this URL. Check the address and the port, and that Paperless runs.'],
			$this->state($error)->get(true)['connection'],
		);
	}

	public function testATokenThatCannotBeReadIsAnErrorWithoutARequest(): void {
		$this->connected();
		$this->storedToken = false;

		self::assertSame(
			['level' => 'error', 'text' => 'The stored API token can\'t be decrypted, for example because the secret in config.php changed. Enter it again.'],
			$this->state()->get(true)['connection'],
		);
	}

	/**
	 * @return array<string, array{array<string, string>, string, string}>
	 */
	public static function archives(): array {
		return [
			'an account that is gone' => [[AppConstants::APP_ID . '.archive_owner' => 'gone'], 'error', 'The archive account gone does not exist.'],
			'an account of Paperless Sync that is gone' => [[AppConstants::APP_ID . '.archive_owner' => '', 'paperless_sync.target_user' => 'left'], 'error', 'The archive account left does not exist.'],
			'without a share' => [[], 'warning', 'The files of archive stand for the documents. The archive account shares none of its files, so only it finds its documents.'],
			// The users have their own files then.
			'without a share, with an archive of each owner' => [['paperless_sync.target_user' => 'archive', 'paperless_sync.ownership' => 'per-user'], 'ok', 'The files of archive stand for the documents. The archive account shares none of its files, so only it finds its documents.'],
		];
	}

	/**
	 * @param array<string, string> $settings
	 */
	#[DataProvider('archives')]
	public function testSaysWhetherTheArchiveReachesItsReaders(array $settings, string $level, string $text): void {
		$this->connected();
		$this->settings = $settings + $this->settings;

		self::assertSame(['level' => $level, 'text' => $text], $this->state()->get(false)['archive']);
	}

	public function testCountsTheSharesThatHideDocuments(): void {
		$this->connected();
		$this->share(IShare::TYPE_USER, 'jamie', '/Paperless', Constants::PERMISSION_ALL);
		$archive = $this->state()->get(false)['archive'];
		self::assertSame(['level' => 'warning', 'text' => 'The files of archive stand for the documents. Shared: 1 user. 1 share allows changes, which hides the documents in it.'], $archive);

		$this->share(IShare::TYPE_GROUP, 'family', '/Paperless', Constants::PERMISSION_ALL);
		self::assertStringEndsWith('2 shares allow changes, which hides the documents in them.', $this->state()->get(false)['archive']['text']);
		$this->askedForShares = [];
		$state = $this->state();
		$state->get(false);
		$shares = $state->shares();
		// Both parts of the page take the shares from one look at each kind.
		self::assertSame(array_unique($this->askedForShares), $this->askedForShares);
		self::assertSame('Shared: 1 user, 1 group.', $shares['summary'] ?? null);
		self::assertCount(2, $shares['warnings']);
	}

	/**
	 * @return array<string, array{string, ?int, string, string}>
	 */
	public static function histories(): array {
		return [
			'none has worked since' => [SearchEvent::KIND_FAILED, null, 'error', 'The last search failed on at 1791496720. The search problems below say why.'],
			'they work again' => [SearchEvent::KIND_FAILED, self::FAILED + 60, 'ok', 'Searches work. The last problem was on at 1791496720.'],
			'only a second try' => [SearchEvent::KIND_RETRIED, null, 'ok', 'Searches work. The last problem was on at 1791496720.'],
		];
	}

	#[DataProvider('histories')]
	public function testSaysWhetherSearchesWork(string $kind, ?int $recoveredAt, string $level, string $text): void {
		$this->connected();
		$history = DiagnosticsHistory::start(self::FAILED)->with(new SearchEvent(self::FAILED, $kind, SearchEvent::STEP_PAPERLESS, 'ConnectException', '', 3001));
		$this->settings[AppConstants::APP_ID . '.diagnostics'] = ['recoveredAt' => $recoveredAt] + $history->jsonSerialize();

		self::assertSame(['level' => $level, 'text' => $text], $this->state()->get(false)['searches']);
	}

	private function state(IResponse|Throwable ...$answers): SettingsState {
		$formatter = $this->createStub(IDateTimeFormatter::class);
		$formatter->method('formatDateTime')->willReturnCallback(static function (mixed $timestamp, string $date, string $time): string {
			self::assertSame(['short', 'short'], [$date, $time]);

			return 'at ' . $timestamp;
		});
		$configService = $this->configService($this->accounts('archive'));

		return new SettingsState(
			$configService,
			$this->paperlessApi($configService, $this->paperless(...$answers)),
			$this->diagnostics(),
			$this->archiveShares(),
			new SettingsMessages($this->writtenTexts()),
			$formatter,
			$this->writtenTexts(),
		);
	}
}
