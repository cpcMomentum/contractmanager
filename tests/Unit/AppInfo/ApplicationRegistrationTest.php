<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\AppInfo;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Api\Capabilities;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

class ApplicationRegistrationTest extends TestCase {

	/** Application cannot be built without a running server, so register() is run on an instance made without its constructor. */
	public function testTheCapabilitiesAreRegistered(): void {
		$application = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerCapability')->with(Capabilities::class);

		$application->register($context);
	}
}
