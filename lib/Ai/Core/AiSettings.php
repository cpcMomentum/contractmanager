<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * KI-Kit aus nc-app-tooling: nur per nc-ai-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Ai\Core;

use OCP\IAppConfig;

/** Einstellungen der KI-Anbindung in der AppConfig der App; Schlüssel wie bisher in VertragsWerk. */
class AiSettings {

	public const SOURCE_OWN = 'own';
	public const SOURCE_ASSISTANT = 'assistant';
	public const SOURCES = [self::SOURCE_OWN, self::SOURCE_ASSISTANT];

	public const PROVIDER_CLAUDE = 'claude';
	public const PROVIDER_OPENAI = 'openai_compatible';
	public const PROVIDERS = [self::PROVIDER_CLAUDE, self::PROVIDER_OPENAI];

	public const KEY_SOURCE = 'ai_source';
	public const KEY_PROVIDER = 'ai_provider';
	public const KEY_API_URL = 'ai_api_url';
	public const KEY_API_KEY = 'ai_api_key';
	public const KEY_MODEL = 'ai_model';

	public const DEFAULT_URLS = [
		self::PROVIDER_CLAUDE => 'https://api.anthropic.com',
		self::PROVIDER_OPENAI => 'https://api.openai.com/v1',
	];
	public const DEFAULT_MODELS = [
		self::PROVIDER_CLAUDE => 'claude-sonnet-5-5',
		self::PROVIDER_OPENAI => 'gpt-6-luna',
	];

	public function __construct(
		private IAppConfig $config,
		private AiApp $app,
	) {
	}

	private function get(string $key): string {
		return $this->config->getValueString($this->app->appId(), $key, '');
	}

	private function set(string $key, string $value, bool $sensitive = false): void {
		$this->config->setValueString($this->app->appId(), $key, $value, false, $sensitive);
	}

	public function source(): string {
		$allowed = array_values(array_filter(
			$this->app->allowedSources(),
			static fn (string $source): bool => in_array($source, self::SOURCES, true),
		));
		$source = $this->get(self::KEY_SOURCE);
		return in_array($source, $allowed, true) ? $source : ($allowed[0] ?? self::SOURCE_OWN);
	}

	public function setSource(string $source): bool {
		if (!in_array($source, self::SOURCES, true) || !in_array($source, $this->app->allowedSources(), true)) {
			return false;
		}
		$this->set(self::KEY_SOURCE, $source);
		return true;
	}

	public function provider(): string {
		return $this->get(self::KEY_PROVIDER);
	}

	/** Leer löscht die Wahl; Unbekanntes wird nicht gespeichert. */
	public function setProvider(string $provider): bool {
		if ($provider !== '' && !in_array($provider, self::PROVIDERS, true)) {
			return false;
		}
		$this->set(self::KEY_PROVIDER, $provider);
		return true;
	}

	public function apiKey(): string {
		return $this->get(self::KEY_API_KEY);
	}

	/** Sensibel gespeichert (verschlüsselt, in Listings verborgen). */
	public function setApiKey(#[\SensitiveParameter] string $key): void {
		$this->set(self::KEY_API_KEY, $key, true);
	}

	public function apiUrl(): string {
		$url = $this->get(self::KEY_API_URL);
		if ($url !== '') {
			return $url;
		}
		return self::DEFAULT_URLS[$this->provider()] ?? '';
	}

	/** Leer löscht die eigene URL (zurück zum Standard); ungültig wird nicht gespeichert. */
	public function setApiUrl(string $url): bool {
		if ($url !== '' && !$this->isValidApiUrl($url)) {
			return false;
		}
		$this->set(self::KEY_API_URL, $url);
		return true;
	}

	/** Eigene KI-Server im LAN (Ollama, LM Studio) laufen oft mit http, deshalb auch http erlaubt. */
	public function isValidApiUrl(string $url): bool {
		if (filter_var($url, FILTER_VALIDATE_URL) === false) {
			return false;
		}
		return in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
	}

	public function usesCustomApiUrl(): bool {
		$url = $this->get(self::KEY_API_URL);
		if ($url === '') {
			return false;
		}
		$default = self::DEFAULT_URLS[$this->provider()] ?? '';
		return rtrim($url, '/') !== rtrim($default, '/');
	}

	public function model(): string {
		$model = $this->get(self::KEY_MODEL);
		if ($model !== '') {
			return $model;
		}
		return self::DEFAULT_MODELS[$this->provider()] ?? '';
	}

	public function setModel(string $model): void {
		$this->set(self::KEY_MODEL, $model);
	}

	/** Eigene Eintragung eingerichtet: Anbieter gewählt und Schlüssel oder eigener Server. */
	public function isOwnConfigured(): bool {
		if ($this->provider() === '') {
			return false;
		}
		return $this->apiKey() !== '' || $this->usesCustomApiUrl();
	}
}
