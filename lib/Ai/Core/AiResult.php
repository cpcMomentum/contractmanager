<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * KI-Kit aus nc-app-tooling: nur per nc-ai-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Ai\Core;

/** Fertig mit Antworttext oder noch laufend mit Aufgaben-ID zum Nachfragen. */
final class AiResult {

	public const DONE = 'done';
	public const PENDING = 'pending';

	private function __construct(
		public readonly string $status,
		public readonly string $text,
		public readonly ?int $taskId,
	) {
	}

	public static function done(string $text): self {
		return new self(self::DONE, $text, null);
	}

	public static function pending(int $taskId): self {
		return new self(self::PENDING, '', $taskId);
	}

	public function isDone(): bool {
		return $this->status === self::DONE;
	}
}
