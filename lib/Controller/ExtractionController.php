<?php

declare(strict_types=1);

namespace OCA\ContractManager\Controller;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Ai\Core\AiClient;
use OCA\ContractManager\Ai\Core\AiException;
use OCA\ContractManager\Service\AiExtractionResult;
use OCA\ContractManager\Service\AiExtractionService;
use OCA\ContractManager\Service\PdfTextService;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\SettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

class ExtractionController extends Controller {

	public function __construct(
		IRequest $request,
		private PdfTextService $pdfTextService,
		private AiExtractionService $aiExtractionService,
		private SettingsService $settingsService,
		private AiClient $aiClient,
		private IL10N $l,
		private LoggerInterface $logger,
		private ?string $userId,
		private PermissionService $permissionService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Extract contract data from a PDF file
	 *
	 * @param string $filePath Path to the PDF file in user's Nextcloud files
	 */
	#[NoAdminRequired]
	public function extract(string $filePath): JSONResponse {
		$denied = $this->denyUnlessAllowed();
		if ($denied !== null) {
			return $denied;
		}
		$userId = (string)$this->userId;

		if (!$this->aiClient->isConfigured()) {
			return new JSONResponse(
				['error' => $this->l->t('Die KI-Erkennung ist nicht eingerichtet. Bitte wende dich an deine Administration.')],
				Http::STATUS_PRECONDITION_FAILED
			);
		}

		try {
			// Step 1: Extract text from PDF
			$pdfResult = $this->pdfTextService->extractText($filePath, $userId);

			// Step 2: Send to AI for structured extraction
			$result = $this->aiExtractionService->extract(
				$pdfResult['text'],
				$pdfResult['isScanned'],
				$pdfResult['rawContent'],
				$pdfResult['fileId'] ?? null,
				$userId,
			);

			if (!$result->isDone()) {
				return new JSONResponse([
					'success' => true,
					'pending' => true,
					'taskId' => $result->taskId,
					'isScanned' => $pdfResult['isScanned'],
					'pageCount' => $pdfResult['pageCount'],
				]);
			}

			$this->logger->info('Contract data extracted from PDF', [
				'app' => Application::APP_ID,
				'filePath' => $filePath,
				'confidence' => $result->data['confidence'] ?? 0,
				'isScanned' => $pdfResult['isScanned'],
			]);

			return new JSONResponse([
				'success' => true,
				'data' => $result->data,
				'isScanned' => $pdfResult['isScanned'],
				'pageCount' => $pdfResult['pageCount'],
			]);

		} catch (\OCP\Files\NotFoundException $e) {
			return new JSONResponse(
				['error' => $this->l->t('Datei nicht gefunden')],
				Http::STATUS_NOT_FOUND
			);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(
				['error' => $this->l->t('Es werden nur PDF-Dateien unterstützt')],
				Http::STATUS_BAD_REQUEST
			);
		} catch (AiException $e) {
			return $this->aiFailure($e);
		} catch (\Exception $e) {
			return $this->genericFailure($e, $filePath);
		}
	}

	/**
	 * Ask a running assistant task (extract answered with pending)
	 */
	#[NoAdminRequired]
	public function poll(int $taskId): JSONResponse {
		$denied = $this->denyUnlessAllowed();
		if ($denied !== null) {
			return $denied;
		}

		try {
			return $this->resultResponse($this->aiExtractionService->poll($taskId, (string)$this->userId));
		} catch (AiException $e) {
			return $this->aiFailure($e);
		} catch (\Exception $e) {
			return $this->genericFailure($e, '');
		}
	}

	/**
	 * Check if AI extraction is available (for frontend visibility)
	 */
	#[NoAdminRequired]
	public function status(): JSONResponse {
		$status = $this->aiClient->status();
		return new JSONResponse([
			'configured' => $status['configured'],
			'provider' => $this->settingsService->getAiProvider(),
			'source' => $status['source'],
		]);
	}

	private function resultResponse(AiExtractionResult $result): JSONResponse {
		if (!$result->isDone()) {
			return new JSONResponse(['success' => true, 'pending' => true, 'taskId' => $result->taskId]);
		}
		return new JSONResponse(['success' => true, 'data' => $result->data]);
	}

	private function denyUnlessAllowed(): ?JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse(
				['error' => $this->l->t('Nicht angemeldet')],
				Http::STATUS_UNAUTHORIZED
			);
		}

