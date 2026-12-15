<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use DateTime;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Db\ContractMapper;
use OCA\ContractManager\Db\ReminderOptOutMapper;
use OCA\ContractManager\Db\ReminderSent;
use OCA\ContractManager\Db\ReminderSentMapper;
use OCA\ContractManager\Service\ContractAccessService;
use OCA\ContractManager\Notification\NotificationService;
use OCA\ContractManager\Service\EmailService;
use OCA\ContractManager\Service\EntitlementService;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\ReminderService;
use OCA\ContractManager\Service\ResponsibilityService;
use OCA\ContractManager\Service\SettingsService;
use OCA\ContractManager\Service\TalkService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeZone;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/** Reminder recipients for a contract with a responsible group, with and without vw_group_responsible. */
class ReminderServiceGroupTest extends TestCase {

	private bool $flag = true;
	/** @var array<string, string> */
	private array $modes = [];
	/** @var list<string> */
	private array $optedOut = [];
	/** @var list<string> */
	private array $mailed = [];
	private ContractMapper $contractMapper;
	private PermissionService $permissions;
	private ReminderService $service;
	private ResponsibilityService $responsibility;
	private IGroupManager $groupManager;
	private EntitlementService $entitlement;
	private ?PermissionService $realPermissions = null;
	private bool $doraShared = false;

	protected function setUp(): void {
		parent::setUp();
		$entitlement = $this->createMock(EntitlementService::class);
		$entitlement->method('hasFeature')->willReturnCallback(fn (): bool => $this->flag);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);
		$groupManager->method('isInGroup')->willReturnCallback(fn (string $uid, string $gid): bool => $gid === 'finance' && in_array($uid, ['anna', 'bernd'], true));
		$groupManager->method('get')->willReturnCallback(function (string $gid): ?IGroup {
			if ($gid !== 'finance') {
				return null;
			}
			$users = array_map(function (string $uid): IUser {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				return $user;
			}, ['anna', 'bernd']);
			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn($users);
			return $group;
		});
		$factory = $this->createMock(IFactory::class);
		$this->groupManager = $groupManager;
		$this->entitlement = $entitlement;
		$responsibility = new ResponsibilityService($entitlement, $groupManager, $this->createMock(IUserManager::class), $factory);
		$this->responsibility = $responsibility;

		$this->contractMapper = $this->createMock(ContractMapper::class);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->permissions->method('getAllUsersWithAccess')->willReturn(['carla', 'dora', 'anna']);
		$this->permissions->method('canUserSeeContract')->willReturnCallback(
			fn (Contract $c, string $uid): bool => $this->realPermissions?->canUserSeeContract($c, $uid) ?? true,
		);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getReminderDays1')->willReturn(14);
		$settings->method('getReminderDays2')->willReturn(3);
		$settings->method('getUserReminderDays1')->willReturn(null);
		$settings->method('getUserReminderDays2')->willReturn(null);
		$settings->method('getUserReminderMode')->willReturnCallback(fn (string $uid): string => $this->modes[$uid] ?? SettingsService::REMINDER_MODE_OWN);
		$settings->method('getUserEmailReminder')->willReturn(true);
		$settings->method('getUserTalkChatToken')->willReturn(null);

		$optOuts = $this->createMock(ReminderOptOutMapper::class);
		$optOuts->method('findOptedOutUsers')->willReturnCallback(fn (): array => $this->optedOut);
		$sent = $this->createMock(ReminderSentMapper::class);
		$sent->method('hasBeenSent')->willReturn(false);
		$sent->method('insert')->willReturn(new ReminderSent());
		$email = $this->createMock(EmailService::class);
		$email->method('sendReminder')->willReturnCallback(function (Contract $c, string $uid): bool {
			$this->mailed[] = $uid;
			return true;
		});
		$talk = $this->createMock(TalkService::class);
		$talk->method('isTalkAvailable')->willReturn(false);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(fn (string $t = 'now', ?\DateTimeZone $tz = null): DateTime => new DateTime($t, $tz));
		$zones = $this->createMock(IDateTimeZone::class);
		$zones->method('getTimeZone')->willReturn(new \DateTimeZone('UTC'));
		$zones->method('getDefaultTimeZone')->willReturn(new \DateTimeZone('UTC'));

