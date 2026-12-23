<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Command;

use OCA\PaperlessUnifiedSearch\Exception\InvalidSettingException;
use OCA\PaperlessUnifiedSearch\Exception\PaperlessRequestException;
use OCA\PaperlessUnifiedSearch\Exception\SearchAccountUnfinished;
use OCA\PaperlessUnifiedSearch\Exception\SettingProblem;
use OCA\PaperlessUnifiedSearch\Model\PublicConfig;
use OCA\PaperlessUnifiedSearch\Model\SearchAccount;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\DocumentOwners;
use OCA\PaperlessUnifiedSearch\Service\DocumentTabs;
use OCA\PaperlessUnifiedSearch\Service\PaperlessApiService;
use OCA\PaperlessUnifiedSearch\Service\PaperlessNames;
use OCA\PaperlessUnifiedSearch\Service\PaperlessObjects;
use OCA\PaperlessUnifiedSearch\Service\SearchAccountSetup;
use OCA\PaperlessUnifiedSearch\Service\SettingsMessages;
use SensitiveParameter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use UnexpectedValueException;

/**
 * occ paperless_unified_search:setup: the settings page without a browser, for Ansible,
 * Docker and other set-ups by script. It saves the connection only once Paperless answers
 * at the URL with the token, as the settings page does, and while a connection is stored,
 * a failed test still saves the options that don't depend on Paperless and exits with 1.
 * It takes the token from the standard input or from an environment variable, never from
 * an argument, which the history of the shell and the list of processes would show to
 * others. With --create-account, that token is the one of a superuser of Paperless, which
 * creates the search account and is not stored (decision 0012).
 */
