<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Db\ContractMapper;
use OCA\ContractManager\Db\ReminderOptOutMapper;
use OCA\ContractManager\Notification\NotificationService;
use OCA\ContractManager\Service\ContractService;
use OCA\ContractManager\Service\EntitlementService;
use OCA\ContractManager\Service\ForbiddenException;
use OCA\ContractManager\Service\GroupResponsibleNotLicensedException;
use OCA\ContractManager\Service\ResponsibilityService;
use OCA\ContractManager\Service\ValidationException;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

/** Gate matrix for vw_group_responsible on a real ResponsibilityService. */
class ContractServiceGroupTest extends TestCase {

	private bool $flag = false;
	private ContractMapper $mapper;
	private NotificationService $notifications;
	private ContractService $service;
	private ?Contract $stored = null;

	protected function setUp(): void {
		parent::setUp();
		$entitlement = $this->createMock(EntitlementService::class);
		$entitlement->method('hasFeature')->willReturnCallback(fn (): bool => $this->flag);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('groupExists')->willReturnCallback(fn (string $gid): bool => in_array($gid, ['finance', 'sales'], true));
		$groupManager->method('isInGroup')->willReturnCallback(fn (string $uid, string $gid): bool => $gid === 'finance' && $uid === 'anna');
		$groupManager->method('get')->willReturnCallback(function (string $gid): ?IGroup {
			if ($gid !== 'finance') {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('anna');
			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn([$user]);
			return $group;
		});
		$groupManager->method('getUserGroupIds')->willReturn(['finance']);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($this->createMock(IUser::class));

		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l);

		$responsibility = new ResponsibilityService($entitlement, $groupManager, $userManager, $factory);

		$this->mapper = $this->createMock(ContractMapper::class);
		$this->mapper->method('insert')->willReturnArgument(0);
		$this->mapper->method('update')->willReturnArgument(0);
		$this->mapper->method('find')->willReturnCallback(fn (): Contract => $this->stored);
		$this->notifications = $this->createMock(NotificationService::class);
		$this->service = new ContractService($this->mapper, $this->createMock(ReminderOptOutMapper::class), $factory, $this->notifications, $responsibility, $this->createMock(\OCA\ContractManager\Service\ContractAccessService::class));
	}

	private function stored(?string $user, ?string $group): void {
		$contract = new Contract();
		$contract->setId(5);
		$contract->setName('Alt');
		$contract->setVendor('V');
		$contract->setCreatedBy('carla');
		$contract->setResponsibleUser($user);
		$contract->setResponsibleGroup($group);
		$this->stored = $contract;
	}

	private function create(?string $user, ?string $group): Contract {
		return $this->service->create(
			'N', 'V', '2026-01-01', null, 'fixed', 'carla', null, null, null, null, null, null, null, null, true, null, null,
			false, null, null, null, 'netto', null, null, $user, 'normal', null, $group,
		);
	}

	private function update(?string $user, ?string $group): Contract {
		return $this->service->update(
			5, 'N', 'V', '2026-01-01', null, 'fixed', null, null, null, null, null, null, null, null, null, true, null, null,
			null, null, null, null, 'netto', null, null, $user, 'normal', null, $group,
		);
	}

	public function testCreateWithGroupAndFlagStoresGroup(): void {
		$this->flag = true;

		$contract = $this->create(null, 'finance');

		$this->assertSame('finance', $contract->getResponsibleGroup());
		$this->assertNull($contract->getResponsibleUser());
	}

	public function testCreateWithGroupWithoutFlagIsRefused(): void {
		$this->mapper->expects($this->never())->method('insert');

		$this->expectException(GroupResponsibleNotLicensedException::class);
		$this->create(null, 'finance');
	}

	public function testCreateWithUnknownGroupIsAValidationError(): void {
		$this->flag = true;

		$this->expectException(ValidationException::class);
		$this->create(null, 'nope');
	}

	public function testCreateWithPersonStoresNoGroup(): void {
		$this->flag = true;

		$contract = $this->create('dora', 'finance');

		$this->assertSame('dora', $contract->getResponsibleUser());
		$this->assertNull($contract->getResponsibleGroup());
	}

	public function testCreateWithoutGroupWorksWithoutFlag(): void {
		$contract = $this->create('dora', null);

		$this->assertSame('dora', $contract->getResponsibleUser());
		$this->assertNull($contract->getResponsibleGroup());
		$this->assertNull($this->create(null, null)->getResponsibleGroup());
	}

	public function testUpdateEmptyToGroupWithoutFlagIsRefused(): void {
		$this->stored(null, null);

		$this->mapper->expects($this->never())->method('update');
		$this->expectException(GroupResponsibleNotLicensedException::class);
		$this->update(null, 'finance');
	}

	public function testUpdatePersonToGroupWithoutFlagIsRefused(): void {
		$this->stored('dora', null);

		$this->expectException(GroupResponsibleNotLicensedException::class);
		$this->update(null, 'finance');
	}

