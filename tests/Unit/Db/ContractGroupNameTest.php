<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Db;

use OCA\ContractManager\Db\Contract;
use PHPUnit\Framework\TestCase;

class ContractGroupNameTest extends TestCase {

	public function testGroupNameIsSerializedButNeverWrittenToTheDatabase(): void {
		$contract = new Contract();
		$contract->setResponsibleGroup('finance');
		$contract->resetUpdatedFields();

		$contract->setResponsibleGroupName('Finanzen & Controlling');

		$this->assertSame('Finanzen & Controlling', $contract->jsonSerialize()['responsibleGroupName']);
		$this->assertSame([], $contract->getUpdatedFields());
	}

	public function testGroupNameIsNullUntilResolved(): void {
		$this->assertNull((new Contract())->jsonSerialize()['responsibleGroupName']);
	}
}
