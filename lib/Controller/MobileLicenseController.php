<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Controller;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Exception\WerkPlusApiException;
use OCA\ContractManager\Service\EntitlementService;
use OCA\ContractManager\Service\Seat\MobileStatusResolver;
use OCA\ContractManager\Service\Seat\SeatService;
use OCA\ContractManager\Service\Seat\SeatStoreException;
use OCA\ContractManager\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/** Handy-Freigabe je Person; anders als LicenseController (nur Admins) traegt jede Methode #[NoAdminRequired]. */
class MobileLicenseController extends Controller {

	public function __construct(
		IRequest $request,
		private readonly EntitlementService $license,
		private readonly SeatService $seats,
		private readonly PermissionService $permissions,
		private readonly IL10N $l,
		private readonly LoggerInterface $logger,
		private readonly ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	// Liest nur gespeicherte Staende, ruft nie das Backend und antwortet nie mit einem Serverfehler.
	#[NoAdminRequired]
	public function status(): JSONResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		return new JSONResponse(['mobile' => $this->mobile(true)]);
	}

	// Holt vorher das Platz-Token; gebremst je Person, antwortet wie `status` und nie mit einem Serverfehler.
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	public function refresh(): JSONResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		try {
			$settled = $this->seats->refresh($this->userId);
		} catch (\Throwable $e) {
			$this->logger->warning('VertragsWerk: Platz-Token nicht erneuert', ['reason' => get_class($e)]);
			$settled = false;
		}
		return new JSONResponse(['mobile' => $this->mobile($settled)]);
	}

	// Ohne Rolle kein Kauf: sonst zahlt jemand fuer eine App, die sich nicht oeffnen laesst.
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	public function binding(): JSONResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		try {
			if (!$this->permissions->hasAccess($this->userId)) {
				return new JSONResponse(['error' => $this->l->t('Kein Zugriff'), 'code' => 'FORBIDDEN'], Http::STATUS_FORBIDDEN);
			}
			return new JSONResponse(['binding' => $this->seats->binding($this->userId)]);
		} catch (WerkPlusApiException $e) {
			$code = $e->getErrorCode();
			$status = match ($code) {
				'RATE_LIMITED' => Http::STATUS_TOO_MANY_REQUESTS,
				'SEAT_MOVED' => Http::STATUS_CONFLICT,
				default => Http::STATUS_SERVICE_UNAVAILABLE,
			};
			return $this->storeFailure($code, $status);
		} catch (SeatStoreException $e) {
			$this->logger->warning('VertragsWerk: Platz-Ablage in unbekanntem Format', ['reason' => $e->getMessage()]);
			return $this->storeFailure('SEAT_STORE_UNREADABLE', Http::STATUS_SERVICE_UNAVAILABLE);
		} catch (\Throwable $e) {
			$this->logger->warning('VertragsWerk: binding nicht lesbar', ['reason' => get_class($e)]);
			return $this->storeFailure('SERVER_ERROR', Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}

	/** @return array<string, mixed> */
	private function mobile(bool $settled): array {
		try {
			$mobile = $this->seats->status((string)$this->userId, $this->license->mobileBasis(), false);
			if (!$this->permissions->hasAccess((string)$this->userId)) {
				$mobile['canPurchase'] = false;
			}
			// Ein Aufruf ans Backend blieb ohne Antwort: `none` steht nicht fest, sonst droht ein Doppelkauf.
			return !$settled && $mobile['state'] === 'none'
				? ['state' => 'unreachable', 'canPurchase' => false, 'refreshDue' => true] + $mobile
				: $mobile;
		} catch (\Throwable $e) {
			$this->logger->warning('VertragsWerk: Handy-Status nicht lesbar', ['reason' => get_class($e)]);
			// Kein Kaufangebot, wenn der Zustand unklar ist: die App behaelt ihren letzten Stand.
			return MobileStatusResolver::unreachableFallback();
		}
	}

	private function storeFailure(string $code, int $status): JSONResponse {
		return new JSONResponse(['error' => $this->l->t('Der Kauf ist gerade nicht möglich. Bitte später erneut versuchen.'), 'code' => $code], $status);
	}

	private function unauthorized(): JSONResponse {
		return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
	}
}
