<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Service;

/** Either the extracted contract data or the id of a still running assistant task. */
final class AiExtractionResult {

	/**
	 * @param array<mixed>|null $data
	 */
	private function __construct(
		public readonly ?array $data,
		public readonly ?int $taskId,
	) {
	}

	/** @param array<mixed> $data */
	public static function done(array $data): self {
		return new self($data, null);
	}

	public static function pending(int $taskId): self {
		return new self(null, $taskId);
	}

	public function isDone(): bool {
		return $this->data !== null;
	}
}
