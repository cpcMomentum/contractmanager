<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Mcp;

use DateTime;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Service\CategoryService;
use OCA\ContractManager\Service\ContractFigures;
use OCA\ContractManager\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeZone;

/** Verträge so, wie das Modell sie lesen soll: Felder in snake_case, Status und Fristen wie in der Liste. */
class ContractPresenter {

	/** @var array<int, string>|null */
	private ?array $categoryNames = null;

	public function __construct(
		private ContractFigures $figures,
		private SettingsService $settings,
		private CategoryService $categories,
		private ITimeFactory $time,
		private IDateTimeZone $zones,
	) {
	}

	/** Der Kalendertag in der Zeitzone der Person, wie in Liste und Berichten. */
	public function today(string $userId): DateTime {
		return new DateTime($this->time->getDateTime('now', $this->zones->getTimeZone(false, $userId))->format('Y-m-d'));
	}

	/**
	 * @return array<string, mixed>
	 */
	public function summary(Contract $contract, DateTime $today): array {
		$categoryId = $contract->getCategoryId();

		return [
			'id' => $contract->getId(),
			'name' => $contract->getName(),
			'vendor' => $contract->getVendor(),
			'status' => $contract->getStatus(),
			'display_status' => $this->figures->displayStatus($contract, $today, $this->settings->getReminderDays1()),
			'category' => $categoryId === null ? null : ['id' => $categoryId, 'name' => $this->categoryName($categoryId)],
			'contract_type' => $contract->getContractType(),
			'start_date' => self::date($contract->getStartDate()),
			'end_date' => self::date($contract->getEndDate()),
			'runs_until' => self::date($this->figures->runsUntil($contract, $today)),
			'next_cancellation_deadline' => self::date($this->figures->nextCancellationDeadline($contract, $today)),
			'cancelled_on' => self::date($contract->getCancelledOn()),
			'cancelled_to' => self::date($contract->getCancelledTo()),
			'cost' => $contract->getCost(),
			'currency' => $contract->getCurrency() ?: 'EUR',
			'cost_interval' => $contract->getCostInterval(),
			'amount_type' => $contract->getAmountType(),
			'private' => (bool)$contract->getIsPrivate(),
			'archived' => (bool)$contract->getArchived(),
			'responsible_user' => $contract->getResponsibleUser(),
			'responsible_group' => $contract->getResponsibleGroup(),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function detail(Contract $contract, DateTime $today): array {
		$customFields = [];
		for ($i = 1; $i <= 3; $i++) {
			if ($this->settings->getCustomFieldEnabled($i)) {
				$customFields[] = [
					'field' => 'custom_field_' . $i,
					'label' => $this->settings->getCustomFieldLabel($i),
					'value' => $contract->{'getCustomField' . $i}(),
				];
			}
		}

		return $this->summary($contract, $today) + [
			'cancellation_period' => $contract->getCancellationPeriod() ?: null,
			'cancellation_deadline_type' => $contract->getCancellationDeadlineType(),
			'renewal_period' => $contract->getRenewalPeriod(),
			'reminder_enabled' => (bool)$contract->getReminderEnabled(),
			'reminder_days' => $contract->getReminderDays(),
			'notes' => $contract->getNotes(),
			'custom_fields' => $customFields,
			'contract_folder' => $contract->getContractFolder(),
			'main_document' => $contract->getMainDocument(),
			'created_by' => $contract->getCreatedBy(),
			'created_at' => $contract->getCreatedAt()?->format('c'),
			'updated_at' => $contract->getUpdatedAt()?->format('c'),
		];
	}

	private function categoryName(int $id): ?string {
		if ($this->categoryNames === null) {
			$this->categoryNames = [];
			foreach ($this->categories->findAll() as $category) {
				$this->categoryNames[(int)$category->getId()] = $category->getName();
			}
		}

		return $this->categoryNames[$id] ?? null;
	}

	public static function date(?\DateTimeInterface $date): ?string {
		return $date?->format('Y-m-d');
	}
}
