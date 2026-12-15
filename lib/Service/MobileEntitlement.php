<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

/** The one place that decides whether an account may use the mobile app; open until a WerkPlus flag exists for it. */
class MobileEntitlement {

	public function allows(string $userId): bool {
		return true;
	}
}
