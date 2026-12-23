<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Settings;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Controller\PersonalSettingsController;
use OCA\PaperlessUnifiedSearch\Service\AlwaysSearch;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Service\DashboardSearches;
use OCA\PaperlessUnifiedSearch\Service\SavedSearches;
use OCA\PaperlessUnifiedSearch\Service\SettingsMessages;
use OCA\PaperlessUnifiedSearch\Settings\PersonalSection;
use OCA\PaperlessUnifiedSearch\Settings\PersonalSettings;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppSettings;
use OCA\PaperlessUnifiedSearch\Tests\Unit\NextcloudVersion;
use OCA\PaperlessUnifiedSearch\Tests\Unit\UserPreferences;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * The section Paperless of the personal settings, with the choice of a user to include
 * Paperless in every search of their own.
 */
final class PersonalSettingsTest extends TestCase {
	use Accounts;
	use AppSettings;
	use NextcloudVersion;
	use UserPreferences;

	protected function setUp(): void {
		$this->settings = [
			AppConstants::APP_ID . '.paperless_url' => 'https://paperless.example.com',
			AppConstants::APP_ID . '.archive_owner' => 'archive',
		];
		$this->storedToken = 'TEST_VALUE';
	}

	/**
	 * @return array<string, array{bool, bool}>
	 */
	public static function choices(): array {
		return [
			// chosen, trusted mode
			'not chosen' => [false, false],
			'chosen' => [true, false],
			'trusted mode' => [false, true],
		];
	}

	#[DataProvider('choices')]
	public function testTheFormShowsTheChoiceOfTheUserAndWhetherTheAdministratorsTrustPaperless(bool $chosen, bool $trusted): void {
		$this->preferences['dennis.' . AppConstants::APP_ID . '.always_search'] = $chosen;
		$this->settings[AppConstants::APP_ID . '.always_search'] = $trusted;
		$this->settings[AppConstants::APP_ID . '.personal_always_search'] = !$trusted;
		$this->settings[AppConstants::APP_ID . '.new_document_alerts'] = $trusted;
		$this->preferences['dennis.' . AppConstants::APP_ID . '.new_document_alerts'] = ['everyDocument' => $chosen, 'terms' => ['tag:unpaid', 'tax']];
		$this->preferences['dennis.' . AppConstants::APP_ID . '.dashboard_search'] = ['term' => 'tag:unpaid', 'title' => 'Unpaid bills', 'more' => [['term' => 'tax', 'title' => '']]];
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$urlGenerator->method('linkToRoute')->willReturnCallback(static fn (string $route): string => match ($route) {
			AppConstants::APP_ID . '.personalSettings.save' => '/apps/paperless_unified_search/personal',
			AppConstants::APP_ID . '.personalSettings.saveAlerts' => '/apps/paperless_unified_search/personal/alerts',
			AppConstants::APP_ID . '.personalSettings.saveDashboardSearches' => '/apps/paperless_unified_search/personal/dashboard',
		});

		$form = $this->settings('dennis', $urlGenerator)->getForm();

		self::assertSame(AppConstants::APP_ID, $form->getApp());
		self::assertSame('personal', $form->getTemplateName());
		self::assertSame([
			'connectedServices' => 'core: More from connected services',
			'syntaxHelp' => 'https://dennis-otto.github.io/paperless-unified-search/usage.html#search-like-in-paperless',
			'alwaysSearchAllowed' => !$trusted,
			'alwaysSearch' => $chosen,
			'trusted' => $trusted,
			'saveUrl' => '/apps/paperless_unified_search/personal',
			'alertsAllowed' => $trusted,
			'everyDocument' => $chosen,
			'terms' => "tag:unpaid\ntax",
			'mostTerms' => 10,
			'alertsUrl' => '/apps/paperless_unified_search/personal/alerts',
			'dashboardSearchAllowed' => !$trusted,
			'dashboardSearches' => [['term' => 'tag:unpaid', 'title' => 'Unpaid bills'], ['term' => 'tax', 'title' => '']],
			'dashboardUrl' => '/apps/paperless_unified_search/personal/dashboard',
			'tags' => [],
			'seesAView' => false,
		], $form->getParams());
	}

