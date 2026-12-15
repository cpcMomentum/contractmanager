<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Service\MobileEntitlement;
use PHPUnit\Framework\TestCase;

class MobileEntitlementTest extends TestCase {

	public function testTheMobileAppIsOpenToEveryAccount(): void {
		$this->assertTrue((new MobileEntitlement())->allows('alice'));
	}
}
