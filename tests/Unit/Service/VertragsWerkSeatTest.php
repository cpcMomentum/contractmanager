<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Service\EntitlementService;
use OCA\ContractManager\Service\VertragsWerkSeat;
use OCA\ContractManager\Service\Seat\CompanyBasis;
use OCA\ContractManager\Service\Seat\SeatService;
use OCA\ContractManager\Tests\Unit\Service\Seat\InMemoryUserConfig;
use OCA\ContractManager\Tests\Unit\Service\Seat\SeatTokenFactory;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class VertragsWerkSeatTest extends TestCase {
	use SeatTokenFactory;
	use InMemoryUserConfig;

	private function service(?array &$captured = null): SeatService {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(fn (string $key, string $default = '') => $key === 'instanceid' ? self::INSTANCE_ID : $default);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn('{"binding":"' . self::BINDING . '"}');
		$http = $this->createMock(IClient::class);
		$http->method('post')->willReturnCallback(function (string $uri, array $options) use ($response, &$captured): IResponse {
			$captured = ['uri' => $uri, 'json' => $options['json']];
			return $response;
		});
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($http);

		$services = [
			IUserConfig::class => $this->userConfig(),
			IClientService::class => $clients,
			ITimeFactory::class => $time,
			LoggerInterface::class => $this->createMock(LoggerInterface::class),
			IConfig::class => $config,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id) => $services[$id] ?? throw new \LogicException("unexpected $id"));

		return VertragsWerkSeat::create($container, [self::TEST_KID => self::testKey()['public']]);
	}

	private function ownUuid(): string {
		return EntitlementService::deriveInstanceUuid(self::INSTANCE_ID);
	}

	/** @param array<string, mixed> $claims */
	private function storeAs(string $user, array $claims): void {
		$this->userValues["$user/contractmanager/seat_token"] = $this->token($claims);
	}

	public function testTheSeatIsBuiltForVertragswerkUnderItsOwnAppIdWithItsInstance(): void {
		$service = $this->service($captured);

		$this->assertSame(self::BINDING, $service->binding('anna'));
		$this->assertSame('https://api.werkwolke.de/store/seats', $captured['uri']);
		$this->assertSame('contractmanager', $captured['json']['app']);
		$this->assertSame($this->ownUuid(), $captured['json']['instanceUuid']);
		$this->assertSame(['anna/contractmanager/seat_ref', 'anna/contractmanager/seat_binding'], array_keys($this->userValues));
	}

	public function testItNeverTouchesTheCompanyLicenceStorage(): void {
		$service = $this->service();
		$service->binding('anna');

		foreach (array_keys($this->userValues) as $path) {
			$this->assertStringStartsWith('anna/contractmanager/', $path);
		}
	}

	public function testItAcceptsAVertragswerkTokenWithItsOwnFlag(): void {
		$service = $this->service();
		$service->binding('anna');
		$this->storeAs('anna', $this->seatClaims(['sub' => $this->ownUuid()]));

		$mobile = $service->status('anna', CompanyBasis::none(), false);

		$this->assertSame('store', $mobile['state']);
		$this->assertTrue($mobile['access']);
	}

	/** @return array<string, array{string}> */
	public static function otherApps(): array {
		return [
			'worktime, store' => ['store-token-payload.json'],
			'worktime, existing' => ['store-token-payload-existing.json'],
			'projektwerk' => ['store-token-payload-projektwerk.json'],
		];
	}

	#[DataProvider('otherApps')]
	public function testAGenuineTokenOfAnotherAppInOwnStorageDoesNotOpenVertragswerk(string $fixture): void {
		$claims = json_decode((string)file_get_contents(__DIR__ . '/Seat/fixtures/' . $fixture), true, 512, JSON_THROW_ON_ERROR);
		$claims['sub'] = $this->ownUuid();
		$service = $this->service();
		$service->binding('anna');
		$this->userValues['anna/contractmanager/seat_binding'] = $claims['seat'];
		$this->storeAs('anna', $claims);

		$mobile = $service->status('anna', CompanyBasis::none(), false);

		$this->assertFalse($mobile['access']);
		$this->assertSame('unreachable', $mobile['state']);
		$this->assertFalse($mobile['canPurchase']);
	}

	public function testATokenWithTheOtherAppsFlagOrBothFlagsDoesNotOpenVertragswerk(): void {
		$service = $this->service();
		$service->binding('anna');

		foreach ([['wt_mobile'], ['vw_mobile', 'wt_mobile']] as $features) {
			$this->storeAs('anna', $this->seatClaims(['sub' => $this->ownUuid(), 'features' => $features]));
			$this->assertFalse($service->status('anna', CompanyBasis::none(), false)['access'], implode(',', $features));
		}
	}

	public function testExistingUsersDoNotExistInVertragswerk(): void {
		$service = $this->service();
		$service->binding('anna');
		$this->storeAs('anna', $this->seatClaims(['sub' => $this->ownUuid(), 'state' => 'existing']));

		$mobile = $service->status('anna', CompanyBasis::none(), false);

		$this->assertFalse($mobile['access']);
		$this->assertNotSame('existing', $mobile['state']);
	}

	// Ein Platz schaltet im Browser und im MCP nie etwas frei: nur diese Dateien kennen den Platz.
	public function testOnlyTheMobileApiTheCommandAndTheWiringKnowTheSeat(): void {
		$root = dirname(__DIR__, 3);
		$found = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			$path = substr($file->getPathname(), strlen($root) + 1);
			if (!str_ends_with($path, '.php') || str_starts_with($path, 'lib/Service/Seat/')) {
				continue;
			}
			$source = (string)file_get_contents($file->getPathname());
			// Die Firmenlizenz liefert nur ihren Beitrag (CompanyBasis); den Platz selbst liest sie nie.
			if ($path === 'lib/Service/EntitlementService.php') {
				$source = str_replace('Service\\Seat\\CompanyBasis', '', $source);
			}
			if (preg_match('/Service\\\\Seat\\\\|VertragsWerkSeat|MobileAccess\b|vw_mobile/', $source) === 1) {
				$found[] = $path;
			}
		}
		sort($found);

		$this->assertSame([
			'lib/AppInfo/Application.php',
			'lib/Command/SeatReset.php',
			'lib/Controller/ApiV1Controller.php',
			'lib/Controller/MobileLicenseController.php',
			'lib/Service/MobileAccess.php',
			'lib/Service/VertragsWerkSeat.php',
		], $found);
	}

	public function testTheMobileFlagIsNotOneOfTheBrowserFlags(): void {
		$this->assertNotContains(VertragsWerkSeat::MOBILE_FLAG, \OCA\ContractManager\Service\EntitlementService::FLAGS);
	}
}
