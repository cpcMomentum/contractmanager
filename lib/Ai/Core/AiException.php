<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * KI-Kit aus nc-app-tooling: nur per nc-ai-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Ai\Core;

/** Fehler mit fester Art für übersetzte Meldungen der App; die Nachricht ist nur fürs Log. */
class AiException extends \RuntimeException {

	public const NOT_CONFIGURED = 'not_configured';
	public const SOURCE_NOT_ALLOWED = 'source_not_allowed';
	public const MODEL_UNKNOWN = 'model_unknown';
	public const REFUSED = 'refused';
	public const TRUNCATED = 'truncated';
	public const PROVIDER_ERROR = 'provider_error';
	public const ASSISTANT_UNAVAILABLE = 'assistant_unavailable';
	public const OCR_UNAVAILABLE = 'ocr_unavailable';
	public const TASK_FAILED = 'task_failed';
	public const TASK_NOT_FOUND = 'task_not_found';

	public function __construct(
		public readonly string $reason,
		string $message = '',
		public readonly string $model = '',
	) {
		parent::__construct($message !== '' ? $message : $reason);
	}
}
