<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Service;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Exception\InvalidSettingException;
use OCA\PaperlessUnifiedSearch\Exception\SettingProblem;
use OCA\PaperlessUnifiedSearch\Model\DocumentTab;
use OCA\PaperlessUnifiedSearch\Model\PaperlessVersion;
use OCA\PaperlessUnifiedSearch\Model\PublicConfig;
use OCA\PaperlessUnifiedSearch\Model\TokenWarning;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IUserManager;
use OCP\Security\ICredentialsManager;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Throwable;

final class ConfigService {
	private const URL_KEY = 'paperless_url';
	private const ALWAYS_SEARCH_KEY = 'always_search';
	/**
	 * Whether a user may include Paperless in every search of their own, in their personal
	 * settings: yes unless an administrator turned it off.
	 */
	private const PERSONAL_ALWAYS_SEARCH_KEY = 'personal_always_search';
	/**
	 * Whether a user may be notified about new documents, in their personal settings: yes
	 * where Nextcloud has a memory cache, unless an administrator chose otherwise.
	 */
	private const NEW_DOCUMENT_ALERTS_KEY = 'new_document_alerts';
	/**
	 * The tab Paperless in the sidebar of Files: whether it shows, yes unless an administrator
	 * turned it off, whether it shows more of a document than the search does, no unless an
	 * administrator turned it on, the address of its link to Paperless and the group whose
	 * members get the link (DocumentTab).
	 */
	private const DOCUMENT_TAB_KEY = 'document_tab';
	private const DOCUMENT_TAB_COMPLETE_KEY = 'document_tab_complete';
	private const DOCUMENT_TAB_NOTES_KEY = 'document_tab_notes';
	private const PUBLIC_URL_KEY = 'paperless_public_url';
	private const LINK_GROUP_KEY = 'paperless_link_group';
	private const ARCHIVE_OWNER_KEY = 'archive_owner';
	private const ALLOW_LOCAL_KEY = 'allow_local';
	/**
	 * The version of the Paperless of the settings and the one of its API, as its last
	 * answer named them. Not lazy, so that a search compares them without loading more.
	 */
	private const VERSION_KEY = 'paperless_version';
	private const API_VERSION_KEY = 'paperless_api_version';
	/**
	 * The warnings about the account of the API token, as the last test of the connection
	 * found them, separated by commas. Lazy, since only the settings page and the overview
	 * of the administration settings read them.
	 */
	private const TOKEN_WARNINGS_KEY = 'token_warnings';
	private const TOKEN_IDENTIFIER = AppConstants::APP_ID . '.api-token';
	// Paperless Sync writes the archive into the files of this account.
	private const SYNC_APP_ID = 'paperless_sync';
	private const SYNC_ACCOUNT_KEY = 'target_user';
	// And it reaches its Paperless at this address, maybe in the local network.
	private const SYNC_URL_KEY = 'paperless_url';
	private const SYNC_LOCAL_NETWORK_KEY = 'paperless_local_network';
	/**
	 * Paperless Sync gives each user of Nextcloud the documents of their user of Paperless as
	 * files of their own with these choices of its setting Who gets the documents, Each user:
	 * per-user since its version 1.1.0, with those that their user owns, which the search
	 * shows (decision 0013), and per-user-shared since 1.4.0, also with those that their user
	 * may view, of which the search shows the copies of the owners alone; with single, the
	 * target user gets every document.
	 */
	private const SYNC_OWNERSHIP_KEY = 'ownership';
	private const SYNC_PER_USER = 'per-user';
	private const SYNC_PER_USER_SHARED = 'per-user-shared';
	/**
	 * And with either, its table Paperless users with another Nextcloud ID, one line such as
	 * jdoe = john.doe for each, and the group whose members alone get documents of their own.
	 */
	private const SYNC_USER_MAP_KEY = 'user_map';
	private const SYNC_USER_GROUP_KEY = 'user_group';
	/**
	 * And in every choice, since its version 1.9.0, its table Tags that a user may see: one
	 * line for each user of Nextcloud who may see only the documents with some tags of
	 * Paperless, such as robin = Robin, Household (decision 0015).
	 */
	private const SYNC_USER_TAGS_KEY = 'user_tags';
	/**
	 * And since a line may name saved views as well, as view:3, the names of these views, as its
	 * last run or save read them from Paperless: JSON, by the ID of each.
	 */
	private const SYNC_USER_VIEWS_KEY = 'known_user_views';
	private const DEFAULT_PORTS = ['http' => 80, 'https' => 443];
	/**
	 * A name of a host as DNS, a hosts file or the network of Docker know it: letters and
	 * digits of any script, with dots, hyphens and underscores between them, such as
	 * paperless.example.com, 192.168.1.20, paperless_ngx or bücher.example.
	 */
	private const HOST_NAME = '/^[\p{L}\p{N}](?:[\p{L}\p{M}\p{N}._-]*[\p{L}\p{M}\p{N}])?$/u';
	/**
	 * IDNA_NONTRANSITIONAL_TO_ASCII and INTL_IDNA_VARIANT_UTS46 of PHP's intl, which only
	 * exist with the extension or the polyfill of Nextcloud: punycode as browsers write it,
	 * which keeps ß instead of turning it into ss.
	 */
	private const IDNA_NONTRANSITIONAL_TO_ASCII = 16;
	private const INTL_IDNA_VARIANT_UTS46 = 1;

