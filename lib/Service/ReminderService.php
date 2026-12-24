<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

use DateTime;
use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Db\ContractMapper;
use OCA\ContractManager\Db\ReminderOptOutMapper;
use OCA\ContractManager\Db\ReminderSent;
use OCA\ContractManager\Db\ReminderSentMapper;
use OCA\ContractManager\Notification\NotificationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeZone;
use Psr\Log\LoggerInterface;

/**
 * Service for checking contracts and sending reminders
 *
 * Supports two reminder timepoints:
 * - First reminder: X days before cancellation deadline (default: 14 days)
 * - Final reminder: Y days before cancellation deadline (default: 3 days)
 *
 * Reminders are delivered per recipient: every user who may see the contract
 * (subject to their personal mode and per-contract opt-out) is reminded via
 * their own channels (e-mail, their personal Talk chat and/or the Nextcloud bell), using their own
 * lead time. See docs/design-reminder-recipients.md (#157 + #172).
 */
class ReminderService {

	public function __construct(
		private ContractMapper $contractMapper,
		private ReminderSentMapper $reminderSentMapper,
		private SettingsService $settingsService,
		private TalkService $talkService,
		private EmailService $emailService,
		private LoggerInterface $logger,
		private PermissionService $permissionService,
		private ReminderOptOutMapper $optOutMapper,
		private ITimeFactory $timeFactory,
		private IDateTimeZone $dateTimeZone,
		private ResponsibilityService $responsibility,
		private NotificationService $notifications,
	) {
	}

	/**
	 * Today as a calendar day, at 00:00 in the PHP runtime zone (UTC in
	 * Nextcloud) — the same form in which contract dates come out of the
	 * database, so comparisons stay pure day comparisons (#512).
	 *
	 * The day itself is taken in the recipient's timezone, or in the server's
	 * default timezone when no user is involved. Taking it from the UTC clock
	 * would still yield yesterday between 00:00 and 01:00/02:00 local time.
	 */
	private function today(?string $userId = null): DateTime {
		$zone = $userId === null
			? $this->dateTimeZone->getDefaultTimeZone()
			: $this->dateTimeZone->getTimeZone(false, $userId);
		$day = $this->timeFactory->getDateTime('now', $zone)->format('Y-m-d');
		return new DateTime($day);
	}

	/**
	 * Check all contracts and send reminders where needed
	 *
	 * @return int Number of reminders sent
	 */
	public function checkAndSendReminders(): int {
		$remindersSent = 0;
		$contracts = $this->contractMapper->findContractsNeedingReminder();
		$accessUsers = $this->permissionService->getAllUsersWithAccess();

		foreach ($contracts as $contract) {
			if (!$this->isContractEligibleForReminder($contract)) {
				continue;
			}
			if ($this->getReminderDeadline($contract) === null) {
				continue;
			}

			foreach ($this->getRecipients($contract, $accessUsers) as $userId) {
				// One "today" per recipient, so check and mark cannot straddle midnight
				$today = $this->today($userId);

				// Pre-compute to avoid double DB query when both windows are active
				$sendFinal = $this->shouldSendFinalReminder($contract, $userId, $today);

				// Check for first reminder — skip if final reminder is also due to avoid two emails on the same day
				if ($this->shouldSendFirstReminder($contract, $userId, $today) && !$sendFinal) {
					if ($this->deliverReminder($contract, $userId, 'first', $today)) {
						$remindersSent++;
					}
				}

				// Check for final reminder
				if ($sendFinal && $this->deliverReminder($contract, $userId, 'final', $today)) {
					$remindersSent++;
				}
			}
		}

		return $remindersSent;
	}

