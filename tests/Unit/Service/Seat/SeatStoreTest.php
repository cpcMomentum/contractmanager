<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Tests\Unit\Service\Seat;

use OCA\ContractManager\Service\Seat\SeatStore;
use OCA\ContractManager\Service\Seat\SeatStoreException;
use OCP\Config\Exceptions\TypeConflictException;
use OCP\Config\IUserConfig;
use PHPUnit\Framework\TestCase;

class SeatStoreTest extends TestCase {
	use InMemoryUserConfig;

	private const BINDING = '3f2b8c1e-6d4a-4b7e-9a10-5c2d8e7f1a93';
	private const JWT = 'aaa.bbb.ccc';

	private function store(string $app = 'contractmanager'): SeatStore {
		return new SeatStore($this->userConfig(), $app);
	}

	public function testASeatRefIsCreatedOnceAsThirtyTwoRandomBytesInHex(): void {
		$store = $this->store();

		$first = $store->ensureSeatRef('anna');
		$second = $store->ensureSeatRef('anna');

		$this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
		$this->assertSame($first, $second);
		$this->assertSame(['anna/contractmanager/seat_ref'], array_keys($this->userValues));
	}

	public function testEveryPersonGetsTheirOwnSeatRef(): void {
		$store = $this->store();

		$this->assertNotSame($store->ensureSeatRef('anna'), $store->ensureSeatRef('ben'));
	}

	public function testValuesLiveUnderTheOwnAppIdNeverUnderWerkwolke(): void {
		$store = $this->store('contractmanager');
		$store->ensureSeatRef('anna');
		$store->setBinding('anna', self::BINDING);
		$store->setToken('anna', self::JWT);
		$store->setAttempt('anna', 100, 'SEAT_ENDED');

		$this->assertSame(
			['anna/contractmanager/seat_ref', 'anna/contractmanager/seat_binding', 'anna/contractmanager/seat_token', 'anna/contractmanager/seat_attempt'],
			array_keys($this->userValues),
		);
	}

	public function testTheOtherAppsValuesAreNotSeen(): void {
		$this->store('worktime')->ensureSeatRef('anna');
		$this->store('worktime')->setToken('anna', self::JWT);

		$this->assertSame('', $this->store('contractmanager')->getSeatRef('anna'));
		$this->assertSame('', $this->store('contractmanager')->getToken('anna'));
	}

	public function testTheCompanyStoreKeysAreNeverTouched(): void {
		$this->userValues['anna/werkwolke/key'] = 'wp_X';
		$this->userValues['anna/werkwolke/token'] = 'x.y.z';
		$store = $this->store();
		$store->ensureSeatRef('anna');
		$store->setToken('anna', self::JWT);
		$store->deleteToken('anna');
		$store->deleteAll('anna');

		$this->assertSame(['anna/werkwolke/key' => 'wp_X', 'anna/werkwolke/token' => 'x.y.z'], $this->userValues);
	}

	public function testEveryValueIsSensitive(): void {
		$store = $this->store();
		$store->ensureSeatRef('anna');
		$store->setBinding('anna', self::BINDING);
		$store->setToken('anna', self::JWT);
		$store->setAttempt('anna', 5, null);

		$this->assertSame(IUserConfig::FLAG_SENSITIVE, $this->userFlags['anna/contractmanager/seat_ref']);
		$this->assertSame(IUserConfig::FLAG_SENSITIVE, $this->userFlags['anna/contractmanager/seat_binding']);
		$this->assertSame(IUserConfig::FLAG_SENSITIVE, $this->userFlags['anna/contractmanager/seat_token']);
		$this->assertSame(IUserConfig::FLAG_SENSITIVE, $this->userFlags['anna/contractmanager/seat_attempt']);
	}

	/** Like Nextcloud: reads come from a cache per request until it is cleared, and a write goes to both. */
	private function cachingConfig(string &$database, ?\Throwable $onWrite = null): IUserConfig {
		$cache = '';
		$config = $this->createMock(IUserConfig::class);
		$config->method('getValueString')->willReturnCallback(function () use (&$cache): string {
			return $cache;
		});
		$config->method('setValueString')->willReturnCallback(function (string $user, string $app, string $key, string $value) use (&$cache, &$database, $onWrite): bool {
			if ($onWrite !== null) {
				throw $onWrite;
			}
			$cache = $database = $value;
			return true;
		});
		$config->method('clearCache')->willReturnCallback(function () use (&$cache, &$database): void {
			$cache = $database;
		});
		return $config;
	}

	public function testTheSeatRefOfAConcurrentWriterWinsWhenTheOwnWriteFails(): void {
		$database = str_repeat('cd', 32);
		$store = new SeatStore($this->cachingConfig($database, new \RuntimeException('unique')), 'contractmanager');

		$this->assertSame(str_repeat('cd', 32), $store->ensureSeatRef('anna'));
	}

	public function testAFailedWriteWithoutAnotherWriterIsPassedOn(): void {
		$database = '';
		$store = new SeatStore($this->cachingConfig($database, new \RuntimeException('database gone')), 'contractmanager');

		$this->expectExceptionMessage('database gone');
		$store->ensureSeatRef('anna');
	}

	public function testReloadingSeesTheSeatRefThatAnotherRequestWroteLater(): void {
		$database = '';
		$store = new SeatStore($this->cachingConfig($database), 'contractmanager');
		$own = $store->ensureSeatRef('anna');
		$database = str_repeat('cd', 32);

		$this->assertSame($own, $store->getSeatRef('anna'));
		$this->assertSame(str_repeat('cd', 32), $store->reloadSeatRef('anna'));
	}