	/**
	 * The stored token as this request read it: '' when there is none or it can't be
	 * decrypted, and null until the request first needs it. The credentials manager
	 * decrypts it on every call.
	 */
	private ?string $token = null;
	private bool $tokenUnreadable = false;

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct(
		private IAppConfig $config,
		private ICredentialsManager $credentialsManager,
		private IUserManager $userManager,
		private LoggerInterface $logger,
		private IConfig $systemConfig,
	) {
	}

	public function getPublicConfig(): PublicConfig {
		$archiveOwner = $this->getArchiveOwnerSetting();
		$syncAccount = $this->getSyncAccount();

		return new PublicConfig(
			$this->getUrl(),
			$this->getToken() !== '',
			$this->isAlwaysSearchEnabled(),
			$archiveOwner,
			$syncAccount,
			$this->isTokenUnreadable(),
			$this->isMissing($archiveOwner !== '' ? $archiveOwner : $syncAccount),
			$this->isLocalNetworkAllowed(),
			$this->getPaperlessVersion(),
			$this->isPersonalAlwaysSearchAllowed(),
			$this->getTokenWarnings(),
			$this->isNewDocumentAlertsAllowed(),
			$this->perUserArchives($archiveOwner, $syncAccount),
			$this->getDocumentTab(),
		);
	}

	/**
	 * The account whose files stand for the Paperless documents: the one of the settings,
	 * or else the account that Paperless Sync writes the archive with. Nextcloud finds an
	 * account whatever the case of its ID, and Paperless Sync stores the ID as typed, but
	 * a file carries the exact ID of its owner: so this is the ID as Nextcloud spells it.
	 * Empty when neither is known or the account doesn't exist, and then the search shows
	 * no document.
	 */
	public function getArchiveOwner(): string {
		$owner = $this->getArchiveOwnerSetting();

		return $this->accountId($owner !== '' ? $owner : $this->getSyncAccount());
	}

	/**
	 * The archive account as the settings store it, '' for the account of Paperless Sync,
	 * which occ and the setup check name when that account doesn't exist.
	 */
	public function getArchiveOwnerSetting(): string {
		return trim($this->config->getValueString(AppConstants::APP_ID, self::ARCHIVE_OWNER_KEY, ''));
	}

	/**
	 * The account that Paperless Sync writes the archive with, as it stores the ID. Since
	 * its version 0.3.0, Paperless Sync stores it as a lazy value, which only a lazy read
	 * finds; a lazy read finds the value of the earlier versions, which isn't lazy, too.
	 */
	public function getSyncAccount(): string {
		return trim($this->config->getValueString(self::SYNC_APP_ID, self::SYNC_ACCOUNT_KEY, '', lazy: true));
	}

	/**
	 * The address of the Paperless that Paperless Sync synchronizes, without the slashes at
	 * its end, or '' when it has none: the empty form of the settings starts with it, as the
	 * search most often asks the same Paperless. Paperless Sync stores it as a lazy value.
	 */
	public function getSyncUrl(): string {
		return rtrim(trim($this->config->getValueString(self::SYNC_APP_ID, self::SYNC_URL_KEY, '', lazy: true)), '/');
	}

	/**
	 * Whether Paperless Sync reaches its Paperless at an address of the local network, which
	 * the empty form of the settings takes over with its address.
	 */
	public function isSyncLocalNetworkAllowed(): bool {
		return $this->config->getValueBool(self::SYNC_APP_ID, self::SYNC_LOCAL_NETWORK_KEY, false, lazy: true);
	}

	/**
	 * Whether Paperless Sync gives each user of Nextcloud the documents that their user of
	 * Paperless may view as files of their own as well, while the archive account is its
	 * target user, whose copies the search doesn't show: a copy counts only for the owner of
	 * its document, as hasArchivesOfEachOwner() says, and who else may view a document only
	 * its permissions in Paperless tell. So a user finds a document that they may only view
	 * through a file of its owner or of the archive account, which holds the documents that
	 * Paperless Sync gives no user of their own, such as those without an owner in
	 * Paperless. With another archive account, the files of Paperless Sync don't count
	 * either way. Without the setting, as before Paperless Sync 1.1.0, or with a choice
	 * that this version doesn't know, the target user gets every document.
	 */
	public function hasPerUserArchives(): bool {
		return $this->perUserArchives($this->getArchiveOwnerSetting(), $this->getSyncAccount());
	}

