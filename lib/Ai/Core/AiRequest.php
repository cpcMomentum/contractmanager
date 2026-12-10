<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * KI-Kit aus nc-app-tooling: nur per nc-ai-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Ai\Core;

/** Eine Frage an die KI: Anweisung, Text und für Scans optional das Dokument selbst. */
final class AiRequest {

	/**
	 * @param string $instructions Systemanweisung der App
	 * @param string $text Nutzerinhalt; leer, wenn nur das Dokument zählt
	 * @param string $documentBase64 PDF als Base64 für die eigene Eintragung (Vision)
	 * @param int|null $documentFileId Datei-ID desselben PDFs für den Assistenten (Texterkennung)
	 * @param int $maxTokens Obergrenze der Antwort bei Claude und api.openai.com (dort samt Denk-Tokens); andere OpenAI-kompatible Server bekommen fest 2048
	 * @param string $documentPrompt Text, der mit dem Dokument gesendet wird; leer sendet keinen
	 * @param bool $jsonOnly OpenAI-kompatible Server werden um ein JSON-Objekt gebeten
	 */
	public function __construct(
		public readonly string $instructions,
		public readonly string $text,
		public readonly string $documentBase64 = '',
		public readonly ?int $documentFileId = null,
		public readonly int $maxTokens = 16000,
		public readonly string $documentPrompt = '',
		public readonly bool $jsonOnly = false,
	) {
	}

	public function hasDocument(): bool {
		return $this->documentBase64 !== '' || $this->documentFileId !== null;
	}
}
