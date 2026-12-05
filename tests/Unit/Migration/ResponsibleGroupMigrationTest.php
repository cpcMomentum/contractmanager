<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Migration;

use OCA\ContractManager\Migration\Version010017Date20261206000000;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class ResponsibleGroupMigrationTest extends TestCase {

	/** ocp 34 verlangt ITable, ältere Fassungen haben keinen Rückgabetyp. */
	private function table(bool $hasColumn, array &$added): object {
		$type = (string)(new \ReflectionMethod(ISchemaWrapper::class, 'getTable'))->getReturnType();
		$table = $type !== '' ? $this->createMock($type) : $this->getMockBuilder(\stdClass::class)->addMethods(['hasColumn', 'addColumn'])->getMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => $hasColumn);
		$columnType = $type !== '' ? (string)(new \ReflectionMethod($type, 'addColumn'))->getReturnType() : '';
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use (&$added, $columnType) {
			$added[] = [$name, $type, $options];
			return $columnType !== '' ? $this->createStub($columnType) : null;
		});
		return $table;
	}

	private function schema(bool $hasTable, bool $hasColumn, array &$added): ISchemaWrapper {
		$schema = $this->createStub(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn($hasTable);
		$schema->method('getTable')->willReturn($this->table($hasColumn, $added));
		return $schema;
	}

	public function testAddsANullableStringColumn(): void {
		$added = [];
		$schema = $this->schema(true, false, $added);
		$step = new Version010017Date20261206000000();

		$this->assertSame($schema, $step->changeSchema($this->createStub(IOutput::class), static fn () => $schema, []));
		$this->assertSame([['responsible_group', Types::STRING, ['notnull' => false, 'length' => 64]]], $added);
	}

	public function testIsIdempotent(): void {
		$added = [];
		$schema = $this->schema(true, true, $added);

		$this->assertNull((new Version010017Date20261206000000())->changeSchema($this->createStub(IOutput::class), static fn () => $schema, []));
		$this->assertSame([], $added);
	}

	public function testDoesNothingWithoutTheContractTable(): void {
		$added = [];
		$schema = $this->schema(false, false, $added);

		$this->assertNull((new Version010017Date20261206000000())->changeSchema($this->createStub(IOutput::class), static fn () => $schema, []));
		$this->assertSame([], $added);
	}
}
