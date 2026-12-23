<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Command;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Command\Setup;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppServices;
use OCA\PaperlessUnifiedSearch\Tests\Unit\MemoryCache;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Owners;
use OCA\PaperlessUnifiedSearch\Tests\Unit\SearchAccountPaperless;
use OCA\PaperlessUnifiedSearch\Tests\Unit\TabServices;
use OCP\Http\Client\IResponse;
use OCP\Http\Client\LocalServerException;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Throwable;

final class SetupTest extends TestCase {
	use Accounts;
	use AppServices;
	use Owners;
	use SearchAccountPaperless;
	use TabServices;

	/** The cache of the users of Paperless, when a test fills it before the set-up. */
	private ?MemoryCache $cache = null;

	private const ENVIRONMENT_VARIABLE = 'PAPERLESS_UNIFIED_SEARCH_TEST_TOKEN';

	/** A variable that holds only blanks. */
	private const BLANK_VARIABLE = 'PAPERLESS_UNIFIED_SEARCH_BLANK_TOKEN';

	protected function tearDown(): void {
		putenv(self::ENVIRONMENT_VARIABLE);
		putenv(self::BLANK_VARIABLE);
	}

	/**
	 * The token never goes on the command line, where the history of the shell and the
	 * list of processes would show it to others.
	 */
	public function testTakesTheTokenFromNoArgument(): void {
		$definition = $this->command()->getDefinition();

		self::assertSame('paperless_unified_search:setup', $this->command()->getName());
		self::assertSame([], $definition->getArguments());
		self::assertFalse($definition->hasOption('token'));
		self::assertFalse($definition->getOption('token-stdin')->acceptValue());
		// The help of occ names the user that the option adds to Paperless.
		self::assertSame(
			'Create the search account nextcloud-search in Paperless with the token of a superuser, which is not stored, and save the settings with its token',
			$definition->getOption('create-account')->getDescription(),
		);
	}

	public function testSavesTheSettingsOnceTheConnectionWorks(): void {
		$tester = $this->tester($this->documents([['id' => 7]]));
		$tester->setInputs(['TEST_VALUE']);

		$status = $tester->execute([
			'--url' => ' http://paperless:8000/ ',
			'--archive-account' => 'Archive',
			'--allow-local' => true,
			'--token-stdin' => true,
		], ['capture_stderr_separately' => true]);

		self::assertSame(Command::SUCCESS, $status, $tester->getErrorOutput());
		self::assertSame([
			'Paperless 3.3.0 (API 10) answers at http://paperless:8000. The settings are saved.',
			'Archive account: archive',
			'Always include Paperless in global search: no',
			'Users may include Paperless in all their searches: yes',
			'Users may ask for a notification about new documents: no',
			'The sidebar of Files shows the document of a file: yes, as the search does',
			'It links to Paperless: no',
			'Previews of links to Paperless show the files: no, without the address of Paperless in the browser',
			'Paperless runs in the local network: yes',
		], self::lines($tester->getDisplay()));
		self::assertSame('', $tester->getErrorOutput());
		self::assertSame('TEST_VALUE', $this->storedToken);
		self::assertSame([
			AppConstants::APP_ID . '.paperless_url' => 'http://paperless:8000',
			AppConstants::APP_ID . '.always_search' => false,
			AppConstants::APP_ID . '.allow_local' => true,
			AppConstants::APP_ID . '.personal_always_search' => true,
			AppConstants::APP_ID . '.new_document_alerts' => false,
			// As Nextcloud spells the account.
			AppConstants::APP_ID . '.archive_owner' => 'archive',
			AppConstants::APP_ID . '.paperless_version' => '3.3.0',
			AppConstants::APP_ID . '.paperless_api_version' => '10',
		], $this->settings);
		self::assertCount(3, $this->requests);
		[$url, $options] = $this->requests[0];
		self::assertSame('http://paperless:8000/api/documents/', $url);
		self::assertSame('Token TEST_VALUE', $options['headers']['Authorization']);
		self::assertSame(['allow_local_address' => true], $options['nextcloud']);
		// Then what the account of the token may do, which this one may, and whether it sees
		// the names of its newest documents, of which these name none.
		self::assertSame('http://paperless:8000/api/ui_settings/', $this->requests[1][0]);
		self::assertSame('http://paperless:8000/api/documents/', $this->requests[2][0]);
	}

