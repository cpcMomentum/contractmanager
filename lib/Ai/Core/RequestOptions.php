<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * KI-Kit aus nc-app-tooling: nur per nc-ai-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Ai\Core;

/** Gemeinsame Anfrage-Optionen der eigenen Quellen, insbesondere für Server im LAN. */
trait RequestOptions {

	/**
	 * @param array<string, string> $headers
	 * @param array<string, mixed> $body
	 * @return array<string, mixed>
	 */
	private function requestOptions(#[\SensitiveParameter] array $headers, array $body): array {
		try {
			$json = json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			throw new AiException(AiException::PROVIDER_ERROR, 'Request body could not be encoded');
		}
		$options = [
			'headers' => $headers,
			'body' => $json,
			'timeout' => 60,
		];
		// Eigene KI-Server stehen im LAN, das der Nextcloud-Client sperrt; Weiterleitungen aus, damit der Server nicht woandershin umleitet.
		if ($this->targetsLocalServer($this->settings->apiUrl())) {
			$options['nextcloud'] = ['allow_local_address' => true];
			$options['allow_redirects'] = false;
		}
		return $options;
	}

	private function targetsLocalServer(string $url): bool {
		if (!$this->settings->usesCustomApiUrl()) {
			return false;
		}
		$host = trim((string)parse_url($url, PHP_URL_HOST), '[]');
		if ($host === '') {
			return false;
		}
		if (!$this->remoteHostValidator->isValid($host)) {
			return true;
		}
		if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
			return false;
		}
		foreach (gethostbynamel($host) ?: [] as $ip) {
			if (!$this->remoteHostValidator->isValid($ip)) {
				return true;
			}
		}
		return false;
	}
}
