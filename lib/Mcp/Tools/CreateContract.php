<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Mcp\Tools;

use OCA\ContractManager\Mcp\ContractAccess;
use OCA\ContractManager\Mcp\ContractPresenter;
use OCA\ContractManager\Mcp\ContractWriter;
use OCA\ContractManager\Mcp\Core\AuthenticatedCaller;
use OCA\ContractManager\Mcp\Core\McpAudit;
use OCA\ContractManager\Mcp\Core\McpRateLimiter;
use OCA\ContractManager\Mcp\Core\Tool;
use OCA\ContractManager\Mcp\Core\ToolResult;
use OCA\ContractManager\Service\ValidationException;

class CreateContract implements Tool {

	public const LIMIT_PER_HOUR = 60;

	public function __construct(
		private ContractAccess $access,
		private ContractWriter $writer,
		private ContractPresenter $presenter,
		private McpRateLimiter $rateLimiter,
		private McpAudit $audit,
	) {
	}

	public function name(): string {
		return 'create_contract';
	}

	public function title(): string {
		return 'Create contract';
	}

	public function description(): string {
		return 'Creates a contract with the signed-in user as creator. Needs the editor role. '
			. 'Check list_contracts first so you do not create a duplicate. '
			. 'private: true makes it visible only to the user, the responsible person and admins; '
			. 'this cannot be changed later through this connector. Returns the saved contract.';
	}

	public function inputSchema(): array {
		return [
			'type' => 'object',
			'properties' => ContractWriter::schemaProperties() + [
				'private' => ['type' => 'boolean', 'description' => 'Only the user, the responsible person and admins see it. Default false.'],
			],
			'required' => ['name', 'vendor', 'start_date'],
			'additionalProperties' => false,
		];
	}

	public function annotations(): array {
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false];
	}

	public function call(AuthenticatedCaller $caller, array $arguments): ToolResult {
		if (!$this->access->canEdit($caller->userId)) {
			return ToolResult::error('You may only read contracts in VertragsWerk; creating one needs the editor role.');
		}
		if (!$this->rateLimiter->allowWrite($caller, 'create', self::LIMIT_PER_HOUR)) {
			return ToolResult::error('Limit of ' . self::LIMIT_PER_HOUR . ' new contracts per hour reached. Try again later.');
		}

		[$fields, $errors] = $this->writer->apply(ContractWriter::defaults(), $arguments);
		if ($errors !== []) {
			return ToolResult::error('The contract was not saved. ' . implode(' ', $errors));
		}
		try {
			$contract = $this->writer->create($caller->userId, $fields, ($arguments['private'] ?? false) === true);
		} catch (ValidationException $e) {
			return ToolResult::error(ContractWriter::describe($e->getErrors()));
		}
		$this->audit->record($caller, $this->name(), 'contract ' . $contract->getId());

		return ToolResult::ok(['contract' => $this->presenter->detail($contract, $this->presenter->today($caller->userId))]);
	}
}