		// Each call spends the administrator's AI provider quota, so only editors may start it.
		if (!$this->permissionService->canEdit($this->userId)) {
			return new JSONResponse(['error' => $this->l->t('Kein Zugriff')], Http::STATUS_FORBIDDEN);
		}
		return null;
	}

	private function aiFailure(AiException $e): JSONResponse {
		$this->logger->warning('Contract extraction failed at AI provider: ' . $e->reason . ' ' . mb_substr($e->getMessage(), 0, 500), [
			'app' => Application::APP_ID,
		]);
		$status = match ($e->reason) {
			AiException::TASK_NOT_FOUND => Http::STATUS_NOT_FOUND,
			AiException::NOT_CONFIGURED,
			AiException::SOURCE_NOT_ALLOWED,
			AiException::ASSISTANT_UNAVAILABLE,
			AiException::OCR_UNAVAILABLE => Http::STATUS_PRECONDITION_FAILED,
			default => Http::STATUS_BAD_GATEWAY,
		};
		return new JSONResponse(['error' => $this->providerMessage($e)], $status);
	}

	private function genericFailure(\Exception $e, string $filePath): JSONResponse {
		$this->logger->error('Contract extraction failed: ' . $e->getMessage(), [
			'app' => Application::APP_ID,
			'filePath' => $filePath,
			'exception' => $e,
		]);
		return new JSONResponse(
			['error' => $this->l->t('Erkennung fehlgeschlagen: %s', [$e->getMessage()])],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}

	private function providerMessage(AiException $e): string {
		return match ($e->reason) {
			AiException::NOT_CONFIGURED => $this->l->t('Die KI-Erkennung ist nicht eingerichtet. Bitte wende dich an deine Administration.'),
			AiException::SOURCE_NOT_ALLOWED => $this->l->t('Die eingestellte KI-Quelle ist in VertragsWerk nicht erlaubt. Die Administration kann sie unter Verwaltung › KI-Vertragsanalyse ändern.'),
			AiException::MODEL_UNKNOWN => $this->l->t('Das KI-Modell „%s“ gibt es beim Anbieter nicht (mehr). Die Administration kann unter Verwaltung › KI-Vertragsanalyse ein aktuelles Modell eintragen.', [$e->model]),
			AiException::REFUSED => $this->l->t('Die KI hat die Analyse dieses Dokuments abgelehnt. Bitte trag die Daten von Hand ein.'),
			AiException::TRUNCATED => $this->l->t('Die Antwort der KI wurde abgeschnitten. Bitte trag die Daten von Hand ein.'),
			AiException::ASSISTANT_UNAVAILABLE => $this->l->t('Der Nextcloud-Assistent kann den Text gerade nicht verarbeiten. Die Administration muss in den Nextcloud-Verwaltungseinstellungen unter „Künstliche Intelligenz“ einen Anbieter für die Textverarbeitung einrichten.'),
			AiException::OCR_UNAVAILABLE => $this->l->t('Für gescannte Dokumente fehlt dem Nextcloud-Assistenten die Texterkennung. Die Administration kann einen Anbieter dafür einrichten, oder du trägst die Daten von Hand ein.'),
			AiException::TASK_FAILED => $this->l->t('Die KI konnte das Dokument nicht auswerten. Bitte versuch es noch einmal oder trag die Daten von Hand ein.'),
			AiException::TASK_NOT_FOUND => $this->l->t('Diese Erkennung gibt es nicht (mehr). Bitte starte sie noch einmal.'),
			default => $this->l->t('Der KI-Anbieter hat einen Fehler gemeldet: %s', [mb_substr($e->getMessage(), 0, 200)]),
		};
	}
}
