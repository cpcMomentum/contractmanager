<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Controller;

use OCA\ContractManager\Controller\ContractController;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Service\ContractAccessNotLicensedException;
use OCA\ContractManager\Service\ContractAccessService;
use OCA\ContractManager\Service\ContractService;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\ResponsibilityService;
use OCA\ContractManager\Service\ValidationException;
use OCP\AppFramework\Http;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

class ContractControllerAccessTest extends TestCase {

	private ContractService $service;
	private ContractAccessService $access;
	private IGroupManager $groupManager;
	private bool $flag = true;
	private bool $canEdit = true;
	private int $transactions = 0;

	protected function setUp(): void {
		parent::setUp();
		$this->service = $this->createMock(ContractService::class);
		$this->service->method('transactional')->willReturnCallback(function (callable $fn) {
			$this->transactions++;
			return $fn();
		});
		$this->access = $this->createMock(ContractAccessService::class);
		$this->access->method('active')->willReturnCallback(fn (): bool => $this->flag);
		$this->groupManager = $this->createMock(IGroupManager::class);
	}

	private function controller(): ContractController {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$permissions = $this->createMock(PermissionService::class);
		$permissions->method('canEdit')->willReturnCallback(fn (): bool => $this->canEdit);
		$permissions->method('hasAccess')->willReturn(true);
		$permissions->method('isAdmin')->willReturn(false);
		$permissions->method('isEditor')->willReturn(true);
		$permissions->method('getPermissionInfo')->willReturn(['canEdit' => true]);
		$responsibility = $this->createMock(ResponsibilityService::class);
		$responsibility->method('groupsActive')->willReturn(false);

		return new ContractController(
			$this->createMock(IRequest::class), $this->service, $permissions, $l,
			$this->createMock(IUserManager::class), $this->groupManager, $responsibility, $this->access, 'anna',
		);
	}

	private function contract(int $id): Contract {
		$contract = new Contract();
		$contract->setId($id);
		return $contract;
	}

