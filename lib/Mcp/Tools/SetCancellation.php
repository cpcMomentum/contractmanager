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
use OCA\ContractManager\Service\ForbiddenException;
use OCA\ContractManager\Service\NotFoundException;
use OCA\ContractManager\Service\ValidationException;

class SetCancellation implements Tool {

	public function __construct(
		private ContractAccess $access,
		private ContractWriter $writer,
		private ContractPresenter $presenter,
		private McpRateLimiter $rateLimiter,
		private McpAudit $audit,
	) {
	}

	public function name(): string {
		return 'set_cancellation';
	}

	public function title(): string {
		return 'Record cancellation';
	}

	public function description(): string {
		return 'Records that a contract was cancelled: cancelled_on is the day the notice was given, '
			. 'cancelled_to the day the contract ends (not before cancelled_on; left out keeps a stored value, "" clears it). '
			. 'An active contract becomes "cancelled"; reminders for it stop. This does not send any notice to the vendor. '
			. 'Needs the editor role. Returns the saved contract.';
	}

	public function inputSchema(): array {
		return [
			'type' => 'object',
			'properties' => [
				'contract_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The contract id from list_contracts.'],
				'cancelled_on' => ['type' => 'string', 'maxLength' => 10, 'description' => 'Day the cancellation was sent, YYYY-MM-DD.'],
				'cancelled_to' => ['type' => 'string', 'maxLength' => 10, 'description' => 'Day the contract ends because of it, YYYY-MM-DD.'],
			],
			'required' => ['contract_id', 'cancelled_on'],
			'additionalProperties' => false,
		];
	}

	public function annotations(): array {
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true];
	}

	public function call(AuthenticatedCaller $caller, array $arguments): ToolResult {
		$contract = $this->access->readable($caller->userId, $arguments['contract_id']);
		if ($contract === null) {
			return ToolResult::notFound();
		}
		if ($contract->getArchived() === 1) {
			return ToolResult::error(UpdateContract::ARCHIVED);
		}
		try {
			$this->access->checkWritable($caller->userId, $contract);
		} catch (ForbiddenException) {
			return ToolResult::error('You may only read this contract; recording a cancellation needs the editor role.');
		}
		if (!$this->rateLimiter->allowWrite($caller, 'write', UpdateContract::LIMIT_PER_HOUR)) {
			return ToolResult::error('Limit of ' . UpdateContract::LIMIT_PER_HOUR . ' changes per hour reached. Try again later.');
		}

		[$fields, $errors] = $this->writer->apply(ContractWriter::fieldsOf($contract), array_intersect_key($arguments, ['cancelled_on' => 1, 'cancelled_to' => 1]));
		if ($errors !== []) {
			return ToolResult::error('The cancellation was not saved. ' . implode(' ', $errors));
		}
		try {
			$saved = $this->writer->update((int)$contract->getId(), $fields);
		} catch (ValidationException $e) {
			return ToolResult::error(ContractWriter::describe($e->getErrors()));
		} catch (NotFoundException) {
			return ToolResult::notFound();
		}
		$this->audit->record($caller, $this->name(), 'contract ' . $saved->getId());

		return ToolResult::ok(['contract' => $this->presenter->detail($saved, $this->presenter->today($caller->userId))]);
	}
}
