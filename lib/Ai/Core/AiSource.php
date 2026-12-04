<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * KI-Kit aus nc-app-tooling: nur per nc-ai-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Ai\Core;

/** Eine KI-Quelle; die eigene Eintragung antwortet sofort, der Assistent im Hintergrund. */
interface AiSource {

	/** @throws AiException */
	public function submit(AiRequest $request, string $userId): AiResult;

	/** @throws AiException */
	public function poll(int $taskId, string $userId): AiResult;
}
