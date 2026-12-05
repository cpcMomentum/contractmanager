<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\ResponsibilityService;
use OCP\IConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

class PermissionServiceGroupTest extends TestCase {

	private bool $responsible = false;
	private PermissionService $service;

	protected function setUp(): void {
		parent::setUp();
		$responsibility = $this->createMock(ResponsibilityService::class);
		$responsibility->method('isResponsible')->willReturnCallback(fn (): bool => $this->responsible);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$this->service = new PermissionService($this->createMock(IConfig::class), $groups, $responsibility);
	}

	private function privateContract(): Contract {
		$contract = new Contract();
		$contract->setCreatedBy('carla');
		$contract->setIsPrivate(1);
		$contract->setResponsibleGroup('finance');
		return $contract;
	}

	public function testResponsibleMemberSeesAPrivateContract(): void {
		$this->responsible = true;

		$this->assertTrue($this->service->canUserSeeContract($this->privateContract(), 'anna'));
	}

	public function testNonResponsibleUserDoesNotSeeAPrivateContract(): void {
		$this->assertFalse($this->service->canUserSeeContract($this->privateContract(), 'anna'));
		$this->assertTrue($this->service->canUserSeeContract($this->privateContract(), 'carla'));
		$this->assertTrue($this->service->canUserSeeContract($this->privateContract(), 'admin'));
	}

	public function testPublicContractsAreVisibleToEveryone(): void {
		$contract = $this->privateContract();
		$contract->setIsPrivate(0);

		$this->assertTrue($this->service->canUserSeeContract($contract, 'anna'));
	}
}
