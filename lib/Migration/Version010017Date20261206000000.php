<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version010017Date20261206000000 extends SimpleMigrationStep {

	#[\Override]
	public function name(): string {
		return 'Gruppe als Verantwortliche';
	}

	#[\Override]
	public function description(): string {
		return 'Add the nullable column responsible_group to contractmgr_contracts.';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('contractmgr_contracts')) {
			return null;
		}
		$table = $schema->getTable('contractmgr_contracts');
		if ($table->hasColumn('responsible_group')) {
			return null;
		}
		$table->addColumn('responsible_group', Types::STRING, [
			'notnull' => false,
			'length' => 64,
		]);

		return $schema;
	}
}
