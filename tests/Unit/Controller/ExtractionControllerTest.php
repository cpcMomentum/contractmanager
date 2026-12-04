<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Tests\Unit\Controller;

use OCA\ContractManager\Ai\Core\AiClient;
use OCA\ContractManager\Ai\Core\AiException;
use OCA\ContractManager\Controller\ExtractionController;
use OCA\ContractManager\Service\AiExtractionResult;
use OCA\ContractManager\Service\AiExtractionService;
use OCA\ContractManager\Service\PdfTextService;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ExtractionControllerTest extends TestCase {

	private PdfTextService&MockObject $pdf;
	private AiExtractionService&MockObject $ai;
	private SettingsService&MockObject $settings;
	private AiClient&MockObject $aiClient;
	private PermissionService&MockObject $permissions;

	protected function setUp(): void {
		parent::setUp();
		$this->pdf = $this->createMock(PdfTextService::class);
		$this->pdf->method('extractText')->willReturn(['text' => 'Vertrag', 'isScanned' => false, 'rawContent' => '', 'pageCount' => 1, 'fileId' => 42]);
		$this->ai = $this->createMock(AiExtractionService::class);
		$this->settings = $this->createMock(SettingsService::class);
		$this->aiClient = $this->createMock(AiClient::class);
		$this->aiClient->method('isConfigured')->willReturn(true);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->permissions->method('canEdit')->willReturn(true);
	}

	private function controller(?string $userId = 'erika'): ExtractionController {
		$l = $this->createStub(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => vsprintf($text, $p));
		return new ExtractionController($this->createStub(IRequest::class), $this->pdf, $this->ai, $this->settings, $this->aiClient, $l, $this->createStub(LoggerInterface::class), $userId, $this->permissions);
	}

	/**
	 * @return array<string, array{0: AiException, 1: string, 2: int}>
	 */
	public static function providerFailures(): array {
		$bad = Http::STATUS_BAD_GATEWAY;
		$unmet = Http::STATUS_PRECONDITION_FAILED;
		return [
			'nicht eingerichtet' => [new AiException(AiException::NOT_CONFIGURED), 'Die KI-Erkennung ist nicht eingerichtet.', Http::STATUS_PRECONDITION_FAILED],
			'Quelle nicht erlaubt' => [new AiException(AiException::SOURCE_NOT_ALLOWED), 'Die eingestellte KI-Quelle ist in VertragsWerk nicht erlaubt.', Http::STATUS_PRECONDITION_FAILED],
			'Modell unbekannt' => [new AiException(AiException::MODEL_UNKNOWN, 'model: x', 'claude-alt'), 'Das KI-Modell „claude-alt“ gibt es beim Anbieter nicht (mehr).', $bad],
			'Ablehnung' => [new AiException(AiException::REFUSED), 'Die KI hat die Analyse dieses Dokuments abgelehnt.', $bad],
			'abgeschnitten' => [new AiException(AiException::TRUNCATED), 'Die Antwort der KI wurde abgeschnitten.', $bad],
			'sonstiger Fehler' => [new AiException(AiException::PROVIDER_ERROR, 'invalid x-api-key'), 'Der KI-Anbieter hat einen Fehler gemeldet: invalid x-api-key', $bad],
			'Assistent fehlt' => [new AiException(AiException::ASSISTANT_UNAVAILABLE), 'Der Nextcloud-Assistent kann den Text gerade nicht verarbeiten. Die Administration muss in den Nextcloud-Verwaltungseinstellungen unter „Künstliche Intelligenz“ einen Anbieter für die Textverarbeitung einrichten.', $unmet],
			'Texterkennung fehlt' => [new AiException(AiException::OCR_UNAVAILABLE), 'fehlt dem Nextcloud-Assistenten die Texterkennung', $unmet],
			'Aufgabe fehlgeschlagen' => [new AiException(AiException::TASK_FAILED, 'boom'), 'Die KI konnte das Dokument nicht auswerten.', $bad],
			'Aufgabe unbekannt' => [new AiException(AiException::TASK_NOT_FOUND), 'Diese Erkennung gibt es nicht (mehr).', Http::STATUS_NOT_FOUND],
		];
	}

	#[DataProvider('providerFailures')]
	public function testExtractFailuresBecomeReadableMessages(AiException $failure, string $expected, int $status): void {
		$this->ai->method('extract')->willThrowException($failure);

		$response = $this->controller()->extract('/Vertrag.pdf');

		$this->assertSame($status, $response->getStatus());
		$this->assertStringContainsString($expected, $response->getData()['error']);
	}

	#[DataProvider('providerFailures')]
	public function testPollFailuresBecomeReadableMessages(AiException $failure, string $expected, int $status): void {
		$this->ai->method('poll')->willThrowException($failure);

		$response = $this->controller()->poll(7);

		$this->assertSame($status, $response->getStatus());
		$this->assertStringContainsString($expected, $response->getData()['error']);
	}

	public function testLongProviderMessagesAreShortened(): void {
		$this->ai->method('extract')->willThrowException(new AiException(AiException::PROVIDER_ERROR, str_repeat('x', 5000)));

		$response = $this->controller()->extract('/Vertrag.pdf');

		$this->assertLessThan(400, strlen($response->getData()['error']));
	}

	public function testOtherFailuresStayInternalErrors(): void {
		$this->ai->method('extract')->willThrowException(new \RuntimeException('kaputt'));

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $this->controller()->extract('/Vertrag.pdf')->getStatus());
	}

	public function testPollOtherFailuresStayInternalErrors(): void {
		$this->ai->method('poll')->willThrowException(new \RuntimeException('kaputt'));

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $this->controller()->poll(7)->getStatus());
	}

	public function testExtractDoneKeepsTheKnownShape(): void {
		$this->ai->expects($this->once())->method('extract')->with('Vertrag', false, '', 42, 'erika')
			->willReturn(AiExtractionResult::done(['name' => 'Mobilfunk', 'vendor' => 'ACME', 'confidence' => 0.9]));

		$response = $this->controller()->extract('/Vertrag.pdf');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([
			'success' => true,
			'data' => ['name' => 'Mobilfunk', 'vendor' => 'ACME', 'confidence' => 0.9],
			'isScanned' => false,
			'pageCount' => 1,
		], $response->getData());
	}

	public function testExtractPendingReturnsTaskId(): void {
		$this->ai->method('extract')->willReturn(AiExtractionResult::pending(77));

		$response = $this->controller()->extract('/Vertrag.pdf');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['success' => true, 'pending' => true, 'taskId' => 77, 'isScanned' => false, 'pageCount' => 1], $response->getData());
	}

	public function testExtractNeedsConfiguration(): void {
		$aiClient = $this->createMock(AiClient::class);
		$aiClient->method('isConfigured')->willReturn(false);
		$this->aiClient = $aiClient;
		$this->ai->expects($this->never())->method('extract');

		$this->assertSame(Http::STATUS_PRECONDITION_FAILED, $this->controller()->extract('/Vertrag.pdf')->getStatus());
	}

	public function testPollPendingAndDone(): void {
		$this->ai->method('poll')->willReturnOnConsecutiveCalls(
			AiExtractionResult::pending(77),
			AiExtractionResult::done(['name' => 'Mobilfunk', 'vendor' => 'ACME']),
		);
		$controller = $this->controller();

		$this->assertSame(['success' => true, 'pending' => true, 'taskId' => 77], $controller->poll(77)->getData());
		$this->assertSame(['success' => true, 'data' => ['name' => 'Mobilfunk', 'vendor' => 'ACME']], $controller->poll(77)->getData());
	}

	public function testPollUsesTaskAndCurrentUser(): void {
		$this->ai->expects($this->once())->method('poll')->with(9, 'erika')->willReturn(AiExtractionResult::pending(9));

		$this->controller()->poll(9);
	}

	public function testPollNeedsLogin(): void {
		$this->ai->expects($this->never())->method('poll');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(null)->poll(7)->getStatus());
	}

	public function testPollNeedsEditRight(): void {
		$permissions = $this->createMock(PermissionService::class);
		$permissions->method('canEdit')->willReturn(false);
		$this->permissions = $permissions;
		$this->ai->expects($this->never())->method('poll');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->poll(7)->getStatus());
	}

	public function testStatusReportsSource(): void {
		$aiClient = $this->createMock(AiClient::class);
		$aiClient->method('status')->willReturn(['source' => 'assistant', 'configured' => true, 'assistant' => ['text' => true, 'ocr' => false]]);
		$this->aiClient = $aiClient;
		$this->settings->method('getAiProvider')->willReturn('claude');

		$this->assertSame(
			['configured' => true, 'provider' => 'claude', 'source' => 'assistant'],
			$this->controller()->status()->getData()
		);
	}
}