	public function testBindingAndTokenAreStoredReadAndDeleted(): void {
		$store = $this->store();
		$store->setBinding('anna', self::BINDING);
		$store->setToken('anna', self::JWT);

		$this->assertSame(self::BINDING, $store->getBinding('anna'));
		$this->assertSame(self::JWT, $store->getToken('anna'));
		$this->assertSame('', $store->getToken('ben'));

		$store->deleteToken('anna');
		$this->assertSame('', $store->getToken('anna'));
		$this->assertSame(self::BINDING, $store->getBinding('anna'));
	}

	public function testNothingButAUuidIsStoredAsBindingAndNothingButAJwtShapeAsToken(): void {
		$store = $this->store();
		foreach (['', 'abc', '<script>'] as $bad) {
			try {
				$store->setBinding('anna', $bad);
				$this->fail('Ausnahme erwartet');
			} catch (\InvalidArgumentException) {
				$this->addToAssertionCount(1);
			}
		}
		foreach (['', 'abc', 'a.b', 'a.b.c d'] as $bad) {
			try {
				$store->setToken('anna', $bad);
				$this->fail('Ausnahme erwartet');
			} catch (\InvalidArgumentException) {
				$this->addToAssertionCount(1);
			}
		}
	}

	public function testDeletingTheSeatDropsEveryValue(): void {
		$store = $this->store();
		$store->ensureSeatRef('anna');
		$store->setBinding('anna', self::BINDING);
		$store->setToken('anna', self::JWT);
		$store->setAttempt('anna', 100, 'SEAT_MOVED');

		$store->deleteAll('anna');

		$this->assertSame([], $this->userValues);
	}

	public function testTheLastAttemptIsRememberedWithItsCode(): void {
		$store = $this->store();
		$this->assertNull($store->getAttempt('anna'));

		$store->setAttempt('anna', 1000, 'SEAT_EMPTY');
		$this->assertSame(['at' => 1000, 'code' => 'SEAT_EMPTY'], $store->getAttempt('anna'));

		$store->setAttempt('anna', 2000, null);
		$this->assertSame(['at' => 2000, 'code' => null], $store->getAttempt('anna'));
	}

	/** @return array<string, array{string, string}> */
	public static function unknownValues(): array {
		return [
			'seat_ref not hex' => ['seat_ref', 'v2:abc'],
			'seat_ref wrong length' => ['seat_ref', 'abcd'],
			'seat_binding not a uuid' => ['seat_binding', 'v2:xyz'],
			'seat_token not a jwt' => ['seat_token', '{"v":2}'],
			'seat_attempt garbled' => ['seat_attempt', 'kaputt'],
			'seat_attempt without at' => ['seat_attempt', '{"code":"X"}'],
			'seat_attempt at as text' => ['seat_attempt', '{"at":"x","code":null}'],
			'seat_attempt without code' => ['seat_attempt', '{"at":5}'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('unknownValues')]
	public function testAValueInAnUnknownFormatIsReportedAndNeverOverwritten(string $key, string $value): void {
		$this->userValues["anna/contractmanager/$key"] = $value;
		$store = $this->store();

		$this->assertTrue($store->hasUnknownFormat('anna'));
		try {
			match ($key) {
				'seat_ref' => $store->ensureSeatRef('anna'),
				'seat_binding' => $store->setBinding('anna', self::BINDING),
				'seat_token' => $store->setToken('anna', self::JWT),
				'seat_attempt' => $store->setAttempt('anna', 1, null),
			};
			$this->fail('Ausnahme erwartet');
		} catch (SeatStoreException) {
			$this->addToAssertionCount(1);
		}
		$this->assertSame($value, $this->userValues["anna/contractmanager/$key"]);
	}

	public function testResettingAPersonRemovesUnknownValuesToo(): void {
		$this->userValues['anna/contractmanager/seat_ref'] = 'v2:abc';
		$store = $this->store();

		$store->deleteAll('anna');

		$this->assertFalse($store->hasUnknownFormat('anna'));
		$this->assertSame([], $this->userValues);
	}

	public function testKnownValuesAreNotUnknown(): void {
		$store = $this->store();
		$store->ensureSeatRef('anna');
		$store->setBinding('anna', self::BINDING);
		$store->setToken('anna', self::JWT);
		$store->setAttempt('anna', 1, 'SEAT_EMPTY');

		$this->assertFalse($store->hasUnknownFormat('anna'));
		$this->assertFalse($store->hasUnknownFormat('ben'));
	}

	public function testAnEmptyUserIdIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->store()->ensureSeatRef('');
	}

	public function testValuesAreReadAndWrittenNotLazy(): void {
		$config = $this->createMock(IUserConfig::class);
		$config->expects($this->atLeastOnce())->method('getValueString')->with('anna', 'contractmanager', 'seat_binding', '', false)->willReturn('');
		$config->expects($this->once())->method('setValueString')->with('anna', 'contractmanager', 'seat_binding', self::BINDING, false, IUserConfig::FLAG_SENSITIVE);

		(new SeatStore($config, 'contractmanager'))->setBinding('anna', self::BINDING);
	}

	public function testAValueOfAnotherTypeIsAnUnknownFormatAndIsNeverOverwritten(): void {
		$config = $this->createMock(IUserConfig::class);
		$config->method('getValueString')->willThrowException(new TypeConflictException('int'));
		$config->expects($this->never())->method('setValueString');
		$store = new SeatStore($config, 'contractmanager');

		$this->assertTrue($store->hasUnknownFormat('anna'));
		$this->expectException(SeatStoreException::class);
		$store->setBinding('anna', self::BINDING);
	}
}