	public function testUpdateGroupToOtherGroupWithoutFlagIsRefused(): void {
		$this->stored(null, 'finance');

		$this->expectException(GroupResponsibleNotLicensedException::class);
		$this->update(null, 'sales');
	}

	public function testUpdateKeepingTheSameGroupWorksWithoutFlag(): void {
		$this->stored(null, 'finance');

		$this->assertSame('finance', $this->update(null, 'finance')->getResponsibleGroup());
	}

	public function testUpdateClearingTheGroupWorksWithoutFlag(): void {
		$this->stored(null, 'finance');

		$contract = $this->update(null, null);

		$this->assertNull($contract->getResponsibleGroup());
		$this->assertNull($contract->getResponsibleUser());
	}

	public function testUpdateReplacingTheGroupByAPersonWorksWithoutFlag(): void {
		$this->stored(null, 'finance');

		$contract = $this->update('dora', null);

		$this->assertSame('dora', $contract->getResponsibleUser());
		$this->assertNull($contract->getResponsibleGroup());
	}

	public function testUpdatePersonWinsWhenBothArrive(): void {
		$this->stored(null, 'finance');

		$contract = $this->update('dora', 'finance');

		$this->assertSame('dora', $contract->getResponsibleUser());
		$this->assertNull($contract->getResponsibleGroup());
	}

	public function testUpdateToOtherGroupWithFlagWorks(): void {
		$this->flag = true;
		$this->stored(null, 'finance');

		$this->assertSame('sales', $this->update(null, 'sales')->getResponsibleGroup());
	}

	public function testUpdateToUnknownGroupWithFlagIsAValidationError(): void {
		$this->flag = true;
		$this->stored(null, null);

		$this->expectException(ValidationException::class);
		$this->update(null, 'nope');
	}

	public function testUpdateGroupToPersonThenGroupAgainNeedsTheFlag(): void {
		$this->stored(null, 'finance');
		$this->update('dora', null);

		$this->expectException(GroupResponsibleNotLicensedException::class);
		$this->update(null, 'finance');
	}

	public function testGroupMemberSeesPrivateContractOnlyWithFlag(): void {
		$contract = new Contract();
		$contract->setCreatedBy('carla');
		$contract->setIsPrivate(1);
		$contract->setResponsibleGroup('finance');

		$this->flag = true;
		$this->service->checkReadAccess($contract, 'anna', false);

		$this->flag = false;
		$this->expectException(ForbiddenException::class);
		$this->service->checkReadAccess($contract, 'anna', false);
	}

	public function testGroupMemberMayRestoreOnlyWithFlag(): void {
		$contract = new Contract();
		$contract->setCreatedBy('carla');
		$contract->setIsPrivate(1);
		$contract->setResponsibleGroup('finance');

		$this->flag = true;
		$this->service->checkRestoreAccess($contract, 'anna', false, false);

		$this->flag = false;
		$this->expectException(ForbiddenException::class);
		$this->service->checkRestoreAccess($contract, 'anna', false, false);
	}

	public function testListsPassTheCallersGroupsToTheMapperOnlyWithFlag(): void {
		$seen = [];
		$this->mapper->method('findAllVisible')->willReturnCallback(function (string $u, bool $a, array $groups) use (&$seen): array {
			$seen[] = $groups;
			return [];
		});

		$this->flag = true;
		$this->service->findAllVisible('anna', false);
		$this->flag = false;
		$this->service->findAllVisible('anna', false);

		$this->assertSame([['finance'], []], $seen);
	}

	public function testTrashingNotifiesEveryGroupMemberExceptTheDeleter(): void {
		$this->flag = true;
		$this->stored(null, 'finance');
		$notified = [];
		$this->notifications->method('notifyOwnerAboutTrashedContract')->willReturnCallback(function (Contract $c, string $by, ?string $owner) use (&$notified): void {
			$notified[] = [$by, $owner];
		});

		$this->service->softDelete(5, 'carla');
		$this->service->softDelete(5, 'anna');

		$this->assertSame([['carla', 'anna']], $notified);
	}

	public function testCountAndTransferAskTheMapperWithTheFlagState(): void {
		$calls = [];
		$this->mapper->method('countByEffectiveOwner')->willReturnCallback(function (string $u, bool $active) use (&$calls): int {
			$calls[] = ['count', $active];
			return 0;
		});
		$this->mapper->method('reassignResponsible')->willReturnCallback(function (string $f, string $t, bool $active) use (&$calls): int {
			$calls[] = ['reassign', $active];
			return 0;
		});

		$this->flag = true;
		$this->service->countByEffectiveOwner('carla');
		$this->service->transferResponsibility('carla', 'dora');
		$this->flag = false;
		$this->service->countByEffectiveOwner('carla');

		$this->assertSame([['count', true], ['reassign', true], ['count', false]], $calls);
	}
}
