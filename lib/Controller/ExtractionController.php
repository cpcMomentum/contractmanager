<?php

declare(strict_types=1);

namespace OCA\ContractManager\Controller;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Service\AiExtractionException;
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
		if ($this->userId === null) {
			return new JSONResponse(
				['error' => $this->l->t('Nicht angemeldet')],
				Http::STATUS_UNAUTHORIZED
			);
		}

		// Only needed when creating a contract; each call spends the
		// administrator's AI provider quota.
		if (!$this->permissionService->canEdit($this->userId)) {
			return new JSONResponse(['error' => $this->l->t('Kein Zugriff')], Http::STATUS_FORBIDDEN);
		}

		if (!$this->settingsService->isAiConfigured()) {
			return new JSONResponse(
				['error' => $this->l->t('Die KI-Erkennung ist nicht eingerichtet. Bitte wende dich an deine Administration.')],
				Http::STATUS_PRECONDITION_FAILED
			);
		}

		try {
			// Step 1: Extract text from PDF
			$pdfResult = $this->pdfTextService->extractText($filePath, $this->userId);

			// Step 2: Send to AI for structured extraction
			$extracted = $this->aiExtractionService->extract(
				$pdfResult['text'],
				$pdfResult['isScanned'],
				$pdfResult['rawContent']
			);

			$this->logger->info('Contract data extracted from PDF', [
				'app' => Application::APP_ID,
				'filePath' => $filePath,
				'confidence' => $extracted['confidence'] ?? 0,
				'isScanned' => $pdfResult['isScanned'],
			]);

			return new JSONResponse([
				'success' => true,
				'data' => $extracted,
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
		} catch (AiExtractionException $e) {
			$this->logger->warning('Contract extraction failed at AI provider: ' . $e->reason . ' ' . mb_substr($e->getMessage(), 0, 500), [
				'app' => Application::APP_ID,
			]);
			return new JSONResponse(['error' => $this->providerMessage($e)], Http::STATUS_BAD_GATEWAY);
		} catch (\Exception $e) {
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
	}

	/**
	 * Check if AI extraction is available (for frontend visibility)
	 */
	#[NoAdminRequired]
	public function status(): JSONResponse {
		return new JSONResponse([
			'configured' => $this->settingsService->isAiConfigured(),
			'provider' => $this->settingsService->getAiProvider(),
		]);
	}

	private function providerMessage(AiExtractionException $e): string {
		return match ($e->reason) {
			AiExtractionException::MODEL_UNKNOWN => $this->l->t('Das KI-Modell „%s“ gibt es beim Anbieter nicht (mehr). Die Administration kann unter Verwaltung › KI-Vertragsanalyse ein aktuelles Modell eintragen.', [$e->model]),
			AiExtractionException::REFUSED => $this->l->t('Die KI hat die Analyse dieses Dokuments abgelehnt. Bitte trag die Daten von Hand ein.'),
			AiExtractionException::TRUNCATED => $this->l->t('Die Antwort der KI wurde abgeschnitten. Bitte trag die Daten von Hand ein.'),
			default => $this->l->t('Der KI-Anbieter hat einen Fehler gemeldet: %s', [mb_substr($e->getMessage(), 0, 200)]),
		};
	}
}