	/**
	 * Whether Paperless Sync gives each user the documents that their user of Paperless owns
	 * as files of their own, with those that it may view or not, while the archive account
	 * is its target user: then the files of the user whom Paperless Sync gives the owner of a
	 * document stand for it as well (decision 0013).
	 */
	public function hasArchivesOfEachOwner(): bool {
		return $this->syncOwnership($this->getArchiveOwnerSetting(), $this->getSyncAccount()) !== '';
	}

	/**
	 * The table Paperless users with another Nextcloud ID of Paperless Sync, as it stores it:
	 * one line such as jdoe = john.doe for each such user of Paperless.
	 */
	public function getSyncUserMap(): string {
		return $this->config->getValueString(self::SYNC_APP_ID, self::SYNC_USER_MAP_KEY, '', lazy: true);
	}

	/**
	 * The group of Nextcloud whose members alone get documents of their own from Paperless
	 * Sync, or '' for every user.
	 */
	public function getSyncUserGroup(): string {
		return trim($this->config->getValueString(self::SYNC_APP_ID, self::SYNC_USER_GROUP_KEY, '', lazy: true));
	}

	/**
	 * The table Tags that a user may see of Paperless Sync, as it stores it: one line such as
	 * robin = Robin, Household for each user of Nextcloud who may see only the documents with
	 * at least one of those tags of Paperless, or those of a saved view of it, such as view:3.
	 */
	public function getSyncUserTags(): string {
		return $this->config->getValueString(self::SYNC_APP_ID, self::SYNC_USER_TAGS_KEY, '', lazy: true);
	}

	/**
	 * The names of the saved views of Paperless that these lines name, by their IDs, as far as
	 * Paperless Sync knows them: for the settings, which name the view to people.
	 *
	 * @return array<int, string>
	 */
	public function getSyncViewNames(): array {
		/** @psalm-suppress MixedAssignment Only its shape counts, which is checked below. */
		$views = json_decode($this->config->getValueString(self::SYNC_APP_ID, self::SYNC_USER_VIEWS_KEY, '', lazy: true), true);
		$names = [];
		/** @psalm-suppress MixedAssignment Each view is checked before use. */
		foreach (is_array($views) ? $views : [] as $id => $view) {
			$name = is_array($view) ? ($view['name'] ?? null) : null;
			if (is_int($id) && is_string($name) && trim($name) !== '') {
				$names[$id] = trim($name);
			}
		}

		return $names;
	}

	/**
	 * Whether the archive account is the target user of Paperless Sync, which then writes the
	 * files of the archive and, for each user with tags, the copies of the documents with
	 * their tags into that user's own files (decision 0015). With another archive account,
	 * the files of Paperless Sync stand for no document.
	 */
	public function isSyncArchive(): bool {
		$archive = $this->getArchiveOwner();

		return $archive !== '' && $archive === $this->accountId($this->getSyncAccount());
	}

	/**
	 * The warnings about the account of the API token that matter here: without the archives
	 * of each owner, the search reads no users of Paperless, so that the account may not
	 * view them says nothing; and an account that may not view tags costs the users whom
	 * Paperless Sync lets see only the documents with some tags every document, not just
	 * the results their tags, so the warning says that, but not those with a saved view, whose
	 * documents Paperless Sync has noted. That it may not view custom
	 * fields matters only once the tab in the sidebar of Files shows them.
	 *
	 * @param list<TokenWarning> $warnings
	 * @return list<TokenWarning>
	 */
	public function shownTokenWarnings(array $warnings): array {
		$needless = [
			...($this->hasArchivesOfEachOwner() ? [] : [TokenWarning::HidesUsers]),
			...($this->getDocumentTab()->needsCustomFields() ? [] : [TokenWarning::HidesCustomFields]),
		];
		$byTags = array_filter(UserTags::parse($this->getSyncUserTags()), static fn (array $names): bool => !UserTags::nameAView($names));
		$shown = [];
		foreach ($warnings as $warning) {
			if ($warning === TokenWarning::HidesTags && $byTags !== []) {
				$shown[] = TokenWarning::HidesTagsOfUsers;
			} elseif (!in_array($warning, $needless, true)) {
				$shown[] = $warning;
			}
		}

		return $shown;
	}