	/**
	 * As the settings page, the set-up ends the rest of the users and the tags of Paperless
	 * that it refused a moment ago, before the account got View for Users and View for Tag:
	 * the search asks for them anew, also with the same token.
	 */
	public function testSavingEndsTheRestOfWhatPaperlessRefused(): void {
		$this->cache = new MemoryCache(static fn (): int => 1791500000);
		$server = hash('sha256', 'https://paperless.example.com TEST_VALUE');
		$this->cache->set('users-resting-' . $server, true, 600);
		$this->cache->set('names-resting-tags-' . $server, true, 600);
		$this->cache->set('objects-resting-custom_fields-' . $server, true, 600);
		$tester = $this->tester($this->documents([]));
		$tester->setInputs(['TEST_VALUE']);

		$status = $tester->execute(['--url' => 'https://paperless.example.com', '--token-stdin' => true, '--archive-account' => 'archive'], ['capture_stderr_separately' => true]);

		self::assertSame(Command::SUCCESS, $status, $tester->getErrorOutput());
		self::assertSame([], $this->cache->values());
	}

	/**
	 * A token that may do more than the search needs is saved, with a warning, and the
	 * warning is stored for the settings page and the overview.
	 */
	public function testSavesATokenThatMayDoMoreWithAWarning(): void {
		$this->privileges = $this->uiSettings(['view_document', 'view_documenttype', 'view_tag', 'view_note', 'add_document']);
		$tester = $this->tester($this->documents([]));
		$tester->setInputs(['TEST_VALUE']);

		$status = $tester->execute(['--url' => 'https://paperless.example.com', '--token-stdin' => true, '--archive-account' => 'archive'], ['capture_stderr_separately' => true]);

		self::assertSame(Command::SUCCESS, $status, $tester->getErrorOutput());
		self::assertSame([
			'Paperless 3.3.0 (API 10) answers at https://paperless.example.com. The settings are saved.',
			'Warning: The account of the API token may add, change or delete documents in Paperless: whoever gets hold of the token can too. Use the token of an account that may only view documents.',
			'Warning: The account of the API token may not view correspondents in Paperless, so results show without them. Give the account the permission View for Correspondents.',
			'Archive account: archive',
		], array_slice(self::lines($tester->getDisplay()), 0, 4));
		self::assertSame('changes_documents,hides_correspondents,hides_users,hides_custom_fields', $this->settings[AppConstants::APP_ID . '.token_warnings']);
	}

	public function testTakesTheTokenFromAnEnvironmentVariable(): void {
		putenv(self::ENVIRONMENT_VARIABLE . '= TEST_VALUE ');
		$tester = $this->tester($this->documents([]));

		$status = $tester->execute(['--url' => 'https://paperless.example.com', '--token-env' => self::ENVIRONMENT_VARIABLE]);

		self::assertSame(Command::SUCCESS, $status);
		self::assertSame('TEST_VALUE', $this->storedToken);
		self::assertSame('Token TEST_VALUE', $this->requests[0][1]['headers']['Authorization']);
	}