		$this->service = new ReminderService(
			$this->contractMapper, $sent, $settings, $talk, $email, $this->createMock(LoggerInterface::class),
			$this->permissions, $optOuts, $time, $zones, $responsibility,
			$this->createMock(NotificationService::class),
		);
	}

	private function groupContract(): Contract {
		$contract = new Contract();
		$contract->setId(3);
		$contract->setName('Wartung');
		$contract->setVendor('V');
		$contract->setCreatedBy('carla');
		$contract->setResponsibleGroup('finance');
		$contract->setStatus(Contract::STATUS_ACTIVE);
		$contract->setReminderEnabled(1);
		$contract->setArchived(0);
		$contract->setEndDate(new DateTime('+2 days'));
		$contract->setCancellationPeriod('');
		$contract->setContractType('fixed');
		$this->contractMapper->method('findContractsNeedingReminder')->willReturn([$contract]);
		return $contract;
	}

	/** @return list<string> */
	private function recipients(): array {
		$this->service->checkAndSendReminders();
		sort($this->mailed);
		return $this->mailed;
	}

	public function testWithFlagEveryMemberGetsTheReminderInModeOwn(): void {
		$this->groupContract();

		$this->assertSame(['anna', 'bernd'], $this->recipients());
	}

	public function testWithFlagTheCreatorInModeOwnIsNotRemindedButModeAllStillIs(): void {
		$this->groupContract();
		$this->modes = ['carla' => SettingsService::REMINDER_MODE_ALL];

		$this->assertSame(['anna', 'bernd', 'carla'], $this->recipients());
	}

	public function testWithoutFlagTheCreatorCountsAndMembersInModeOwnAreNotReminded(): void {
		$this->flag = false;
		$this->groupContract();

		$this->assertSame(['carla'], $this->recipients());
	}

	public function testWithoutFlagMembersInModeAllStillGetTheirReminder(): void {
		$this->flag = false;
		$this->groupContract();
		$this->modes = ['anna' => SettingsService::REMINDER_MODE_ALL];

		$this->assertSame(['anna', 'carla'], $this->recipients());
	}

	public function testModeAllForRoleHoldersIsUnchangedByTheFlag(): void {
		$this->modes = ['carla' => 'all', 'dora' => 'all', 'anna' => 'all', 'bernd' => 'none'];
		$this->groupContract();
		$withFlag = $this->recipients();

		$this->mailed = [];
		$this->flag = false;
		$this->assertSame($withFlag, $this->recipients());
		$this->assertSame(['anna', 'carla', 'dora'], $withFlag);
	}

	public function testModeNoneAndOptOutHoldForMembers(): void {
		$this->groupContract();
		$this->modes = ['anna' => SettingsService::REMINDER_MODE_NONE];
		$this->optedOut = ['bernd'];

		$this->assertSame([], $this->recipients());
	}

	public function testMemberWithoutAppRoleIsStillRemindedWithFlag(): void {
		$this->groupContract();

		$this->assertContains('bernd', $this->recipients());
	}

	private function useRealVisibility(): void {
		$config = $this->createMock(\OCP\IConfig::class);
		$access = $this->createMock(ContractAccessService::class);
		$access->method('grants')->willReturnCallback(fn (Contract $c, string $uid): bool => $this->doraShared && $uid === 'dora');
		$this->realPermissions = new PermissionService($config, $this->groupManager, $this->responsibility, $access);
	}

	public function testPrivateGroupContractWithoutFlagIsHiddenFromMembersInModeAllButNotFromTheCreator(): void {
		$this->flag = false;
		$this->useRealVisibility();
		$contract = $this->groupContract();
		$contract->setIsPrivate(true);
		$this->modes = ['carla' => 'all', 'dora' => 'all', 'anna' => 'all', 'bernd' => 'all'];

		$this->assertSame(['carla'], $this->recipients());
	}

	public function testPrivateGroupContractWithFlagReachesMembersAndCreatorButNotOtherRoleHolders(): void {
		$this->useRealVisibility();
		$contract = $this->groupContract();
		$contract->setIsPrivate(true);
		$this->modes = ['carla' => 'all', 'dora' => 'all', 'anna' => 'all', 'bernd' => 'all'];

		$this->assertSame(['anna', 'bernd', 'carla'], $this->recipients());
	}

	public function testMembersAreReadOncePerGroupForSeveralContracts(): void {
		$member = $this->createMock(IUser::class);
		$member->method('getUID')->willReturn('anna');
		$group = $this->createMock(IGroup::class);
		$group->expects($this->once())->method('getUsers')->willReturn([$member]);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->expects($this->once())->method('get')->with('finance')->willReturn($group);
		$groupManager->method('isInGroup')->willReturn(true);
		$responsibility = new ResponsibilityService($this->entitlement, $groupManager, $this->createMock(IUserManager::class), $this->createMock(IFactory::class));

		$first = $this->groupContract();
		$second = clone $first;
		$second->setId(4);
		$this->assertSame(['anna'], $responsibility->effectiveOwnerUids($first));
		$this->assertSame(['anna'], $responsibility->effectiveOwnerUids($second));
	}

	public function testSharedRoleHolderIsRemindedOfARestrictedContractOnlyWhileTheShareCounts(): void {
		$this->useRealVisibility();
		$contract = $this->groupContract();
		$contract->setIsPrivate(true);
		$this->modes = ['dora' => 'all'];

		$this->doraShared = true;
		$this->assertContains('dora', $this->recipients());

		$this->mailed = [];
		$this->doraShared = false;
		$this->assertNotContains('dora', $this->recipients());
	}
}
