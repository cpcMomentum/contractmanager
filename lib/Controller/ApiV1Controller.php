<?php

declare(strict_types=1);

namespace OCA\ContractManager\Controller;

use OCA\ContractManager\Api\Capabilities;
use OCA\ContractManager\Api\ContractListQuery;
use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Service\ApiContractService;
use OCA\ContractManager\Service\MobileEntitlement;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\ValidationException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/** Read-only API for the mobile apps (docs/api.md): lists are bare arrays with X-Total-Count, errors are {error, code}. */
class ApiV1Controller extends Controller {

	/** Shown in the app itself; everything else is offered as a download. */
	private const INLINE_TYPES = ['application/pdf', 'image/png', 'image/jpeg'];

	public function __construct(
		IRequest $request,
		private ApiContractService $contracts,
		private Capabilities $capabilities,
		private PermissionService $permissions,
		private MobileEntitlement $entitlement,
		private IL10N $l,
		private LoggerInterface $logger,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function capabilities(): DataResponse {
		return new DataResponse($this->capabilities->forUser((string)$this->userId));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	public function contracts(): DataResponse {
		if ($denied = $this->guard()) {
			return $denied;
		}
		try {
			$query = ContractListQuery::parse($this->request->getParams());
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
		$result = $this->contracts->list((string)$this->userId, $query);

		return new DataResponse($result['items'], Http::STATUS_OK, ['X-Total-Count' => (string)$result['total']]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	public function contract(int $id): DataResponse {
		if ($denied = $this->guard()) {
			return $denied;
		}
		$contract = $this->contracts->find((string)$this->userId, $id);

		return $contract === null
			? $this->fail(Http::STATUS_NOT_FOUND, 'CONTRACT_NOT_FOUND', $this->l->t('Vertrag nicht gefunden'))
			: new DataResponse($contract);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	public function document(int $id): Response {
		if ($denied = $this->guard()) {
			return $denied;
		}
		$file = $this->contracts->openDocument((string)$this->userId, $id);
		try {
			$stream = $file?->fopen('r');
		} catch (\Exception $e) {
			$this->logger->warning('Contract document could not be opened', ['app' => Application::APP_ID, 'exception' => $e]);
			$stream = null;
		}
		if ($file === null || !is_resource($stream)) {
			return $this->fail(Http::STATUS_NOT_FOUND, 'DOCUMENT_NOT_FOUND', $this->l->t('Dokument nicht gefunden'));
		}

		$inline = in_array($file->getMimeType(), self::INLINE_TYPES, true);
		$name = $file->getName();
		$ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);

		return new StreamResponse($stream, Http::STATUS_OK, [
			'Content-Type' => $inline ? $file->getMimeType() : 'application/octet-stream',
			'Content-Length' => (string)$file->getSize(),
			'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name),
			'X-Content-Type-Options' => 'nosniff',
			'Cache-Control' => 'private, no-store',
		]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	public function deadlines(): DataResponse {
		if ($denied = $this->guard()) {
			return $denied;
		}
		try {
			$params = $this->request->getParams();
			$days = ContractListQuery::days($params);
			$limit = ContractListQuery::limit($params);
		} catch (ValidationException $e) {
			return $this->invalid($e);
		}
		$result = $this->contracts->deadlines((string)$this->userId, $days, $limit);

		return new DataResponse($result['items'], Http::STATUS_OK, ['X-Total-Count' => (string)$result['total']]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	public function costs(): DataResponse {
		if ($denied = $this->guard()) {
			return $denied;
		}

		return new DataResponse($this->contracts->costs((string)$this->userId));
	}

	/** Login, a VertragsWerk role (the app is on for every account) and the mobile entitlement, in that order. */
	private function guard(): ?DataResponse {
		if (!$this->permissions->hasAccess((string)$this->userId)) {
			return $this->fail(Http::STATUS_FORBIDDEN, 'FORBIDDEN', $this->l->t('Kein Zugriff'));
		}
		if (!$this->entitlement->allows((string)$this->userId)) {
			return $this->fail(Http::STATUS_FORBIDDEN, 'NOT_ENTITLED', $this->l->t('Die mobile App ist für dein Konto nicht freigeschaltet'));
		}

		return null;
	}

	private function invalid(ValidationException $e): DataResponse {
		return new DataResponse([
			'error' => $this->l->t('Ungültige Eingabe'),
			'code' => 'VALIDATION_FAILED',
			'errors' => array_map(fn () => $this->l->t('Ungültiger Wert'), $e->getErrors()),
		], Http::STATUS_BAD_REQUEST);
	}

	private function fail(int $status, string $code, string $message): DataResponse {
		return new DataResponse(['error' => $message, 'code' => $code], $status);
	}
}
