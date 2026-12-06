<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Db\ContractMapper;
use OCA\ContractManager\Db\ReminderOptOutMapper;
use OCA\ContractManager\Notification\NotificationService;
use OCA\ContractManager\Service\ContractAccessService;
use OCA\ContractManager\Service\ContractService;
use OCA\ContractManager\Service\ForbiddenException;
use OCA\ContractManager\Service\ResponsibilityService;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

class ContractServiceAccessTest extends TestCase {

	private bool $granted = false;
	private ContractMapper $mapper;
	private ContractAccessService $access;
	private ContractService $service;

	protected function setUp(): void {
		parent::setUp();
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l);
		$responsibility = $this->createMock(ResponsibilityService::class);
		$responsibility->method('isResponsible')->willReturn(false);
		$responsibility->method('userGroupIds')->willReturn([]);
		$this->access = $this->createMock(ContractAccessService::class);
		$this->access->method('grants')->willReturnCallback(fn (): bool => $this->granted);
		$this->mapper = $this->createMock(ContractMapper::class);

		$this->service = new ContractService($this->mapper, $this->createMock(ReminderOptOutMapper::class), $factory, $this->createMock(NotificationService::class), $responsibility, $this->access);
	}

	private function restricted(): Contract {
		$contract = new Contract();
		$contract->setId(4);
		$contract->setCreatedBy('carla');
		$contract->setIsPrivate(1);
		return $contract;
	}

	public function testSharedPersonMayReadARestrictedContract(): void {
		$this->granted = true;
		$this->service->checkReadAccess($this->restricted(), 'dora', false);
		$this->addToAssertionCount(1);
	}

	public function testWithoutAGrantTheRestrictedContractStaysClosed(): void {
		$this->expectException(ForbiddenException::class);
		$this->service->checkReadAccess($this->restricted(), 'dora', false);
	}

	public function testSharedEditorMayRestoreWhatTheyCouldDelete(): void {
		$this->granted = true;
		$this->service->checkRestoreAccess($this->restricted(), 'dora', false, true);
		$this->addToAssertionCount(1);
	}

	public function testSharedViewerMayNotRestore(): void {
		$this->granted = true;
		$this->expectException(ForbiddenException::class);
		$this->service->checkRestoreAccess($this->restricted(), 'dora', false, false);
	}

	public function testListsPassTheAccessGroupsToTheQueries(): void {
		$this->access->method('accessGroupIds')->willReturn(['finance']);
		$this->mapper->expects($this->once())->method('findAllVisible')->with('dora', false, [], ['finance'])->willReturn([]);
		$this->mapper->expects($this->once())->method('findArchivedVisible')->with('dora', false, [], ['finance'])->willReturn([]);
		$this->mapper->expects($this->once())->method('findVisibleVendors')->with('dora', false, [], ['finance'])->willReturn([]);
		$this->mapper->expects($this->once())->method('findDeletedRestorableBy')->with('dora', true, [], ['finance'])->willReturn([]);
		$this->mapper->expects($this->once())->method('search')->with('x', 'dora', false, null, null, [], ['finance'])->willReturn([]);

		$this->service->findAllVisible('dora', false);
		$this->service->findArchivedVisible('dora', false);
		$this->service->findVisibleVendors('dora', false);
		$this->service->findDeletedRestorableBy('dora', true);
		$this->service->search('x', 'dora');
	}

	public function testDeletingForGoodRemovesTheEntries(): void {
		$this->mapper->method('find')->willReturn($this->restricted());
		$this->access->expects($this->once())->method('deleteForContract')->with(4);

		$this->service->deletePermanently(4);
	}

	public function testEmptyingTheTrashRemovesTheEntriesOfEveryContract(): void {
		$second = $this->restricted();
		$second->setId(5);
		$this->mapper->method('findAllDeleted')->willReturn([$this->restricted(), $second]);
		$removed = [];
		$this->access->method('deleteForContract')->willReturnCallback(function (int $id) use (&$removed): void {
			$removed[] = $id;
		});

		$this->assertSame(2, $this->service->emptyTrash());
		$this->assertSame([4, 5], $removed);
	}
}