	/**
	 * The archive account to store for what an administrator entered: its ID as Nextcloud
	 * spells it, or '' to use the account of Paperless Sync.
	 *
	 * @throws InvalidSettingException when no such account exists
	 */
	public function resolveArchiveOwner(string $candidate): string {
		$owner = trim($candidate);
		if ($owner === '') {
			return '';
		}

		$accountId = $this->accountId($owner);
		if ($accountId === '') {
			throw new InvalidSettingException(SettingProblem::UnknownArchiveAccount, 'The archive account does not exist.');
		}

		return $accountId;
	}

	public function isConfigured(): bool {
		return $this->getUrl() !== '' && $this->getToken() !== '';
	}

	public function getUrl(): string {
		return $this->config->getValueString(AppConstants::APP_ID, self::URL_KEY, '');
	}

	/**
	 * The stored token, or '' when there is none or it can't be decrypted, read once per
	 * request.
	 */
	public function getToken(): string {
		if ($this->token === null) {
			$this->token = $this->readToken();
		}

		return $this->token;
	}

	/**
	 * Whether the stored token can't be decrypted, so that it has to be entered again.
	 */
	public function isTokenUnreadable(): bool {
		$this->getToken();

		return $this->tokenUnreadable;
	}

	public function isAlwaysSearchEnabled(): bool {
		return $this->config->getValueBool(AppConstants::APP_ID, self::ALWAYS_SEARCH_KEY, false);
	}

	/**
	 * Whether a user may include Paperless in every search of their own, in the personal
	 * settings, without the switch Search connected services. On unless an administrator
	 * turned it off; while it is off, the personal settings don't offer it and the search
	 * ignores what users chose (AlwaysSearch).
	 */
	public function isPersonalAlwaysSearchAllowed(): bool {
		return $this->config->getValueBool(AppConstants::APP_ID, self::PERSONAL_ALWAYS_SEARCH_KEY, true);
	}

	/**
	 * Whether a user may ask for a notification about new documents, in the personal
	 * settings. As an administrator chose, and until one does, on only where Nextcloud has
	 * a memory cache: the job looks through the files of each user who asks for it, every
	 * five minutes while documents wait for their files, which a server without one, often
	 * a small one, shouldn't do unasked. While it is off, the personal settings don't offer
	 * it and the job asks Paperless nothing (NewDocumentAlerts). The default looks at what
	 * config.php names, not at the cache that this process has: without apc.enable_cli, the
	 * web has APCu and cron has none, and the two have to give the same answer.
	 */
	public function isNewDocumentAlertsAllowed(): bool {
		return $this->config->getValueBool(AppConstants::APP_ID, self::NEW_DOCUMENT_ALERTS_KEY, $this->hasMemoryCache());
	}

	/**
	 * What the administrators chose for the tab Paperless in the sidebar of Files.
	 */
	public function getDocumentTab(): DocumentTab {
		return new DocumentTab(
			$this->config->getValueBool(AppConstants::APP_ID, self::DOCUMENT_TAB_KEY, true),
			$this->config->getValueBool(AppConstants::APP_ID, self::DOCUMENT_TAB_COMPLETE_KEY, false),
			$this->config->getValueString(AppConstants::APP_ID, self::PUBLIC_URL_KEY, ''),
			$this->config->getValueString(AppConstants::APP_ID, self::LINK_GROUP_KEY, ''),
			$this->config->getValueBool(AppConstants::APP_ID, self::DOCUMENT_TAB_NOTES_KEY, false),
		);
	}

	private function hasMemoryCache(): bool {
		return $this->systemConfig->getSystemValueString('memcache.distributed') !== ''
			|| $this->systemConfig->getSystemValueString('memcache.local') !== '';
	}

	/**
	 * Whether Nextcloud may reach the stored Paperless at an address of the local network,
	 * such as 192.168.1.20 or the name of a service of Docker. Nextcloud refuses such
	 * addresses to every request that doesn't allow them itself, unless
	 * allow_local_remote_servers in config.php allows them to all apps at once.
	 */
	public function isLocalNetworkAllowed(): bool {
		return $this->config->getValueBool(AppConstants::APP_ID, self::ALLOW_LOCAL_KEY, false);
	}

	/**
	 * The version of the Paperless of the settings, as its last answer named it: the test
	 * of the connection when the settings were saved, or a search since. Null when none
	 * named it.
	 */
	public function getPaperlessVersion(): ?PaperlessVersion {
		return PaperlessVersion::of(
			$this->config->getValueString(AppConstants::APP_ID, self::VERSION_KEY, ''),
			$this->config->getValueString(AppConstants::APP_ID, self::API_VERSION_KEY, ''),
		);
	}

	/**
	 * Stores the version that an answer of Paperless named, when it differs from the stored
	 * one: a search that works writes nothing until Paperless is updated. An answer that
	 * names none keeps the stored one.
	 */
	public function rememberPaperlessVersion(?PaperlessVersion $version): void {
		if ($version === null || $version->equals($this->getPaperlessVersion())) {
			return;
		}

		$this->storePaperlessVersion($version);
	}

