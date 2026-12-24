<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Exception\WerkPlusApiException;
use OCA\ContractManager\Notification\NotificationService;
use OCA\ContractManager\Service\EntitlementService;
use OCA\ContractManager\Service\MobileAccess;
use OCA\ContractManager\Service\Seat\MobileStatusResolver;
use OCA\ContractManager\Service\Seat\SeatClient;
use OCA\ContractManager\Service\Seat\SeatService;
use OCA\ContractManager\Service\Seat\SeatStore;
use OCA\ContractManager\Service\TrialNoticeService;
use OCA\ContractManager\Service\WerkPlusClient;
use OCA\ContractManager\Service\WerkPlusEndNoticeService;
use OCA\ContractManager\Service\WerkwolkeStore;
use OCA\ContractManager\Tests\Unit\Service\Seat\InMemoryUserConfig;
use OCA\ContractManager\Tests\Unit\Service\Seat\SeatTokenFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\Exceptions\TypeConflictException;
use OCP\Config\IUserConfig;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/** The gate on the data routes, with the real licence and seat services and real signatures. */
class MobileAccessTest extends TestCase {
	use SeatTokenFactory;
	use InMemoryUserConfig;

	private const DAY = 86400;

	private int $now = self::NOW;
	/** @var array<string, string> */
	private array $appValues = [];
	private SeatClient&MockObject $client;
	private WerkPlusClient&MockObject $company;
	private ?IUserConfig $brokenConfig = null;

	protected function setUp(): void {
		$this->client = $this->createMock(SeatClient::class);
		$this->company = $this->createMock(WerkPlusClient::class);
		$this->company->expects($this->never())->method($this->anything());
	}

