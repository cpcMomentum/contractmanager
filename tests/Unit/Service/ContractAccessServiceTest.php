<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Db\AccessEntry;
use OCA\ContractManager\Db\AccessEntryMapper;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Service\ContractAccessNotLicensedException;
use OCA\ContractManager\Service\ContractAccessService;
use OCA\ContractManager\Service\EntitlementService;
use OCA\ContractManager\Service\ValidationException;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

class ContractAccessServiceTest extends TestCase {

	private bool $flag = true;
	/** @var array<string, list<string>> */
	private array $groups = ['finance' => ['anna'], 'sales' => ['bernd']];
	/** @var list<string> */
	private array $users = ['anna', 'bernd', 'carla', 'dora'];
	/** @var array<int, list<AccessEntry>> */
	private array $stored = [];
	/** @var list<array{int, list<array{type: int, id: string}>}> */
	private array $saved = [];
	private int $reads = 0;
	private ContractAccessService $service;

	protected function setUp(): void {
		parent::setUp();
		$entitlement = $this->createMock(EntitlementService::class);
		$entitlement->method('hasFeature')->willReturnCallback(function (string $flag): bool {
			$this->assertSame('vw_contract_access', $flag);
			return $this->flag;
		});

		$mapper = $this->createMock(AccessEntryMapper::class);
		$mapper->method('findByContract')->willReturnCallback(function (int $id): array {
			$this->reads++;
			return $this->stored[$id] ?? [];
		});
		$mapper->method('findByContracts')->willReturnCallback(function (array $ids): array {
			$this->reads++;
			return array_intersect_key($this->stored, array_flip($ids));
		});
		$mapper->method('replaceForContract')->willReturnCallback(function (int $id, array $entries): void {
			$this->saved[] = [$id, $entries];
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
			$group->method('getDisplayName')->willReturn('Gruppe ' . $gid);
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
		$userManager->method('userExists')->willReturnCallback(fn (string $uid): bool => in_array($uid, $this->users, true));
		$userManager->method('getDisplayName')->willReturnCallback(fn (string $uid): ?string => in_array($uid, $this->users, true) ? ucfirst($uid) : null);
		$userManager->method('get')->willReturnCallback(function (string $uid): ?IUser {
			if (!in_array($uid, $this->users, true)) {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			return $user;
		});

		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => vsprintf($text, $p));
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l);

		$this->service = new ContractAccessService($entitlement, $mapper, $groupManager, $userManager, $factory);
	}

	private function entry(int $contractId, int $type, string $participant): AccessEntry {
		$entry = new AccessEntry();
		$entry->setContractId($contractId);
		$entry->setType($type);
		$entry->setParticipant($participant);
		return $entry;
	}

	private function contract(int $id): Contract {
		$contract = new Contract();
		$contract->setId($id);
		$contract->setCreatedBy('carla');
		$contract->setIsPrivate(1);
		return $contract;
	}

	public function testNamedPersonAndGroupMembersAreGrantedWithTheFlag(): void {
		$this->stored[7] = [$this->entry(7, AccessEntry::TYPE_USER, 'dora'), $this->entry(7, AccessEntry::TYPE_GROUP, 'finance')];

		$this->assertTrue($this->service->grants($this->contract(7), 'dora'));
		$this->assertTrue($this->service->grants($this->contract(7), 'anna'));
		$this->assertFalse($this->service->grants($this->contract(7), 'bernd'));
	}

	public function testStoredEntriesGrantNothingWithoutTheFlag(): void {
		$this->flag = false;
		$this->stored[7] = [$this->entry(7, AccessEntry::TYPE_USER, 'dora'), $this->entry(7, AccessEntry::TYPE_GROUP, 'finance')];

		$this->assertFalse($this->service->grants($this->contract(7), 'dora'));
		$this->assertFalse($this->service->grants($this->contract(7), 'anna'));
	}

	public function testEntriesCountAgainAsSoonAsTheFlagReturns(): void {
		$this->stored[7] = [$this->entry(7, AccessEntry::TYPE_USER, 'dora')];
		$this->flag = false;
		$this->assertFalse($this->service->grants($this->contract(7), 'dora'));

		$this->flag = true;
		$this->assertTrue($this->service->grants($this->contract(7), 'dora'));
	}

	public function testAccessGroupsAreNullWithoutTheFlagSoQueriesSkipTheEntries(): void {
		$this->flag = false;
		$this->assertNull($this->service->accessGroupIds('anna'));

		$this->flag = true;
		$this->assertSame(['finance'], $this->service->accessGroupIds('anna'));
		$this->assertSame([], $this->service->accessGroupIds('carla'));
	}

	public function testMissingFieldLeavesStoredEntriesUntouched(): void {
		$this->flag = false;
		$this->assertNull($this->service->resolve(null, 7));
	}

	public function testWithoutTheFlagStoredEntriesMayStayOrGo(): void {
		$this->flag = false;
		$this->stored[7] = [$this->entry(7, AccessEntry::TYPE_USER, 'dora'), $this->entry(7, AccessEntry::TYPE_GROUP, 'finance')];

		$this->assertSame(
			[['type' => AccessEntry::TYPE_USER, 'id' => 'dora'], ['type' => AccessEntry::TYPE_GROUP, 'id' => 'finance']],
			$this->service->resolve([['type' => 'user', 'id' => 'dora'], ['type' => 'group', 'id' => 'finance']], 7),
		);
		$this->assertSame([['type' => AccessEntry::TYPE_GROUP, 'id' => 'finance']], $this->service->resolve([['type' => 'group', 'id' => 'finance']], 7));
		$this->assertSame([], $this->service->resolve([], 7));
	}

	public function testWithoutTheFlagANewEntryIsRefused(): void {
		$this->flag = false;
		$this->stored[7] = [$this->entry(7, AccessEntry::TYPE_USER, 'dora')];

		$this->expectException(ContractAccessNotLicensedException::class);
		$this->service->resolve([['type' => 'user', 'id' => 'dora'], ['type' => 'group', 'id' => 'sales']], 7);
	}

	public function testWithoutTheFlagACopyCannotTakeEntriesAlong(): void {
		$this->flag = false;

		$this->expectException(ContractAccessNotLicensedException::class);
		$this->service->resolve([['type' => 'user', 'id' => 'dora']], null);
	}

	public function testStoredPersonDoesNotTurnIntoAGroupOfTheSameName(): void {
		$this->flag = false;
		$this->stored[7] = [$this->entry(7, AccessEntry::TYPE_USER, 'finance')];

		$this->expectException(ContractAccessNotLicensedException::class);
		$this->service->resolve([['type' => 'group', 'id' => 'finance']], 7);
	}

	public function testUnknownPersonOrGroupIsAValidationError(): void {
		foreach ([['type' => 'user', 'id' => 'nobody'], ['type' => 'group', 'id' => 'nogroup']] as $item) {
			try {
				$this->service->resolve([$item], 7);
				$this->fail('expected ValidationException for ' . $item['id']);
			} catch (ValidationException $e) {
				$this->assertArrayHasKey('access', $e->getErrors());
			}
		}
	}

	public function testMalformedEntriesAreRejected(): void {
		foreach (['nope', [['type' => 'circle', 'id' => 'x']], [['type' => 'user', 'id' => '']], [['type' => 'user']], [['type' => 'user', 'id' => str_repeat('a', 65)]]] as $bad) {
			try {
				$this->service->resolve($bad, 7);
				$this->fail('expected ValidationException');
			} catch (ValidationException $e) {
				$this->assertArrayHasKey('access', $e->getErrors());
			}
		}
	}

	public function testDuplicatesCollapseAndIdsAreTrimmed(): void {
		$this->assertSame(
			[['type' => AccessEntry::TYPE_USER, 'id' => 'dora']],
			$this->service->resolve([['type' => 'user', 'id' => 'dora'], ['type' => 'user', 'id' => ' dora ']], 7),
		);
	}

	public function testTooManyEntriesAreRejected(): void {
		$this->users = array_map(static fn (int $i): string => 'u' . $i, range(1, ContractAccessService::MAX_ENTRIES + 1));
		$requested = array_map(static fn (string $uid): array => ['type' => 'user', 'id' => $uid], $this->users);

		$this->expectException(ValidationException::class);
		$this->service->resolve($requested, 7);
	}

	public function testDescribeNamesPeopleAndGroupsAndFallsBackToTheId(): void {
		$this->stored[7] = [
			$this->entry(7, AccessEntry::TYPE_USER, 'dora'),
			$this->entry(7, AccessEntry::TYPE_GROUP, 'finance'),
			$this->entry(7, AccessEntry::TYPE_USER, 'gone'),
		];

		$this->assertSame([
			['type' => 'user', 'id' => 'dora', 'displayName' => 'Dora'],
			['type' => 'group', 'id' => 'finance', 'displayName' => 'Gruppe finance'],
			['type' => 'user', 'id' => 'gone', 'displayName' => 'gone'],
		], $this->service->describe(7));
	}

	public function testPreloadReadsAllContractsInOneQuery(): void {
		$this->stored[7] = [$this->entry(7, AccessEntry::TYPE_USER, 'dora')];
		$this->service->preload([$this->contract(7), $this->contract(8)]);

		$this->assertCount(1, $this->service->describe(7));
		$this->assertSame([], $this->service->describe(8));
		$this->assertSame(1, $this->reads);
	}

	public function testSaveReplacesAndForgetsTheCachedEntries(): void {
		$this->stored[7] = [$this->entry(7, AccessEntry::TYPE_USER, 'dora')];
		$this->assertTrue($this->service->grants($this->contract(7), 'dora'));

		$this->service->save(7, []);
		$this->stored[7] = [];

		$this->assertSame([[7, []]], $this->saved);
		$this->assertFalse($this->service->grants($this->contract(7), 'dora'));
	}
}
