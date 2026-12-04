<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Service\PdfTextService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PdfTextServiceTest extends TestCase {

	private Folder $folder;

	private function service(string $mime, string $content, int $fileId = 42): PdfTextService {
		$file = $this->createStub(File::class);
		$file->method('getMimeType')->willReturn($mime);
		$file->method('getContent')->willReturn($content);
		$file->method('getId')->willReturn($fileId);

		// getUserFolder() returns IUserFolder on NC dev-master, which NC 32-34 lack
		$this->folder = $this->createStub(interface_exists(\OCP\Files\IUserFolder::class) ? \OCP\Files\IUserFolder::class : Folder::class);
		$this->folder->method('nodeExists')->willReturnCallback(static fn (string $p): bool => $p === '/Vertrag.pdf');
		$this->folder->method('get')->willReturn($file);

		$root = $this->createStub(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($this->folder);

		return new PdfTextService($root, $this->createStub(LoggerInterface::class));
	}

	public function testMissingFileThrowsNotFound(): void {
		$this->expectException(NotFoundException::class);

		$this->service('application/pdf', '')->extractText('/weg.pdf', 'erika');
	}

	public function testNonPdfIsRejected(): void {
		$this->expectException(\InvalidArgumentException::class);

		$this->service('text/plain', 'x')->extractText('/Vertrag.pdf', 'erika');
	}

	public function testUnparsableContentCountsAsScannedAndKeepsFileId(): void {
		$result = $this->service('application/pdf', 'kein pdf', 7)->extractText('/Vertrag.pdf', 'erika');

		$this->assertTrue($result['isScanned']);
		$this->assertSame(0, $result['pageCount']);
		$this->assertSame(7, $result['fileId']);
		$this->assertSame(base64_encode('kein pdf'), $result['rawContent']);
	}

	public function testReadablePdfReturnsTextAndFileId(): void {
		$stream = 'BT /F1 12 Tf 72 720 Td (Mietvertrag Wohnung Musterstrasse 1 Laufzeit zwei Jahre Kuendigungsfrist drei Monate) Tj ET';
		$objects = [
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
			'<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream",
			'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
		];
		$pdf = "%PDF-1.4\n";
		$offsets = [];
		foreach ($objects as $i => $body) {
			$offsets[] = strlen($pdf);
			$pdf .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
		}
		$xref = strlen($pdf);
		$pdf .= "xref\n0 6\n0000000000 65535 f \n";
		foreach ($offsets as $o) {
			$pdf .= sprintf("%010d 00000 n \n", $o);
		}
		$pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";

		$result = $this->service('application/pdf', $pdf, 9)->extractText('/Vertrag.pdf', 'erika');

		$this->assertSame(1, $result['pageCount']);
		$this->assertSame(9, $result['fileId']);
		$this->assertStringContainsString('Mietvertrag', $result['text']);
	}
}
