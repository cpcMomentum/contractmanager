<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Migration;

use OCA\ContractManager\Migration\Version010018Date20261206180000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class ContractAccessMigrationTest extends TestCase {

	/** @var list<array{string, string, array<string, mixed>}> */
	private array $columns = [];
	/** @var list<array{string, list<string>, string}> */
	private array $indexes = [];

	private function schema(bool $hasTable): ISchemaWrapper {
		$type = (string)(new \ReflectionMethod(ISchemaWrapper::class, 'createTable'))->getReturnType();
		$table = $type !== '' ? $this->createMock($type) : $this->getMockBuilder(\stdClass::class)->addMethods(['addColumn', 'setPrimaryKey', 'addUniqueIndex', 'addIndex'])->getMock();
		$columnType = $type !== '' ? (string)(new \ReflectionMethod($type, 'addColumn'))->getReturnType() : '';
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use ($columnType) {
			$this->columns[] = [$name, $type, $options];
			return $columnType !== '' ? $this->createStub($columnType) : null;
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $cols) use ($table) {
			$this->indexes[] = ['primary', $cols, ''];
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $cols, string $name) use ($table) {
			$this->indexes[] = ['unique', $cols, $name];
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $name) use ($table) {
			$this->indexes[] = ['index', $cols, $name];
			return $table;
		});
		$schema = $this->createStub(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn($hasTable);
		$schema->method('createTable')->willReturn($table);
		return $schema;
	}

	public function testCreatesTheTableWithItsIndexes(): void {
		$schema = $this->schema(false);

		$this->assertSame($schema, (new Version010018Date20261206180000())->changeSchema($this->createStub(IOutput::class), static fn () => $schema, []));
		$this->assertSame(['id', 'contract_id', 'participant', 'type'], array_column($this->columns, 0));
		$this->assertSame([Types::BIGINT, Types::BIGINT, Types::STRING, Types::SMALLINT], array_column($this->columns, 1));
		$this->assertSame(64, $this->columns[2][2]['length']);
		$this->assertSame([
			['primary', ['id'], ''],
			['unique', ['contract_id', 'type', 'participant'], 'cm_acl_contract_idx'],
			['index', ['type', 'participant'], 'cm_acl_participant_idx'],
		], $this->indexes);
	}

	public function testIsIdempotent(): void {
		$schema = $this->schema(true);

		$this->assertNull((new Version010018Date20261206180000())->changeSchema($this->createStub(IOutput::class), static fn () => $schema, []));
		$this->assertSame([], $this->columns);
	}
}