final class Setup extends Command {
	use ReportsProblems;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private ConfigService $configService,
		private PaperlessApiService $paperlessApi,
		private SettingsMessages $messages,
		private SearchAccountSetup $accountSetup,
		private DocumentOwners $documentOwners,
		private PaperlessNames $names,
		private DocumentTabs $tabs,
		private PaperlessObjects $objects,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('paperless_unified_search:setup')
			->setDescription('Connect Paperless-ngx: test the connection, then save the settings')
			->setHelp(<<<'HELP'
				Tests the connection to Paperless-ngx at the URL with the API token, and saves
				the settings once Paperless answers, as Test connection and save does in the
				administration settings. An option that you leave out keeps its stored value.

				The token never goes on the command line, where the history of the shell and
				the list of processes would show it:

				  printf '%s' "$TOKEN" | occ paperless_unified_search:setup --url=https://paperless.example.com --token-stdin
				  occ paperless_unified_search:setup --url=https://paperless.example.com --token-env=PAPERLESS_TOKEN

				Without either, the stored token stays, for the server that it was saved for.

				With --create-account, the token is the one of a superuser of Paperless: it
				creates the user nextcloud-search, which may only view, and is not stored. The
				settings are saved with the token of the new user. A workflow lets the user
				view each new document, unless --no-view-new-documents, and it may view the
				documents, correspondents, document types and tags that Paperless has, unless
				--no-view-existing:

				  printf '%s' "$SUPERUSER_TOKEN" | occ paperless_unified_search:setup --url=https://paperless.example.com --create-account --token-stdin

				While a connection is stored, a failed test of the connection still saves the
				options that don't depend on Paperless, --archive-account, --always-search,
				--personal-always-search, --new-document-alerts, --document-tab,
				--document-tab-complete, --document-tab-notes, --public-url and --link-group,
				and keeps the stored URL, token and --allow-local, so that they can be changed
				while Paperless is down. With --create-account, nothing is saved then.

				--document-tab-complete shows everybody who can open a file also every tag, the
				archive serial number and the custom fields of its document, which the search
				doesn't show. The custom fields need the permission View for Custom Fields in
				Paperless, which --create-account gives the new user while this is on.
				--document-tab-notes shows them its notes as well, each with its date, and with
				its author where the account of the token may view users in Paperless.

				Exits with 0 once the settings are saved, with 1 when Paperless doesn't answer
				or a setting is wrong, and with 2 for a wrong call, such as a missing --url or
				an empty token source.
				HELP)
			->addOption('url', null, InputOption::VALUE_REQUIRED, 'The address of Paperless-ngx, such as https://paperless.example.com')
			->addOption('token-stdin', null, InputOption::VALUE_NONE, 'Read the API token from the first line of the standard input')
			->addOption('token-env', null, InputOption::VALUE_REQUIRED, 'Read the API token from this environment variable')
			->addOption('archive-account', null, InputOption::VALUE_REQUIRED, 'The Nextcloud account that owns the synchronized files; empty for the account of Paperless Sync')
			->addOption('always-search', null, InputOption::VALUE_NEGATABLE, 'Include Paperless in every global search as a trusted service, or not')
			->addOption('personal-always-search', null, InputOption::VALUE_NEGATABLE, 'Let users include Paperless in all their searches in their personal settings, or not')
			->addOption('new-document-alerts', null, InputOption::VALUE_NEGATABLE, 'Let users ask for a notification about new documents in their personal settings, or not')
			->addOption('document-tab', null, InputOption::VALUE_NEGATABLE, 'Show the document of a file in a tab of the sidebar of Files, or not')
			->addOption('document-tab-complete', null, InputOption::VALUE_NEGATABLE, 'Show everybody who can open the file also the tags, the archive serial number and the custom fields there, or not')
			->addOption('document-tab-notes', null, InputOption::VALUE_NEGATABLE, 'Show everybody who can open the file also the notes of the document there, or not')
			->addOption('public-url', null, InputOption::VALUE_REQUIRED, 'The address of Paperless in the browser, for a link in the tab and for the previews of links to documents in Paperless; empty for neither')
			->addOption('link-group', null, InputOption::VALUE_REQUIRED, 'The ID of the group whose members get the link to Paperless; empty for every user')
			->addOption('allow-local', null, InputOption::VALUE_NEGATABLE, 'Allow this Paperless, and only this one, at an address of the local network, or not')
			->addOption('create-account', null, InputOption::VALUE_NONE, 'Create the search account ' . SearchAccountSetup::USERNAME . ' in Paperless with the token of a superuser, which is not stored, and save the settings with its token')
			->addOption('view-new-documents', null, InputOption::VALUE_NEGATABLE, 'With --create-account: add a workflow that lets the account view each new document (the default), or not')
			->addOption('view-existing', null, InputOption::VALUE_NEGATABLE, 'With --create-account: let the account view the documents, correspondents, document types and tags that Paperless has (the default), or not');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$url = $input->getOption('url');
		if (!is_string($url) || trim($url) === '') {
			self::error($output, 'Name the address of Paperless with --url, such as --url=https://paperless.example.com.');

			return self::INVALID;
		}

		try {
			$token = $this->readToken($input);
		} catch (UnexpectedValueException $problem) {
			self::error($output, $problem->getMessage());

			return self::INVALID;
		}
		$createAccount = $input->getOption('create-account') === true;
		if ($createAccount && $token === '') {
			self::error($output, 'Pass the API token of a superuser of Paperless with --token-stdin or --token-env=NAME: it creates the search account and is not stored.');

			return self::INVALID;
		}

		$alwaysSearch = self::switchOf($input, 'always-search', $this->configService->isAlwaysSearchEnabled());
		$personalAlwaysSearch = self::switchOf($input, 'personal-always-search', $this->configService->isPersonalAlwaysSearchAllowed());
		$newDocumentAlerts = self::switchOf($input, 'new-document-alerts', $this->configService->isNewDocumentAlertsAllowed());
		$allowLocal = self::switchOf($input, 'allow-local', $this->configService->isLocalNetworkAllowed());
		/** @psalm-suppress MixedAssignment An option of the console, checked before use. */
		$archiveAccount = $input->getOption('archive-account');
		$archiveOwner = is_string($archiveAccount) ? $archiveAccount : $this->configService->getArchiveOwnerSetting();
		$stored = $this->configService->getDocumentTab();

