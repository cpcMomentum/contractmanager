<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Service;

use OCA\ContractManager\Service\Seat\SeatService;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/** The gate on the data routes of the mobile API (store-entitlement-v2); decides from the stored state, never calls the backend. */
class MobileAccess {

	private const OUTAGE_SECONDS = 7 * 86400;

	public function __construct(
		private readonly EntitlementService $license,
		private readonly SeatService $seats,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
	) {
	}

	public function isOpenFor(string $userId): bool {
		try {
			$company = $this->license->mobileBasis();
			['mobile' => $mobile, 'graceEnd' => $seatEnd] = $this->seats->inspect($userId, $company, false);
			if ($mobile['access'] || $mobile['state'] !== 'unreachable') {
				return $mobile['access'];
			}
			// A company licence that has certainly ended does not count, otherwise a mere binding would reopen the data.
			$ends = array_filter([$seatEnd, $company->unreachable ? $this->license->mobileGraceEnd() : null], is_int(...));
			return $ends !== [] && $this->timeFactory->getTime() <= max($ends) + self::OUTAGE_SECONDS;
		} catch (\Exception $e) {
			// The contract keeps the routes open here: a broken own storage must not lock out paying customers.
			$this->logger->warning('VertragsWerk: Handy-Zugang nicht lesbar, Datenrouten bleiben offen', ['reason' => get_class($e)]);
			return true;
		}
	}
}
