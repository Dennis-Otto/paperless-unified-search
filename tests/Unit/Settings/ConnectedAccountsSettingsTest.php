<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Dennis Otto
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\PaperlessUnifiedSearch\Tests\Unit\Settings;

use OCA\PaperlessUnifiedSearch\AppInfo\AppConstants;
use OCA\PaperlessUnifiedSearch\Service\AlwaysSearch;
use OCA\PaperlessUnifiedSearch\Service\ConfigService;
use OCA\PaperlessUnifiedSearch\Settings\ConnectedAccountsSettings;
use OCA\PaperlessUnifiedSearch\Tests\Unit\Accounts;
use OCA\PaperlessUnifiedSearch\Tests\Unit\AppSettings;
use OCA\PaperlessUnifiedSearch\Tests\Unit\NextcloudVersion;
use OCA\PaperlessUnifiedSearch\Tests\Unit\UserPreferences;
use OCP\IConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The choice to always search Paperless on the page of the connected accounts, to which the
 * search of Nextcloud 35 leads, and which was empty before.
 */
final class ConnectedAccountsSettingsTest extends TestCase {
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

	public function testShowsTheChoiceOfTheUserWithALinkToTheOtherSettings(): void {
		$this->preferences['dennis.' . AppConstants::APP_ID . '.always_search'] = true;

		$form = $this->settings('dennis')->getForm();

		self::assertSame([AppConstants::APP_ID, 'connected-accounts'], [$form->getApp(), $form->getTemplateName()]);
		self::assertSame([
			'alwaysSearch' => true,
			'connectedServices' => 'core: More from connected services',
			'saveUrl' => 'paperless_unified_search.personalSettings.save []',
			'settingsUrl' => 'settings.PersonalSettings.index {"section":"paperless_unified_search"}',
		], $form->getParams());
		self::assertFalse($this->settings('alice')->getForm()->getParams()['alwaysSearch']);
		self::assertFalse($this->settings(null)->getForm()->getParams()['alwaysSearch']);
	}

	/**
	 * @return array<string, array{array<string, string|bool>, ?string}>
	 */
	public static function sections(): array {
		return [
			'the search shows documents' => [[], 'connected-accounts'],
			'without Paperless' => [['paperless_url' => ''], null],
			'without an archive account' => [['archive_owner' => ''], null],
			'users may not choose' => [['personal_always_search' => false], null],
			'every search includes Paperless anyway' => [['always_search' => true], null],
		];
	}

	/**
	 * @param array<string, string|bool> $settings
	 */
	#[DataProvider('sections')]
	public function testShowsOnlyWhereThereIsAChoice(array $settings, ?string $section): void {
		foreach ($settings as $key => $value) {
			$this->settings[AppConstants::APP_ID . '.' . $key] = $value;
		}

		self::assertSame($section, $this->settings('dennis')->getSection());
		self::assertSame(50, $this->settings('dennis')->getPriority());
	}

	private function settings(?string $userId): ConnectedAccountsSettings {
		$configService = new ConfigService($this->appConfig(), $this->credentialsManager(), $this->accounts('archive'), $this->createStub(LoggerInterface::class), $this->createStub(IConfig::class));
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$urlGenerator->method('linkToRoute')->willReturnCallback(static fn (string $route, array $parameters = []): string => $route . ' ' . json_encode($parameters));

		return new ConnectedAccountsSettings($configService, new AlwaysSearch($configService, $this->userConfig()), $this->connectedServices(), $this->session($userId), $urlGenerator);
	}
}
