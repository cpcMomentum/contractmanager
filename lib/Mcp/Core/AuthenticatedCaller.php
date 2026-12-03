<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * MCP-Kit aus nc-app-tooling: nur per nc-mcp-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Mcp\Core;

/**
 * Wer ruft: die Nextcloud-Person hinter dem Token und der Client, dem es ausgestellt wurde.
 */
final readonly class AuthenticatedCaller {

	public function __construct(
		public string $userId,
		public string $clientId,
	) {
	}
}
