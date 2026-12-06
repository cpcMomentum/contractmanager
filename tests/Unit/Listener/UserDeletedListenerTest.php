<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Listener;

use OCA\ContractManager\Db\ContractMapper;
use OCA\ContractManager\Db\ReminderOptOutMapper;
use OCA\ContractManager\Listener\UserDeletedListener;
use OCA\ContractManager\Mcp\Core\McpKeyStore;
use OCA\ContractManager\Notification\NotificationService;
use OCA\ContractManager\Service\ResponsibilityService;
use OCA\ContractManager\Service\SettingsService;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserManager;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * #299: when an account is deleted, its contracts must not lose their owner
 * silently. Nothing that documents a business event is removed here.
 */
class UserDeletedListenerTest extends TestCase {

	private ContractMapper $contractMapper;
	private ReminderOptOutMapper $optOutMapper;
	private SettingsService $settingsService;
	private NotificationService $notificationService;
	private IUserManager $userManager;
	private McpKeyStore $mcpKeys;
	private ResponsibilityService $responsibility;
	private LoggerInterface $logger;
	private UserDeletedListener $listener;

	private \OCA\ContractManager\Db\AccessEntryMapper $accessEntries;

	protected function setUp(): void {
		parent::setUp();
		$this->contractMapper = $this->createMock(ContractMapper::class);
		$this->optOutMapper = $this->createMock(ReminderOptOutMapper::class);
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->notificationService = $this->createMock(NotificationService::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->mcpKeys = $this->createMock(McpKeyStore::class);
		$this->responsibility = $this->createMock(ResponsibilityService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->accessEntries = $this->createMock(\OCA\ContractManager\Db\AccessEntryMapper::class);
		$this->listener = new UserDeletedListener(
			$this->contractMapper,
			$this->optOutMapper,
			$this->settingsService,
			$this->notificationService,
			$this->userManager,
			$this->logger,
			$this->mcpKeys,
			$this->responsibility,
			$this->accessEntries,
		);
	}

	private function deletionOf(string $uid): UserDeletedEvent {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return new UserDeletedEvent($user);
	}

	public function testMcpKeysOfDeletedUserAreRemoved(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('');

		$this->mcpKeys->expects($this->once())->method('deleteForUser')->with('alice');

		$this->listener->handle($this->deletionOf('alice'));
	}

	public function testFailingKeyStoreIsLoggedAndContractCleanupStillRuns(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('');
		$this->mcpKeys->method('deleteForUser')->willThrowException(new \RuntimeException('Tabelle fehlt'));
		$this->logger->expects($this->once())->method('error');
		$this->optOutMapper->expects($this->once())->method('deleteByUser')->with('alice');
		$this->notificationService->expects($this->once())->method('notifyAdminsAboutDeletedUser');

		$this->listener->handle($this->deletionOf('alice'));
	}

	public function testKeysAreRemovedEvenWhenContractCleanupFails(): void {
		$this->optOutMapper->method('deleteByUser')->willThrowException(new \RuntimeException('DB weg'));
		$this->mcpKeys->expects($this->once())->method('deleteForUser')->with('alice');

		$this->listener->handle($this->deletionOf('alice'));
	}

	public function testOptOutsOfDeletedUserAreRemoved(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('');

		$this->optOutMapper->expects($this->once())
			->method('deleteByUser')
			->with('alice')
			->willReturn(2);

		$this->listener->handle($this->deletionOf('alice'));
	}

	public function testNoSuccessorConfiguredLeavesContractsAlone(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('');

		$this->contractMapper->expects($this->never())->method('reassignOnOwnerDeletion');

		$this->listener->handle($this->deletionOf('alice'));
	}

	public function testContractsAreHandedToConfiguredSuccessor(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('bob');
		$this->userManager->method('userExists')->with('bob')->willReturn(true);

		$this->contractMapper->expects($this->once())
			->method('reassignOnOwnerDeletion')
			->with('alice', 'bob')
			->willReturn(3);

		$this->listener->handle($this->deletionOf('alice'));
	}

	public function testHandoverAndCountKnowWhetherGroupsAreActive(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('bob');
		$this->userManager->method('userExists')->willReturn(true);
		$this->responsibility->method('groupsActive')->willReturn(true);

		$this->contractMapper->expects($this->once())->method('reassignOnOwnerDeletion')->with('alice', 'bob', true)->willReturn(1);
		$this->contractMapper->expects($this->once())->method('countByEffectiveOwner')->with('alice', true)->willReturn(0);

		$this->listener->handle($this->deletionOf('alice'));
	}

	public function testSuccessorWithoutAccountIsIgnored(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('ghost');
		$this->userManager->method('userExists')->with('ghost')->willReturn(false);

		$this->contractMapper->expects($this->never())->method('reassignOnOwnerDeletion');

		$this->listener->handle($this->deletionOf('alice'));
	}

	/**
	 * Guards against configuring the very user that is being deleted, which
	 * would hand the contracts to an account that no longer exists.
	 */
	public function testSuccessorEqualToDeletedUserIsIgnored(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('alice');

		$this->contractMapper->expects($this->never())->method('reassignOnOwnerDeletion');

		$this->listener->handle($this->deletionOf('alice'));
	}

	/**
	 * Deleting an account must never fail because of this app.
	 */
	public function testFailingMapperDoesNotBreakUserDeletion(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('bob');
		$this->userManager->method('userExists')->willReturn(true);
		$this->contractMapper->method('reassignOnOwnerDeletion')
			->willThrowException(new \RuntimeException('database gone'));

		$this->listener->handle($this->deletionOf('alice'));

		$this->addToAssertionCount(1);
	}

	public function testUnrelatedEventIsIgnored(): void {
		$this->optOutMapper->expects($this->never())->method('deleteByUser');

		$this->listener->handle(new Event());
	}

	/**
	 * #299 PR 2: the admins are told what happened, with the count of contracts
	 * that could not be handed over (private ones, or all of them when no
	 * successor is set). Counted after the handover.
	 */
	public function testAdminsAreNotifiedWithBothCounts(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('bob');
		$this->userManager->method('userExists')->willReturn(true);
		$this->contractMapper->method('reassignOnOwnerDeletion')->willReturn(3);
		$this->contractMapper->method('countByEffectiveOwner')->with('alice')->willReturn(2);

		$this->notificationService->expects($this->once())
			->method('notifyAdminsAboutDeletedUser')
			->with('alice', 3, 2);

		$this->listener->handle($this->deletionOf('alice'));
	}

	public function testNotificationReportsLeftoversWhenNoSuccessorIsConfigured(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('');
		$this->contractMapper->method('countByEffectiveOwner')->willReturn(4);

		$this->notificationService->expects($this->once())
			->method('notifyAdminsAboutDeletedUser')
			->with('alice', 0, 4);

		$this->listener->handle($this->deletionOf('alice'));
	}

	/**
	 * A failing notification must not take the account deletion down with it.
	 */
	public function testFailingNotificationDoesNotBreakUserDeletion(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('');
		$this->contractMapper->method('countByEffectiveOwner')->willReturn(1);
		$this->notificationService->method('notifyAdminsAboutDeletedUser')
			->willThrowException(new \RuntimeException('notification backend gone'));

		$this->listener->handle($this->deletionOf('alice'));

		$this->addToAssertionCount(1);
	}

	public function testContractsOfAnEmptyGroupCreatedByTheDeletedUserNeedAttention(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('');
		$this->responsibility->method('groupsActive')->willReturn(true);
		$this->responsibility->method('groupHasNoMembers')->willReturnCallback(fn (string $gid): bool => $gid === 'empty');
		$this->contractMapper->method('countByEffectiveOwner')->willReturn(1);
		$this->contractMapper->method('countGroupContractsByCreator')->with('alice')->willReturn(['empty' => 2, 'finance' => 5]);

		$this->notificationService->expects($this->once())
			->method('notifyAdminsAboutDeletedUser')
			->with('alice', 0, 3);

		$this->listener->handle($this->deletionOf('alice'));
	}

	public function testGroupContractsAreNotCountedWithoutTheFlag(): void {
		$this->settingsService->method('getDeletionSuccessor')->willReturn('');
		$this->contractMapper->method('countByEffectiveOwner')->willReturn(1);
		$this->contractMapper->expects($this->never())->method('countGroupContractsByCreator');

		$this->notificationService->expects($this->once())
			->method('notifyAdminsAboutDeletedUser')
			->with('alice', 0, 1);

		$this->listener->handle($this->deletionOf('alice'));
	}

	public function testAccessEntriesOfTheDeletedAccountAreRemoved(): void {
		$this->accessEntries->expects($this->once())->method('deleteByParticipant')->with(\OCA\ContractManager\Db\AccessEntry::TYPE_USER, 'alice');

		$this->listener->handle($this->deletionOf('alice'));
	}
}
