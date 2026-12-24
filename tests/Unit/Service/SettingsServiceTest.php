<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Ai\Core\AiApp;
use OCA\ContractManager\Ai\Core\AiSettings;
use OCA\ContractManager\Ai\VertragsWerkAi;
use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

class SettingsServiceTest extends TestCase {

	private IConfig $config;
	private SettingsService $service;
	/** @var array<string, string> AppConfig-Speicher des KI-Kerns */
	private array $stored = [];
	/** @var array<string, bool> */
	private array $sensitive = [];

	protected function setUp(): void {
		parent::setUp();
		$this->config = $this->createMock(IConfig::class);
		$this->service = new SettingsService($this->config, $this->aiSettings(new VertragsWerkAi()));
	}

	private function aiSettings(AiApp $app): AiSettings {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $appId, string $key, string $default = '', bool $lazy = false): string => $this->stored[$appId . '/' . $key] ?? $default
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $appId, string $key, string $value, bool $lazy = false, bool $sensitive = false): bool {
				$this->stored[$appId . '/' . $key] = $value;
				$this->sensitive[$appId . '/' . $key] = $sensitive;
				return true;
			}
		);
		return new AiSettings($appConfig, $app);
	}

	// ========================================
	// Per-User Talk Chat Token Tests
	// ========================================

	public function testGetUserTalkChatTokenReturnsNullWhenEmpty(): void {
		$this->config->expects($this->once())
			->method('getUserValue')
			->with('testuser', Application::APP_ID, 'talk_chat_token', '')
			->willReturn('');

		$this->assertNull($this->service->getUserTalkChatToken('testuser'));
	}

	public function testGetUserTalkChatTokenReturnsValue(): void {
		$this->config->expects($this->once())
			->method('getUserValue')
			->with('testuser', Application::APP_ID, 'talk_chat_token', '')
			->willReturn('abc123xyz');

		$this->assertEquals('abc123xyz', $this->service->getUserTalkChatToken('testuser'));
	}

	public function testSetUserTalkChatToken(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('testuser', Application::APP_ID, 'talk_chat_token', 'newtoken');

		$this->service->setUserTalkChatToken('testuser', 'newtoken');
	}

	public function testSetUserTalkChatTokenWithNull(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('testuser', Application::APP_ID, 'talk_chat_token', '');

		$this->service->setUserTalkChatToken('testuser', null);
	}

	// ========================================
	// Reminder Mode Tests
	// ========================================

	public function testGetUserReminderModeDefaultsToOwn(): void {
		$this->config->expects($this->once())
			->method('getUserValue')
			->with('testuser', Application::APP_ID, 'reminder_mode', 'own')
			->willReturn('own');

		$this->assertEquals('own', $this->service->getUserReminderMode('testuser'));
	}

	public function testGetUserReminderModeReturnsAll(): void {
		$this->config->method('getUserValue')->willReturn('all');

		$this->assertEquals('all', $this->service->getUserReminderMode('testuser'));
	}

	public function testGetUserReminderModeFallsBackOnInvalidValue(): void {
		$this->config->method('getUserValue')->willReturn('garbage');

		$this->assertEquals('own', $this->service->getUserReminderMode('testuser'));
	}

	public function testSetUserReminderModeStoresValidValue(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('testuser', Application::APP_ID, 'reminder_mode', 'all');

		$this->service->setUserReminderMode('testuser', 'all');
	}

	public function testSetUserReminderModeIgnoresInvalidValue(): void {
		$this->config->expects($this->never())
			->method('setUserValue');

		$this->service->setUserReminderMode('testuser', 'garbage');
	}

	// ========================================
	// Per-User Reminder Days Tests
	// ========================================

	public function testGetUserReminderDays1ReturnsNullWhenUnset(): void {
		$this->config->method('getUserValue')->willReturn('');

		$this->assertNull($this->service->getUserReminderDays1('testuser'));
	}

	public function testGetUserReminderDays1ReturnsConfiguredValue(): void {
		$this->config->method('getUserValue')->willReturn('30');

		$this->assertEquals(30, $this->service->getUserReminderDays1('testuser'));
	}

	public function testSetUserReminderDays1StoresValue(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('testuser', Application::APP_ID, 'reminder_days_1', '30');

		$this->service->setUserReminderDays1('testuser', 30);
	}

	public function testSetUserReminderDays1NullClearsValue(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('testuser', Application::APP_ID, 'reminder_days_1', '');

		$this->service->setUserReminderDays1('testuser', null);
	}

	public function testSetUserReminderDays2StoresValue(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('testuser', Application::APP_ID, 'reminder_days_2', '5');

		$this->service->setUserReminderDays2('testuser', 5);
	}

	// ========================================
	// Reminder Days 1 Tests
	// ========================================

	public function testGetReminderDays1ReturnsDefault(): void {
		$this->config->expects($this->once())
			->method('getAppValue')
			->with(Application::APP_ID, 'reminder_days_1', '14')
			->willReturn('14');

		$result = $this->service->getReminderDays1();

		$this->assertEquals(14, $result);
	}

	public function testGetReminderDays1ReturnsConfiguredValue(): void {
		$this->config->expects($this->once())
			->method('getAppValue')
			->with(Application::APP_ID, 'reminder_days_1', '14')
			->willReturn('21');

		$result = $this->service->getReminderDays1();

		$this->assertEquals(21, $result);
	}

	public function testSetReminderDays1(): void {
		$this->config->expects($this->once())
			->method('setAppValue')
			->with(Application::APP_ID, 'reminder_days_1', '21');

		$this->service->setReminderDays1(21);
	}

	public function testSetReminderDays1EnforcesMinimum(): void {
		$this->config->expects($this->once())
			->method('setAppValue')
			->with(Application::APP_ID, 'reminder_days_1', '1');

		$this->service->setReminderDays1(0);
	}

	public function testSetReminderDays1EnforcesMinimumNegative(): void {
		$this->config->expects($this->once())
			->method('setAppValue')
			->with(Application::APP_ID, 'reminder_days_1', '1');

		$this->service->setReminderDays1(-5);
	}

	// ========================================
	// Reminder Days 2 Tests
	// ========================================

	public function testGetReminderDays2ReturnsDefault(): void {
		$this->config->expects($this->once())
			->method('getAppValue')
			->with(Application::APP_ID, 'reminder_days_2', '3')
			->willReturn('3');

		$result = $this->service->getReminderDays2();

		$this->assertEquals(3, $result);
	}

	public function testGetReminderDays2ReturnsConfiguredValue(): void {
		$this->config->expects($this->once())
			->method('getAppValue')
			->with(Application::APP_ID, 'reminder_days_2', '3')
			->willReturn('7');

		$result = $this->service->getReminderDays2();

		$this->assertEquals(7, $result);
	}

	public function testSetReminderDays2(): void {
		$this->config->expects($this->once())
			->method('setAppValue')
			->with(Application::APP_ID, 'reminder_days_2', '7');

		$this->service->setReminderDays2(7);
	}

	public function testSetReminderDays2EnforcesMinimum(): void {
		$this->config->expects($this->once())
			->method('setAppValue')
			->with(Application::APP_ID, 'reminder_days_2', '1');

		$this->service->setReminderDays2(0);
	}

	// ========================================
	// User Email Reminder Tests
	// ========================================

	public function testGetUserEmailReminderReturnsFalseByDefault(): void {
		$this->config->expects($this->once())
			->method('getUserValue')
			->with('testuser', Application::APP_ID, 'email_reminder', '0')
			->willReturn('0');

		$result = $this->service->getUserEmailReminder('testuser');

		$this->assertFalse($result);
	}

	public function testGetUserEmailReminderReturnsTrueWhenEnabled(): void {
		$this->config->expects($this->once())
			->method('getUserValue')
			->with('testuser', Application::APP_ID, 'email_reminder', '0')
			->willReturn('1');

		$result = $this->service->getUserEmailReminder('testuser');

		$this->assertTrue($result);
	}

	public function testSetUserEmailReminderEnabled(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('testuser', Application::APP_ID, 'email_reminder', '1');

		$this->service->setUserEmailReminder('testuser', true);
	}

	public function testSetUserEmailReminderDisabled(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('testuser', Application::APP_ID, 'email_reminder', '0');

		$this->service->setUserEmailReminder('testuser', false);
	}

	// ========================================
	// User Notification Reminder Tests (Nextcloud bell)
	// ========================================

	public function testGetUserNotificationReminderIsOffUntilTheUserSwitchesItOn(): void {
		$this->assertFalse(SettingsService::DEFAULT_NOTIFICATION_REMINDER);
		$this->config->expects($this->once())
			->method('getUserValue')
			->with('testuser', Application::APP_ID, 'notification_reminder', '0')
			->willReturnArgument(3);

		$this->assertFalse($this->service->getUserNotificationReminder('testuser'));
	}

	public function testGetUserNotificationReminderReturnsTrueWhenSwitchedOn(): void {
		$this->config->method('getUserValue')
			->with('testuser', Application::APP_ID, 'notification_reminder', '0')
			->willReturn('1');

		$this->assertTrue($this->service->getUserNotificationReminder('testuser'));
	}

	public function testSetUserNotificationReminderStoresTheFlag(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('testuser', Application::APP_ID, 'notification_reminder', '0');

		$this->service->setUserNotificationReminder('testuser', false);
	}

	// ========================================
	// Per-user preferences kept in the user's config
	// ========================================

	/** Config that remembers what is written, so a setter and its getter can be checked together. */
	private function rememberingConfig(): void {
		$values = [];
		$this->config->method('setUserValue')->willReturnCallback(function (string $uid, string $app, string $key, string $value) use (&$values): void {
			$values[$uid . '/' . $key] = $value;
		});
		$this->config->method('getUserValue')->willReturnCallback(
			function (string $uid, string $app, string $key, string $default = '') use (&$values): string {
				return $values[$uid . '/' . $key] ?? $default;
			}
		);
	}

	public function testSortPreferencesAreStoredAndReadBack(): void {
		$this->rememberingConfig();
		$this->assertSame('endDate', $this->service->getUserSortBy('alice'));
		$this->assertSame('asc', $this->service->getUserSortDirection('alice'));

		$this->service->setUserSortBy('alice', 'cost');
		$this->service->setUserSortDirection('alice', 'desc');

		$this->assertSame('cost', $this->service->getUserSortBy('alice'));
		$this->assertSame('desc', $this->service->getUserSortDirection('alice'));
	}

	public function testUnknownSortValuesAreIgnored(): void {
		$this->rememberingConfig();

		$this->service->setUserSortBy('alice', 'drop table');
		$this->service->setUserSortDirection('alice', 'sideways');

		$this->assertSame('endDate', $this->service->getUserSortBy('alice'));
		$this->assertSame('asc', $this->service->getUserSortDirection('alice'));
	}

	public function testDefaultAmountTypeAcceptsOnlyKnownValues(): void {
		$this->rememberingConfig();
		$this->assertSame('netto', $this->service->getUserDefaultAmountType('alice'));

		$this->service->setUserDefaultAmountType('alice', 'brutto');
		$this->assertSame('brutto', $this->service->getUserDefaultAmountType('alice'));

		$this->service->setUserDefaultAmountType('alice', 'gross');
		$this->assertSame('brutto', $this->service->getUserDefaultAmountType('alice'));
	}

	public function testDefaultCurrencyFallsBackToEuroForUnknownValues(): void {
		$this->rememberingConfig();
		$this->assertSame('EUR', $this->service->getUserDefaultCurrency('alice'));

		$this->service->setUserDefaultCurrency('alice', 'CHF');
		$this->assertSame('CHF', $this->service->getUserDefaultCurrency('alice'));

		$this->service->setUserDefaultCurrency('alice', 'XXX');
		$this->assertSame('CHF', $this->service->getUserDefaultCurrency('alice'));
	}

	public function testBackupPreferencesAreStoredAndReadBack(): void {
		$this->rememberingConfig();
		$this->assertSame(SettingsService::BACKUP_INTERVAL_WEEKLY, $this->service->getUserBackupInterval('alice'));
		$this->assertSame(0, $this->service->getUserBackupLastRun('alice'));
		$this->assertSame(0, $this->service->getUserBackupLastSuccess('alice'));

		$this->service->setUserBackupInterval('alice', SettingsService::BACKUP_INTERVAL_DAILY);
		$this->service->setUserBackupLastRun('alice', 1796000000);
		$this->service->setUserBackupLastSuccess('alice', 1796000100);

		$this->assertSame(SettingsService::BACKUP_INTERVAL_DAILY, $this->service->getUserBackupInterval('alice'));
		$this->assertSame(1796000000, $this->service->getUserBackupLastRun('alice'));
		$this->assertSame(1796000100, $this->service->getUserBackupLastSuccess('alice'));
	}

	// ========================================
	// AI API URL Validation Tests (Issue #123)
	// ========================================

	public function testIsValidAiApiUrlAcceptsHttps(): void {
		$this->assertTrue($this->service->isValidAiApiUrl('https://api.anthropic.com'));
		$this->assertTrue($this->service->isValidAiApiUrl('https://api.openai.com/v1'));
		$this->assertTrue($this->service->isValidAiApiUrl('https://example.com:8443/path'));
	}

	public function testIsValidAiApiUrlAcceptsHttpForLocalHosts(): void {
		$this->assertTrue($this->service->isValidAiApiUrl('http://localhost:11434'));
		$this->assertTrue($this->service->isValidAiApiUrl('http://127.0.0.1:11434'));
		$this->assertTrue($this->service->isValidAiApiUrl('http://[::1]:11434'));
		$this->assertTrue($this->service->isValidAiApiUrl('http://ollama.local'));
		$this->assertTrue($this->service->isValidAiApiUrl('http://server.localhost'));
	}

	public function testIsValidAiApiUrlAcceptsHttpForLanHosts(): void {
		$this->assertTrue($this->service->isValidAiApiUrl('http://192.168.10.63:1234'));
		$this->assertTrue($this->service->isValidAiApiUrl('http://10.0.0.5:11434/v1'));
		$this->assertTrue($this->service->isValidAiApiUrl('http://172.16.4.2:1234/v1'));
		$this->assertTrue($this->service->isValidAiApiUrl('http://lmstudio:1234/v1'));
		$this->assertTrue($this->service->isValidAiApiUrl('http://ki.firma.intern/v1'));
	}

	public function testIsValidAiApiUrlRejectsOtherSchemes(): void {
		$this->assertFalse($this->service->isValidAiApiUrl('file:///etc/passwd'));
		$this->assertFalse($this->service->isValidAiApiUrl('ftp://example.com'));
		$this->assertFalse($this->service->isValidAiApiUrl('javascript:alert(1)'));
		$this->assertFalse($this->service->isValidAiApiUrl('gopher://example.com'));
	}

	public function testIsValidAiApiUrlRejectsMalformed(): void {
		$this->assertFalse($this->service->isValidAiApiUrl('not a url'));
		$this->assertFalse($this->service->isValidAiApiUrl('http://'));
		$this->assertFalse($this->service->isValidAiApiUrl(''));
	}

	public function testSetAiApiUrlSavesValidUrl(): void {
		$this->service->setAiApiUrl('https://api.anthropic.com');

		$this->assertSame('https://api.anthropic.com', $this->stored['contractmanager/ai_api_url']);
	}

	public function testSetAiApiUrlSavesLocalHttp(): void {
		$this->service->setAiApiUrl('http://localhost:11434');

		$this->assertSame('http://localhost:11434', $this->stored['contractmanager/ai_api_url']);
	}

	public function testSetAiApiUrlClearsWithEmpty(): void {
		$this->service->setAiApiUrl('');

		$this->assertSame('', $this->stored['contractmanager/ai_api_url']);
	}

	public function testSetAiApiUrlIgnoresInvalidScheme(): void {
		$this->service->setAiApiUrl('file:///etc/passwd');

		$this->assertArrayNotHasKey('contractmanager/ai_api_url', $this->stored);
	}

	public function testSetAiApiUrlSavesLanHttp(): void {
		$this->service->setAiApiUrl('http://192.168.10.63:1234/v1');

		$this->assertSame('http://192.168.10.63:1234/v1', $this->stored['contractmanager/ai_api_url']);
	}

	public function testSetAiApiUrlIgnoresMalformed(): void {
		$this->service->setAiApiUrl('not a url');

		$this->assertArrayNotHasKey('contractmanager/ai_api_url', $this->stored);
	}

	// ========================================
	// getCliUrl Tests
	// ========================================

	public function testGetCliUrlReturnsEmptyWhenNotSet(): void {
		$this->config->expects($this->once())
			->method('getSystemValueString')
			->with('overwrite.cli.url', '')
			->willReturn('');

		$this->assertSame('', $this->service->getCliUrl());
	}

	public function testGetCliUrlReturnsConfiguredValue(): void {
		$this->config->expects($this->once())
			->method('getSystemValueString')
			->with('overwrite.cli.url', '')
			->willReturn('https://cloud.example.com');

		$this->assertSame('https://cloud.example.com', $this->service->getCliUrl());
	}

	// ========================================
	// Filter-Einstellungen (#332)
	// ========================================

	public function testSetUserFiltersNeverPersistsOwnerMissing(): void {
		$stored = null;
		$this->config->expects($this->once())
			->method('setUserValue')
			->willReturnCallback(function ($user, $app, $key, $value) use (&$stored) {
				$stored = json_decode($value, true);
			});

		$this->service->setUserFilters('testuser', [
			'vendor' => 'Stadtwerke',
			'statuses' => ['active'],
			'contractType' => 'fixed',
			'responsible' => 'alice',
			'ownerMissing' => true,
		]);

		$this->assertFalse($stored['ownerMissing'], 'Der Diagnosefilter darf nie gespeichert werden');
		$this->assertSame('Stadtwerke', $stored['vendor'], 'Die uebrigen Filter bleiben erhalten');
		$this->assertSame(['active'], $stored['statuses']);
		$this->assertSame('fixed', $stored['contractType']);
		$this->assertSame('alice', $stored['responsible']);
	}

	public function testGetUserFiltersIgnoresStoredOwnerMissing(): void {
		$this->config->expects($this->once())
			->method('getUserValue')
			->willReturn(json_encode([
				'vendor' => 'Telekom',
				'statuses' => ['cancelled'],
				'contractType' => '',
				'responsible' => '',
				'ownerMissing' => true,
			]));

		$filters = $this->service->getUserFilters('testuser');

		$this->assertFalse($filters['ownerMissing'], 'Ein Altwert aus fruheren Versionen bleibt wirkungslos');
		$this->assertSame('Telekom', $filters['vendor']);
		$this->assertSame(['cancelled'], $filters['statuses']);
	}

	public function testSetUserFiltersKeepsValidDeadlineAndCostFilters(): void {
		$stored = null;
		$this->config->method('setUserValue')
			->willReturnCallback(function ($user, $app, $key, $value) use (&$stored) {
				$stored = json_decode($value, true);
			});

		$this->service->setUserFilters('testuser', ['deadlineWithin' => 90, 'minMonthlyCost' => 49.999]);

		$this->assertSame(90, $stored['deadlineWithin']);
		$this->assertEqualsWithDelta(50.0, $stored['minMonthlyCost'], 0.0001);
	}

	public function testSetUserFiltersDropsInvalidDeadlineAndCostFilters(): void {
		$stored = null;
		$this->config->method('setUserValue')
			->willReturnCallback(function ($user, $app, $key, $value) use (&$stored) {
				$stored = json_decode($value, true);
			});

		$this->service->setUserFilters('testuser', ['deadlineWithin' => 45, 'minMonthlyCost' => -5]);
		$this->assertSame(0, $stored['deadlineWithin']);
		$this->assertNull($stored['minMonthlyCost']);

		$this->service->setUserFilters('testuser', ['deadlineWithin' => '90', 'minMonthlyCost' => '20']);
		$this->assertSame(0, $stored['deadlineWithin']);
		$this->assertNull($stored['minMonthlyCost']);
	}

	public function testGetUserFiltersDefaultsNewFiltersForOldStoredValues(): void {
		$this->config->method('getUserValue')
			->willReturn(json_encode(['vendor' => 'Telekom', 'statuses' => ['active'], 'contractType' => '', 'responsible' => '']));

		$filters = $this->service->getUserFilters('testuser');

		$this->assertSame(0, $filters['deadlineWithin']);
		$this->assertNull($filters['minMonthlyCost']);
		$this->assertSame('Telekom', $filters['vendor']);
	}

	public function testSetUserFiltersKeepsDerivedStatusOptions(): void {
		$stored = null;
		$this->config->method('setUserValue')
			->willReturnCallback(function ($user, $app, $key, $value) use (&$stored) {
				$stored = json_decode($value, true);
			});

		$this->service->setUserFilters('testuser', ['statuses' => ['planned', 'ending_soon', 'ending', 'active', 'bogus']]);

		$this->assertSame(['planned', 'ending_soon', 'ending', 'active'], $stored['statuses']);
	}

	public function testGetUserFiltersKeepsDerivedStatusOptions(): void {
		$this->config->method('getUserValue')
			->willReturn(json_encode(['statuses' => ['ending_soon', 'ending', 'planned', 'bogus']]));

		$this->assertSame(['ending_soon', 'ending', 'planned'], $this->service->getUserFilters('testuser')['statuses']);
	}

	public function testSetUserFiltersKeepsUnlimitedContractType(): void {
		$stored = null;
		$this->config->method('setUserValue')
			->willReturnCallback(function ($user, $app, $key, $value) use (&$stored) {
				$stored = json_decode($value, true);
			});

		$this->service->setUserFilters('testuser', ['contractType' => 'unlimited']);

		$this->assertSame('unlimited', $stored['contractType']);
	}

	public function testGetUserFiltersKeepsUnlimitedContractType(): void {
		$this->config->method('getUserValue')
			->willReturn(json_encode(['contractType' => 'unlimited']));

		$this->assertSame('unlimited', $this->service->getUserFilters('testuser')['contractType']);
	}

	// ========================================
	// Custom Field Active Flag Tests (#368)
	// ========================================

	public function testGetCustomFieldEnabledReturnsStoredTrue(): void {
		$this->config->expects($this->once())
			->method('getAppValue')
			->with(Application::APP_ID, 'custom_field_enabled_1', '')
			->willReturn('1');

		$this->assertTrue($this->service->getCustomFieldEnabled(1));
	}

	public function testGetCustomFieldEnabledReturnsStoredFalse(): void {
		// Explicitly stored "0" wins even if a label exists — an active field may
		// be blank, and a deactivated one may still keep its name.
		$this->config->expects($this->once())
			->method('getAppValue')
			->with(Application::APP_ID, 'custom_field_enabled_2', '')
			->willReturn('0');

		$this->assertFalse($this->service->getCustomFieldEnabled(2));
	}

	public function testGetCustomFieldEnabledFallsBackToLabelWhenNeverSet(): void {
		// Pre-#368 data: no flag stored, derive from "label not empty".
		$this->config->method('getAppValue')
			->willReturnMap([
				[Application::APP_ID, 'custom_field_enabled_3', '', ''],
				[Application::APP_ID, 'custom_field_label_3', '', 'Kostenstelle'],
			]);

		$this->assertTrue($this->service->getCustomFieldEnabled(3));
	}

	public function testGetCustomFieldEnabledFallbackIsFalseForEmptyLabel(): void {
		$this->config->method('getAppValue')
			->willReturnMap([
				[Application::APP_ID, 'custom_field_enabled_1', '', ''],
				[Application::APP_ID, 'custom_field_label_1', '', ''],
			]);

		$this->assertFalse($this->service->getCustomFieldEnabled(1));
	}

	public function testGetCustomFieldEnabledOutOfRange(): void {
		$this->config->expects($this->never())->method('getAppValue');
		$this->assertFalse($this->service->getCustomFieldEnabled(0));
		$this->assertFalse($this->service->getCustomFieldEnabled(4));
	}

	public function testSetCustomFieldEnabledStoresFlag(): void {
		$this->config->expects($this->once())
			->method('setAppValue')
			->with(Application::APP_ID, 'custom_field_enabled_2', '1');

		$this->service->setCustomFieldEnabled(2, true);
	}

	public function testSetCustomFieldEnabledStoresFalse(): void {
		$this->config->expects($this->once())
			->method('setAppValue')
			->with(Application::APP_ID, 'custom_field_enabled_3', '0');

		$this->service->setCustomFieldEnabled(3, false);
	}

	public function testGetCustomFieldLabelsGatesDeactivatedFields(): void {
		// A named-but-deactivated field is gated out of the contract-form labels
		// (empty), while an active named field passes through.
		$this->config->method('getAppValue')
			->willReturnMap([
				[Application::APP_ID, 'custom_field_enabled_1', '', '1'],
				[Application::APP_ID, 'custom_field_label_1', '', 'Vertragsnummer'],
				[Application::APP_ID, 'custom_field_enabled_2', '', '0'],
				[Application::APP_ID, 'custom_field_label_2', '', 'Kostenstelle'],
				[Application::APP_ID, 'custom_field_enabled_3', '', '0'],
				[Application::APP_ID, 'custom_field_label_3', '', ''],
			]);

		$labels = $this->service->getCustomFieldLabels();

		$this->assertSame('Vertragsnummer', $labels['customFieldLabel1']);
		$this->assertSame('', $labels['customFieldLabel2'], 'Deaktiviert -> ausgeblendet');
		$this->assertSame('', $labels['customFieldLabel3']);
	}

	// ========================================
	// Auto-Backup Settings Tests (#296)
	// ========================================

	public function testGetUserBackupEnabledDefaultsFalse(): void {
		$this->config->method('getUserValue')
			->with('u', Application::APP_ID, 'backup_enabled', '0')
			->willReturn('0');

		$this->assertFalse($this->service->getUserBackupEnabled('u'));
	}

	public function testGetUserBackupEnabledTrue(): void {
		$this->config->method('getUserValue')
			->with('u', Application::APP_ID, 'backup_enabled', '0')
			->willReturn('1');

		$this->assertTrue($this->service->getUserBackupEnabled('u'));
	}

	public function testSetUserBackupEnabledStoresFlag(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('u', Application::APP_ID, 'backup_enabled', '1');

		$this->service->setUserBackupEnabled('u', true);
	}

	public function testGetUserBackupFolderDefault(): void {
		$this->config->method('getUserValue')
			->with('u', Application::APP_ID, 'backup_folder', '/VertragsWerk-Backup')
			->willReturn('/VertragsWerk-Backup');

		$this->assertSame('/VertragsWerk-Backup', $this->service->getUserBackupFolder('u'));
	}

	public function testSetUserBackupFolderBlankResetsToDefault(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('u', Application::APP_ID, 'backup_folder', '/VertragsWerk-Backup');

		$this->service->setUserBackupFolder('u', '   ');
	}

	public function testSetUserBackupFolderAddsLeadingSlash(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('u', Application::APP_ID, 'backup_folder', '/Backups/Vertraege');

		$this->service->setUserBackupFolder('u', 'Backups/Vertraege');
	}

	public function testSetUserBackupIntervalRejectsInvalid(): void {
		$this->config->expects($this->never())->method('setUserValue');

		$this->service->setUserBackupInterval('u', 'hourly');
	}

	public function testSetUserBackupIntervalStoresValid(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('u', Application::APP_ID, 'backup_interval', 'monthly');

		$this->service->setUserBackupInterval('u', 'monthly');
	}

	public function testGetUserBackupLastRunReturnsInt(): void {
		$this->config->method('getUserValue')
			->with('u', Application::APP_ID, 'backup_last_run', '0')
			->willReturn('1724000000');

		$this->assertSame(1724000000, $this->service->getUserBackupLastRun('u'));
	}

	public function testGetUsersWithBackupEnabledDelegates(): void {
		$this->config->method('getUsersForUserValue')
			->with(Application::APP_ID, 'backup_enabled', '1')
			->willReturn(['alice', 'bob']);

		$this->assertSame(['alice', 'bob'], $this->service->getUsersWithBackupEnabled());
	}

	// ========================================
	// Calendar feed token Tests (#68)
	// ========================================

	public function testGetCalendarFeedTokenDefaultsEmpty(): void {
		$this->config->method('getUserValue')
			->with('u', Application::APP_ID, 'calendar_feed_token', '')
			->willReturn('');

		$this->assertSame('', $this->service->getCalendarFeedToken('u'));
	}

	public function testSetCalendarFeedTokenStores(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('u', Application::APP_ID, 'calendar_feed_token', 'abc123');

		$this->service->setCalendarFeedToken('u', 'abc123');
	}

	public function testGetUserByCalendarFeedTokenEmptyNeverResolves(): void {
		// An empty token must never hit the lookup — otherwise everyone without a
		// token would match and leak their feed.
		$this->config->expects($this->never())->method('getUsersForUserValue');

		$this->assertNull($this->service->getUserByCalendarFeedToken(''));
	}

	public function testGetUserByCalendarFeedTokenResolvesOwner(): void {
		$this->config->method('getUsersForUserValue')
			->with(Application::APP_ID, 'calendar_feed_token', 'sometoken')
			->willReturn(['alice']);

		$this->assertSame('alice', $this->service->getUserByCalendarFeedToken('sometoken'));
	}

	public function testGetUserByCalendarFeedTokenReturnsNullWhenNoMatch(): void {
		$this->config->method('getUsersForUserValue')->willReturn([]);

		$this->assertNull($this->service->getUserByCalendarFeedToken('unknown'));
	}

	// ----- Fixed backup hour (#399) -----

	public function testBackupHourParsesStoredValue(): void {
		$this->config->method('getUserValue')->willReturnOnConsecutiveCalls('', '7', '0', '24', 'x');

		$this->assertNull($this->service->getUserBackupHour('alice'));
		$this->assertSame(7, $this->service->getUserBackupHour('alice'));
		$this->assertSame(0, $this->service->getUserBackupHour('alice'));
		$this->assertNull($this->service->getUserBackupHour('alice'), 'out of range');
		$this->assertNull($this->service->getUserBackupHour('alice'), 'not a number');
	}

	public function testSetBackupHourStoresIt(): void {
		$this->config->expects($this->once())->method('setUserValue')->with('alice', 'contractmanager', 'backup_hour', '22');

		$this->service->setUserBackupHour('alice', 22);
	}

	public function testSetBackupHourNullClearsIt(): void {
		$this->config->expects($this->once())->method('deleteUserValue')->with('alice', 'contractmanager', 'backup_hour');

		$this->service->setUserBackupHour('alice', null);
	}

	public function testSetBackupHourIgnoresOutOfRange(): void {
		$this->config->expects($this->never())->method('setUserValue');

		$this->service->setUserBackupHour('alice', 24);
		$this->service->setUserBackupHour('alice', -2);
	}

	// ========================================
	// Lead currency
	// ========================================

	public function testGetUserDefaultCurrencyDefaultsToEur(): void {
		$this->config->expects($this->once())
			->method('getUserValue')
			->with('testuser', Application::APP_ID, 'default_currency', 'EUR')
			->willReturn('EUR');

		$this->assertSame('EUR', $this->service->getUserDefaultCurrency('testuser'));
	}

	public function testGetUserDefaultCurrencyReturnsStoredValue(): void {
		$this->config->method('getUserValue')->willReturn('CHF');

		$this->assertSame('CHF', $this->service->getUserDefaultCurrency('testuser'));
	}

	public function testGetUserDefaultCurrencyFallsBackOnUnknownValue(): void {
		$this->config->method('getUserValue')->willReturn('XYZ');

		$this->assertSame('EUR', $this->service->getUserDefaultCurrency('testuser'));
	}

	public function testSetUserDefaultCurrencyStoresAllowedValue(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('testuser', Application::APP_ID, 'default_currency', 'CHF');

		$this->service->setUserDefaultCurrency('testuser', 'CHF');
	}

	public function testSetUserDefaultCurrencyIgnoresUnknownValue(): void {
		$this->config->expects($this->never())->method('setUserValue');

		$this->service->setUserDefaultCurrency('testuser', 'chf');
	}

	private function stubAiConfig(string $provider, string $key, string $url): void {
		$this->stored = [
			'contractmanager/ai_provider' => $provider,
			'contractmanager/ai_api_key' => $key,
			'contractmanager/ai_api_url' => $url,
		];
	}

	public function testUsesCustomAiApiUrlFalseWithoutStoredUrl(): void {
		$this->stubAiConfig('openai_compatible', '', '');
		$this->assertFalse($this->service->usesCustomAiApiUrl());
	}

	public function testUsesCustomAiApiUrlFalseForProviderDefault(): void {
		$this->stubAiConfig('openai_compatible', '', 'https://api.openai.com/v1/');
		$this->assertFalse($this->service->usesCustomAiApiUrl());
	}

	public function testUsesCustomAiApiUrlTrueForOwnServer(): void {
		$this->stubAiConfig('openai_compatible', '', 'http://192.168.10.63:1234/v1');
		$this->assertTrue($this->service->usesCustomAiApiUrl());
	}

	public function testLegacyKeysAreReadUnchanged(): void {
		$this->stored = [
			'contractmanager/ai_provider' => 'claude',
			'contractmanager/ai_api_key' => 'sk-test',
			'contractmanager/ai_api_url' => 'http://192.168.10.63:1234/v1',
			'contractmanager/ai_model' => 'mein-modell',
		];

		$this->assertSame('claude', $this->service->getAiProvider());
		$this->assertSame('sk-test', $this->service->getAiApiKey());
		$this->assertSame('http://192.168.10.63:1234/v1', $this->service->getAiApiUrl());
		$this->assertSame('mein-modell', $this->service->getAiModel());
	}

	public function testSetAiModelIsReadBack(): void {
		$this->stubAiConfig('openai_compatible', '', '');

		$this->service->setAiModel('mein-modell');

		$this->assertSame('mein-modell', $this->service->getAiModel());
	}

	public function testExistingInstallationsStayOnOwnSource(): void {
		$this->stubAiConfig('claude', 'sk-test', '');

		$this->assertSame('own', $this->service->getAiSource());
	}

	public function testDefaultsComeFromTheCore(): void {
		$this->stubAiConfig('openai_compatible', '', '');

		$this->assertSame('https://api.openai.com/v1', $this->service->getAiApiUrl());
		$this->assertSame('gpt-6-luna', $this->service->getAiModel());
	}

	public function testSetAiSourceAcceptsBothAndRejectsUnknown(): void {
		$this->assertTrue($this->service->setAiSource('assistant'));
		$this->assertSame('assistant', $this->service->getAiSource());
		$this->assertTrue($this->service->setAiSource('own'));
		$this->assertFalse($this->service->setAiSource('magic'));
		$this->assertSame('own', $this->service->getAiSource());
		$this->assertSame('own', $this->stored['contractmanager/ai_source']);
	}

	public function testSourceNotAllowedForTheAppIsRejected(): void {
		$onlyOwn = new class implements AiApp {
			public function appId(): string {
				return 'contractmanager';
			}

			public function allowedSources(): array {
				return ['own'];
			}
		};
		$service = new SettingsService($this->config, $this->aiSettings($onlyOwn));

		$this->assertFalse($service->setAiSource('assistant'));
		$this->assertSame('own', $service->getAiSource());
	}

	public function testApiKeyIsStoredSensitive(): void {
		$this->service->setAiApiKey('sk-secret');

		$this->assertTrue($this->sensitive['contractmanager/ai_api_key']);
	}

	public function testSetAiProviderIgnoresUnknownAndClearsWithEmpty(): void {
		$this->service->setAiProvider('claude');
		$this->service->setAiProvider('skynet');
		$this->assertSame('claude', $this->service->getAiProvider());
		$this->service->setAiProvider('');
		$this->assertSame('', $this->service->getAiProvider());
	}

	// AiSettings test in src/utils checks the frontend list against the same file.
	public function testDefaultAiUrlsMatchSharedFixture(): void {
		$fixture = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/ai-default-urls.json'), true);
		$this->assertSame($fixture, AiSettings::DEFAULT_URLS);
	}

	// Der Platzhalter in der Verwaltung (src/utils/aiSettings.ts) prüft gegen dieselbe Datei.
	public function testDefaultAiModelsMatchSharedFixture(): void {
		$fixture = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/ai-default-models.json'), true);
		$this->assertSame($fixture, AiSettings::DEFAULT_MODELS);
		$this->assertSame('claude-sonnet-5-5', $fixture['claude']);
	}
}
