<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Service\EntitlementService;
use OCA\ContractManager\Service\GroupResponsibleNotLicensedException;
use OCA\ContractManager\Service\ResponsibilityService;
use OCA\ContractManager\Service\ValidationException;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ResponsibilityServiceTest extends TestCase {

	private bool $flag = true;
	/** @var array<string, list<string>> */
	private array $groups = ['finance' => ['anna', 'bernd']];
	private ResponsibilityService $service;

	protected function setUp(): void {
		parent::setUp();
		$entitlement = $this->createMock(EntitlementService::class);
		$entitlement->method('hasFeature')->willReturnCallback(function (string $flag): bool {
			$this->assertSame('vw_group_responsible', $flag);
			return $this->flag;
		});

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isInGroup')->willReturnCallback(
			fn (string $uid, string $gid): bool => in_array($uid, $this->groups[$gid] ?? [], true),
		);
		$groupManager->method('groupExists')->willReturnCallback(fn (string $gid): bool => isset($this->groups[$gid]));
		$groupManager->method('get')->willReturnCallback(function (string $gid): ?IGroup {
			if (!isset($this->groups[$gid])) {
				return null;
			}
			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn(array_map(function (string $uid): IUser {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				return $user;
			}, $this->groups[$gid]));
			return $group;
		});
		$groupManager->method('getUserGroupIds')->willReturnCallback(function (IUser $user): array {
			$ids = [];
			foreach ($this->groups as $gid => $members) {
				if (in_array($user->getUID(), $members, true)) {
					$ids[] = $gid;
				}
			}
			return $ids;
		});

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(function (string $uid): ?IUser {
			if ($uid === 'ghost') {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			return $user;
		});

		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l);

		$this->service = new ResponsibilityService($entitlement, $groupManager, $userManager, $factory);
	}

	private function contract(?string $user, ?string $group, string $creator = 'carla'): Contract {
		$contract = new Contract();
		$contract->setCreatedBy($creator);
		$contract->setResponsibleUser($user);
		$contract->setResponsibleGroup($group);
		return $contract;
	}

	public function testGroupMembersAreResponsibleWithFlag(): void {
		$contract = $this->contract(null, 'finance');

		$this->assertTrue($this->service->isResponsible($contract, 'anna'));
		$this->assertTrue($this->service->isResponsible($contract, 'bernd'));
		$this->assertFalse($this->service->isResponsible($contract, 'dora'));
		$this->assertFalse($this->service->isResponsible($contract, 'carla'));
		$this->assertSame(['anna', 'bernd'], $this->service->effectiveOwnerUids($contract));
	}

	public function testWithoutFlagTheCreatorCountsInsteadOfTheGroup(): void {
		$this->flag = false;
		$contract = $this->contract(null, 'finance');

		$this->assertTrue($this->service->isResponsible($contract, 'carla'));
		$this->assertFalse($this->service->isResponsible($contract, 'anna'));
		$this->assertSame(['carla'], $this->service->effectiveOwnerUids($contract));
	}

	public function testStoredGroupWorksAgainWhenTheFlagReturns(): void {
		$contract = $this->contract(null, 'finance');
		$this->flag = false;
		$this->assertFalse($this->service->isResponsible($contract, 'anna'));

		$this->flag = true;
		$this->assertTrue($this->service->isResponsible($contract, 'anna'));
	}

	public function testPersonBeatsEverythingElse(): void {
		$contract = $this->contract('dora', 'finance');

		$this->assertTrue($this->service->isResponsible($contract, 'dora'));
		$this->assertFalse($this->service->isResponsible($contract, 'anna'));
		$this->assertFalse($this->service->isResponsible($contract, 'carla'));
		$this->assertSame(['dora'], $this->service->effectiveOwnerUids($contract));
	}

	public function testNeitherPersonNorGroupMeansCreator(): void {
		$contract = $this->contract(null, null);

		$this->assertTrue($this->service->isResponsible($contract, 'carla'));
		$this->assertFalse($this->service->isResponsible($contract, 'anna'));
		$this->assertSame(['carla'], $this->service->effectiveOwnerUids($contract));
	}

	public function testEmptyStringsCountAsUnset(): void {
		$contract = $this->contract('', '');

		$this->assertSame(['carla'], $this->service->effectiveOwnerUids($contract));
	}

	public function testMissingOrEmptyGroupFallsBackToCreatorSoRemindersDoNotVanish(): void {
		$this->assertSame(['carla'], $this->service->effectiveOwnerUids($this->contract(null, 'deleted-group')));

		$this->groups['empty'] = [];
		$this->assertSame(['carla'], $this->service->effectiveOwnerUids($this->contract(null, 'empty')));
	}

	public function testUserGroupIdsAreEmptyWithoutFlag(): void {
		$this->assertSame(['finance'], $this->service->userGroupIds('anna'));
		$this->assertSame([], $this->service->userGroupIds('dora'));
		$this->assertSame([], $this->service->userGroupIds('ghost'));

		$this->flag = false;
		$this->assertSame([], $this->service->userGroupIds('anna'));
	}

	public function testResolveGroupPersonClearsGroup(): void {
		$this->assertNull($this->service->resolveGroup('dora', 'finance', 'finance'));
	}

	public function testResolveGroupEmptyRequestClears(): void {
		$this->assertNull($this->service->resolveGroup(null, null, 'finance'));
		$this->assertNull($this->service->resolveGroup('', '  ', 'finance'));
	}

	public function testResolveGroupNewGroupWithFlag(): void {
		$this->assertSame('finance', $this->service->resolveGroup(null, 'finance', null));
	}

	/**
	 * @return array<string, array{0: ?string, 1: ?string}> requested group, stored group
	 */
	public static function refusedWithoutFlag(): array {
		return [
			'neuer Vertrag' => ['finance', null],
			'Person oder leer zu Gruppe' => ['finance', ''],
			'andere Gruppe' => ['finance', 'sales'],
		];
	}

	#[DataProvider('refusedWithoutFlag')]
	public function testResolveGroupRefusesNewAssignmentWithoutFlag(string $requested, ?string $stored): void {
		$this->flag = false;
		$this->groups['sales'] = ['dora'];

		$this->expectException(GroupResponsibleNotLicensedException::class);
		$this->service->resolveGroup(null, $requested, $stored);
	}

	public function testResolveGroupAllowsUnchangedClearedAndPersonWithoutFlag(): void {
		$this->flag = false;

		$this->assertSame('finance', $this->service->resolveGroup(null, 'finance', 'finance'));
		$this->assertNull($this->service->resolveGroup(null, null, 'finance'));
		$this->assertNull($this->service->resolveGroup('dora', null, 'finance'));
		$this->assertNull($this->service->resolveGroup('dora', 'finance', 'finance'));
	}

	public function testResolveGroupRejectsUnknownGroup(): void {
		try {
			$this->service->resolveGroup(null, 'nope', null);
			$this->fail('ValidationException expected');
		} catch (ValidationException $e) {
			$this->assertArrayHasKey('responsibleGroup', $e->getErrors());
		}
	}

	public function testResolveGroupRejectsOverlongGroupId(): void {
		$this->expectException(ValidationException::class);
		$this->service->resolveGroup(null, str_repeat('g', 65), null);
	}

	public function testGroupMembersAreReadOncePerGroupAcrossContracts(): void {
		$member = $this->createMock(IUser::class);
		$member->method('getUID')->willReturn('anna');
		$group = $this->createMock(IGroup::class);
		$group->expects($this->once())->method('getUsers')->willReturn([$member]);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->expects($this->once())->method('get')->with('finance')->willReturn($group);
		$entitlement = $this->createMock(EntitlementService::class);
		$entitlement->method('hasFeature')->willReturn(true);
		$service = new ResponsibilityService($entitlement, $groupManager, $this->createMock(IUserManager::class), $this->createMock(IFactory::class));

		$this->assertSame(['anna'], $service->effectiveOwnerUids($this->contract(null, 'finance')));
		$this->assertSame(['anna'], $service->effectiveOwnerUids($this->contract(null, 'finance', 'dora')));
		$this->assertFalse($service->groupHasNoMembers('finance'));
	}

	public function testGroupHasNoMembersForEmptyOrMissingGroup(): void {
		$this->groups['empty'] = [];

		$this->assertTrue($this->service->groupHasNoMembers('empty'));
		$this->assertTrue($this->service->groupHasNoMembers('gone'));
		$this->assertFalse($this->service->groupHasNoMembers('finance'));
	}
}
