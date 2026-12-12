<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

class PdfEngineGuardTest extends TestCase {

	public function testPdfCodeNeverUsesCallsThatLoadFilesOrUrls(): void {
		$root = dirname(__DIR__, 3) . '/lib';
		$files = array_merge([$root . '/Service/ReportPdfWriter.php'], glob($root . '/Pdf/*.php') ?: []);

		$found = [];
		foreach ($files as $file) {
			$code = (string)file_get_contents($file);
			if (preg_match_all('/(?:->|::)\s*(Image\w*|writeHTML\w*|Link|addHtmlLink|setHeaderData|Annotation|addTTFfont|setSignature)\s*\(/i', $code, $m)) {
				$found[] = basename($file) . ': ' . implode(', ', array_unique($m[1]));
			}
		}

		$this->assertSame([], $found);
	}

	public function testPdfLibrariesAreUsedOnlyThroughTheScopedNamespace(): void {
		$root = dirname(__DIR__, 3) . '/lib';
		$found = [];
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			$code = (string)file_get_contents($file->getPathname());
			if (preg_match('/^use\s+\\\\?(Smalot\\\\|TCPDF\b)|extends\s+\\\\?TCPDF\b|new\s+\\\\?TCPDF\b/m', $code)) {
				$found[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}

		$this->assertSame([], $found);
	}

	public function testScopedLibrariesNameNoUnscopedClassInStrings(): void {
		$root = dirname(__DIR__, 3) . '/vendor/prefixed';
		$this->assertDirectoryExists($root);
		$found = [];
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
			$relative = substr($file->getPathname(), strlen($root) + 1);
			if ($file->getExtension() !== 'php' || str_starts_with($relative, 'composer/')) {
				continue;
			}
			if (preg_match('/[\'"]\\\\{0,2}(Smalot|Com\\\\{1,2}Tecnick|Symfony)\\\\/', (string)file_get_contents($file->getPathname()))) {
				$found[] = $relative;
			}
		}

		$this->assertSame([], $found);
	}

	public function testScopedLibrariesRedefineNoPhpConstants(): void {
		$code = '';
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/vendor/prefixed', \FilesystemIterator::SKIP_DOTS)) as $file) {
			if ($file->getExtension() === 'php') {
				$code .= (string)file_get_contents($file->getPathname());
			}
		}

		$this->assertDoesNotMatchRegularExpression('/CONTRACTMANAGER_VENDOR_(MB_|PHP_|E_)/', $code);
	}
}
