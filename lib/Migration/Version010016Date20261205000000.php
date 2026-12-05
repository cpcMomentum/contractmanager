<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Migration;

use Closure;
use OCA\ContractManager\Mcp\Core\McpKeySchema;
use OCA\ContractManager\Mcp\VertragsWerkMcp;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version010016Date20261205000000 extends SimpleMigrationStep {

	#[\Override]
	public function name(): string {
		return 'App-Schlüssel für den MCP-Zugang';
	}

	#[\Override]
	public function description(): string {
		return 'Add contractmgr_mcp_keys and contractmgr_mcp_acc: app keys and the access list of the MCP endpoint.';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		return McpKeySchema::ensure($schema, VertragsWerkMcp::KEY_TABLE, VertragsWerkMcp::ACCESS_TABLE) ? $schema : null;
	}
}