	public function testCreateStoresTheResolvedEntriesForTheNewContract(): void {
		$requested = [['type' => 'group', 'id' => 'finance']];
		$this->access->expects($this->once())->method('resolve')->with($requested, null)->willReturn([['type' => 1, 'id' => 'finance']]);
		$this->service->method('create')->willReturn($this->contract(9));
		$this->access->expects($this->once())->method('save')->with(9, [['type' => 1, 'id' => 'finance']]);

		$response = $this->controller()->create('N', 'V', '2026-01-01', null, 'fixed', isPrivate: true, access: $requested);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testUpdateWithoutTheFieldLeavesStoredEntriesAlone(): void {
		$this->service->method('find')->willReturn($this->contract(3));
		$this->service->method('update')->willReturn($this->contract(3));
		$this->access->method('resolve')->with(null, 3)->willReturn(null);
		$this->access->expects($this->never())->method('save');

		$response = $this->controller()->update(3, 'N', 'V', '2026-01-01', null, 'fixed');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testUpdateStoresTheResolvedEntries(): void {
		$this->service->method('find')->willReturn($this->contract(3));
		$this->service->method('update')->willReturn($this->contract(3));
		$this->access->method('resolve')->willReturn([]);
		$this->access->expects($this->once())->method('save')->with(3, []);

		$this->controller()->update(3, 'N', 'V', '2026-01-01', null, 'fixed', access: []);
	}

	public function testNewEntryWithoutTheFlagAnswers402AndChangesNothing(): void {
		$this->access->method('resolve')->willThrowException(new ContractAccessNotLicensedException('Sichtbarkeit für weitere Personen und Gruppen ist Teil von WerkPlus.'));
		$this->service->expects($this->never())->method('create');
		$this->access->expects($this->never())->method('save');

		$response = $this->controller()->create('N', 'V', '2026-01-01', null, 'fixed', access: [['type' => 'user', 'id' => 'dora']]);

		$this->assertSame(Http::STATUS_PAYMENT_REQUIRED, $response->getStatus());
		$this->assertTrue($response->getData()['werkplusLimit']);
	}

	public function testRefusedUpdateLeavesTheContractUntouched(): void {
		$this->service->method('find')->willReturn($this->contract(3));
		$this->access->method('resolve')->willThrowException(new ContractAccessNotLicensedException('x'));
		$this->service->expects($this->never())->method('update');

		$response = $this->controller()->update(3, 'N', 'V', '2026-01-01', null, 'fixed', access: [['type' => 'user', 'id' => 'dora']]);

		$this->assertSame(Http::STATUS_PAYMENT_REQUIRED, $response->getStatus());
	}

	public function testUnknownParticipantAnswers400(): void {
		$this->access->method('resolve')->willThrowException(new ValidationException(['access' => 'Die Person existiert nicht.']));

		$response = $this->controller()->create('N', 'V', '2026-01-01', null, 'fixed', access: [['type' => 'user', 'id' => 'x']]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['access' => 'Die Person existiert nicht.'], $response->getData()['errors']);
	}

	public function testShowCarriesTheEntries(): void {
		$this->service->method('find')->willReturn($this->contract(3));
		$this->access->method('describe')->with(3)->willReturn([['type' => 'user', 'id' => 'dora', 'displayName' => 'Dora']]);

		$data = $this->controller()->show(3)->getData()->jsonSerialize();

		$this->assertSame([['type' => 'user', 'id' => 'dora', 'displayName' => 'Dora']], $data['access']);
	}

	public function testPermissionsTellTheFrontendWhetherSharingIsAvailable(): void {
		$this->assertTrue($this->controller()->permissions()->getData()['contractAccessAvailable']);
		$this->flag = false;
		$this->assertFalse($this->controller()->permissions()->getData()['contractAccessAvailable']);
	}

	public function testGroupSearchForSharingFollowsTheSharingFlag(): void {
		$group = $this->createMock(IGroup::class);
		$group->method('getGID')->willReturn('finance');
		$group->method('getDisplayName')->willReturn('Finanzen');
		$this->groupManager->method('search')->willReturn([$group]);

		$this->assertCount(1, $this->controller()->searchGroups('fin', 'access')->getData());
		$this->assertSame([], $this->controller()->searchGroups('fin')->getData(), 'responsible picker stays on its own flag');

		$this->flag = false;
		$this->assertSame([], $this->controller()->searchGroups('fin', 'access')->getData());
	}

	public function testGroupSearchDropsGroupsTheBackendReturnsForAnyQuery(): void {
		$groups = [];
		foreach ([['finance', 'Finanzen'], ['guest_app', 'Guests'], ['ops', 'Team Finanzbuchhaltung']] as [$gid, $name]) {
			$group = $this->createMock(IGroup::class);
			$group->method('getGID')->willReturn($gid);
			$group->method('getDisplayName')->willReturn($name);
			$groups[] = $group;
		}
		$this->groupManager->method('search')->willReturn($groups);

		$this->assertSame(['finance', 'ops'], array_column($this->controller()->searchGroups('FIN', 'access')->getData(), 'gid'));
		$this->assertCount(3, $this->controller()->searchGroups('', 'access')->getData(), 'an empty query lists the first groups');
	}

	public function testContractAndEntriesAreWrittenInOneTransaction(): void {
		$this->access->method('resolve')->willReturn([['type' => 0, 'id' => 'dora']]);
		$this->service->method('create')->willReturnCallback(function (): Contract {
			$this->assertSame(1, $this->transactions, 'contract write runs inside the transaction');
			return $this->contract(9);
		});
		$this->access->method('save')->willReturnCallback(function (): void {
			$this->assertSame(1, $this->transactions, 'entry write runs inside the same transaction');
		});

		$this->controller()->create('N', 'V', '2026-01-01', null, 'fixed', access: [['type' => 'user', 'id' => 'dora']]);
		$this->assertSame(1, $this->transactions);
	}

	public function testReadersDoNotLearnWhoElseHasAccess(): void {
		$this->canEdit = false;
		$this->service->method('find')->willReturn($this->contract(3));
		$this->access->expects($this->never())->method('describe');

		$data = $this->controller()->show(3)->getData()->jsonSerialize();

		$this->assertNull($data['access']);
	}
}