	/**
	 * What the account of the API token may do beyond what the search needs, or may not do
	 * of what the results show, as the last test of the connection found it: when the
	 * settings were saved, or occ tested them since.
	 *
	 * @return list<TokenWarning>
	 */
	public function getTokenWarnings(): array {
		return $this->shownTokenWarnings(TokenWarning::fromStored($this->config->getValueString(AppConstants::APP_ID, self::TOKEN_WARNINGS_KEY, '', lazy: true)));
	}

	/**
	 * Stores the warnings that a test of the connection with the stored settings found.
	 * A test after which Paperless didn't say what the account may do, as when the question
	 * got no answer in time, keeps the stored ones, as an answer without a version keeps the
	 * stored version. One that Paperless refused to answer forgets them: the account may
	 * not view its UI settings, so it is no superuser, and what an earlier test found
	 * belongs to an account that has changed since.
	 *
	 * @param ?list<TokenWarning> $warnings null when Paperless didn't say
	 * @param bool $refused whether Paperless refused to say what the account may do
	 */
	public function rememberTokenWarnings(?array $warnings, bool $refused = false): void {
		if ($warnings !== null || $refused) {
			$this->storeTokenWarnings($warnings ?? []);
		}
	}

	/**
	 * The token to test and save with a URL: the one entered, or else the stored one, but
	 * only for the Paperless server that it was saved for. Otherwise whoever can use the
	 * session of an administrator could send the stored token to a server of their own,
	 * or over plain HTTP, just by changing the URL.
	 *
	 * @param string $normalizedUrl the new URL, as normalizeUrl() returns it
	 * @throws InvalidSettingException when the token has to be entered
	 */
	public function resolveToken(#[SensitiveParameter] string $candidate, string $normalizedUrl): string {
		$token = trim($candidate);
		if ($token !== '') {
			return $token;
		}

		$token = $this->getToken();
		if ($token === '') {
			throw new InvalidSettingException(SettingProblem::TokenRequired, 'A Paperless API token is required.');
		}

		$storedUrl = $this->getUrl();
		if ($storedUrl === '' || $this->originOf($storedUrl) !== $this->originOf($normalizedUrl)) {
			throw new InvalidSettingException(SettingProblem::TokenForOtherServer, 'Enter the API token again: a stored token is only sent to the Paperless server it was saved for.');
		}

		return $token;
	}

	/**
	 * The origin of a URL, the server that it names: its scheme and host in lower case and
	 * its port, the one of the scheme when it names none, such as
	 * https://paperless.example.com:443. The path doesn't count.
	 */
	public function originOf(string $url): string {
		$parts = parse_url($url);
		if (!is_array($parts)) {
			return '';
		}

		$scheme = strtolower($parts['scheme'] ?? '');
		$host = strtolower($parts['host'] ?? '');
		$port = $parts['port'] ?? self::DEFAULT_PORTS[$scheme] ?? 0;

		return $scheme . '://' . $host . ':' . $port;
	}

	/**
	 * @param ?PaperlessVersion $paperlessVersion the version that the test of the connection
	 *                                            found, null when Paperless named none
	 * @param bool $personalAlwaysSearch whether users may include Paperless in every search
	 *                                   of their own
	 * @param ?list<TokenWarning> $tokenWarnings the warnings about the account of the token
	 *                                           that the test of the connection found, null
	 *                                           when Paperless didn't say
	 * @param ?bool $newDocumentAlerts whether users may ask for a notification about new
	 *                                 documents, null to leave it as it is
	 * @param ?DocumentTab $documentTab the tab in the sidebar of Files, as DocumentTabs::choose()
	 *                                  returns it, null to leave it as it is
	 * @throws InvalidSettingException when the URL is invalid or the token blank
	 */
	public function save(string $url, #[SensitiveParameter] string $token, bool $alwaysSearch = false, string $archiveOwner = '', bool $allowLocal = false, ?PaperlessVersion $paperlessVersion = null, bool $personalAlwaysSearch = true, ?array $tokenWarnings = null, ?bool $newDocumentAlerts = null, ?DocumentTab $documentTab = null): PublicConfig {
		$normalizedUrl = $this->normalizeUrl($url);
		$normalizedToken = trim($token);
		if ($normalizedToken === '') {
			throw new InvalidSettingException(SettingProblem::TokenRequired, 'A Paperless API token is required.');
		}

		$normalizedOwner = trim($archiveOwner);
		// The stored token goes before the URL of another server comes: should the save fail
		// halfway, or a search run in between, that server gets no token rather than the one
		// of the server before (decision 0003).
		if ($this->originOf($this->getUrl()) !== $this->originOf($normalizedUrl)) {
			$this->credentialsManager->delete('', self::TOKEN_IDENTIFIER);
			$this->token = '';
		}
		$this->config->setValueString(AppConstants::APP_ID, self::URL_KEY, $normalizedUrl);
		$this->storeOptions($alwaysSearch, $allowLocal, $normalizedOwner, $personalAlwaysSearch, $newDocumentAlerts, $documentTab);
		$this->credentialsManager->store('', self::TOKEN_IDENTIFIER, $normalizedToken);
		$this->token = $normalizedToken;
		$this->tokenUnreadable = false;
		// The version of another server, or of an older answer, would be wrong now, and so
		// would the warnings about another token.
		$this->storePaperlessVersion($paperlessVersion);
		$this->storeTokenWarnings($tokenWarnings ?? []);

		$syncAccount = $this->getSyncAccount();

		return new PublicConfig(
			$normalizedUrl,
			true,
			$alwaysSearch,
			$normalizedOwner,
			$syncAccount,
			false,
			$this->isMissing($normalizedOwner !== '' ? $normalizedOwner : $syncAccount),
			$allowLocal,
			$paperlessVersion,
			$personalAlwaysSearch,
			$this->shownTokenWarnings($tokenWarnings ?? []),
			$this->isNewDocumentAlertsAllowed(),
			$this->perUserArchives($normalizedOwner, $syncAccount),
			$this->getDocumentTab(),
		);
	}

