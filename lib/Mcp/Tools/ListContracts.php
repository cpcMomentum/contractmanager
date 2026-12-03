<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Mcp\Tools;

use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Mcp\ContractAccess;
use OCA\ContractManager\Mcp\ContractPresenter;
use OCA\ContractManager\Mcp\Core\AuthenticatedCaller;
use OCA\ContractManager\Mcp\Core\Cursor;
use OCA\ContractManager\Mcp\Core\Tool;
use OCA\ContractManager\Mcp\Core\ToolResult;

class ListContracts implements Tool {

	private const PAGE = 50;

	public function __construct(
		private ContractAccess $access,
		private ContractPresenter $presenter,
	) {
	}

	public function name(): string {
		return 'list_contracts';
	}

	public function title(): string {
		return 'List contracts';
	}

	public function description(): string {
		return 'Lists the contracts the user can see, sorted by end date. Filters combine with AND. '
			. 'Without archived: true only current contracts; archived: true lists only archived ones. '
			. 'Returns id, name, vendor, status, display_status, category, term, next cancellation deadline and cost. '
			. 'Use get_contract for notes and custom fields. If next_cursor is set, call again with it for more.';
	}

	public function inputSchema(): array {
		return [
			'type' => 'object',
			'properties' => [
				'archived' => ['type' => 'boolean', 'description' => 'true lists archived contracts instead of current ones.'],
				'category_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only contracts in this category (see list_categories).'],
				'status' => ['type' => 'string', 'enum' => [Contract::STATUS_ACTIVE, Contract::STATUS_CANCELLED, Contract::STATUS_ENDED], 'description' => 'Only contracts with this stored status.'],
				'vendor' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Only contracts whose vendor contains this text, case-insensitive.'],
				'query' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Only contracts whose name or vendor contains this text, case-insensitive.'],
				'cursor' => ['type' => 'string', 'maxLength' => 100, 'description' => 'next_cursor from the previous call.'],
			],
			'additionalProperties' => false,
		];
	}

	public function annotations(): array {
		return ['readOnlyHint' => true];
	}

	public function call(AuthenticatedCaller $caller, array $arguments): ToolResult {
		$offset = Cursor::decode($arguments['cursor'] ?? null);
		if ($offset === null) {
			return ToolResult::error('Invalid cursor. Start again without cursor.');
		}

		$contracts = array_values(array_filter(
			$this->access->visible($caller->userId, ($arguments['archived'] ?? false) === true),
			fn (Contract $contract): bool => $this->matches($contract, $arguments),
		));

		$today = $this->presenter->today($caller->userId);
		$page = array_map(
			fn (Contract $contract): array => $this->presenter->summary($contract, $today),
			array_slice($contracts, $offset, self::PAGE),
		);
		$page = array_slice($page, 0, ToolResult::rowsThatFit($page));
		$next = $offset + count($page);

		return ToolResult::ok([
			'contracts' => $page,
			'total' => count($contracts),
			'next_cursor' => $next < count($contracts) ? Cursor::encode($next) : null,
		]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function matches(Contract $contract, array $arguments): bool {
		if (isset($arguments['category_id']) && $contract->getCategoryId() !== $arguments['category_id']) {
			return false;
		}
		if (isset($arguments['status']) && $contract->getStatus() !== $arguments['status']) {
			return false;
		}
		if (isset($arguments['vendor']) && mb_stripos($contract->getVendor(), $arguments['vendor']) === false) {
			return false;
		}
		if (isset($arguments['query'])
			&& mb_stripos($contract->getName(), $arguments['query']) === false
			&& mb_stripos($contract->getVendor(), $arguments['query']) === false) {
			return false;
		}

		return true;
	}
}