	/**
	 * @return array<string, array{array<string, mixed>, list<string>, string}>
	 */
	public static function sourcesWithoutAToken(): array {
		return [
			'an empty standard input' => [['--token-stdin' => true], [], 'The standard input holds no token.'],
			'a blank line' => [['--token-stdin' => true], ['  '], 'The standard input holds no token.'],
			'a variable that is not set' => [['--token-env' => 'PAPERLESS_UNIFIED_SEARCH_NO_TOKEN'], [], 'The environment variable "PAPERLESS_UNIFIED_SEARCH_NO_TOKEN" holds no token.'],
			'a variable without a name' => [['--token-env' => ''], [], 'The environment variable "" holds no token.'],
			'a variable of blanks' => [['--token-env' => self::BLANK_VARIABLE], [], 'The environment variable "' . self::BLANK_VARIABLE . '" holds no token.'],
			'both sources' => [['--token-stdin' => true, '--token-env' => self::ENVIRONMENT_VARIABLE], ['TEST_VALUE'], 'Take the token either from the standard input or from an environment variable, not from both.'],
			'no URL' => [['--token-stdin' => true, '--url' => null], ['TEST_VALUE'], 'Name the address of Paperless with --url, such as --url=https://paperless.example.com.'],
			'a blank URL' => [['--token-stdin' => true, '--url' => ' '], ['TEST_VALUE'], 'Name the address of Paperless with --url, such as --url=https://paperless.example.com.'],
		];
	}

	/**
	 * @param array<string, mixed> $options
	 * @param list<string> $inputs
	 */
	#[DataProvider('sourcesWithoutAToken')]
	public function testRefusesASourceWithoutAToken(array $options, array $inputs, string $message): void {
		putenv(self::ENVIRONMENT_VARIABLE . '=TEST_VALUE');
		putenv(self::BLANK_VARIABLE . "= \t ");
		$tester = $this->tester();
		$tester->setInputs($inputs);

		$status = $tester->execute(array_filter(['--url' => 'https://paperless.example.com', ...$options], static fn (mixed $value): bool => $value !== null), ['capture_stderr_separately' => true]);

		self::assertSame(Command::INVALID, $status);
		self::assertSame([$message], self::lines($tester->getErrorOutput()));
		self::assertSame([], $this->requests);
		self::assertSame([], $this->settings);
	}

	public function testRefusesToSaveWithoutAToken(): void {
		$tester = $this->tester();

		$status = $tester->execute(['--url' => 'https://paperless.example.com'], ['capture_stderr_separately' => true]);

		self::assertSame(Command::FAILURE, $status);
		self::assertSame([
			'A Paperless API token is required.',
			'Pass the token with --token-stdin or --token-env=NAME.',
		], self::lines($tester->getErrorOutput()));
		self::assertSame([], $this->requests);
		self::assertSame([], $this->settings);
	}

	/**
	 * As on the settings page, the stored token stays for the server that it was saved
	 * for, and only for that one.
	 */
	public function testKeepsTheStoredTokenOnlyForItsServer(): void {
		$this->connected();
		$tester = $this->tester($this->documents([]));

		self::assertSame(Command::SUCCESS, $tester->execute(['--url' => 'https://paperless.example.com/']));
		self::assertSame('Token TEST_VALUE', $this->requests[0][1]['headers']['Authorization']);

		$status = $tester->execute(['--url' => 'https://evil.example.com'], ['capture_stderr_separately' => true]);

		self::assertSame(Command::FAILURE, $status);
		self::assertSame([
			'Enter the API token again: a stored token is only sent to the Paperless server it was saved for.',
			'Pass the token with --token-stdin or --token-env=NAME.',
		], self::lines($tester->getErrorOutput()));
		self::assertCount(2, $this->requests);
		self::assertSame('https://paperless.example.com', $this->settings[AppConstants::APP_ID . '.paperless_url']);
	}

