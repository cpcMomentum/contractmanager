<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Service;

/** Ein Fehler des KI-Anbieters, dessen Grund der Controller in eine verständliche Meldung übersetzt. */
class AiExtractionException extends \Exception {

	public const MODEL_UNKNOWN = 'model_unknown';
	public const REFUSED = 'refused';
	public const TRUNCATED = 'truncated';
	public const PROVIDER_ERROR = 'provider_error';

	public function __construct(
		public readonly string $reason,
		string $message = '',
		public readonly string $model = '',
	) {
		parent::__construct($message !== '' ? $message : $reason);
	}
}
