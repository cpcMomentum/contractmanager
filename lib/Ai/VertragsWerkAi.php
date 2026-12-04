<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Ai;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Ai\Core\AiApp;
use OCA\ContractManager\Ai\Core\AiSettings;

/** Was VertragsWerk dem KI-Kern vorgibt: beide Quellen sind frei, keine Lizenzschranke. */
class VertragsWerkAi implements AiApp {

	public function appId(): string {
		return Application::APP_ID;
	}

	public function allowedSources(): array {
		return [AiSettings::SOURCE_OWN, AiSettings::SOURCE_ASSISTANT];
	}
}