	/**
	 * An option that is left out keeps its stored value, so that a script can change one
	 * setting, such as the token, without repeating all others.
	 */
	public function testKeepsWhatItIsNotGiven(): void {
		$this->connected();
		$this->settings[AppConstants::APP_ID . '.always_search'] = true;
		$this->settings[AppConstants::APP_ID . '.allow_local'] = true;
		$this->settings[AppConstants::APP_ID . '.personal_always_search'] = false;
		$this->settings[AppConstants::APP_ID . '.new_document_alerts'] = true;
		$tester = $this->tester($this->documents([]));
		$tester->setInputs(['NEW_VALUE']);

		self::assertSame(Command::SUCCESS, $tester->execute(['--url' => 'https://paperless.example.com', '--token-stdin' => true]));

		self::assertSame('NEW_VALUE', $this->storedToken);
		self::assertTrue($this->settings[AppConstants::APP_ID . '.always_search']);
		self::assertTrue($this->settings[AppConstants::APP_ID . '.allow_local']);
		self::assertFalse($this->settings[AppConstants::APP_ID . '.personal_always_search']);
		self::assertTrue($this->settings[AppConstants::APP_ID . '.new_document_alerts']);
		self::assertSame('archive', $this->settings[AppConstants::APP_ID . '.archive_owner']);
		self::assertSame(['allow_local_address' => true], $this->requests[0][1]['nextcloud']);
	}

	public function testChangesWhatItIsGiven(): void {
		$this->connected();
		$this->settings[AppConstants::APP_ID . '.allow_local'] = true;
		$this->settings['paperless_sync.target_user'] = 'alex';
		$tester = $this->tester($this->documents([]));

		$status = $tester->execute([
			'--url' => 'https://paperless.example.com',
			'--always-search' => true,
			'--personal-always-search' => false,
			'--new-document-alerts' => true,
			'--allow-local' => false,
			'--archive-account' => '',
		]);

		self::assertSame(Command::SUCCESS, $status);
		self::assertTrue($this->settings[AppConstants::APP_ID . '.always_search']);
		self::assertFalse($this->settings[AppConstants::APP_ID . '.personal_always_search']);
		self::assertTrue($this->settings[AppConstants::APP_ID . '.new_document_alerts']);
		self::assertFalse($this->settings[AppConstants::APP_ID . '.allow_local']);
		self::assertArrayNotHasKey(AppConstants::APP_ID . '.archive_owner', $this->settings);
		self::assertSame([
			'Paperless 3.3.0 (API 10) answers at https://paperless.example.com. The settings are saved.',
			'Archive account: alex, the account of Paperless Sync',
			'Always include Paperless in global search: yes',
			'Users may include Paperless in all their searches: no',
			'Users may ask for a notification about new documents: yes',
			'The sidebar of Files shows the document of a file: yes, as the search does',
			'It links to Paperless: no',
			'Previews of links to Paperless show the files: no, without the address of Paperless in the browser',
			'Paperless runs in the local network: no',
		], self::lines($tester->getDisplay()));
	}

	/**
	 * @return array<string, array{array<string, bool|string>, list<string>, array<string, bool|string>}>
	 */
	public static function tabs(): array {
		return [
			'everything, with a link for a group' => [
				['--document-tab-complete' => true, '--public-url' => 'https://dms.example.com/', '--link-group' => 'office'],
				['The sidebar of Files shows the document of a file: yes, with its tags, its archive serial number and its custom fields', 'It links to Paperless: yes, at https://dms.example.com, for the group office', 'Previews of links to Paperless show the files: yes, to whoever can open them'],
				['document_tab' => true, 'document_tab_complete' => true, 'document_tab_notes' => false, 'paperless_public_url' => 'https://dms.example.com', 'paperless_link_group' => 'office'],
			],
			'a link for everyone' => [
				['--public-url' => 'https://dms.example.com'],
				['The sidebar of Files shows the document of a file: yes, as the search does', 'It links to Paperless: yes, at https://dms.example.com', 'Previews of links to Paperless show the files: yes, to whoever can open them'],
				['document_tab' => true, 'document_tab_complete' => false, 'document_tab_notes' => false, 'paperless_public_url' => 'https://dms.example.com'],
			],
			'no tab' => [
				['--document-tab' => false],
				['The sidebar of Files shows the document of a file: no', 'It links to Paperless: no', 'Previews of links to Paperless show the files: no, without the address of Paperless in the browser'],
				['document_tab' => false, 'document_tab_complete' => false, 'document_tab_notes' => false],
			],
			'the notes alone' => [
				['--document-tab-notes' => true],
				['The sidebar of Files shows the document of a file: yes, as the search does, with its notes', 'It links to Paperless: no', 'Previews of links to Paperless show the files: no, without the address of Paperless in the browser'],
				['document_tab' => true, 'document_tab_complete' => false, 'document_tab_notes' => true],
			],
			'everything with the notes' => [
				['--document-tab-complete' => true, '--document-tab-notes' => true],
				['The sidebar of Files shows the document of a file: yes, with its tags, its archive serial number, its custom fields and its notes', 'It links to Paperless: no', 'Previews of links to Paperless show the files: no, without the address of Paperless in the browser'],
				['document_tab' => true, 'document_tab_complete' => true, 'document_tab_notes' => true],
			],
		];
	}