		// With --create-account, the token of the superuser, which no message may show either.
		$effectiveToken = $token;
		$account = null;
		try {
			$normalizedUrl = $this->configService->normalizeUrl($url);
			$effectiveToken = $createAccount ? $token : $this->configService->resolveToken($token, $normalizedUrl);
			$owner = $this->configService->resolveArchiveOwner($archiveOwner);
			$tab = $this->tabs->choose(
				self::switchOf($input, 'document-tab', $stored->shown),
				self::switchOf($input, 'document-tab-complete', $stored->complete),
				self::textOf($input, 'public-url'),
				self::textOf($input, 'link-group'),
				self::switchOf($input, 'document-tab-notes', $stored->notes),
			);
			$save = function (#[SensitiveParameter] string $tokenToSave) use ($normalizedUrl, $alwaysSearch, $owner, $allowLocal, $personalAlwaysSearch, $newDocumentAlerts, $tab): PublicConfig {
				$status = $this->paperlessApi->probe($normalizedUrl, $tokenToSave, $allowLocal);
				$config = $this->configService->save($normalizedUrl, $tokenToSave, $alwaysSearch, $owner, $allowLocal, $status->version, $personalAlwaysSearch, $status->tokenWarnings, $newDocumentAlerts, $tab);
				// The search asks Paperless anew for its users and for the lists of names that it
				// refused, as after a save of the page.
				$this->documentOwners->forget();
				$this->names->forget();
				$this->objects->forget();

				return $config;
			};
			if ($createAccount) {
				$account = $this->accountSetup->create($normalizedUrl, $token, $allowLocal, self::switchOf($input, 'view-new-documents', true), self::switchOf($input, 'view-existing', true), $save, $tab->needsCustomFields());
				$config = $account->config;
			} else {
				try {
					$config = $save($effectiveToken);
				} catch (PaperlessRequestException $exception) {
					if (!$this->configService->isConfigured()) {
						throw $exception;
					}
					// As the settings page does: the options that don't depend on Paperless are
					// saved, and the stored connection stays.
					self::requestFailed($output, $this->messages, $exception, [$effectiveToken]);
					self::errors($output)->writeln(OutputFormatter::escape($this->messages->forOptionsWithoutConnection()));
					$this->describe($output, $this->configService->saveOptions($alwaysSearch, $owner, $personalAlwaysSearch, $newDocumentAlerts, $tab));

					return self::FAILURE;
				}
			}
		} catch (SearchAccountUnfinished $exception) {
			self::error($output, $this->messages->forUnfinishedAccount($exception));

			return self::FAILURE;
		} catch (InvalidSettingException $exception) {
			self::error($output, $this->messages->forSetting($exception->problem, trim($archiveOwner)));
			if (in_array($exception->problem, [SettingProblem::TokenRequired, SettingProblem::TokenForOtherServer], true)) {
				self::errors($output)->writeln('Pass the token with --token-stdin or --token-env=NAME.');
			}

			return self::FAILURE;
		} catch (PaperlessRequestException $exception) {
			self::requestFailed($output, $this->messages, $exception, [$effectiveToken]);

			return self::FAILURE;
		}

		if ($account !== null) {
			self::describeAccount($output, $account);
		}
		$version = $config->paperlessVersion;
		$output->writeln(OutputFormatter::escape($version === null
			? sprintf('Paperless answers at %s. The settings are saved.', $config->url)
			: sprintf('Paperless %s (API %s) answers at %s. The settings are saved.', $version->version, $version->apiVersion, $config->url)));
		self::warnAboutTheToken($output, $this->messages, $config->tokenWarnings);
		if ($config->perUserArchives) {
			$output->writeln('<comment>Warning:</comment> ' . OutputFormatter::escape(sprintf('%s See %s', $this->messages->forPerUserArchives(), $this->messages->perUserArchivesHelp())));
		}
		$this->describe($output, $config);

