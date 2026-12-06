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

class Version010018Date20261206180000 extends SimpleMigrationStep {

	#[\Override]
	public function name(): string {
		return 'Freigaben pro Vertrag';
	}

	#[\Override]
	public function description(): string {
		return 'Create contractmgr_acl for people and groups who may additionally see a restricted contract.';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('contractmgr_acl')) {
			return null;
		}
		$table = $schema->createTable('contractmgr_acl');
		$table->addColumn('id', Types::BIGINT, [
			'autoincrement' => true,
			'notnull' => true,
		]);
		$table->addColumn('contract_id', Types::BIGINT, [
			'notnull' => true,
		]);
		$table->addColumn('participant', Types::STRING, [
			'notnull' => true,
			'length' => 64,
		]);
		$table->addColumn('type', Types::SMALLINT, [
			'notnull' => true,
			'default' => 0,
		]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['contract_id', 'type', 'participant'], 'cm_acl_contract_idx');
		$table->addIndex(['type', 'participant'], 'cm_acl_participant_idx');

		return $schema;
	}
}
