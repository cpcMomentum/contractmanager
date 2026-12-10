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

/** Eigene Eintragung bei einem OpenAI-kompatiblen Server (auch im LAN); antwortet sofort. */
class OpenAiCompatibleSource implements AiSource {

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
					'type' => 'image_url',
					'image_url' => [
						'url' => 'data:application/pdf;base64,' . $request->documentBase64,
					],
				],
			];
			if ($request->documentPrompt !== '') {
				$userContent[] = ['type' => 'text', 'text' => $request->documentPrompt];
			}
		} else {
			$userContent = $request->text;
		}

		$body = ['model' => $model];
		$host = rtrim(strtolower((string)parse_url($apiUrl, PHP_URL_HOST)), '.');
		// Auch regionale Endpunkte wie eu.api.openai.com.
		if ($host === 'api.openai.com' || str_ends_with($host, '.api.openai.com')) {
			// Reasoning-Modelle lehnen max_tokens ab und zählen die Denk-Tokens in diese Grenze mit.
			$body['max_completion_tokens'] = $request->maxTokens;
		} else {
			// Bewusst fest und nicht aus AiRequest: manche lokale Server lehnen Werte über ihrer Kontextlänge ab.
			$body['max_tokens'] = 2048;
		}
		$body['messages'] = [
			[
				'role' => 'system',
				'content' => $request->instructions,
			],
			[
				'role' => 'user',
				'content' => $userContent,
			],
		];

		if ($request->jsonOnly) {
			$body['response_format'] = ['type' => 'json_object'];
		}

		$headers = [
			'Content-Type' => 'application/json',
		];
		if ($apiKey !== '') {
			$headers['Authorization'] = 'Bearer ' . $apiKey;
		}

		$options = $this->requestOptions($headers, $body);
		// HTTP-Fehlerstatus selbst auswerten, statt sie als Ausnahme des HTTP-Clients mit URL im Text weiterzugeben.
		$options['http_errors'] = false;
		// Lokale Modelle sind langsam.
		$options['timeout'] = 120;
		try {
			$response = $this->clientService->newClient()->post($apiUrl . '/chat/completions', $options);
		} catch (\Throwable $e) {
			throw new AiException(AiException::PROVIDER_ERROR, 'Request to the AI provider failed (' . get_class($e) . ')');
		}

		$result = json_decode((string)$response->getBody(), true);
		$result = is_array($result) ? $result : [];
		$status = $response->getStatusCode();

		if ($status >= 400) {
			$error = is_array($result['error'] ?? null) ? $result['error'] : [];
			$message = is_string($error['message'] ?? null) ? $error['message'] : 'HTTP ' . $status;
			// OpenAI: code model_not_found; Ollama: type not_found_error (beide mit 404).
			if ($status === 404 && (($error['code'] ?? null) === 'model_not_found' || ($error['type'] ?? null) === 'not_found_error')) {
				throw new AiException(AiException::MODEL_UNKNOWN, $message, $model);
			}
			throw new AiException(AiException::PROVIDER_ERROR, $message);
		}

		$finishReason = $result['choices'][0]['finish_reason'] ?? null;
		if ($finishReason === 'length') {
			throw new AiException(AiException::TRUNCATED);
		}
		if ($finishReason === 'content_filter') {
			throw new AiException(AiException::REFUSED);
		}

		$content = $result['choices'][0]['message']['content'] ?? null;
		if (!is_string($content)) {
			throw new AiException(AiException::PROVIDER_ERROR, 'Unexpected OpenAI-compatible API response format');
		}

		return AiResult::done($content);
	}

	public function poll(int $taskId, string $userId): AiResult {
		throw new AiException(AiException::TASK_NOT_FOUND);
	}
}
