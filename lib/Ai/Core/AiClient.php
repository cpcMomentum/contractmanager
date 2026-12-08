<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * KI-Kit aus nc-app-tooling: nur per nc-ai-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Ai\Core;

/** Einstieg für Apps: wählt die Quelle nach den Einstellungen und achtet auf die Vorgaben der App. */
class AiClient {

	public function __construct(
		private readonly AiApp $app,
		private readonly AiSettings $settings,
		private readonly ClaudeSource $claude,
		private readonly OpenAiCompatibleSource $openAi,
		private readonly AssistantSource $assistant,
	) {
	}

	/** @throws AiException */
	public function submit(AiRequest $request, string $userId): AiResult {
		$source = $this->settings->source();
		$this->assertAllowed($source);

		if ($source === AiSettings::SOURCE_ASSISTANT) {
			return $this->assistant->submit($request, $userId);
		}
		if (!$this->settings->isOwnConfigured()) {
			throw new AiException(AiException::NOT_CONFIGURED);
		}
		$own = $this->settings->provider() === AiSettings::PROVIDER_OPENAI ? $this->openAi : $this->claude;
		return $own->submit($request, $userId);
	}

	/** Fragt eine laufende Aufgabe ab; nur der Assistent arbeitet im Hintergrund. */
	public function poll(int $taskId, string $userId): AiResult {
		$this->assertAllowed(AiSettings::SOURCE_ASSISTANT);
		return $this->assistant->poll($taskId, $userId);
	}

	public function isConfigured(): bool {
		return $this->configured(null);
	}

	/** @return array{source: string, configured: bool, assistant: array{text: bool, ocr: bool}} */
	public function status(): array {
		$assistant = $this->assistant->status();
		return [
			'source' => $this->settings->source(),
			'configured' => $this->configured($assistant),
			'assistant' => $assistant,
		];
	}

	/** @param array{text: bool, ocr: bool}|null $assistant */
	private function configured(?array $assistant): bool {
		$source = $this->settings->source();
		if (!in_array($source, $this->app->allowedSources(), true)) {
			return false;
		}
		if ($source === AiSettings::SOURCE_ASSISTANT) {
			return ($assistant ?? $this->assistant->status())['text'];
		}
		return $this->settings->isOwnConfigured();
	}

	private function assertAllowed(string $source): void {
		if (!in_array($source, $this->app->allowedSources(), true)) {
			throw new AiException(AiException::SOURCE_NOT_ALLOWED, 'Source ' . $source . ' is not allowed for this app');
		}
	}
}