	/**
	 * A user whom Paperless Sync lets see only the documents with some tags gets their names,
	 * which the section shows, as the administration settings list them; every other user
	 * gets none (#412).
	 */
	public function testTheFormNamesTheTagsThatTheUserMaySee(): void {
		$this->settings['paperless_sync.user_tags'] = "robin = Robin, Household\ndennis =";

		self::assertSame(['Robin', 'Household'], $this->settings('robin')->getForm()->getParams()['tags']);
		self::assertFalse($this->settings('robin')->getForm()->getParams()['seesAView']);
		self::assertSame([], $this->settings('dennis')->getForm()->getParams()['tags']);
		self::assertSame([], $this->settings(null)->getForm()->getParams()['tags']);
	}

	/**
	 * A user with a saved view gets its name in place of view:3, and the section says that the
	 * files decide (decision 0646).
	 */
	public function testTheFormNamesTheSavedViewsThatTheUserMaySee(): void {
		$this->settings['paperless_sync.user_tags'] = 'robin = Robin, view:3';
		$this->settings['paperless_sync.known_user_views'] = '{"3":{"id":3,"name":"Tax return","other":false}}';

		$params = $this->settings('robin')->getForm()->getParams();

		self::assertSame(['Robin', 'saved view Tax return'], $params['tags']);
		self::assertTrue($params['seesAView']);
	}

	/**
	 * Nextcloud names a route of an attribute after the controller without its suffix and
	 * the method, whatever their case, and links none for a name that it doesn't know:
	 * the checkbox would then post to the page itself.
	 */
	public function testTheFormLinksTheRouteOfTheController(): void {
		$linked = [];
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$urlGenerator->method('linkToRoute')->willReturnCallback(static function (string $name) use (&$linked): string {
			$linked[] = $name;

			return '/apps/paperless_unified_search/personal';
		});

		$this->settings('dennis', $urlGenerator)->getForm();

		$controller = (new ReflectionClass(PersonalSettingsController::class))->getShortName();
		$prefix = AppConstants::APP_ID . '.' . substr($controller, 0, -strlen('Controller')) . '.';
		self::assertSame(
			[strtolower($prefix . 'save'), strtolower($prefix . 'saveAlerts'), strtolower($prefix . 'saveDashboardSearches')],
			array_map('strtolower', $linked),
		);
	}

	/**
	 * Nextcloud shows the personal settings only to a user who signed in; without one, the
	 * form shows nothing chosen.
	 */
	public function testWithoutAUserNothingIsChosen(): void {
		$params = $this->settings(null)->getForm()->getParams();

		self::assertFalse($params['alwaysSearch']);
		self::assertFalse($params['everyDocument']);
		self::assertSame('', $params['terms']);
		self::assertSame([], $params['dashboardSearches']);
	}

	/**
	 * @return array<string, array{array<string, mixed>, ?string, bool}>
	 */
	public static function sections(): array {
		return [
			// settings that differ from a connected app, the token, whether the section shows
			'connected, with an archive account' => [[], 'TEST_VALUE', true],
			'users may choose' => [['personal_always_search' => true], 'TEST_VALUE', true],
			'users may not choose' => [['personal_always_search' => false], 'TEST_VALUE', false],
			'users may only ask for notifications' => [['personal_always_search' => false, 'new_document_alerts' => true], 'TEST_VALUE', true],
			'users may only choose the search' => [['personal_always_search' => true, 'new_document_alerts' => false], 'TEST_VALUE', true],
			'users may choose neither' => [['personal_always_search' => false, 'new_document_alerts' => false], 'TEST_VALUE', false],
			'notifications without an archive account' => [['new_document_alerts' => true, 'archive_owner' => ''], 'TEST_VALUE', false],
			'without a URL' => [['paperless_url' => ''], 'TEST_VALUE', false],
			'without a token' => [[], null, false],
			'without an archive account' => [['archive_owner' => ''], 'TEST_VALUE', false],
			'with an archive account that does not exist' => [['archive_owner' => 'gone'], 'TEST_VALUE', false],
		];
	}

