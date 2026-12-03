<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Mcp\Tools;

use DateTime;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Mcp\ContractAccess;
use OCA\ContractManager\Mcp\ContractPresenter;
use OCA\ContractManager\Mcp\Core\AuthenticatedCaller;
use OCA\ContractManager\Mcp\Core\Tool;
use OCA\ContractManager\Mcp\Core\ToolResult;
use OCA\ContractManager\Service\ContractFigures;

class UpcomingDeadlines implements Tool {

	public const KIND_CANCELLATION = 'cancellation_deadline';
	public const KIND_RENEWAL = 'renewal';
	public const KIND_END = 'end';

	public function __construct(
		private ContractAccess $access,
		private ContractPresenter $presenter,
		private ContractFigures $figures,
	) {
	}

	public function name(): string {
		return 'upcoming_deadlines';
	}

	public function title(): string {
		return 'Upcoming deadlines';
	}

	public function description(): string {
		return 'Lists what falls due in the next days among the user\'s current contracts, earliest first: '
			. '"cancellation_deadline" is the last day to cancel an auto-renewing contract, "renewal" the day it renews, '
			. '"end" the day a fixed-term or cancelled contract ends. Same calculation as the list and the reminders, '
			. 'in the user\'s timezone.';
	}

	public function inputSchema(): array {
		return [
			'type' => 'object',
			'properties' => [
				'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 366, 'description' => 'How many days ahead, including today. Default 30.'],
			],
			'additionalProperties' => false,
		];
	}

	public function annotations(): array {
		return ['readOnlyHint' => true];
	}

	public function call(AuthenticatedCaller $caller, array $arguments): ToolResult {
		$today = $this->presenter->today($caller->userId);
		$until = (clone $today)->modify('+' . ($arguments['days'] ?? 30) . ' days');
		$inWindow = static fn (?DateTime $date): bool => $date !== null
			&& ContractFigures::day($date) >= $today
			&& ContractFigures::day($date) < $until;

		$rows = [];
		foreach ($this->access->visible($caller->userId, false) as $contract) {
			$deadline = $this->figures->nextCancellationDeadline($contract, $today);
			if ($inWindow($deadline)) {
				$rows[] = $this->row($contract, self::KIND_CANCELLATION, $deadline, $today);
			}
			$runsUntil = $this->figures->runsUntil($contract, $today);
			if ($inWindow($runsUntil)) {
				$renews = $contract->getStatus() === Contract::STATUS_ACTIVE
					&& $contract->getContractType() === Contract::TYPE_AUTO_RENEWAL;
				$rows[] = $this->row($contract, $renews ? self::KIND_RENEWAL : self::KIND_END, $runsUntil, $today);
			}
		}
		usort($rows, static fn (array $a, array $b): int => [$a['date'], $a['name']] <=> [$b['date'], $b['name']]);

		return ToolResult::ok([
			'today' => ContractPresenter::date($today),
			'until' => ContractPresenter::date((clone $until)->modify('-1 day')),
			'deadlines' => array_slice($rows, 0, ToolResult::rowsThatFit($rows)),
			'total' => count($rows),
		]);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function row(Contract $contract, string $kind, DateTime $date, DateTime $today): array {
		return [
			'date' => ContractPresenter::date($date),
			'days_left' => (int)$today->diff(ContractFigures::day($date))->format('%r%a'),
			'kind' => $kind,
			'contract_id' => $contract->getId(),
			'name' => $contract->getName(),
			'vendor' => $contract->getVendor(),
			'cancellation_period' => $contract->getCancellationPeriod() ?: null,
			'renewal_period' => $contract->getRenewalPeriod(),
		];
	}
}