		return self::SUCCESS;
	}

	/**
	 * The token of --token-env or --token-stdin, or '' to keep the stored one.
	 *
	 * @throws UnexpectedValueException when both name the token, or the one named is empty
	 */
	private function readToken(InputInterface $input): string {
		/** @psalm-suppress MixedAssignment An option of the console, checked before use. */
		$variable = $input->getOption('token-env');
		$fromStandardInput = $input->getOption('token-stdin') === true;
		if (is_string($variable) && $fromStandardInput) {
			throw new UnexpectedValueException('Take the token either from the standard input or from an environment variable, not from both.');
		}

		if (is_string($variable)) {
			$token = getenv($variable);
			if (!is_string($token) || trim($token) === '') {
				throw new UnexpectedValueException(sprintf('The environment variable "%s" holds no token.', $variable));
			}

			return $token;
		}

		if (!$fromStandardInput) {
			return '';
		}

		$stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
		$line = fgets($stream ?? STDIN);
		if ($line === false || trim($line) === '') {
			throw new UnexpectedValueException('The standard input holds no token.');
		}

		return $line;
	}

	/**
	 * The value of a switch such as --allow-local and --no-allow-local, or the stored one
	 * when neither is given.
	 */
	private static function switchOf(InputInterface $input, string $name, bool $stored): bool {
		/** @psalm-suppress MixedAssignment An option of the console, checked before use. */
		$value = $input->getOption($name);

		return is_bool($value) ? $value : $stored;
	}

	/**
	 * The text of an option such as --link-group, or null when it isn't given.
	 */
	private static function textOf(InputInterface $input, string $name): ?string {
		/** @psalm-suppress MixedAssignment An option of the console, checked before use. */
		$value = $input->getOption($name);

		return is_string($value) ? $value : null;
	}

	/**
	 * What the set-up of the search account did in Paperless.
	 */
	private static function describeAccount(OutputInterface $output, SearchAccount $account): void {
		$output->writeln(sprintf('Created the user %s in Paperless, which may only view documents, correspondents, document types, tags, notes, users%s and its UI settings.', $account->username, $account->config->documentTab->needsCustomFields() ? ', custom fields' : ''));
		if ($account->workflow) {
			$output->writeln(sprintf('The workflow "%s" lets it view each new document.', SearchAccountSetup::WORKFLOW));
		}
		if ($account->documents > 0 || $account->names > 0) {
			$output->writeln(sprintf('It may view the %d documents and the %d correspondents, document types and tags that Paperless has.', $account->documents, $account->names));
		}
	}

	/**
	 * The settings as saved, with the archive account that the search uses.
	 */
	private function describe(OutputInterface $output, PublicConfig $config): void {
		$account = $config->archiveOwner !== '' ? $config->archiveOwner : $config->syncAccount;
		$archive = match (true) {
			$account === '' => '<comment>none, so the search shows no Paperless documents; name it with --archive-account</comment>',
			$config->archiveOwnerMissing => '<comment>' . OutputFormatter::escape($account) . ', which does not exist, so the search shows no Paperless documents</comment>',
			$config->archiveOwner === '' => OutputFormatter::escape($account) . ', the account of Paperless Sync',
			default => OutputFormatter::escape($account),
		};

		$output->writeln('Archive account: ' . $archive);
		$output->writeln('Always include Paperless in global search: ' . ($config->alwaysSearch ? 'yes' : 'no'));
		$output->writeln('Users may include Paperless in all their searches: ' . ($config->personalAlwaysSearch ? 'yes' : 'no'));
		$output->writeln('Users may ask for a notification about new documents: ' . ($config->newDocumentAlerts ? 'yes' : 'no'));
		$tab = $config->documentTab;
		$output->writeln('The sidebar of Files shows the document of a file: ' . match (true) {
			!$tab->shown => 'no',
			$tab->complete && $tab->notes => 'yes, with its tags, its archive serial number, its custom fields and its notes',
			$tab->complete => 'yes, with its tags, its archive serial number and its custom fields',
			$tab->notes => 'yes, as the search does, with its notes',
			default => 'yes, as the search does',
		});
		$output->writeln('It links to Paperless: ' . OutputFormatter::escape(match (true) {
			$tab->publicUrl === '' => 'no',
			$tab->linkGroup === '' => sprintf('yes, at %s', $tab->publicUrl),
			default => sprintf('yes, at %s, for the group %s', $tab->publicUrl, $tab->linkGroup),
		}));
		$output->writeln('Previews of links to Paperless show the files: ' . ($tab->publicUrl === '' ? 'no, without the address of Paperless in the browser' : 'yes, to whoever can open them'));
		$output->writeln('Paperless runs in the local network: ' . ($config->allowLocal ? 'yes' : 'no'));
	}
}
