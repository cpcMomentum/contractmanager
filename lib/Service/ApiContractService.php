<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

use DateTime;
use OCA\ContractManager\Api\ContractListQuery;
use OCA\ContractManager\Controller\ReportController;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Mcp\ContractAccess;
use OCP\Files\File;

/** Contracts as the mobile API v1 hands them out, always read through what the user may see in the list. */
class ApiContractService {

	/** Letters that sort with their base letter, so umlauts do not land behind Z. */
	private const FOLD = ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'æ' => 'ae', 'œ' => 'oe', 'š' => 's', 'ž' => 'z', 'ł' => 'l', 'ś' => 's', 'ć' => 'c', 'ń' => 'n', 'ř' => 'r', 'č' => 'c'];

	public function __construct(
		private ContractService $contracts,
		private PermissionService $permissions,
		private ContractAccess $access,
		private ContractFigures $figures,
		private SettingsService $settings,
		private CategoryService $categories,
		private ReportService $reports,
		private ContractDocumentService $documents,
		private EntitlementService $entitlement,
	) {
	}

	/** @return array{items: list<array<string, mixed>>, total: int} */
	public function list(string $userId, ContractListQuery $query): array {
		$isAdmin = $this->permissions->isAdmin($userId);
		$source = $query->archived
			? $this->contracts->findArchivedVisible($userId, $isAdmin)
			: $this->contracts->findAllVisible($userId, $isAdmin);

		$today = $this->reports->today($userId);
		$names = $this->categoryNames();
		$reminderDays = $this->settings->getReminderDays1();

		$rows = [];
		foreach ($source as $contract) {
			$row = $this->summary($contract, $today, $names, $reminderDays);
			if ($query->status !== null && $row['displayStatus'] !== $query->status) {
				continue;
			}
			if ($query->categoryId !== null && $row['categoryId'] !== $query->categoryId) {
				continue;
			}
			if ($query->search !== '' && !$this->matches($row, $query->search)) {
				continue;
			}
			$rows[] = $row;
		}

		usort($rows, match ($query->sort) {
			ContractListQuery::SORT_NAME => static fn (array $a, array $b): int => self::byName($a, $b),
			ContractListQuery::SORT_END_DATE => static fn (array $a, array $b): int => self::dateFirst($a['endDate'], $b['endDate']) ?: self::byName($a, $b),
			default => static fn (array $a, array $b): int => self::dateFirst($a['nextCancellationDeadline'] ?? $a['runsUntil'], $b['nextCancellationDeadline'] ?? $b['runsUntil']) ?: self::byName($a, $b),
		});

		return ['items' => array_slice($rows, $query->offset, $query->limit), 'total' => count($rows)];
	}

	/** @return array<string, mixed>|null Null for missing, trashed and invisible contracts alike. */
	public function find(string $userId, int $id): ?array {
		$contract = $this->readable($userId, $id);
		if ($contract === null) {
			return null;
		}

		$customFields = [];
		for ($i = 1; $i <= 3; $i++) {
			if ($this->settings->getCustomFieldEnabled($i)) {
				$customFields[] = ['label' => $this->settings->getCustomFieldLabel($i), 'value' => $contract->{'getCustomField' . $i}()];
			}
		}

		return $this->summary($contract, $this->reports->today($userId), $this->categoryNames(), $this->settings->getReminderDays1()) + [
			'cancellationPeriod' => $contract->getCancellationPeriod() ?: null,
			'cancellationDeadlineType' => $contract->getCancellationDeadlineType(),
			'renewalPeriod' => $contract->getRenewalPeriod(),
			'reminderEnabled' => (bool)$contract->getReminderEnabled(),
			'reminderDays' => $contract->getReminderDays(),
			'notes' => $contract->getNotes(),
			'customFields' => $customFields,
			'responsibleUser' => $contract->getResponsibleUser(),
			'createdBy' => $contract->getCreatedBy(),
			'createdAt' => $contract->getCreatedAt()?->format('c'),
			'updatedAt' => $contract->getUpdatedAt()?->format('c'),
			'document' => $this->documents->describe($contract, $userId),
		];
	}

	public function openDocument(string $userId, int $id): ?File {
		$contract = $this->readable($userId, $id);

		return $contract === null ? null : $this->documents->open($contract, $userId);
	}

	/**
	 * Earliest first; the same dates as the list and the reminders.
	 *
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function deadlines(string $userId, int $days, int $limit, int $offset = 0): array {
		$today = $this->reports->today($userId);
		$until = (clone $today)->modify('+' . $days . ' days');
		$inWindow = static fn (?DateTime $date): bool => $date !== null
			&& ContractFigures::day($date) >= $today
			&& ContractFigures::day($date) < $until;

		$rows = [];
		foreach ($this->contracts->findAllVisible($userId, $this->permissions->isAdmin($userId)) as $contract) {
			$deadline = $this->figures->nextCancellationDeadline($contract, $today);
			if ($deadline !== null && $inWindow($deadline)) {
				$rows[] = $this->deadlineRow($contract, 'cancellation_deadline', $deadline, $today);
			}
			$runsUntil = $this->figures->runsUntil($contract, $today);
			if ($runsUntil !== null && $inWindow($runsUntil)) {
				$renews = $contract->getStatus() === Contract::STATUS_ACTIVE && $contract->getContractType() === Contract::TYPE_AUTO_RENEWAL;
				$rows[] = $this->deadlineRow($contract, $renews ? 'renewal' : 'end', $runsUntil, $today);
			}
		}
		usort($rows, static fn (array $a, array $b): int => $a['date'] <=> $b['date'] ?: self::byName($a, $b) ?: $a['kind'] <=> $b['kind']);

		return ['items' => array_slice($rows, $offset, $limit), 'total' => count($rows)];
	}

	/**
	 * Sums per currency and amount type, in total and, with WerkPlus, per category; the per-vendor breakdown stays with the reports.
	 *
	 * @return array<string, mixed>
	 */
	public function costs(string $userId): array {
		$overview = $this->reports->costOverview($userId, $this->permissions->isAdmin($userId));
		$sums = static fn (array $list, bool $labelled): array => array_map(static function (array $sum) use ($labelled): array {
			$row = [
				'currency' => $sum['currency'],
				'amountType' => $sum['amountType'],
				'count' => $sum['count'],
				'costs' => round($sum['costs'], 2),
				'income' => round($sum['income'], 2),
				'monthly' => round($sum['monthly'], 2),
				'yearly' => round($sum['yearly'], 2),
			];

			return $labelled ? ['label' => $sum['label']] + $row : $row;
		}, $list);

		$byCategory = $this->entitlement->hasFeature(ReportController::FLAG);

		return [
			'today' => $overview['today']->format('Y-m-d'),
			'hasIncome' => $overview['hasIncome'],
			'totals' => $sums($overview['totals'], false),
			'byCategoryAvailable' => $byCategory,
			'byCategory' => $byCategory ? $sums($overview['byCategory'], true) : [],
			'irregularCount' => count($overview['irregular']),
		];
	}

	private function readable(string $userId, int $id): ?Contract {
		return $this->access->readable($userId, $id);
	}

	/**
	 * @param array<int, string> $categoryNames
	 * @return array<string, mixed>
	 */
	private function summary(Contract $contract, DateTime $today, array $categoryNames, int $reminderDays): array {
		$categoryId = $contract->getCategoryId();
		$cost = ContractFigures::cost($contract);
		$date = static fn (?\DateTimeInterface $d): ?string => $d?->format('Y-m-d');

		return [
			'id' => $contract->getId(),
			'name' => $contract->getName(),
			'vendor' => $contract->getVendor(),
			'status' => $contract->getStatus(),
			'displayStatus' => $this->figures->displayStatus($contract, $today, $reminderDays),
			'categoryId' => $categoryId,
			'categoryName' => $categoryId === null ? null : ($categoryNames[$categoryId] ?? null),
			'contractType' => $contract->getContractType(),
			'startDate' => $date($contract->getStartDate()),
			'endDate' => $date($contract->getEndDate()),
			'runsUntil' => $date($this->figures->runsUntil($contract, $today)),
			'nextCancellationDeadline' => $date($this->figures->nextCancellationDeadline($contract, $today)),
			'cancelledOn' => $date($contract->getCancelledOn()),
			'cancelledTo' => $date($contract->getCancelledTo()),
			'cost' => $contract->getCost(),
			'currency' => $contract->getCurrency() ?: 'EUR',
			'costInterval' => $contract->getCostInterval(),
			'amountType' => $contract->getAmountType(),
			'monthlyCost' => $cost === null ? null : $this->monthly($cost, $contract->getCostInterval()),
			'isPrivate' => (bool)$contract->getIsPrivate(),
			'archived' => (bool)$contract->getArchived(),
			'hasDocument' => trim((string)$contract->getMainDocument()) !== '',
		];
	}

	private function monthly(float $cost, ?string $interval): ?float {
		$monthly = ContractFigures::monthlyCost($cost, $interval);

		return $monthly === null ? null : round($monthly, 2);
	}

	/** @param array<string, mixed> $row */
	private function matches(array $row, string $search): bool {
		foreach (['name', 'vendor', 'categoryName'] as $field) {
			if ($row[$field] !== null && mb_stripos((string)$row[$field], $search) !== false) {
				return true;
			}
		}

		return false;
	}

	/** @param array<string, mixed> $a @param array<string, mixed> $b */
	private static function byName(array $a, array $b): int {
		return strcmp(self::nameKey($a['name']), self::nameKey($b['name'])) ?: ($a['id'] ?? $a['contractId']) <=> ($b['id'] ?? $b['contractId']);
	}

	private static function nameKey(string $name): string {
		return strtr(mb_strtolower($name), self::FOLD);
	}

	/** Earlier dates first, rows without a date last. */
	private static function dateFirst(?string $a, ?string $b): int {
		return [$a === null, $a] <=> [$b === null, $b];
	}

	/** @return array<string, mixed> */
	private function deadlineRow(Contract $contract, string $kind, DateTime $date, DateTime $today): array {
		return [
			'contractId' => $contract->getId(),
			'name' => $contract->getName(),
			'vendor' => $contract->getVendor(),
			'kind' => $kind,
			'date' => $date->format('Y-m-d'),
			'daysLeft' => (int)$today->diff(ContractFigures::day($date))->format('%r%a'),
			'cancellationPeriod' => $contract->getCancellationPeriod() ?: null,
			'renewalPeriod' => $contract->getRenewalPeriod(),
		];
	}

	/** @return array<int, string> */
	private function categoryNames(): array {
		$names = [];
		foreach ($this->categories->findAll() as $category) {
			$names[(int)$category->getId()] = $category->getName();
		}

		return $names;
	}
}
