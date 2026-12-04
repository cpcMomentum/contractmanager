<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * KI-Kit aus nc-app-tooling: nur per nc-ai-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Ai\Core;

use OCP\Http\Client\IClientService;
use OCP\Security\IRemoteHostValidator;

/** Eigene Eintragung bei Claude (Messages-API); antwortet sofort. */
class ClaudeSource implements AiSource {

	use RequestOptions;

	public function __construct(
		private IClientService $clientService,
		private AiSettings $settings,
		private IRemoteHostValidator $remoteHostValidator,
	) {
	}

	public function submit(AiRequest $request, string $userId): AiResult {
		$apiKey = $this->settings->apiKey();
		$model = $this->settings->model();
		$apiUrl = rtrim($this->settings->apiUrl(), '/');

		if ($request->documentBase64 !== '') {
			$userContent = [
				[
					'type' => 'document',
					'source' => [
						'type' => 'base64',
						'media_type' => 'application/pdf',
						'data' => $request->documentBase64,
					],
				],
			];
			if ($request->documentPrompt !== '') {
				$userContent[] = ['type' => 'text', 'text' => $request->documentPrompt];
			}
		} else {
			$userContent = $request->text;
		}

		$body = [
			'model' => $model,
			'max_tokens' => $request->maxTokens,
			'system' => $request->instructions,
			'messages' => [
				[
					'role' => 'user',
					'content' => $userContent,
				],
			],
		];

		$headers = [
			'anthropic-version' => '2023-06-01',
			'Content-Type' => 'application/json',
		];
		if ($apiKey !== '') {
			$headers['x-api-key'] = $apiKey;
		}

		$options = $this->requestOptions($headers, $body);
		// HTTP-Fehlerstatus selbst auswerten, statt sie als Ausnahme des HTTP-Clients mit URL im Text weiterzugeben.
		$options['http_errors'] = false;
		// Denkt das Modell vor der Antwort, reichen 60 Sekunden nicht immer.
		$options['timeout'] = 120;
		try {
			$response = $this->clientService->newClient()->post($apiUrl . '/v1/messages', $options);
		} catch (\Throwable $e) {
			throw new AiException(AiException::PROVIDER_ERROR, 'Request to the AI provider failed (' . get_class($e) . ')');
		}

		$result = json_decode((string)$response->getBody(), true);
		$result = is_array($result) ? $result : [];
		$status = $response->getStatusCode();

		if ($status >= 400) {
			$error = is_array($result['error'] ?? null) ? $result['error'] : [];
			$message = is_string($error['message'] ?? null) ? $error['message'] : 'HTTP ' . $status;
			if ($status === 404 && ($error['type'] ?? null) === 'not_found_error') {
				throw new AiException(AiException::MODEL_UNKNOWN, $message, $model);
			}
			throw new AiException(AiException::PROVIDER_ERROR, $message);
		}

		$stopReason = $result['stop_reason'] ?? null;
		if ($stopReason === 'refusal') {
			throw new AiException(AiException::REFUSED);
		}
		if ($stopReason === 'max_tokens') {
			throw new AiException(AiException::TRUNCATED);
		}

		// Erster Textblock; Denkblöcke davor werden übersprungen.
		foreach (is_array($result['content'] ?? null) ? $result['content'] : [] as $block) {
			if (is_array($block) && ($block['type'] ?? 'text') === 'text' && is_string($block['text'] ?? null)) {
				return AiResult::done($block['text']);
			}
		}

		throw new AiException(AiException::PROVIDER_ERROR, 'Unexpected Claude API response format');
	}

	public function poll(int $taskId, string $userId): AiResult {
		throw new AiException(AiException::TASK_NOT_FOUND);
	}
}