	/**
	 * @param array<string, bool|string> $options
	 * @param list<string> $lines
	 * @param array<string, bool|string> $stored
	 */
	#[DataProvider('tabs')]
	public function testSetsUpTheTabInTheSidebarOfFiles(array $options, array $lines, array $stored): void {
		$this->connected();
		$tester = $this->tester($this->documents([]));

		self::assertSame(Command::SUCCESS, $tester->execute(['--url' => 'https://paperless.example.com'] + $options));

		self::assertSame($lines, array_slice(self::lines($tester->getDisplay()), 5, 3));
		$settings = [];
		foreach (['document_tab', 'document_tab_complete', 'document_tab_notes', 'paperless_public_url', 'paperless_link_group'] as $key) {
			if (isset($this->settings[AppConstants::APP_ID . '.' . $key])) {
				$settings[$key] = $this->settings[AppConstants::APP_ID . '.' . $key];
			}
		}
		self::assertSame($stored, $settings);
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function archiveAccounts(): array {
		return [
			'none' => ['', 'Archive account: none, so the search shows no Paperless documents; name it with --archive-account'],
			'the account of Paperless Sync, which is gone' => ['gone', 'Archive account: gone, which does not exist, so the search shows no Paperless documents'],
		];
	}

	#[DataProvider('archiveAccounts')]
	public function testWarnsWhenTheSearchHasNoArchiveAccount(string $syncAccount, string $line): void {
		$this->settings['paperless_sync.target_user'] = $syncAccount;
		$tester = $this->tester($this->documents([], headers: []));
		$tester->setInputs(['TEST_VALUE']);

		self::assertSame(Command::SUCCESS, $tester->execute(['--url' => 'https://paperless.example.com', '--token-stdin' => true]));

		self::assertSame([
			'Paperless answers at https://paperless.example.com. The settings are saved.',
			$line,
			'Always include Paperless in global search: no',
			'Users may include Paperless in all their searches: yes',
			'Users may ask for a notification about new documents: no',
			'The sidebar of Files shows the document of a file: yes, as the search does',
			'It links to Paperless: no',
			'Previews of links to Paperless show the files: no, without the address of Paperless in the browser',
			'Paperless runs in the local network: no',
		], self::lines($tester->getDisplay()));
	}

	/**
	 * The test of the connection warns when Paperless Sync gives each user the documents
	 * of their user of Paperless as files of their own, which the search doesn't show
	 * (#338), and links what to do; the settings are saved all the same.
	 */
	public function testWarnsWhenPaperlessSyncGivesEachUserAnArchiveOfTheirOwn(): void {
		$this->settings['paperless_sync.target_user'] = 'archive';
		$this->settings['paperless_sync.ownership'] = 'per-user-shared';
		$tester = $this->tester($this->documents([], headers: []));
		$tester->setInputs(['TEST_VALUE']);

		self::assertSame(Command::SUCCESS, $tester->execute(['--url' => 'https://paperless.example.com', '--token-stdin' => true]));

		self::assertSame([
			'Paperless answers at https://paperless.example.com. The settings are saved.',
			"Warning: Paperless Sync also puts copies of the documents that each user may view in Paperless into their own files, which the search doesn't show: it shows the files of the archive account and of the owner of each document. See https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html#paperless-sync-gives-each-user-their-own-archive",
			'Archive account: archive, the account of Paperless Sync',
		], array_slice(self::lines($tester->getDisplay()), 0, 3));
	}

	/**
	 * Where the terminal shows colours, an archive account that is gone shows in the
	 * yellow of a warning, its name included.
	 */
	public function testShowsAnArchiveAccountThatIsGoneInTheColourOfAWarning(): void {
		$this->settings['paperless_sync.target_user'] = 'gone';
		$tester = $this->tester($this->documents([], headers: []));
		$tester->setInputs(['TEST_VALUE']);

		self::assertSame(Command::SUCCESS, $tester->execute(['--url' => 'https://paperless.example.com', '--token-stdin' => true], ['decorated' => true]));

		self::assertStringContainsString("\nArchive account: \e[33mgone, which does not exist, so the search shows no Paperless documents\e[39m\n", $tester->getDisplay());
	}

	/**
	 * @return array<string, array{array<string, string>, string}>
	 */
	public static function invalidSettings(): array {
		return [
			'another scheme' => [['--url' => 'ftp://paperless.example.com'], 'The Paperless URL must use HTTP or HTTPS.'],
			'an archive account that does not exist' => [['--archive-account' => ' nobody '], 'The archive account nobody does not exist.'],
		];
	}

	/**
	 * @param array<string, string> $options
	 */
	#[DataProvider('invalidSettings')]
	public function testRefusesInvalidSettings(array $options, string $message): void {
		$tester = $this->tester();
		$tester->setInputs(['TEST_VALUE']);

		$status = $tester->execute(['--url' => 'https://paperless.example.com', '--token-stdin' => true, ...$options], ['capture_stderr_separately' => true]);

		self::assertSame(Command::FAILURE, $status);
		self::assertSame([$message], self::lines($tester->getErrorOutput()));
		self::assertSame([], $this->settings);
	}

	public function testNamesWhatFailedAndSavesNothing(): void {
		$tester = $this->tester($this->answer(401, '{"detail":"Invalid token"}', []));
		$tester->setInputs(['TEST_VALUE']);

		$status = $tester->execute(['--url' => 'https://paperless.example.com', '--token-stdin' => true], ['capture_stderr_separately' => true]);

		self::assertSame(Command::FAILURE, $status);
		self::assertSame(['Paperless rejected the API token (HTTP 401). Check the token, and that its account may view documents.'], self::lines($tester->getErrorOutput()));
		self::assertSame([], $this->settings);
		self::assertNull($this->storedToken);
	}

	/**
	 * While a connection is stored, a test of the connection that fails still saves the
	 * options that don't depend on Paperless, as the settings page does, so that a script
	 * can turn off Always include Paperless in global search while Paperless is down
	 * (#410). The URL, the token and --allow-local stay as they were, and occ exits with 1.
	 */
	public function testSavesTheOptionsButNotTheConnectionWhilePaperlessDoesNotAnswer(): void {
		$this->connected();
		$this->settings[AppConstants::APP_ID . '.always_search'] = true;
		$this->settings[AppConstants::APP_ID . '.allow_local'] = true;
		$error = new RuntimeException('cURL error 7: Failed to connect with Authorization: Token NEW_VALUE');
		$tester = $this->tester($error, $error);
		$tester->setInputs(['NEW_VALUE']);

		$status = $tester->execute([
			'--url' => 'https://paperless.example.net',
			'--token-stdin' => true,
			'--always-search' => false,
			'--new-document-alerts' => true,
			'--allow-local' => false,
			'--archive-account' => 'Alex',
		], ['capture_stderr_separately' => true, 'verbosity' => OutputInterface::VERBOSITY_VERBOSE]);

		self::assertSame(Command::FAILURE, $status);
		self::assertSame([
			'Nextcloud could not reach Paperless at this URL. Check the address and the port, and that Paperless runs.',
			'unreachable, RuntimeException: cURL error 7: Failed to connect with Authorization: Token …',
			'The other settings are saved; the URL, the API token and “Paperless runs in my local network” stay as they were until a test of the connection succeeds.',
		], self::lines($tester->getErrorOutput()));
		self::assertSame([
			'Archive account: alex',
			'Always include Paperless in global search: no',
			'Users may include Paperless in all their searches: yes',
			'Users may ask for a notification about new documents: yes',
			'The sidebar of Files shows the document of a file: yes, as the search does',
			'It links to Paperless: no',
			'Previews of links to Paperless show the files: no, without the address of Paperless in the browser',
			'Paperless runs in the local network: yes',
		], self::lines($tester->getDisplay()));
		self::assertSame('https://paperless.example.com', $this->settings[AppConstants::APP_ID . '.paperless_url']);
		self::assertTrue($this->settings[AppConstants::APP_ID . '.allow_local']);
		self::assertFalse($this->settings[AppConstants::APP_ID . '.always_search']);
		self::assertTrue($this->settings[AppConstants::APP_ID . '.new_document_alerts']);
		self::assertSame('alex', $this->settings[AppConstants::APP_ID . '.archive_owner']);
		self::assertSame('TEST_VALUE', $this->storedToken);
	}

	/**
	 * With -v, occ shows the error itself, without the token, which an error of cURL may
	 * repeat with the headers of the request.
	 */
	public function testShowsTheErrorWithoutTheTokenWhenAskedTo(): void {
		$error = new RuntimeException('cURL error 7: Failed to connect with Authorization: Token TEST_VALUE');
		$tester = $this->tester($error, $error);
		$tester->setInputs(['TEST_VALUE']);

		$status = $tester->execute(['--url' => 'https://paperless.example.com', '--token-stdin' => true], [
			'capture_stderr_separately' => true,
			'verbosity' => OutputInterface::VERBOSITY_VERBOSE,
		]);

		self::assertSame(Command::FAILURE, $status);
		self::assertSame([
			'Nextcloud could not reach Paperless at this URL. Check the address and the port, and that Paperless runs.',
			'unreachable, RuntimeException: cURL error 7: Failed to connect with Authorization: Token …',
		], self::lines($tester->getErrorOutput()));
	}

	public function testNamesTheOptionForTheLocalNetwork(): void {
		$tester = $this->tester(new LocalServerException('Host "paperless" violates local access rules'));
		$tester->setInputs(['TEST_VALUE']);

		$status = $tester->execute(['--url' => 'http://paperless:8000', '--token-stdin' => true], ['capture_stderr_separately' => true]);

		self::assertSame(Command::FAILURE, $status);
		self::assertSame([
			'Nextcloud does not connect to addresses of the local network unless you allow it. If Paperless runs in your local network or in Docker, select “Paperless runs in my local network”.',
			'The option --allow-local of occ paperless_unified_search:setup allows this Paperless, and only this one, at an address of the local network.',
		], self::lines($tester->getErrorOutput()));
	}

	private function tester(IResponse|Throwable ...$answers): CommandTester {
		return new CommandTester($this->command(...$answers));
	}

	private function command(IResponse|Throwable ...$answers): Setup {
		$accounts = $this->accounts('archive', 'alex');
		$configService = $this->configService($accounts);

		$client = $this->paperless(...$answers);
		$api = $this->paperlessApi($configService, $client);
		$cacheFactory = null;
		if ($this->cache !== null) {
			$cacheFactory = $this->createStub(ICacheFactory::class);
			$cacheFactory->method('createDistributed')->willReturn($this->cache);
		}

		return new Setup($configService, $api, $this->messages(), $this->searchAccountSetup($client), $this->documentOwners($api, $configService, $accounts, $cacheFactory), $this->paperlessNames($api, $configService, $cacheFactory), $this->documentTabs($configService), $this->paperlessObjects($api, $configService, $cacheFactory));
	}

	/**
	 * @return list<string>
	 */
	private static function lines(string $output): array {
		return array_values(array_filter(array_map('rtrim', explode("\n", $output)), static fn (string $line): bool => $line !== ''));
	}
}