	/**
	 * Saves the options that don't depend on Paperless, the archive account, the three
	 * switches of the search and the tab in the sidebar of Files, and keeps the connection as
	 * it is stored: its URL, its token, whether it runs in the local network, and the version and the warnings that its last test found.
	 * The settings save them so while Paperless doesn't answer the test of the connection,
	 * so that an administrator can still turn off a search that every user sends to it.
	 *
	 * @param string $archiveOwner the archive account as resolveArchiveOwner() returns it
	 * @param ?bool $newDocumentAlerts whether users may ask for a notification about new
	 *                                 documents, null to leave it as it is
	 * @param ?DocumentTab $documentTab the tab in the sidebar of Files, null to leave it as it is
	 */
	public function saveOptions(bool $alwaysSearch, string $archiveOwner, bool $personalAlwaysSearch, ?bool $newDocumentAlerts = null, ?DocumentTab $documentTab = null): PublicConfig {
		$this->storeOptions($alwaysSearch, null, $archiveOwner, $personalAlwaysSearch, $newDocumentAlerts, $documentTab);

		return $this->getPublicConfig();
	}

	/**
	 * Stores the options that don't depend on Paperless, and with $allowLocal the choice of
	 * the local network, which belongs to the connection, null to keep it. An empty archive
	 * account stands for the account of Paperless Sync, and a null $newDocumentAlerts or
	 * $documentTab keeps its choice.
	 */
	private function storeOptions(bool $alwaysSearch, ?bool $allowLocal, string $archiveOwner, bool $personalAlwaysSearch, ?bool $newDocumentAlerts, ?DocumentTab $documentTab): void {
		$this->config->setValueBool(AppConstants::APP_ID, self::ALWAYS_SEARCH_KEY, $alwaysSearch);
		if ($allowLocal !== null) {
			$this->config->setValueBool(AppConstants::APP_ID, self::ALLOW_LOCAL_KEY, $allowLocal);
		}
		$this->config->setValueBool(AppConstants::APP_ID, self::PERSONAL_ALWAYS_SEARCH_KEY, $personalAlwaysSearch);
		if ($newDocumentAlerts !== null) {
			$this->config->setValueBool(AppConstants::APP_ID, self::NEW_DOCUMENT_ALERTS_KEY, $newDocumentAlerts);
		}
		// The default is stored only once an administrator changes something about the tab.
		if ($documentTab !== null && !$documentTab->equals($this->getDocumentTab())) {
			$this->config->setValueBool(AppConstants::APP_ID, self::DOCUMENT_TAB_KEY, $documentTab->shown);
			$this->config->setValueBool(AppConstants::APP_ID, self::DOCUMENT_TAB_COMPLETE_KEY, $documentTab->complete);
			$this->config->setValueBool(AppConstants::APP_ID, self::DOCUMENT_TAB_NOTES_KEY, $documentTab->notes);
			foreach ([self::PUBLIC_URL_KEY => $documentTab->publicUrl, self::LINK_GROUP_KEY => $documentTab->linkGroup] as $key => $value) {
				if ($value === '') {
					$this->config->deleteKey(AppConstants::APP_ID, $key);
				} else {
					$this->config->setValueString(AppConstants::APP_ID, $key, $value);
				}
			}
		}
		if ($archiveOwner === '') {
			$this->config->deleteKey(AppConstants::APP_ID, self::ARCHIVE_OWNER_KEY);
		} else {
			$this->config->setValueString(AppConstants::APP_ID, self::ARCHIVE_OWNER_KEY, $archiveOwner);
		}
	}

