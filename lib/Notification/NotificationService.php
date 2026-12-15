<?php

declare(strict_types=1);

namespace OCA\ContractManager\Notification;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Db\Contract;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

class NotificationService {

	public function __construct(
		private INotificationManager $notificationManager,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Tell the admins that an account was deleted and what became of its
	 * contracts (#299).
	 *
	 * Without this the handover is silent: contracts that could not be passed
	 * on (private ones, or any of them when no successor is configured) would
	 * sit around with nobody aware of it.
	 *
	 * Nothing is sent when the deleted account had no contracts at all, so
	 * instances that barely use the app do not get a message on every deletion.
	 */
	public function notifyAdminsAboutDeletedUser(
		string $deletedUser,
		int $reassigned,
		int $needsAttention,
	): void {
		if ($reassigned === 0 && $needsAttention === 0) {
			return;
		}

		try {
			foreach ($this->getAdminUserIds() as $adminUserId) {
				$notification = $this->notificationManager->createNotification();
				$notification->setApp(Application::APP_ID);
				$notification->setUser($adminUserId);
				$notification->setDateTime(new \DateTime());
				$notification->setObject('user', $deletedUser);
				$notification->setSubject(Notifier::SUBJECT_USER_DELETED, [
					'deletedUser' => $deletedUser,
					'reassigned' => $reassigned,
					'needsAttention' => $needsAttention,
				]);

				$this->notificationManager->notify($notification);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Failed to notify admins about deleted user: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'deletedUser' => $deletedUser,
				'exception' => $e,
			]);
		}
	}

	/**
	 * Tell the owner that someone else moved their contract to the trash (#438).
	 *
	 * Without this the contract simply disappears from the owner's list. The
	 * owner may restore it themselves (ContractService::checkRestoreAccess()).
	 *
	 * Only ids are stored, never the contract name: Notifier::prepare() resolves
	 * the name at display time and drops the notification once the contract has
	 * left the trash (restored or deleted for good). The deletion time ties the
	 * notification to this one deletion, so a contract that is restored and
	 * trashed again does not keep a stale duplicate around.
	 */
	public function notifyOwnerAboutTrashedContract(Contract $contract, string $deletedBy, ?string $owner = null): void {
		$owner ??= $contract->getEffectiveOwner();
		if ($owner === '' || $owner === $deletedBy) {
			return;
		}

		try {
			if (!$this->userManager->userExists($owner)) {
				return;
			}

			$notification = $this->notificationManager->createNotification();
			$notification->setApp(Application::APP_ID);
			$notification->setUser($owner);
			$notification->setDateTime(new \DateTime());
			$notification->setObject('contract', (string)$contract->getId());
			$notification->setSubject(Notifier::SUBJECT_CONTRACT_TRASHED, [
				'deletedBy' => $deletedBy,
				'deletedAt' => $contract->getDeletedAt()?->format('c') ?? '',
			]);

			$this->notificationManager->notify($notification);
		} catch (\Throwable $e) {
			// Deleting must never fail because the notification could not be sent.
			$this->logger->error('Failed to notify owner about trashed contract: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'contractId' => $contract->getId(),
				'exception' => $e,
			]);
		}
	}

	/**
	 * Put a cancellation or end-of-term reminder into the recipient's bell.
	 *
	 * Only ids and the deadline day are stored, never the contract name:
	 * Notifier::prepare() resolves the name at display time and drops the
	 * notification once the contract is trashed, archived or ended.
	 *
	 * @param string $reminderType 'first' or 'final'
	 * @param string $kind 'cancellation', 'expiry' or 'cancelled'
	 * @return bool True if the notification was handed to Nextcloud
	 */
	public function notifyDeadlineReminder(Contract $contract, string $userId, string $reminderType, string $kind, \DateTime $deadline): bool {
		try {
			if (!$this->userManager->userExists($userId)) {
				return false;
			}

			$notification = $this->notificationManager->createNotification();
			$notification->setApp(Application::APP_ID);
			$notification->setUser($userId);
			$notification->setDateTime(new \DateTime());
			$notification->setObject('contract', (string)$contract->getId());
			$notification->setSubject(Notifier::SUBJECT_DEADLINE, [
				'kind' => $kind,
				'reminderType' => $reminderType,
				'deadline' => $deadline->format('Y-m-d'),
			]);

			$this->notificationManager->notify($notification);
			return true;
		} catch (\Throwable $e) {
			$this->logger->error('Failed to send the deadline reminder notification: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'contractId' => $contract->getId(),
				'exception' => $e,
			]);
			return false;
		}
	}

	/** Only Nextcloud admins can enter a key, so nobody else is reminded. */
	public function notifyAdminsAboutTrial(string $stage, int $trialEnd): void {
		try {
			foreach ($this->getAdminUserIds() as $adminUserId) {
				$notification = $this->notificationManager->createNotification();
				$notification->setApp(Application::APP_ID);
				$notification->setUser($adminUserId);
				$notification->setDateTime(new \DateTime());
				$notification->setObject('werkplus_trial', $stage);
				$notification->setSubject(Notifier::SUBJECT_TRIAL, [
					'stage' => $stage,
					'trialEnd' => $trialEnd,
				]);

				$this->notificationManager->notify($notification);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Failed to notify admins about the WerkPlus trial: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'exception' => $e,
			]);
		}
	}

	/** An die Gruppe `admin` laut entitlement-v1; `until` ist das gemeldete Laufzeitende. */
	public function notifyAdminsAboutWerkPlusEnd(int $until): void {
		foreach ($this->getAdminUserIds() as $adminUserId) {
			try {
				$notification = $this->notificationManager->createNotification();
				$notification->setApp(Application::APP_ID);
				$notification->setUser($adminUserId);
				$notification->setDateTime(new \DateTime());
				$notification->setObject(Notifier::OBJECT_WERKPLUS_END, (string)$until);
				$notification->setSubject(Notifier::SUBJECT_WERKPLUS_END, ['until' => $until]);

				$this->notificationManager->notify($notification);
			} catch (\Throwable $e) {
				$this->logger->warning('VertragsWerk: Meldung zum Ende von WerkPlus nicht zugestellt', [
					'app' => Application::APP_ID,
					'reason' => get_class($e) . ': ' . $e->getMessage(),
				]);
			}
		}
	}

	/**
	 * @return string[]
	 */
	private function getAdminUserIds(): array {
		$adminGroup = $this->groupManager->get('admin');
		if ($adminGroup === null) {
			return [];
		}

		$userIds = [];
		foreach ($adminGroup->getUsers() as $user) {
			$userIds[] = $user->getUID();
		}

		return $userIds;
	}
}