	private function time(): ITimeFactory {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->now);
		return $time;
	}

	private function seats(): SeatService {
		return new SeatService(
			new SeatStore($this->brokenConfig ?? $this->userConfig(), 'contractmanager'),
			$this->client,
			$this->seatVerifier(),
			new MobileStatusResolver(),
			$this->time(),
			$this->createMock(LoggerInterface::class),
			static fn (): string => self::UUID,
			'contractmanager',
		);
	}

	private function licence(): EntitlementService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => $this->appValues["$app/$key"] ?? $default);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn(self::INSTANCE_ID);
		$store = new WerkwolkeStore($appConfig);
		$notifications = $this->createMock(NotificationService::class);
		$logger = $this->createMock(LoggerInterface::class);
		return new EntitlementService(
			$appConfig, $config, $store, $this->time(), $this->company, $this->verifier(),
			$this->createMock(IAppManager::class), $logger,
			new TrialNoticeService($store, $notifications, $this->time()),
			new WerkPlusEndNoticeService($appConfig, $store, $this->verifier(), $notifications, $this->time(), $logger),
		);
	}

	private function isOpen(string $user = 'anna'): bool {
		return (new MobileAccess($this->licence(), $this->seats(), $this->time(), $this->createMock(LoggerInterface::class)))->isOpenFor($user);
	}

	/** @param array<string, mixed> $overrides */
	private function giveSeatToken(array $overrides = [], string $user = 'anna'): void {
		$this->userValues["$user/contractmanager/seat_ref"] = str_repeat('a', 64);
		$this->userValues["$user/contractmanager/seat_binding"] = self::BINDING;
		$this->userValues["$user/contractmanager/seat_token"] = $this->seatJwt($overrides);
	}

	/** @param array<string, mixed> $overrides */
	private function giveCompanyToken(array $overrides = []): void {
		$this->appValues['werkwolke/key'] = 'wp_TEST';
		$this->appValues['werkwolke/token'] = $this->token($this->claims($overrides));
	}

	private function backendSays(string $code): void {
		$this->client = $this->createMock(SeatClient::class);
		$this->client->method('seatToken')->willThrowException(new WerkPlusApiException($code));
	}

	public function testWithoutLicenceAndSeatItIsClosed(): void {
		$this->assertFalse($this->isOpen());
	}

	public function testAskingOnlyForTheBindingNeverOpens(): void {
		$this->client->method('binding')->willReturn(self::BINDING);
		$this->seats()->binding('anna');

		$this->assertSame('unreachable', $this->seats()->status('anna', $this->licence()->mobileBasis(), false)['state']);
		$this->assertFalse($this->isOpen());
	}

	public function testAnEndedSeatStaysClosedWhenTheBackendFailsAfterwards(): void {
		$this->giveSeatToken();
		$this->assertTrue($this->isOpen());

		$this->backendSays('SEAT_ENDED');
		$this->seats()->refresh('anna');
		$this->assertFalse($this->isOpen());

		$this->backendSays('STORE_UNAVAILABLE');
		$this->seats()->refresh('anna');
		$this->assertFalse($this->isOpen());
	}

	public function testAnEndedSeatStaysClosedWhenOnlyTheBindingIsAskedForAgain(): void {
		$this->giveSeatToken();
		$this->backendSays('SEAT_ENDED');
		$this->seats()->refresh('anna');
		$this->client->method('binding')->willReturn(self::BINDING);

		$this->seats()->binding('anna');

		$this->assertFalse($this->isOpen());
	}

	public function testAValidSeatStaysOpenWhileTheBackendIsUnreachable(): void {
		$this->giveSeatToken();
		$this->backendSays(SeatClient::UNREACHABLE);
		$this->seats()->refresh('anna');

		$this->assertTrue($this->isOpen());
	}

	public function testAnExpiredSeatTokenOpensForSevenDaysAfterItsGraceAndNoLonger(): void {
		$this->giveSeatToken(['exp' => self::NOW + 7 * self::DAY, 'seatGraceUntil' => self::NOW + 10 * self::DAY]);

		$this->now = self::NOW + 17 * self::DAY;
		$this->assertTrue($this->isOpen());
		$this->now = self::NOW + 17 * self::DAY + 1;
		$this->assertFalse($this->isOpen());
	}

	public function testTheDataGateNeverCallsTheBackend(): void {
		$this->client->expects($this->never())->method($this->anything());
		$this->giveSeatToken();
		$this->now = self::NOW + 12 * self::DAY;

		$this->assertTrue($this->isOpen());
	}

	public function testTheCompanyLicenceOpensForPeopleWithoutASeat(): void {
		$this->giveCompanyToken();

		$this->assertTrue($this->isOpen());
	}

	public function testTheRunningTrialOpensForPeopleWithoutASeatAndEndsWithoutGrace(): void {
		$end = self::NOW + 30 * self::DAY;
		$this->giveCompanyToken(['trial' => true, 'exp' => $end, 'graceUntil' => $end, 'licenseValidUntil' => $end]);

		$this->assertTrue($this->isOpen());
		$this->now = $end;
		$this->assertFalse($this->isOpen());
	}

	public function testACompanyTokenThatCouldNotBeRenewedOpensForSevenDaysAfterItsGrace(): void {
		$this->giveCompanyToken(['licenseValidUntil' => self::NOW + 365 * self::DAY]);

		$this->now = self::NOW + 51 * self::DAY;
		$this->assertTrue($this->isOpen());
		$this->now = self::NOW + 51 * self::DAY + 1;
		$this->assertFalse($this->isOpen());
	}

	public function testAfterTheEndOfTheTrialTheBindingDoesNotReopen(): void {
		$end = self::NOW + 30 * self::DAY;
		$this->giveCompanyToken(['trial' => true, 'exp' => $end, 'graceUntil' => $end, 'licenseValidUntil' => $end]);
		$this->userValues['anna/contractmanager/seat_binding'] = self::BINDING;

		$this->now = $end + self::DAY;

		$this->assertFalse($this->isOpen());
	}

	public function testAfterTheEndOfACompanyLicenceTheBindingDoesNotReopen(): void {
		$this->giveCompanyToken(['licenseValidUntil' => self::NOW + 365 * self::DAY]);
		$this->userValues['anna/contractmanager/seat_binding'] = self::BINDING;
		$this->now = self::NOW + 45 * self::DAY;
		$this->assertTrue($this->isOpen());

		$this->appValues['contractmanager/werkplus_last_error'] = json_encode(['code' => 'KEY_UNKNOWN', 'serverMessage' => '', 'at' => $this->now - 60]);

		$this->assertFalse($this->isOpen());
	}

	public function testDuringAnOutageTheLaterOfBothTokensCounts(): void {
		$this->giveSeatToken();
		$this->giveCompanyToken(['licenseValidUntil' => self::NOW + 365 * self::DAY]);

		$this->now = self::NOW + 46 * self::DAY;

		$this->assertTrue($this->isOpen());
	}

	public function testAProgrammingErrorDoesNotOpenTheData(): void {
		$this->brokenConfig = $this->createMock(IUserConfig::class);
		$this->brokenConfig->method('getValueString')->willThrowException(new \TypeError('bug'));

		$this->expectException(\TypeError::class);
		$this->isOpen();
	}

	public function testACompanyTokenThatCannotBeVerifiedDoesNotOpen(): void {
		$this->appValues['werkwolke/key'] = 'wp_TEST';
		$this->appValues['werkwolke/token'] = $this->token($this->claims(), [], self::foreignKey()['private']);

		$this->assertFalse($this->isOpen());
	}

	/** @return array<string, array{array<string, mixed>}> */
	public static function foreignSeats(): array {
		return [
			'worktime' => [['app' => 'worktime', 'features' => ['wt_mobile']]],
			'projektwerk' => [['app' => 'projektwerk', 'features' => ['pw_mobile']]],
			'another person' => [['seat' => 'c7e15a20-3b8d-4f96-9a41-5e0d7b2c8f63']],
			'another instance' => [['sub' => '62536685-aff2-57b3-b406-0cdac03ffb2b']],
		];
	}

	/** @param array<string, mixed> $claims */
	#[DataProvider('foreignSeats')]
	public function testASeatTokenOfAnotherAppPersonOrInstanceDoesNotOpen(array $claims): void {
		$this->giveSeatToken($claims);

		$this->assertFalse($this->isOpen());
	}

	public function testTheSeatOfOnePersonDoesNotOpenForAnother(): void {
		$this->giveSeatToken();

		$this->assertTrue($this->isOpen('anna'));
		$this->assertFalse($this->isOpen('ben'));
	}

	public function testACompanyTokenStoredAsSeatTokenDoesNotOpen(): void {
		$this->giveSeatToken();
		$this->userValues['anna/contractmanager/seat_token'] = $this->token($this->claims());

		$this->assertFalse($this->isOpen());
	}

	public function testASeatTokenStoredAsCompanyTokenDoesNotOpen(): void {
		$this->giveCompanyToken();
		$this->appValues['werkwolke/token'] = $this->seatJwt();

		$this->assertFalse($this->isOpen());
	}

	/** @return array<string, array{string, string}> */
	public static function unknownFormats(): array {
		return ['token' => ['seat_token', '{"v":2}'], 'binding' => ['seat_binding', 'v2:x'], 'attempt' => ['seat_attempt', 'kaputt']];
	}

	#[DataProvider('unknownFormats')]
	public function testAValueInAnUnknownFormatCountsAsAMissingToken(string $key, string $value): void {
		$this->giveSeatToken();
		$this->userValues["anna/contractmanager/$key"] = $value;

		$this->assertFalse($this->isOpen());
		$this->assertSame($value, $this->userValues["anna/contractmanager/$key"]);
	}

	public function testAValueStoredWithAnotherTypeCountsAsAnUnknownFormat(): void {
		$this->brokenConfig = $this->createMock(IUserConfig::class);
		$this->brokenConfig->method('getValueString')->willThrowException(new TypeConflictException('int'));

		$this->assertFalse($this->isOpen());
	}

	public function testWhenItsOwnStorageCannotBeReadItStaysOpen(): void {
		$this->brokenConfig = $this->createMock(IUserConfig::class);
		$this->brokenConfig->method('getValueString')->willThrowException(new \RuntimeException('db weg'));

		$this->assertTrue($this->isOpen());
	}
}
