<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Tests\Unit\Controller;

use OCA\ContractManager\Controller\ExtractionController;
use OCA\ContractManager\Service\AiExtractionException;
use OCA\ContractManager\Service\AiExtractionService;
use OCA\ContractManager\Service\PdfTextService;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ExtractionControllerTest extends TestCase {

	/**
	 * @return array<string, array{0: AiExtractionException, 1: string}>
	 */
	public static function providerFailures(): array {
		return [
			'Modell unbekannt' => [new AiExtractionException(AiExtractionException::MODEL_UNKNOWN, 'model: x', 'claude-alt'), 'Das KI-Modell „claude-alt“ gibt es beim Anbieter nicht (mehr).'],
			'Ablehnung' => [new AiExtractionException(AiExtractionException::REFUSED), 'Die KI hat die Analyse dieses Dokuments abgelehnt.'],
			'abgeschnitten' => [new AiExtractionException(AiExtractionException::TRUNCATED), 'Die Antwort der KI wurde abgeschnitten.'],
			'sonstiger Fehler' => [new AiExtractionException(AiExtractionException::PROVIDER_ERROR, 'invalid x-api-key'), 'Der KI-Anbieter hat einen Fehler gemeldet: invalid x-api-key'],
		];
	}

	#[DataProvider('providerFailures')]
	public function testProviderFailuresBecomeReadableMessages(AiExtractionException $failure, string $expected): void {
		$pdf = $this->createStub(PdfTextService::class);
		$pdf->method('extractText')->willReturn(['text' => 'Vertrag', 'isScanned' => false, 'rawContent' => '', 'pageCount' => 1]);
		$ai = $this->createStub(AiExtractionService::class);
		$ai->method('extract')->willThrowException($failure);
		$settings = $this->createStub(SettingsService::class);
		$settings->method('isAiConfigured')->willReturn(true);
		$permissions = $this->createStub(PermissionService::class);
		$permissions->method('canEdit')->willReturn(true);
		$l = $this->createStub(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => vsprintf($text, $p));

		$response = (new ExtractionController($this->createStub(IRequest::class), $pdf, $ai, $settings, $l, $this->createStub(LoggerInterface::class), 'erika', $permissions))
			->extract('/Vertrag.pdf');

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
		$this->assertStringContainsString($expected, $response->getData()['error']);
	}

	public function testLongProviderMessagesAreShortened(): void {
		$response = $this->controllerFailingWith(new AiExtractionException(AiExtractionException::PROVIDER_ERROR, str_repeat('x', 5000)))->extract('/Vertrag.pdf');

		$this->assertLessThan(400, strlen($response->getData()['error']));
	}

	public function testOtherFailuresStayInternalErrors(): void {
		$response = $this->controllerFailingWith(new \RuntimeException('kaputt'))->extract('/Vertrag.pdf');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
	}

	private function controllerFailingWith(\Exception $failure): ExtractionController {
		$pdf = $this->createStub(PdfTextService::class);
		$pdf->method('extractText')->willReturn(['text' => 'Vertrag', 'isScanned' => false, 'rawContent' => '', 'pageCount' => 1]);
		$ai = $this->createStub(AiExtractionService::class);
		$ai->method('extract')->willThrowException($failure);
		$settings = $this->createStub(SettingsService::class);
		$settings->method('isAiConfigured')->willReturn(true);
		$permissions = $this->createStub(PermissionService::class);
		$permissions->method('canEdit')->willReturn(true);
		$l = $this->createStub(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => vsprintf($text, $p));

		return new ExtractionController($this->createStub(IRequest::class), $pdf, $ai, $settings, $l, $this->createStub(LoggerInterface::class), 'erika', $permissions);
	}
}
