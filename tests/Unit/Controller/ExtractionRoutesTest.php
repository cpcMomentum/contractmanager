<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;

class ExtractionRoutesTest extends TestCase {

	/** @return array<string, string> */
	private function verbs(): array {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$verbs = [];
		foreach ($routes['routes'] as $route) {
			$verbs[$route['name']] = $route['verb'];
		}
		return $verbs;
	}

	public function testPollIsPostBecauseItCanQueueTheAnalysis(): void {
		$this->assertSame('POST', $this->verbs()['extraction#poll']);
	}

	public function testExtractIsPost(): void {
		$this->assertSame('POST', $this->verbs()['extraction#extract']);
	}
}
