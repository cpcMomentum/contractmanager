<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * KI-Kit aus nc-app-tooling: nur per nc-ai-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Ai\Core;

/** Liest JSON aus einer KI-Antwort, auch wenn sie in einem Markdown-Codeblock steckt. */
class JsonAnswer {

	/**
	 * @return array<mixed>
	 * @throws AiException
	 */
	public static function parse(string $text): array {
		$json = $text;
		if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/s', $text, $matches)) {
			$json = $matches[1];
		}
		$data = json_decode($json, true);
		if (!is_array($data)) {
			throw new AiException(AiException::PROVIDER_ERROR, 'AI response is not valid JSON');
		}
		return $data;
	}
}
