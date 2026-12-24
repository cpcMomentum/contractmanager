<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Controller;

use OCA\ContractManager\Ai\Core\AiClient;
use OCA\ContractManager\Controller\SettingsController;
use OCA\ContractManager\Service\AutoBackupService;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\SettingsService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SettingsControllerTest extends TestCase {

	private IRequest $request;
	private SettingsService $settingsService;
	private PermissionService $permissionService;
	private AutoBackupService $autoBackupService;
	private IUserManager $userManager;
	private IGroupManager $groupManager;
	private IL10N $l;
	private IURLGenerator $urlGenerator;
	private ISecureRandom $secureRandom;
	private LoggerInterface $logger;
	private AiClient $aiClient;
	private SettingsController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->permissionService = $this->createMock(PermissionService::class);
		$this->autoBackupService = $this->createMock(AutoBackupService::class);
		// The schedule itself is covered in AutoBackupServiceTest; here only the
		// wiring counts, so the mock answers like the plain-interval schedule.
		$this->autoBackupService->method('nextScheduledRun')->willReturnCallback(
			static fn (string $uid, string $interval, int $lastRun): int => $lastRun <= 0 ? 0 : $lastRun + AutoBackupService::intervalSeconds($interval)
		);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->l = $this->createMock(IL10N::class);
		$this->l->method('t')->willReturnArgument(0);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->secureRandom = $this->createMock(ISecureRandom::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->aiClient = $this->createMock(AiClient::class);
		$this->aiClient->method('status')->willReturn(['source' => 'own', 'configured' => false, 'assistant' => ['text' => true, 'ocr' => false]]);
		$this->controller = new SettingsController(
			$this->request,
			'admin',
			$this->settingsService,
			$this->permissionService,
			$this->autoBackupService,
			$this->userManager,
			$this->groupManager,
			$this->l,
			$this->urlGenerator,
			$this->secureRandom,
			$this->logger,
			$this->aiClient,
		);
	}

	// ========================================
	// API Key Masking (Issue #126)
	// ========================================

	public function testGetReportsTheBellSwitch(): void {
		$this->settingsService->method('getUserNotificationReminder')->with('admin')->willReturn(true);

		$data = $this->controller->get()->getData();

		$this->assertTrue($data['notificationReminder']);
	}

	public function testUpdateStoresTheBellSwitchAndEchoesIt(): void {
		$this->settingsService->expects($this->once())->method('setUserNotificationReminder')->with('admin', false);
		$this->settingsService->method('getUserNotificationReminder')->willReturn(false);

		$data = $this->controller->update(notificationReminder: false)->getData();

		$this->assertFalse($data['notificationReminder']);
	}

	public function testUpdateHandsEveryPreferenceToTheService(): void {
		$this->settingsService->expects($this->once())->method('setUserEmailReminder')->with('admin', true);
		$this->settingsService->expects($this->once())->method('setUserReminderMode')->with('admin', 'all');
		$this->settingsService->expects($this->once())->method('setUserReminderDays1')->with('admin', 21);
		$this->settingsService->expects($this->once())->method('setUserReminderDays2')->with('admin', null);
		$this->settingsService->expects($this->once())->method('setUserSortBy')->with('admin', 'name');
		$this->settingsService->expects($this->once())->method('setUserSortDirection')->with('admin', 'desc');
		$this->settingsService->expects($this->once())->method('setUserDefaultAmountType')->with('admin', 'brutto');
		$this->settingsService->expects($this->once())->method('setUserDefaultCurrency')->with('admin', 'CHF');
		$this->settingsService->expects($this->once())->method('setUserBackupEnabled')->with('admin', true);
		$this->settingsService->expects($this->once())->method('setUserBackupHour')->with('admin', null);

		$this->controller->update(
			emailReminder: true,
			reminderMode: 'all',
			reminderDays1Personal: 21,
			reminderDays2Personal: 0,
			sortBy: 'name',
			sortDirection: 'desc',
			defaultAmountType: 'brutto',
			defaultCurrency: 'CHF',
			backupEnabled: true,
			backupHour: -1,
		);
	}

	private function anonymousController(): SettingsController {
		return new SettingsController(
			$this->request, null, $this->settingsService, $this->permissionService, $this->autoBackupService,
			$this->userManager, $this->groupManager, $this->l, $this->urlGenerator, $this->secureRandom, $this->logger, $this->aiClient,
		);
	}

	public function testReadingTheSettingsNeedsALogin(): void {
		$this->assertSame(401, $this->anonymousController()->get()->getStatus());
	}

	public function testChangingTheSettingsNeedsALogin(): void {
		$this->settingsService->expects($this->never())->method('setUserNotificationReminder');

		$this->assertSame(401, $this->anonymousController()->update(notificationReminder: true)->getStatus());
	}

	public function testUpdateLeavesTheBellSwitchAloneWhenNotSent(): void {
		$this->settingsService->expects($this->never())->method('setUserNotificationReminder');

		$this->controller->update(emailReminder: true);
	}

	public function testGetAdminReturnsMaskWhenKeyIsSet(): void {
		$this->settingsService->method('getAiApiKey')->willReturn('sk-real-secret-123');

		/** @var JSONResponse $response */
		$response = $this->controller->getAdmin();
		$data = $response->getData();

		$this->assertSame(SettingsService::API_KEY_MASK, $data['aiApiKey']);
		$this->assertStringNotContainsString('sk-real-secret-123', json_encode($data));
	}

	public function testGetAdminReturnsEmptyWhenKeyIsNotSet(): void {
		$this->settingsService->method('getAiApiKey')->willReturn('');

		/** @var JSONResponse $response */
		$response = $this->controller->getAdmin();
		$data = $response->getData();

		$this->assertSame('', $data['aiApiKey']);
	}

	public function testUpdateAdminIgnoresMaskedKey(): void {
		$this->settingsService->expects($this->never())->method('setAiApiKey');

		$this->controller->updateAdmin(aiApiKey: SettingsService::API_KEY_MASK);
	}

	public function testUpdateAdminSavesRealKey(): void {
		$this->settingsService->expects($this->once())
			->method('setAiApiKey')
			->with('sk-new-key-456');

		$this->controller->updateAdmin(aiApiKey: 'sk-new-key-456');
	}

	public function testUpdateAdminIgnoresNullKey(): void {
		$this->settingsService->expects($this->never())->method('setAiApiKey');

		$this->controller->updateAdmin(aiApiKey: null);
	}

	public function testUpdateAdminClearsKeyWhenEmptyString(): void {
		$this->settingsService->expects($this->once())
			->method('setAiApiKey')
			->with('');

		$this->controller->updateAdmin(aiApiKey: '');
	}

	public function testApiKeyMaskConstantIsStable(): void {
		// Pinning the value here so any accidental rename/edit is caught.
		// The frontend echoes this exact string back; changing it silently
		// would break the unchanged-key detection.
		$this->assertSame('••••••••', SettingsService::API_KEY_MASK);
	}

	// ========================================
	// Reminder Link Diagnostics (Issue #194)
	// ========================================

	public function testGetAdminReminderLinkStatusOkWhenHostsMatch(): void {
		$this->settingsService->method('getCliUrl')->willReturn('https://cloud.example.com');
		$this->request->method('getServerHost')->willReturn('cloud.example.com');

		$data = $this->controller->getAdmin()->getData();

		$this->assertSame('ok', $data['reminderLink']['status']);
		$this->assertSame('https://cloud.example.com', $data['reminderLink']['cliUrl']);
		$this->assertSame('cloud.example.com', $data['reminderLink']['accessHost']);
	}

	public function testGetAdminReminderLinkStatusMissingWhenCliUrlEmpty(): void {
		$this->settingsService->method('getCliUrl')->willReturn('');
		$this->request->method('getServerHost')->willReturn('cloud.example.com');

		$data = $this->controller->getAdmin()->getData();

		$this->assertSame('missing', $data['reminderLink']['status']);
		$this->assertSame('', $data['reminderLink']['cliUrl']);
	}

	public function testGetAdminReminderLinkStatusMismatchWhenHostsDiffer(): void {
		$this->settingsService->method('getCliUrl')->willReturn('https://old.example.com');
		$this->request->method('getServerHost')->willReturn('cloud.example.com');

		$data = $this->controller->getAdmin()->getData();

		$this->assertSame('mismatch', $data['reminderLink']['status']);
	}

	public function testGetAdminReminderLinkHostComparisonIsCaseInsensitive(): void {
		$this->settingsService->method('getCliUrl')->willReturn('https://Cloud.Example.COM');
		$this->request->method('getServerHost')->willReturn('cloud.example.com');

		$data = $this->controller->getAdmin()->getData();

		$this->assertSame('ok', $data['reminderLink']['status']);
	}

	public function testGetAdminReminderLinkIgnoresPort(): void {
		$this->settingsService->method('getCliUrl')->willReturn('https://cloud.example.com:8443');
		$this->request->method('getServerHost')->willReturn('cloud.example.com');

		$data = $this->controller->getAdmin()->getData();

		$this->assertSame('ok', $data['reminderLink']['status']);
	}

	// ========================================
	// Custom Field Active Flag (#368)
	// ========================================

	public function testUpdateAdminSavesCustomFieldEnabled(): void {
		$this->settingsService->expects($this->once())
			->method('setCustomFieldEnabled')
			->with(2, false);
		// The label setter must NOT be touched — toggling keeps the name.
		$this->settingsService->expects($this->never())->method('setCustomFieldLabel');

		$this->controller->updateAdmin(customField2Enabled: false);
	}

	public function testUpdateAdminIgnoresNullCustomFieldEnabled(): void {
		$this->settingsService->expects($this->never())->method('setCustomFieldEnabled');

		$this->controller->updateAdmin(customField1Enabled: null);
	}

	public function testGetAdminExposesCustomFieldEnabledFlags(): void {
		$this->settingsService->method('getCustomFieldEnabled')
			->willReturnMap([[1, true], [2, false], [3, true]]);

		$data = $this->controller->getAdmin()->getData();

		$this->assertTrue($data['customField1Enabled']);
		$this->assertFalse($data['customField2Enabled']);
		$this->assertTrue($data['customField3Enabled']);
	}

	// ========================================
	// Calendar feed token (#68)
	// ========================================

	public function testResetCalendarFeedTokenGeneratesAndReturnsUrl(): void {
		$this->secureRandom->method('generate')->willReturn('FRESHTOKEN123');
		$this->settingsService->expects($this->once())
			->method('setCalendarFeedToken')
			->with('admin', 'FRESHTOKEN123');
		$this->urlGenerator->method('linkToRouteAbsolute')
			->with('contractmanager.calendar.feed', ['token' => 'FRESHTOKEN123'])
			->willReturn('https://cloud.example.com/apps/contractmanager/feed/FRESHTOKEN123/contracts.ics');

		$data = $this->controller->resetCalendarFeedToken()->getData();

		$this->assertSame(
			'https://cloud.example.com/apps/contractmanager/feed/FRESHTOKEN123/contracts.ics',
			$data['calendarFeedUrl'],
		);
	}

	public function testGetReturnsEmptyCalendarFeedUrlWhenNoToken(): void {
		$this->settingsService->method('getCalendarFeedToken')->willReturn('');
		// No token -> no URL is built (linkToRouteAbsolute must not be called).
		$this->urlGenerator->expects($this->never())->method('linkToRouteAbsolute');

		$data = $this->controller->get()->getData();

		$this->assertSame('', $data['calendarFeedUrl']);
	}

	// ========================================
	// Backup visibility + manual trigger (#397)
	// ========================================

	public function testGetExposesActualLastRunAndNextRun(): void {
		// Display shows the real last-success time, not the schedule anchor.
		$this->settingsService->method('getUserBackupLastSuccess')->willReturn(1_700_050_000);
		$this->settingsService->method('getUserBackupLastRun')->willReturn(1_700_000_000); // anchor
		$this->settingsService->method('getUserBackupInterval')->willReturn('daily');

		$data = $this->controller->get()->getData();

		$this->assertSame(1_700_050_000, $data['backupLastRun']);
		// next = anchor + one day
		$this->assertSame(1_700_000_000 + 86400, $data['backupNextRun']);
	}

	public function testGetReturnsZeroNextRunWhenNeverRun(): void {
		$this->settingsService->method('getUserBackupLastSuccess')->willReturn(0);
		$this->settingsService->method('getUserBackupLastRun')->willReturn(0);
		$this->settingsService->method('getUserBackupInterval')->willReturn('weekly');

		$data = $this->controller->get()->getData();

		$this->assertSame(0, $data['backupLastRun']);
		$this->assertSame(0, $data['backupNextRun']);
	}

	public function testBackupNowRunsBackupAndReturnsLastAndNextRun(): void {
		$this->settingsService->method('getUserBackupEnabled')->willReturn(true);
		$this->autoBackupService->expects($this->once())
			->method('backupNow')
			->with('admin')
			->willReturn(1_724_000_123);
		$this->settingsService->method('getUserBackupInterval')->willReturn('weekly');
		// After backupNow the anchor equals the run time.
		$this->settingsService->method('getUserBackupLastRun')->willReturn(1_724_000_123);

		$response = $this->controller->backupNow();
		$data = $response->getData();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(1_724_000_123, $data['backupLastRun']);
		$this->assertSame(1_724_000_123 + 604800, $data['backupNextRun']);
	}

	public function testBackupNowReturns400WhenBackupDisabled(): void {
		$this->settingsService->method('getUserBackupEnabled')->willReturn(false);
		// The backup must never run for a disabled user.
		$this->autoBackupService->expects($this->never())->method('backupNow');

		$response = $this->controller->backupNow();

		$this->assertSame(400, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
	}

	public function testBackupNowReturns500OnFailure(): void {
		$this->settingsService->method('getUserBackupEnabled')->willReturn(true);
		$this->autoBackupService->method('backupNow')
			->willThrowException(new \RuntimeException('disk full'));
		// The failure must be logged, otherwise a manual backup failure is
		// invisible to admins beyond the generic error shown to the user.
		$this->logger->expects($this->once())->method('error');

		$response = $this->controller->backupNow();

		$this->assertSame(500, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
	}

	// ========================================
	// Fixed backup hour (#399)
	// ========================================

	public function testGetExposesBackupHour(): void {
		$this->settingsService->method('getUserBackupHour')->willReturn(3);

		$this->assertSame(3, $this->controller->get()->getData()['backupHour']);
	}

	public function testUpdateSetsBackupHour(): void {
		$this->settingsService->expects($this->once())->method('setUserBackupHour')->with('admin', 22);

		$this->controller->update(backupHour: 22);
	}

	public function testUpdateWithMinusOneClearsBackupHour(): void {
		$this->settingsService->expects($this->once())->method('setUserBackupHour')->with('admin', null);

		$this->controller->update(backupHour: -1);
	}

	public function testUpdateWithoutBackupHourLeavesItAlone(): void {
		$this->settingsService->expects($this->never())->method('setUserBackupHour');

		$this->controller->update(backupInterval: 'daily');
	}

	public function testUpdateSetsDefaultCurrency(): void {
		$this->settingsService->expects($this->once())->method('setUserDefaultCurrency')->with('admin', 'CHF');

		$this->controller->update(defaultCurrency: 'CHF');
	}

	public function testUpdateWithoutDefaultCurrencyLeavesItAlone(): void {
		$this->settingsService->expects($this->never())->method('setUserDefaultCurrency');

		$this->controller->update(defaultAmountType: 'brutto');
	}

	public function testUpdateAdminRejectsInvalidAiUrlWithoutSavingAiFields(): void {
		$this->settingsService->method('isValidAiApiUrl')->willReturn(false);
		$this->settingsService->expects($this->never())->method('setAiProvider');
		$this->settingsService->expects($this->never())->method('setAiApiKey');
		$this->settingsService->expects($this->never())->method('setAiApiUrl');
		$this->settingsService->expects($this->never())->method('setAiModel');

		$response = $this->controller->updateAdmin(
			aiProvider: 'openai_compatible',
			aiApiKey: 'sk-x',
			aiApiUrl: 'ftp://example.com',
			aiModel: 'm',
		);

		$this->assertSame(400, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
	}

	public function testUpdateAdminSavesValidAiUrl(): void {
		$this->settingsService->method('isValidAiApiUrl')->willReturn(true);
		$this->settingsService->expects($this->once())->method('setAiApiUrl')->with('http://192.168.10.63:1234/v1');

		$response = $this->controller->updateAdmin(aiApiUrl: 'http://192.168.10.63:1234/v1');

		$this->assertSame(200, $response->getStatus());
	}

	public function testUpdateAdminAcceptsEmptyAiUrlToReset(): void {
		$this->settingsService->method('isValidAiApiUrl')->willReturn(false);
		$this->settingsService->expects($this->once())->method('setAiApiUrl')->with('');

		$response = $this->controller->updateAdmin(aiApiUrl: '');

		$this->assertSame(200, $response->getStatus());
	}

	public function testUpdateAdminTrimsAiUrlBeforeValidating(): void {
		$this->settingsService->expects($this->once())->method('isValidAiApiUrl')->with('http://192.168.10.63:1234/v1')->willReturn(true);
		$this->settingsService->expects($this->once())->method('setAiApiUrl')->with('http://192.168.10.63:1234/v1');

		$response = $this->controller->updateAdmin(aiApiUrl: "  http://192.168.10.63:1234/v1 \n");

		$this->assertSame(200, $response->getStatus());
	}

	public function testGetAdminReturnsSourceAndAssistantStatus(): void {
		$this->settingsService->method('getAiSource')->willReturn('assistant');

		$data = $this->controller->getAdmin()->getData();

		$this->assertSame('assistant', $data['aiSource']);
		$this->assertSame(['text' => true, 'ocr' => false], $data['aiAssistant']);
	}

	public function testUpdateAdminSavesSourceAndReturnsItWithAssistantStatus(): void {
		$this->settingsService->expects($this->once())->method('setAiSource')->with('assistant')->willReturn(true);
		$this->settingsService->method('getAiSource')->willReturn('assistant');

		$response = $this->controller->updateAdmin(aiSource: 'assistant');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('assistant', $response->getData()['aiSource']);
		$this->assertSame(['text' => true, 'ocr' => false], $response->getData()['aiAssistant']);
	}

	public function testUpdateAdminRejectsUnknownSourceWithoutSavingAnything(): void {
		$this->settingsService->expects($this->never())->method('setAiSource');
		$this->settingsService->expects($this->never())->method('setAiProvider');
		$this->settingsService->expects($this->never())->method('setAiModel');

		$response = $this->controller->updateAdmin(aiSource: 'magic', aiProvider: 'claude', aiModel: 'm');

		$this->assertSame(400, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
	}

	public function testUpdateAdminWithoutSourceLeavesItAlone(): void {
		$this->settingsService->expects($this->never())->method('setAiSource');

		$this->controller->updateAdmin(aiModel: 'm');
	}
}