	/**
	 * The setting shows while the administrators let users choose and the search shows
	 * Paperless documents, as the dashboard widget does. Without it, Nextcloud hides the
	 * section, which holds nothing else.
	 *
	 * @param array<string, mixed> $settings
	 */
	#[DataProvider('sections')]
	public function testTheSettingShowsOnlyWhileUsersMayChooseAndTheSearchShowsDocuments(array $settings, ?string $token, bool $shown): void {
		foreach ($settings as $key => $value) {
			$this->settings[AppConstants::APP_ID . '.' . $key] = $value;
		}
		$this->storedToken = $token;

		self::assertSame($shown ? AppConstants::APP_ID : null, $this->settings('dennis')->getSection());
	}

	/**
	 * @return array<string, array{array<string, mixed>, ?string, bool}>
	 */
	public static function sectionsOfTags(): array {
		return [
			// settings that differ from a connected app in which users may choose neither, the user, whether the section shows
			'a user with tags' => [[], 'robin', true],
			'a user without tags' => [[], 'dennis', false],
			'without a user' => [[], null, false],
			'a user with tags without an archive account' => [['archive_owner' => ''], 'robin', false],
			'a user with tags without a URL' => [['paperless_url' => ''], 'robin', false],
		];
	}

	/**
	 * A user whom Paperless Sync lets see only the documents with some tags gets the section
	 * while the search shows Paperless documents, even when the administrators let users
	 * choose neither, so that it can name the tags (#412).
	 *
	 * @param array<string, mixed> $settings
	 */
	#[DataProvider('sectionsOfTags')]
	public function testTheSectionShowsTheTagsOfAUserWhomTheyLimit(array $settings, ?string $userId, bool $shown): void {
		$this->settings[AppConstants::APP_ID . '.personal_always_search'] = false;
		$this->settings[AppConstants::APP_ID . '.new_document_alerts'] = false;
		$this->settings['paperless_sync.user_tags'] = 'robin = Robin, Household';
		foreach ($settings as $key => $value) {
			$this->settings[AppConstants::APP_ID . '.' . $key] = $value;
		}

		self::assertSame($shown ? AppConstants::APP_ID : null, $this->settings($userId)->getSection());
	}

	/**
	 * What a search can hold stands in the documentation, in the language that the user reads.
	 */
	public function testTheFormLinksHowToSearchAndNamesTheSwitchOfTheSearch(): void {
		$params = $this->settings('dennis')->getForm()->getParams();
		self::assertSame('https://dennis-otto.github.io/paperless-unified-search/usage.html#search-like-in-paperless', $params['syntaxHelp']);
		self::assertSame('core: More from connected services', $params['connectedServices']);

		foreach (['de', 'de_DE'] as $language) {
			self::assertSame('https://dennis-otto.github.io/paperless-unified-search/de/usage.html#suchen-wie-in-paperless', $this->settings('dennis', language: $language)->getForm()->getParams()['syntaxHelp']);
		}
	}

	public function testTheSettingComesFirstInTheSection(): void {
		self::assertSame(50, $this->settings('dennis')->getPriority());
	}

	public function testTheSectionIsNamedPaperlessWithTheIconOfTheApp(): void {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => '[' . $text . ']');
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->expects(self::once())
			->method('imagePath')
			->with(AppConstants::APP_ID, 'app-dark.svg')
			->willReturn('/apps/paperless_unified_search/img/app-dark.svg');

		$section = new PersonalSection($l10n, $urlGenerator);

		self::assertSame(AppConstants::APP_ID, $section->getID());
		self::assertSame('[Paperless]', $section->getName());
		self::assertSame(55, $section->getPriority());
		self::assertSame('/apps/paperless_unified_search/img/app-dark.svg', $section->getIcon());
	}

	private function settings(?string $userId, ?IURLGenerator $urlGenerator = null, string $language = 'en'): PersonalSettings {
		$configService = new ConfigService($this->appConfig(), $this->credentialsManager(), $this->accounts('archive'), $this->createStub(LoggerInterface::class), $this->createStub(IConfig::class));

		$l10n = $this->createStub(IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($language);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		return new PersonalSettings(
			$configService,
			new AlwaysSearch($configService, $this->userConfig()),
			new SavedSearches($this->userConfig()),
			new DashboardSearches($configService, $this->userConfig()),
			$this->connectedServices(),
			new SettingsMessages($l10n),
			$this->session($userId),
			$urlGenerator ?? $this->createStub(IURLGenerator::class),
		);
	}
}
