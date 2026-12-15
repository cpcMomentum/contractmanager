<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Api;

use OCA\ContractManager\Api\Capabilities;
use OCA\ContractManager\Service\MobileEntitlement;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class CapabilitiesTest extends TestCase {

	private ?string $uid = 'alice';
	private bool $entitled = true;
	private Capabilities $capabilities;

	protected function setUp(): void {
		parent::setUp();
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->with('contractmanager')->willReturn('1.18.0');

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(function (): ?IUser {
			if ($this->uid === null) {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($this->uid);
			return $user;
		});

		$entitlement = $this->createMock(MobileEntitlement::class);
		$entitlement->method('allows')->willReturnCallback(fn (string $uid): bool => $this->entitled);

		$this->capabilities = new Capabilities($apps, $session, $entitlement);
	}

	public function testItAnnouncesVersionAndEveryApiFeature(): void {
		$data = $this->capabilities->getCapabilities()['contractmanager'];

		$this->assertSame('1.18.0', $data['version']);
		$this->assertSame(1, $data['apiVersion']);
		$this->assertEqualsCanonicalizing(
			['api_v1', 'contracts_search', 'deadlines', 'document', 'costs', 'deadline_notifications'],
			$data['features'],
		);
	}

	public function testTheMobileEntitlementComesFromTheServer(): void {
		$this->assertTrue($this->capabilities->getCapabilities()['contractmanager']['entitlements']['mobile']);

		$this->entitled = false;
		$this->assertFalse($this->capabilities->getCapabilities()['contractmanager']['entitlements']['mobile']);
	}

	public function testAnonymousReadersDoNotLearnTheVersion(): void {
		$this->uid = null;

		$data = $this->capabilities->getCapabilities()['contractmanager'];

		$this->assertArrayNotHasKey('version', $data);
		$this->assertSame(1, $data['apiVersion']);
	}

	public function testWithoutASessionNothingIsEntitled(): void {
		$this->uid = null;

		$this->assertFalse($this->capabilities->getCapabilities()['contractmanager']['entitlements']['mobile']);
	}

	public function testForUserAnswersLikeTheCapabilitiesEndpoint(): void {
		$this->assertSame(
			$this->capabilities->getCapabilities()['contractmanager'],
			$this->capabilities->forUser('alice'),
		);
	}
}