	public function reset(): PublicConfig {
		$this->config->deleteKey(AppConstants::APP_ID, self::URL_KEY);
		$this->config->deleteKey(AppConstants::APP_ID, self::ALWAYS_SEARCH_KEY);
		$this->config->deleteKey(AppConstants::APP_ID, self::ARCHIVE_OWNER_KEY);
		$this->config->deleteKey(AppConstants::APP_ID, self::ALLOW_LOCAL_KEY);
		$this->config->deleteKey(AppConstants::APP_ID, self::PERSONAL_ALWAYS_SEARCH_KEY);
		$this->config->deleteKey(AppConstants::APP_ID, self::NEW_DOCUMENT_ALERTS_KEY);
		$this->config->deleteKey(AppConstants::APP_ID, self::DOCUMENT_TAB_KEY);
		$this->config->deleteKey(AppConstants::APP_ID, self::DOCUMENT_TAB_COMPLETE_KEY);
		$this->config->deleteKey(AppConstants::APP_ID, self::DOCUMENT_TAB_NOTES_KEY);
		$this->config->deleteKey(AppConstants::APP_ID, self::PUBLIC_URL_KEY);
		$this->config->deleteKey(AppConstants::APP_ID, self::LINK_GROUP_KEY);
		// It holds the titles of the waiting documents, also of those that nobody may open.
		$this->config->deleteKey(AppConstants::APP_ID, NewDocumentAlerts::PROGRESS);
		$this->storePaperlessVersion(null);
		$this->storeTokenWarnings([]);
		$this->credentialsManager->delete('', self::TOKEN_IDENTIFIER);
		$this->token = '';
		$this->tokenUnreadable = false;

		$syncAccount = $this->getSyncAccount();

		return new PublicConfig('', false, false, '', $syncAccount, false, $this->isMissing($syncAccount), newDocumentAlerts: $this->isNewDocumentAlertsAllowed(), perUserArchives: $this->perUserArchives('', $syncAccount));
	}

	/**
	 * The URL to store for what an administrator entered, without the blanks and slashes
	 * at its end: http or https, a host, and maybe a port and a path. The host is a name, an
	 * IPv4 address or an IPv6 address in brackets. A name may be one of the local network
	 * or of Docker, such as paperless_ngx, which cURL and Docker resolve although it isn't
	 * a name of the internet, or an internationalized one, such as bücher.example, which
	 * is stored in the ASCII form that DNS knows, xn--bcher-kva.example.
	 *
	 * Psalm's taint analysis ends here the paths from a request to the HTTP client of
	 * Nextcloud: the server that Nextcloud talks to is the one an administrator chose.
	 * Only an administrator reaches the settings, after confirming the password; this
	 * allows http and https only, and no credentials, query or fragment; a stored token is
	 * only sent to the origin that it was saved for (resolveToken); and Nextcloud refuses an
	 * address of the local network unless the administrator allowed it.
	 *
	 * @psalm-taint-escape ssrf
	 * @throws InvalidSettingException when the URL is none of these, or carries
	 *                                 credentials, a query or a fragment
	 */
	public function normalizeUrl(string $url): string {
		$normalizedUrl = rtrim(trim($url), '/');
		// No part of a URL holds blanks or control characters, and the pattern fails for
		// text that isn't UTF-8.
		$parts = $normalizedUrl !== '' && preg_match('/^[^\s\x00-\x1f\x7f]+$/u', $normalizedUrl) === 1 ? parse_url($normalizedUrl) : false;
		if (!is_array($parts) || !isset($parts['scheme'])) {
			throw new InvalidSettingException(SettingProblem::InvalidUrl, 'Enter a valid Paperless URL.');
		}

		if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
			throw new InvalidSettingException(SettingProblem::UnsupportedScheme, 'The Paperless URL must use HTTP or HTTPS.');
		}

