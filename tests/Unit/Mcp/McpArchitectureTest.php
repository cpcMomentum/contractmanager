<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Tests\Unit\Mcp;

use PHPUnit\Framework\TestCase;

class McpArchitectureTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib';

	public function testToolsReachContractsOnlyThroughContractAccess(): void {
		$forbidden = ['ContractMapper', 'PermissionService', 'IUserSession', 'isAdmin(', 'IDBConnection'];
		$offenders = [];
		foreach ((array)glob(self::LIB . '/Mcp/Tools/*.php') as $path) {
			$content = (string)file_get_contents((string)$path);
			foreach ($forbidden as $needle) {
				if (str_contains($content, $needle)) {
					$offenders[] = basename((string)$path) . ' (' . $needle . ')';
				}
			}
		}

		$this->assertSame([], $offenders);
	}

	public function testSessionlessAttributesStayOnTheirNamedControllers(): void {
		$allowed = ['McpController.php', 'McpMetadataController.php', 'CalendarController.php', 'PageController.php'];
		$offenders = [];
		foreach ((array)glob(self::LIB . '/Controller/*.php') as $path) {
			$content = (string)file_get_contents((string)$path);
			if (preg_match('/^\s*#\[(PublicPage|NoCSRFRequired)\]/m', $content) === 1 && !in_array(basename((string)$path), $allowed, true)) {
				$offenders[] = basename((string)$path);
			}
		}

		$this->assertSame([], $offenders);
	}
}