	/**
	 * Deliver a reminder to a single recipient and mark it sent.
	 *
	 * @return bool True if at least one channel delivered the reminder
	 */
	private function deliverReminder(Contract $contract, string $userId, string $type, DateTime $today): bool {
		try {
			$delivered = $this->sendReminders($contract, $userId, $type, $today);
			if ($delivered) {
				$this->markReminderSent($contract, $userId, $type, $today);
				$this->logger->debug('Sent cancellation reminder', [
					'app' => Application::APP_ID,
					'contractId' => $contract->getId(),
					'type' => $type,
				]);
			}
			return $delivered;
		} catch (\Exception $e) {
			$this->logger->error('Failed to send reminder: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'contractId' => $contract->getId(),
				'type' => $type,
				'exception' => $e,
			]);
			return false;
		}
	}

	/**
	 * Determine which users should receive reminders for a contract.
	 *
	 * Single rule: a user is a recipient if they may see the contract,
	 * their mode includes it, and they have not opted out.
	 *
	 * @param string[] $accessUsers Users with app access (admins + editors + viewers)
	 * @return string[] Recipient user IDs
	 */
	private function getRecipients(Contract $contract, array $accessUsers): array {
		// Creator and responsible users (incl. group members) are always candidates, even without a role.
		$owners = $this->responsibility->effectiveOwnerUids($contract);
		$candidates = array_unique([...$accessUsers, $contract->getCreatedBy(), ...$owners]);
		$optedOut = array_flip($this->optOutMapper->findOptedOutUsers($contract->getId()));

		$recipients = [];
		foreach ($candidates as $userId) {
			if ($userId === '' || isset($optedOut[$userId])) {
				continue;
			}
			if (!in_array($userId, $owners, true) && !$this->permissionService->canUserSeeContract($contract, $userId)) {
				continue;
			}
			$mode = $this->settingsService->getUserReminderMode($userId);
			if ($mode === SettingsService::REMINDER_MODE_NONE) {
				continue;
			}
			// "own" counts on the effective owners (responsible person or group members, else creator).
			if ($mode === SettingsService::REMINDER_MODE_OWN && !in_array($userId, $owners, true)) {
				continue;
			}
			$recipients[] = $userId;
		}

		return $recipients;
	}

	/**
	 * Effective first-reminder lead time for a user:
	 * personal setting > per-contract override > admin default.
	 */
	private function getEffectiveDays1(Contract $contract, string $userId): int {
		$personal = $this->settingsService->getUserReminderDays1($userId);
		if ($personal !== null) {
			return $personal;
		}
		$override = $contract->getReminderDays();
		if ($override !== null) {
			return $override;
		}
		return $this->settingsService->getReminderDays1();
	}

	/**
	 * Effective final-reminder lead time for a user:
	 * personal setting > admin default. (No per-contract override for the final reminder.)
	 */
	private function getEffectiveDays2(string $userId): int {
		$personal = $this->settingsService->getUserReminderDays2($userId);
		return $personal ?? $this->settingsService->getReminderDays2();
	}

	/**
	 * Get the effective end date for a contract, accounting for auto-renewal
	 *
	 * For auto_renewal contracts with an end date in the past, this method
	 * repeatedly adds the renewal period until the date is in the future.
	 *
	 * @param Contract $contract The contract
	 * @param DateTime|null $now Override for "now" (injectable for tests; defaults to today in the server's timezone)
	 * @return DateTime|null The effective end date, or null if no end date set
	 */
	public function getEffectiveEndDate(Contract $contract, ?DateTime $now = null): ?DateTime {
		$endDate = $contract->getEndDate();
		if ($endDate === null) {
			return null;
		}

		$contractType = $contract->getContractType();
		$renewalPeriod = $contract->getRenewalPeriod();

		if ($contractType !== 'auto_renewal' || empty($renewalPeriod)) {
			return clone $endDate;
		}

		// The end day itself still belongs to the current period.
		$today = (clone ($now ?? $this->today()))->setTime(0, 0);
		$effective = clone $endDate;

		if ($effective >= $today) {
			return $effective;
		}

		// Parse renewal period (e.g., "12 months", "1 year")
		if (!preg_match('/^(\d+)\s+(day|days|week|weeks|month|months|year|years)$/i', trim($renewalPeriod), $matches)) {
			return clone $endDate;
		}

		$value = (int) $matches[1];
		$unit = strtolower(rtrim($matches[2], 's'));

		// Calculate number of periods needed mathematically (O(1) instead of O(n))
		$diffDays = (int) $today->diff($effective)->format('%a');
		$periodsNeeded = 0;

		if ($unit === 'day') {
			$periodsNeeded = (int) ceil($diffDays / $value);
		} elseif ($unit === 'week') {
			$periodsNeeded = (int) ceil($diffDays / ($value * 7));
		} elseif ($unit === 'month') {
			$periodsNeeded = (int) ceil($diffDays / ($value * 30.44));
		} elseif ($unit === 'year') {
			$periodsNeeded = (int) ceil($diffDays / ($value * 365.25));
		}

		// Jump directly to the estimated period
		$totalValue = $value * $periodsNeeded;
		$effective->modify("+{$totalValue} {$unit}");

		// Adjust if estimate was slightly off (max 3 iterations for month-length variance)
		while ($effective < $today) {
			$effective->modify("+{$value} {$unit}");
		}

		return $effective;
	}

	/**
	 * Calculate the cancellation deadline based on end date and cancellation period
	 * Uses conservative month-end calculation (1 month before March 31 = Feb 28, not Feb 31)
	 *
	 * @param DateTime|null $now Override for "now" (defaults to today in the server's timezone)
	 */
	public function calculateCancellationDeadline(Contract $contract, ?DateTime $now = null): ?DateTime {
		$now = $now ?? $this->today();
		$endDate = $this->getEffectiveEndDate($contract, $now);
		$cancellationPeriod = $contract->getCancellationPeriod();

		if ($endDate === null || empty($cancellationPeriod)) {
			return null;
		}

		// Parse cancellation period (e.g., "3 months", "14 days", "1 year")
		if (!preg_match('/^(\d+)\s+(day|days|week|weeks|month|months|year|years)$/i', trim($cancellationPeriod), $matches)) {
			return null;
		}

		$value = (int) $matches[1];
		$unit = strtolower($matches[2]);

		// Normalize unit to singular
		$unit = rtrim($unit, 's');

		$deadlineType = $contract->getCancellationDeadlineType();
		$deadline = $this->applyDeadlineType($this->subtractPeriodFromDate(clone $endDate, $value, $unit), $deadlineType);

		// For auto_renewal: if cancellation deadline is past, the contract will
		// renew — advance to the next period where the deadline is in the future.
		// The deadline-type transform is applied to each candidate BEFORE the
		// past-check, so a "month_end" deadline that is still upcoming this period
		// is not skipped to the next year.
		$contractType = $contract->getContractType();
		$renewalPeriod = $contract->getRenewalPeriod();
		if ($contractType === 'auto_renewal' && !empty($renewalPeriod)) {
			// The deadline day itself is still open for cancellation.
			$today = (clone $now)->setTime(0, 0);
			while ($deadline < $today) {
				$endDate = $this->addPeriodToDate($endDate, $renewalPeriod);
				if ($endDate === null) {
					break;
				}
				$deadline = $this->applyDeadlineType($this->subtractPeriodFromDate(clone $endDate, $value, $unit), $deadlineType);
			}
		}

		return $deadline;
	}

	/**
	 * Apply the cancellation-deadline-type transform.
	 *
	 * 'month_end' moves the deadline to the last calendar day of its month
	 * (regardless of weekend/holiday, #159). 'normal' (and anything else) leaves
	 * the deadline untouched.
	 */
	private function applyDeadlineType(DateTime $deadline, string $deadlineType): DateTime {
		if ($deadlineType === Contract::DEADLINE_TYPE_MONTH_END) {
			$deadline = (clone $deadline)->modify('last day of this month');
		}
		return $deadline;
	}

	/**
	 * Subtract a parsed period (value + unit) from a date with month-end safety.
	 */
	private function subtractPeriodFromDate(DateTime $date, int $value, string $unit): DateTime {
		if ($unit === 'month') {
			$originalDay = (int) $date->format('d');
			$date->modify("-{$value} month");
			$newDay = (int) $date->format('d');
			if ($newDay > $originalDay || ($originalDay > 28 && $newDay < $originalDay)) {
				$date->modify('last day of previous month');
			}
		} elseif ($unit === 'year') {
			// Same leap-year safety as months: 2024-02-29 - 1 year → 2023-02-28 not 2023-03-01
			$originalDay = (int) $date->format('d');
			$date->modify("-{$value} year");
			$newDay = (int) $date->format('d');
			if ($originalDay > 28 && $newDay < $originalDay) {
				$date->modify('last day of previous month');
			}
		} elseif ($unit === 'week') {
			$date->modify("-{$value} week");
		} else {
			$date->modify("-{$value} day");
		}
		return $date;
	}

	/**
	 * Add a renewal period string (e.g. "12 months") to a date.
	 */
	private function addPeriodToDate(DateTime $date, string $periodString): ?DateTime {
		if (!preg_match('/^(\d+)\s+(day|days|week|weeks|month|months|year|years)$/i', trim($periodString), $matches)) {
			return null;
		}
		$val = (int) $matches[1];
		$u = rtrim(strtolower($matches[2]), 's');
		$result = clone $date;
		if ($u === 'month') {
			// Month-end overflow: Jan 31 + 1 month → Feb 31 doesn't exist → PHP gives
			// Mar 3, not Feb 28. Clamp back to the last day of the intended month to
			// keep the anchor consistent across renewal cycles (mirrors JS addPeriod).
			$originalDay = (int) $result->format('d');
			$result->modify("+{$val} month");
			if ((int) $result->format('d') !== $originalDay) {
				$result->modify('last day of previous month');
			}
		} else {
			$result->modify("+{$val} {$u}");
		}
		return $result;
	}

	/**
	 * Get the relevant deadline for reminder calculation
	 *
	 * For auto_renewal contracts: cancellation deadline (endDate minus cancellationPeriod)
	 * For fixed contracts: the end date itself (contract simply expires)
	 * For cancelled contracts: the day they run out
	 *
	 * @param string|null $userId Recipient whose "today" applies (server timezone if null)
	 * @param DateTime|null $today Already determined "today" of that recipient
	 */
	public function getReminderDeadline(Contract $contract, ?string $userId = null, ?DateTime $today = null): ?DateTime {
		if ($contract->getStatus() === Contract::STATUS_CANCELLED) {
			// A cancelled contract does not renew: it runs out on "cancelled to", else on its end date.
			$end = $contract->getCancelledTo() ?? $contract->getEndDate();
			return $end !== null ? clone $end : null;
		}
		$today = $today ?? $this->today($userId);
		if ($contract->getContractType() === 'auto_renewal') {
			return $this->calculateCancellationDeadline($contract, $today);
		}
		// Fixed: reminder is tied to the end date directly
		return $this->getEffectiveEndDate($contract, $today);
	}

	/**
	 * What a reminder for this contract would say to this user right now, or null once there is nothing to remind about.
	 *
	 * @return array{kind: string, deadline: DateTime}|null
	 */
	public function currentReminder(Contract $contract, string $userId): ?array {
		if ($contract->isDeleted() || !$this->isContractEligibleForReminder($contract)) {
			return null;
		}
		$today = $this->today($userId);
		$deadline = $this->getReminderDeadline($contract, $userId, $today);
		if ($deadline === null || $deadline < $today) {
			return null;
		}

		return ['kind' => $this->reminderKind($contract), 'deadline' => $deadline];
	}

	private function reminderKind(Contract $contract): string {
		return match (true) {
			$contract->getStatus() === Contract::STATUS_CANCELLED => 'cancelled',
			$contract->getContractType() === Contract::TYPE_AUTO_RENEWAL => 'cancellation',
			default => 'expiry',
		};
	}

	/**
	 * Every upcoming deadline a given user would be reminded about — the exact
	 * same eligibility, access and reminder-mode rules as the notifications, but
	 * across ALL future deadlines rather than only the active reminder window.
	 *
	 * This is the single source of truth for the passive ICS calendar feed
	 * (#68): the calendar shows precisely the dates the user is reminded about,
	 * nothing more.
	 *
	 * @return array<array{contract: Contract, deadline: DateTime}>
	 */
	public function getUpcomingDeadlinesForUser(string $userId): array {
		$today = $this->today($userId);
		$accessUsers = $this->permissionService->getAllUsersWithAccess();
		$result = [];
		$contracts = [
			...$this->contractMapper->findByStatus(Contract::STATUS_ACTIVE),
			...$this->contractMapper->findByStatus(Contract::STATUS_CANCELLED),
		];
		foreach ($contracts as $contract) {
			// findByStatus also returns contracts in the trash.
			if ($contract->getDeletedAt() !== null || !$this->isContractEligibleForReminder($contract)) {
				continue;
			}
			$deadline = $this->getReminderDeadline($contract, $userId, $today);
			if ($deadline === null) {
				continue;
			}
			// Match shouldSendFirstReminder()/shouldSendFinalReminder(): a deadline
			// that has already passed (e.g. a fixed contract nobody archived yet)
			// never triggers a notification, so it must not show up here either.
			if ($deadline < $today) {
				continue;
			}
			if (!in_array($userId, $this->getRecipients($contract, $accessUsers), true)) {
				continue;
			}
			$result[] = ['contract' => $contract, 'deadline' => $deadline];
		}
		return $result;
	}

	/**
	 * Check if the first reminder should be sent to a recipient for this contract
	 */
	public function shouldSendFirstReminder(Contract $contract, string $userId, ?DateTime $today = null): bool {
		$today = $today ?? $this->today($userId);
		if (!$this->isContractEligibleForReminder($contract)) {
			return false;
		}

		$deadline = $this->getReminderDeadline($contract, $userId, $today);
		if ($deadline === null) {
			return false;
		}

		// Effective lead time: personal > contract override > admin default
		$reminderDays = $this->getEffectiveDays1($contract, $userId);
		$reminderDate = clone $deadline;
		$reminderDate->modify("-{$reminderDays} days");

		// Check if we're within the first reminder window (calendar days in the recipient's timezone)
		if ($today < $reminderDate) {
			return false; // Too early
		}
		if ($deadline < $today) {
			return false; // Too late, deadline passed
		}

		// Check if first reminder was already sent to this recipient
		$reminderType = $this->getReminderType($contract, 'first', $today);
		if ($this->reminderSentMapper->hasBeenSent($contract->getId(), $reminderType, $userId)) {
			return false;
		}

		return true;
	}

	/**
	 * Check if the final reminder should be sent to a recipient for this contract
	 */
	public function shouldSendFinalReminder(Contract $contract, string $userId, ?DateTime $today = null): bool {
		$today = $today ?? $this->today($userId);
		if (!$this->isContractEligibleForReminder($contract)) {
			return false;
		}

		$deadline = $this->getReminderDeadline($contract, $userId, $today);
		if ($deadline === null) {
			return false;
		}

		$days1 = $this->getEffectiveDays1($contract, $userId);
		$reminderDays = $this->getEffectiveDays2($userId);

		// If the effective first reminder fires at the same time or later than the
		// final reminder window, suppress the final reminder — it would be redundant
		// and confusing. Example: per-contract override = 2 days, days2 = 3 days.
		if ($days1 <= $reminderDays) {
			return false;
		}

		$reminderDate = clone $deadline;
		$reminderDate->modify("-{$reminderDays} days");

		// Check if we're within the final reminder window (calendar days in the recipient's timezone)
		if ($today < $reminderDate) {
			return false; // Too early
		}
		if ($deadline < $today) {
			return false; // Too late, deadline passed
		}

		// Check if final reminder was already sent to this recipient
		$reminderType = $this->getReminderType($contract, 'final', $today);
		if ($this->reminderSentMapper->hasBeenSent($contract->getId(), $reminderType, $userId)) {
			return false;
		}

		return true;
	}

	/**
	 * Check if a contract is eligible for any reminder
	 */
	private function isContractEligibleForReminder(Contract $contract): bool {
		if (!in_array($contract->getStatus(), [Contract::STATUS_ACTIVE, Contract::STATUS_CANCELLED], true)) {
			return false;
		}
		if (!$contract->getReminderEnabled()) {
			return false;
		}
		if ($contract->getArchived()) {
			return false;
		}

		return true;
	}

	/**
	 * Get a unique reminder type identifier for this contract/period
	 *
	 * @param Contract $contract The contract
	 * @param string $type 'first' or 'final'
	 * @param DateTime $today The recipient's "today" (decides the renewal period)
	 * @return string Unique identifier
	 */
	private function getReminderType(Contract $contract, string $type, DateTime $today): string {
		if ($contract->getStatus() === Contract::STATUS_CANCELLED) {
			$endDateStr = $this->getReminderDeadline($contract)?->format('Y-m-d') ?? 'unknown';
			return "expiry_{$endDateStr}_{$type}";
		}
		// Use effective end date so auto-renewal contracts get new reminders per renewal period
		$effectiveEnd = $this->getEffectiveEndDate($contract, $today);
		$endDateStr = $effectiveEnd?->format('Y-m-d') ?? 'unknown';
		$prefix = $contract->getContractType() === 'auto_renewal' ? 'cancellation' : 'expiry';
		return "{$prefix}_{$endDateStr}_{$type}";
	}

	/**
	 * Send the reminder for a contract to a single recipient via their channels.
	 *
	 * @param Contract $contract The contract
	 * @param string $userId The recipient
	 * @param string $reminderType 'first' or 'final'
	 * @param DateTime $today The recipient's "today"
	 * @return bool True if at least one channel delivered the reminder
	 */
	private function sendReminders(Contract $contract, string $userId, string $reminderType, DateTime $today): bool {
		$deadline = $this->getReminderDeadline($contract, $userId, $today);
		if ($deadline === null) {
			return false;
		}

		$deadlineFormatted = $deadline->format('d.m.Y');
		// 'cancelled' selects the "runs out" wording; otherwise the contract type does.
		$contractType = $contract->getStatus() === Contract::STATUS_CANCELLED ? Contract::STATUS_CANCELLED : $contract->getContractType();
		$delivered = false;

		// 1. Send to the user's personal Talk chat if they configured one
		$talkToken = $this->settingsService->getUserTalkChatToken($userId);
		if ($talkToken !== null && $this->talkService->isTalkAvailable()) {
			try {
				if ($this->talkService->sendReminderMessage($talkToken, $contract->getName(), $deadlineFormatted, $reminderType, $contractType, $userId)) {
					$delivered = true;
				}
			} catch (\Exception $e) {
				$this->logger->warning('Failed to send Talk reminder: ' . $e->getMessage(), [
					'app' => Application::APP_ID,
					'contractId' => $contract->getId(),
				]);
			}
		}

		// 2. Send E-Mail if the user has enabled it
		if ($this->settingsService->getUserEmailReminder($userId)) {
			try {
				if ($this->emailService->sendReminder($contract, $userId, $deadlineFormatted, $reminderType, $contractType)) {
					$delivered = true;
				}
			} catch (\Exception $e) {
				$this->logger->warning('Failed to send Email reminder: ' . $e->getMessage(), [
					'app' => Application::APP_ID,
					'contractId' => $contract->getId(),
				]);
			}
		}

		// 3. Nextcloud notification (bell and mobile app); the Notifier drops it for accounts without a role
		if ($this->settingsService->getUserNotificationReminder($userId) && $this->permissionService->hasAccess($userId)) {
			try {
				if ($this->notifications->notifyDeadlineReminder($contract, $userId, $reminderType, $this->reminderKind($contract), $deadline)) {
					$delivered = true;
				}
			} catch (\Exception $e) {
				$this->logger->warning('Failed to send notification reminder: ' . $e->getMessage(), [
					'app' => Application::APP_ID,
					'contractId' => $contract->getId(),
				]);
			}
		}

		return $delivered;
	}

	/**
	 * Mark a reminder as sent to a specific recipient
	 *
	 * @param Contract $contract The contract
	 * @param string $userId The recipient
	 * @param string $type 'first' or 'final'
	 * @param DateTime $today The recipient's "today" (same as in the check)
	 */
	private function markReminderSent(Contract $contract, string $userId, string $type, DateTime $today): void {
		$reminder = new ReminderSent();
		$reminder->setContractId($contract->getId());
		$reminder->setReminderType($this->getReminderType($contract, $type, $today));
		$reminder->setSentAt(new DateTime());
		$reminder->setSentTo($userId);

		$this->reminderSentMapper->insert($reminder);
	}
}
