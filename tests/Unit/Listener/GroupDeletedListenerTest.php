<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Listener;

use OCA\ContractManager\Db\ContractMapper;
use OCA\ContractManager\Listener\GroupDeletedListener;
use OCP\EventDispatcher\Event;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\IGroup;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class GroupDeletedListenerTest extends TestCase {

	private ContractMapper $mapper;
	private LoggerInterface $logger;
	private GroupDeletedListener $listener;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(ContractMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->listener = new GroupDeletedListener($this->mapper, $this->logger);
	}

	private function deletionOf(string $gid): GroupDeletedEvent {
		$group = $this->createMock(IGroup::class);
		$group->method('getGID')->willReturn($gid);
		return new GroupDeletedEvent($group);
	}

	public function testDeletedGroupIsClearedOnItsContracts(): void {
		$this->mapper->expects($this->once())->method('clearResponsibleGroup')->with('finance')->willReturn(2);
		$this->logger->expects($this->once())->method('info');

		$this->listener->handle($this->deletionOf('finance'));
	}

	public function testOtherEventsAreIgnored(): void {
		$this->mapper->expects($this->never())->method('clearResponsibleGroup');

		$this->listener->handle(new Event());
	}

	public function testFailureIsLoggedAndNeverBubblesUp(): void {
		$this->mapper->method('clearResponsibleGroup')->willThrowException(new \RuntimeException('DB weg'));
		$this->logger->expects($this->once())->method('error');

		$this->listener->handle($this->deletionOf('finance'));
	}
}
