<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Tests\Unit\Mcp;

use OCA\ContractManager\Mcp\Core\McpApp;
use OCA\ContractManager\Mcp\Core\McpDiagnosis;
use OCA\ContractManager\Mcp\Core\McpSettings;
use OCA\ContractManager\Mcp\McpStatus;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class McpStatusTest extends TestCase {

	/** @var array<string, list<string>> */
	private array $problems = [];
	private bool $enabled = true;

	private function subject(): McpStatus {
		$settings = $this->createStub(McpSettings::class);
		$settings->method('isSwitchedOn')->willReturn(true);
		$settings->method('isEnabled')->willReturnCallback(fn (): bool => $this->enabled);
		$settings->method('resourceUrl')->willReturn('https://cloud.example/apps/contractmanager/mcp');
		$settings->method('allowedClients')->willReturn([]);
		$diagnosis = $this->createStub(McpDiagnosis::class);
		$diagnosis->method('problems')->willReturnCallback(fn (): array => $this->problems);
		$app = $this->createStub(McpApp::class);
		$app->method('licensed')->willReturn(true);
		$l = $this->createStub(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));
		$factory = $this->createStub(IFactory::class);
		$factory->method('get')->willReturn($l);

		return new McpStatus($settings, $diagnosis, $app, $factory);
	}

	public function testRecommendationsDoNotBlockTheReadyState(): void {
		$this->problems = [McpDiagnosis::NO_AUDIT_LOG => [], McpDiagnosis::NO_DISTRIBUTED_CACHE => []];

		$status = $this->subject()->status();

		$this->assertTrue($status['ready']);
		$this->assertSame([], $status['problems']);
		$this->assertCount(2, $status['hints']);
		$this->assertSame([], $status['oauthHints']);
	}

	public function testShortRefreshBelongsToTheClaudeAiSection(): void {
		$this->problems = [McpDiagnosis::SHORT_REFRESH => ['900']];

		$status = $this->subject()->status();

		$this->assertTrue($status['ready']);
		$this->assertSame([], $status['hints']);
		$this->assertCount(1, $status['oauthHints']);
		$this->assertStringContainsString('900', $status['oauthHints'][0]);
	}

	public function testMissingUrlBlocks(): void {
		$this->problems = [McpDiagnosis::NO_RESOURCE_URL => [], McpDiagnosis::NO_AUDIT_LOG => []];
		$this->enabled = false;

		$status = $this->subject()->status();

		$this->assertFalse($status['ready']);
		$this->assertCount(1, $status['problems']);
		$this->assertCount(1, $status['hints']);
	}

	public function testMissingLicenseBlocksButIsNotListedAsProblem(): void {
		$this->problems = [McpDiagnosis::NO_LICENSE => []];

		$status = $this->subject()->status();

		$this->assertFalse($status['ready']);
		$this->assertSame([], $status['problems']);
	}

	public function testSetupCheckStillGetsEveryText(): void {
		$this->problems = [McpDiagnosis::NO_LICENSE => [], McpDiagnosis::NO_AUDIT_LOG => [], McpDiagnosis::SHORT_REFRESH => ['900']];

		$this->assertCount(3, $this->subject()->problemTexts());
	}
}
