<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Controller;

use OCA\ContractManager\Controller\ContractController;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Service\ContractService;
use OCA\ContractManager\Service\ForbiddenException;
use OCA\ContractManager\Service\GroupResponsibleNotLicensedException;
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

class ContractControllerGroupTest extends TestCase {

	private ContractService $service;
	private PermissionService $permissions;
	private IGroupManager $groupManager;
	private ResponsibilityService $responsibility;
	private bool $flag = true;

	protected function setUp(): void {
		parent::setUp();
		$this->service = $this->createMock(ContractService::class);
		$this->service->method('transactional')->willReturnCallback(static fn (callable $fn) => $fn());
		$this->permissions = $this->createMock(PermissionService::class);
		$this->permissions->method('canEdit')->willReturn(true);
		$this->permissions->method('isAdmin')->willReturn(false);
		$this->permissions->method('isEditor')->willReturn(true);
		$this->permissions->method('getPermissionInfo')->willReturn(['canEdit' => true]);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->responsibility = $this->createMock(ResponsibilityService::class);
		$this->responsibility->method('groupsActive')->willReturnCallback(fn (): bool => $this->flag);
	}

	private function controller(): ContractController {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);

		return new ContractController(
			$this->createMock(IRequest::class), $this->service, $this->permissions, $l,
			$this->createMock(IUserManager::class), $this->groupManager, $this->responsibility, $this->createMock(\OCA\ContractManager\Service\ContractAccessService::class), 'anna',
		);
	}

	private function group(string $gid, string $name): IGroup {
		$group = $this->createMock(IGroup::class);
		$group->method('getGID')->willReturn($gid);
		$group->method('getDisplayName')->willReturn($name);
		return $group;
	}

	/** @return list<mixed> */
	private function createArguments(?string $group): array {
		return ['N', 'V', '2026-01-01', null, 'fixed', 'responsibleGroup' => $group];
	}

	public function testCreatePassesTheGroupAsLastServiceArgument(): void {
		$this->service->method('validate');
		$this->service->expects($this->once())->method('create')->willReturnCallback(function (...$args): Contract {
			$this->assertSame('finance', $args[array_key_last($args)]);
			return new Contract();
		});

		$response = $this->controller()->create(...$this->createArguments('finance'));

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testUpdatePassesTheGroupAsLastServiceArgument(): void {
		$contract = new Contract();
		$this->service->method('find')->willReturn($contract);
		$this->service->expects($this->once())->method('update')->willReturnCallback(function (...$args): Contract {
			$this->assertSame('finance', $args[array_key_last($args)]);
			return new Contract();
		});

		$response = $this->controller()->update(1, 'N', 'V', '2026-01-01', null, 'fixed', responsibleGroup: 'finance');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testCreateWithoutTheFlagAnswers402WithWerkplusLimit(): void {
		$this->service->method('create')->willThrowException(new GroupResponsibleNotLicensedException('Gruppen als Verantwortliche gehören zu WerkPlus.'));

		$response = $this->controller()->create(...$this->createArguments('finance'));

		$this->assertSame(Http::STATUS_PAYMENT_REQUIRED, $response->getStatus());
		$this->assertTrue($response->getData()['werkplusLimit']);
		$this->assertSame('Gruppen als Verantwortliche gehören zu WerkPlus.', $response->getData()['error']);
	}

	public function testUpdateWithoutTheFlagAnswers402WithWerkplusLimit(): void {
		$this->service->method('find')->willReturn(new Contract());
		$this->service->method('update')->willThrowException(new GroupResponsibleNotLicensedException('x'));

		$response = $this->controller()->update(1, 'N', 'V', '2026-01-01', null, 'fixed', responsibleGroup: 'finance');

		$this->assertSame(Http::STATUS_PAYMENT_REQUIRED, $response->getStatus());
		$this->assertTrue($response->getData()['werkplusLimit']);
	}

	public function testUnknownGroupAnswers400(): void {
		$this->service->method('create')->willThrowException(new ValidationException(['responsibleGroup' => 'Die Gruppe existiert nicht.']));

		$response = $this->controller()->create(...$this->createArguments('nope'));

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertArrayHasKey('responsibleGroup', $response->getData()['errors']);
	}

	public function testSearchGroupsListsGroupsWithTheFlag(): void {
		$this->groupManager->expects($this->once())->method('search')->with('fin', 25)->willReturn([$this->group('finance', 'Finanzen')]);

		$response = $this->controller()->searchGroups('fin');

		$this->assertSame([['id' => 'group:finance', 'gid' => 'finance', 'displayName' => 'Finanzen', 'type' => 'group']], $response->getData());
	}

	public function testSearchGroupsIsEmptyWithoutTheFlag(): void {
		$this->flag = false;
		$this->groupManager->expects($this->never())->method('search');

		$this->assertSame([], $this->controller()->searchGroups('fin')->getData());
	}

	public function testSearchGroupsNeedsTheEditRight(): void {
		$permissions = $this->createMock(PermissionService::class);
		$permissions->method('canEdit')->willReturn(false);
		$this->permissions = $permissions;
		$this->groupManager->expects($this->never())->method('search');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->searchGroups('fin')->getStatus());
	}

	public function testPermissionsTellTheFrontendWhetherGroupsAreAvailable(): void {
		$this->assertTrue($this->controller()->permissions()->getData()['groupResponsibleAvailable']);

		$this->flag = false;
		$data = $this->controller()->permissions()->getData();
		$this->assertFalse($data['groupResponsibleAvailable']);
		$this->assertTrue($data['canEdit']);
	}

	/** @param array<string, bool> $existingUsers */
	private function adminList(Contract $contract, array $existingUsers, bool $groupExists, array $owners): array {
		$permissions = $this->createMock(PermissionService::class);
		$permissions->method('hasAccess')->willReturn(true);
		$permissions->method('isAdmin')->willReturn(true);
		$this->service->method('findAllVisible')->willReturn([$contract]);
		$this->responsibility = $this->createMock(ResponsibilityService::class);
		$this->responsibility->method('groupsActive')->willReturn(true);
		$this->responsibility->method('groupExists')->willReturn($groupExists);
		$this->responsibility->method('effectiveOwnerUids')->willReturn($owners);
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(fn (string $uid): bool => $existingUsers[$uid] ?? false);
		$l = $this->createMock(IL10N::class);
		$controller = new ContractController(
			$this->createMock(IRequest::class), $this->service, $permissions, $l,
			$users, $this->groupManager, $this->responsibility, $this->createMock(\OCA\ContractManager\Service\ContractAccessService::class), 'admin',
		);

		return $controller->index()->getData();
	}

	private function groupContract(): Contract {
		$contract = new Contract();
		$contract->setCreatedBy('carla');
		$contract->setResponsibleGroup('finance');
		return $contract;
	}

	public function testEmptyGroupWithDeletedCreatorIsFlaggedAsOwnerMissing(): void {
		$data = $this->adminList($this->groupContract(), ['carla' => false], true, ['carla']);

		$this->assertTrue($data[0]['ownerMissing']);
	}

	public function testGroupWithAnExistingMemberIsNotFlagged(): void {
		$data = $this->adminList($this->groupContract(), ['anna' => true], true, ['anna', 'bernd']);

		$this->assertFalse($data[0]['ownerMissing']);
	}

	public function testEmptyGroupWithExistingCreatorIsNotFlagged(): void {
		$data = $this->adminList($this->groupContract(), ['carla' => true], true, ['carla']);

		$this->assertFalse($data[0]['ownerMissing']);
	}

	public function testDeletedGroupIsStillFlagged(): void {
		$data = $this->adminList($this->groupContract(), ['carla' => true], false, ['carla']);

		$this->assertTrue($data[0]['ownerMissing']);
	}

	private function knownGroups(): void {
		$this->groupManager->method('get')->willReturnCallback(
			fn (string $gid): ?IGroup => $gid === 'finance' ? $this->group('finance', 'Finanzen & Controlling') : null
		);
	}

	public function testListCarriesTheGroupDisplayName(): void {
		$this->knownGroups();
		$this->permissions->method('hasAccess')->willReturn(true);
		$this->service->method('findAllVisible')->willReturn([$this->groupContract()]);

		$data = $this->controller()->index()->getData();

		$this->assertSame('Finanzen & Controlling', $data[0]->jsonSerialize()['responsibleGroupName']);
	}

	public function testAdminListCarriesTheGroupDisplayName(): void {
		$this->knownGroups();
		$data = $this->adminList($this->groupContract(), ['carla' => true], true, ['carla']);

		$this->assertSame('Finanzen & Controlling', $data[0]['responsibleGroupName']);
	}

	public function testDeletedGroupHasNoDisplayName(): void {
		$this->knownGroups();
		$this->permissions->method('hasAccess')->willReturn(true);
		$contract = $this->groupContract();
		$contract->setResponsibleGroup('gone');
		$this->service->method('findAllVisible')->willReturn([$contract]);

		$data = $this->controller()->index()->getData();

		$this->assertNull($data[0]->jsonSerialize()['responsibleGroupName']);
	}

	public function testEachGroupIsLookedUpOncePerRequest(): void {
		$this->groupManager->expects($this->once())->method('get')->with('finance')->willReturn($this->group('finance', 'Finanzen'));
		$this->permissions->method('hasAccess')->willReturn(true);
		$this->service->method('findAllVisible')->willReturn([$this->groupContract(), $this->groupContract(), new Contract()]);

		$this->controller()->index();
	}

	public function testShowCreateAndUpdateCarryTheGroupDisplayName(): void {
		$this->knownGroups();
		$this->permissions->method('hasAccess')->willReturn(true);
		$this->service->method('find')->willReturn($this->groupContract());
		$this->service->method('create')->willReturn($this->groupContract());
		$this->service->method('update')->willReturn($this->groupContract());
		$controller = $this->controller();

		foreach ([
			$controller->show(1),
			$controller->create(...$this->createArguments('finance')),
			$controller->update(1, 'N', 'V', '2026-01-01', null, 'fixed', responsibleGroup: 'finance'),
		] as $response) {
			$this->assertSame('Finanzen & Controlling', $response->getData()->jsonSerialize()['responsibleGroupName']);
		}
	}

	public function testTrashArchiveAndRestoreCarryTheGroupDisplayName(): void {
		$this->knownGroups();
		$this->permissions->method('hasAccess')->willReturn(true);
		$this->service->method('find')->willReturn($this->groupContract());
		$this->service->method('findDeletedRestorableBy')->willReturn([$this->groupContract()]);
		foreach (['archive', 'restore', 'restoreFromTrash', 'setCategory'] as $method) {
			$this->service->method($method)->willReturn($this->groupContract());
		}
		$controller = $this->controller();

		$this->assertSame('Finanzen & Controlling', $controller->trash()->getData()[0]->jsonSerialize()['responsibleGroupName']);
		foreach ([$controller->archive(1), $controller->restore(1), $controller->restoreFromTrash(1), $controller->setCategory(1, null)] as $response) {
			$this->assertSame('Finanzen & Controlling', $response->getData()->jsonSerialize()['responsibleGroupName']);
		}
	}

	public function testShowDoesNotResolveTheGroupNameWithoutReadAccess(): void {
		$this->permissions->method('hasAccess')->willReturn(true);
		$this->service->method('find')->willReturn($this->groupContract());
		$this->service->method('checkReadAccess')->willThrowException(new ForbiddenException('nein'));
		$this->groupManager->expects($this->never())->method('get');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->show(1)->getStatus());
	}
}