		if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
			throw new InvalidSettingException(SettingProblem::UrlWithExtras, 'The Paperless URL must not contain credentials, a query, or a fragment.');
		}

		// PHP refuses a port above 65535 itself.
		$host = $parts['host'] ?? '';
		if (!$this->isHost($host) || ($parts['port'] ?? null) === 0) {
			throw new InvalidSettingException(SettingProblem::InvalidUrl, 'Enter a valid Paperless URL.');
		}

		// Without credentials, the host follows right after "scheme://".
		return substr_replace($normalizedUrl, $this->asciiHost($host), strlen($parts['scheme']) + 3, strlen($host));
	}

	/**
	 * Whether the host of a URL is an IPv6 address in brackets, or else a name or an IPv4
	 * address.
	 */
	private function isHost(string $host): bool {
		if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
			return filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
		}

		return preg_match(self::HOST_NAME, $host) === 1;
	}

	/**
	 * The ASCII form of a host, the one that DNS knows: an internationalized name in
	 * punycode, as browsers write it. Nextcloud brings the functions of PHP's intl for it
	 * where PHP lacks the extension; without them, a name that isn't ASCII has to be
	 * entered in punycode.
	 *
	 * @throws InvalidSettingException when the name has no ASCII form
	 */
	private function asciiHost(string $host): string {
		if (mb_check_encoding($host, 'ASCII')) {
			return $host;
		}

		$asciiHost = function_exists('idn_to_ascii') ? idn_to_ascii($host, self::IDNA_NONTRANSITIONAL_TO_ASCII, self::INTL_IDNA_VARIANT_UTS46) : false;

		return $asciiHost !== false ? $asciiHost : throw new InvalidSettingException(SettingProblem::HostNotAscii, 'Enter the host of the Paperless URL in its ASCII form (punycode), such as xn--bcher-kva.example for bücher.example.');
	}

	private function storePaperlessVersion(?PaperlessVersion $version): void {
		if ($version === null) {
			$this->config->deleteKey(AppConstants::APP_ID, self::VERSION_KEY);
			$this->config->deleteKey(AppConstants::APP_ID, self::API_VERSION_KEY);

			return;
		}

		$this->config->setValueString(AppConstants::APP_ID, self::VERSION_KEY, $version->version);
		$this->config->setValueString(AppConstants::APP_ID, self::API_VERSION_KEY, $version->apiVersion);
	}

	/**
	 * @param list<TokenWarning> $warnings
	 */
	private function storeTokenWarnings(array $warnings): void {
		if ($warnings === []) {
			$this->config->deleteKey(AppConstants::APP_ID, self::TOKEN_WARNINGS_KEY);

			return;
		}

		$this->config->setValueString(AppConstants::APP_ID, self::TOKEN_WARNINGS_KEY, TokenWarning::toStored($warnings), lazy: true);
	}

	/**
	 * A token that the credentials manager can't decrypt, as after a move or a restore of
	 * Nextcloud with another secret in config.php, counts as none: the settings ask for it
	 * again, and the search finds no Paperless documents instead of failing.
	 */
	private function readToken(): string {
		try {
			/** @psalm-suppress MixedAssignment */
			$token = $this->credentialsManager->retrieve('', self::TOKEN_IDENTIFIER);
		} catch (Throwable $exception) {
			$this->tokenUnreadable = true;
			$this->logger->warning('The stored Paperless API token can\'t be decrypted, for example after the secret of config.php changed; enter it again ({errorType}).', [
				'app' => AppConstants::APP_ID,
				'errorType' => $exception::class,
			]);

			return '';
		}

		return is_string($token) ? $token : '';
	}

	/**
	 * The ID of an account as Nextcloud spells it, or '' when there is no such account.
	 */
	private function accountId(string $account): string {
		if ($account === '') {
			return '';
		}

		return $this->userManager->get($account)?->getUID() ?? '';
	}

	/**
	 * Whether Paperless Sync gives each user copies of the documents that their user of
	 * Paperless may view, which the search doesn't show, while the archive account, $owner
	 * as the settings store it or else $syncAccount, is its target user.
	 */
	private function perUserArchives(string $owner, string $syncAccount): bool {
		return $this->syncOwnership($owner, $syncAccount) === self::SYNC_PER_USER_SHARED;
	}

	/**
	 * Whom Paperless Sync gives the documents, per-user or per-user-shared, while the archive
	 * account, $owner as the settings store it or else $syncAccount, is its target user, and
	 * '' otherwise: as for single, a choice that this version doesn't know, or another
	 * archive account, whose files Paperless Sync doesn't write.
	 */
	private function syncOwnership(string $owner, string $syncAccount): string {
		$ownership = trim($this->config->getValueString(self::SYNC_APP_ID, self::SYNC_OWNERSHIP_KEY, '', lazy: true));
		if ($ownership !== self::SYNC_PER_USER && $ownership !== self::SYNC_PER_USER_SHARED) {
			return '';
		}
		$archive = $this->accountId($owner !== '' ? $owner : $syncAccount);

		return $archive !== '' && $archive === $this->accountId($syncAccount) ? $ownership : '';
	}

	/**
	 * Whether an account is named that doesn't exist.
	 */
	private function isMissing(string $account): bool {
		return $account !== '' && $this->accountId($account) === '';
	}
}
