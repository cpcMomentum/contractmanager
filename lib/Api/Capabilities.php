<?php

declare(strict_types=1);

namespace OCA\ContractManager\Api;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Service\MobileEntitlement;
use OCP\App\IAppManager;
use OCP\Capabilities\ICapability;
use OCP\IUserSession;

/** What a client may rely on: served at /ocs/v1.php/cloud/capabilities and at GET /api/v1/capabilities. */
class Capabilities implements ICapability {

	public const API_VERSION = 1;

	public const FEATURES = ['api_v1', 'contracts_search', 'deadlines', 'document', 'costs', 'deadline_notifications'];

	public function __construct(
		private IAppManager $appManager,
		private IUserSession $userSession,
		private MobileEntitlement $entitlement,
	) {
	}

	/** @return array{contractmanager: array<string, mixed>} */
	public function getCapabilities(): array {
		return [Application::APP_ID => $this->forUser($this->userSession->getUser()?->getUID())];
	}

	/** @return array<string, mixed> */
	public function forUser(?string $userId): array {
		return ($userId === null ? [] : ['version' => $this->appManager->getAppVersion(Application::APP_ID)]) + [
			'apiVersion' => self::API_VERSION,
			'features' => self::FEATURES,
			'entitlements' => [
				'mobile' => $userId !== null && $this->entitlement->allows($userId),
			],
		];
	}
}
