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

class UpdateContract implements Tool {

	public const LIMIT_PER_HOUR = 120;
	public const ARCHIVED = 'This contract is archived and read-only, as in VertragsWerk. The user can restore it there first.';

	public function __construct(
		private ContractAccess $access,
		private ContractWriter $writer,
		private ContractPresenter $presenter,
		private McpRateLimiter $rateLimiter,
		private McpAudit $audit,
	) {
	}

	public function name(): string {
		return 'update_contract';
	}

	public function title(): string {
		return 'Update contract';
	}

	public function description(): string {
		return 'Changes the given fields of a contract; fields you leave out stay as they are, "" clears an optional one. '
			. 'Needs the editor role. Visibility (private) cannot be changed here, and cancellation goes through set_cancellation. '
			. 'Returns the saved contract.';
	}

	public function inputSchema(): array {
		return [
			'type' => 'object',
			'properties' => [
				'contract_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The contract id from list_contracts.'],
			] + ContractWriter::schemaProperties(),
			'required' => ['contract_id'],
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
			return ToolResult::error(self::ARCHIVED);
		}
		try {
			$this->access->checkWritable($caller->userId, $contract);
		} catch (ForbiddenException) {
			return ToolResult::error('You may only read this contract; changing it needs the editor role.');
		}
		$changes = array_diff_key($arguments, ['contract_id' => true]);
		if ($changes === []) {
			return ToolResult::error('Nothing to change: pass at least one field besides contract_id.');
		}
		if (!$this->rateLimiter->allowWrite($caller, 'write', self::LIMIT_PER_HOUR)) {
			return ToolResult::error('Limit of ' . self::LIMIT_PER_HOUR . ' changes per hour reached. Try again later.');
		}

		[$fields, $errors] = $this->writer->apply(ContractWriter::fieldsOf($contract), $changes);
		if ($errors !== []) {
			return ToolResult::error('The contract was not saved. ' . implode(' ', $errors));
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
