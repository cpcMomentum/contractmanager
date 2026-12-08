<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Mcp;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Mcp\Core\McpApp;
use OCA\ContractManager\Mcp\Core\McpDiagnosis;
use OCA\ContractManager\Mcp\Core\McpSettings;
use OCP\IL10N;
use OCP\L10N\IFactory;

/** Zustand des Endpunkts für Verwaltung und Setup-Check, mit übersetzten Texten zu den Kennungen des Kerns. */
class McpStatus {

	/** Woran der Endpunkt scheitert; alle anderen Befunde sind Empfehlungen. */
	private const BLOCKING = [
		McpDiagnosis::NO_LICENSE,
		McpDiagnosis::NO_OIDC,
		McpDiagnosis::NO_CLIENTS,
		McpDiagnosis::NO_RESOURCE_URL,
	];

	public function __construct(
		private McpSettings $settings,
		private McpDiagnosis $diagnosis,
		private McpApp $app,
		private IFactory $l10nFactory,
	) {
	}

	/**
	 * @return array{switchedOn: bool, ready: bool, licensed: bool, resourceUrl: string, clients: int, problems: list<string>, hints: list<string>, oauthHints: list<string>}
	 */
	public function status(): array {
		$found = $this->diagnosis->problems();
		$blocking = array_intersect_key($found, array_flip(self::BLOCKING));
		$ready = $this->settings->isEnabled() && $blocking === [];
		$oauth = array_intersect_key($found, [McpDiagnosis::SHORT_REFRESH => true]);
		$hints = array_diff_key($found, $blocking, $oauth);
		// Die Verwaltung zeigt die fehlende Lizenz als eigenen Hinweis mit Link.
		unset($blocking[McpDiagnosis::NO_LICENSE]);

		return [
			'switchedOn' => $this->settings->isSwitchedOn(),
			'ready' => $ready,
			'licensed' => $this->app->licensed(),
			'resourceUrl' => $this->settings->resourceUrl(),
			'clients' => count($this->settings->allowedClients()),
			'problems' => $this->texts($blocking),
			'hints' => $this->texts($hints),
			'oauthHints' => $this->texts($oauth),
		];
	}

	/**
	 * @return list<string>
	 */
	public function problemTexts(): array {
		return $this->texts($this->diagnosis->problems());
	}

	/**
	 * @param array<string, list<string>> $problems
	 * @return list<string>
	 */
	private function texts(array $problems): array {
		$l = $this->l();
		$texts = [];
		foreach ($problems as $code => $values) {
			$texts[] = match ($code) {
				McpDiagnosis::NO_LICENSE => $l->t('Der KI-Zugriff über MCP ist Teil von WerkPlus. Ohne WerkPlus-Lizenz weist der Endpunkt jede Anfrage ab, die Einstellungen bleiben gespeichert.'),
				McpDiagnosis::NO_OIDC => $l->t('Die App „OpenID Connect Provider“ (oidc) ist nicht aktiv. Ohne sie kann sich niemand am MCP-Endpunkt anmelden.'),
				McpDiagnosis::NO_CLIENTS => $l->t('Es ist kein zugelassener oidc-Client eingetragen (mcp_allowed_clients). Der Endpunkt bleibt geschlossen.'),
				McpDiagnosis::NO_RESOURCE_URL => $l->t('Die Endpunkt-URL fehlt (mcp_resource_url). Der Endpunkt bleibt geschlossen.'),
				McpDiagnosis::NO_DISTRIBUTED_CACHE => $l->t('Es ist kein verteilter Cache eingerichtet (memcache.distributed). Die Sperre nach fehlgeschlagenen Anmeldungen wirkt dann nicht.'),
				McpDiagnosis::NO_AUDIT_LOG => $l->t('Die App „Auditing / Logging“ (admin_audit) ist nicht aktiv. Änderungen über die KI werden dann nicht im Audit-Log festgehalten.'),
				McpDiagnosis::SHORT_REFRESH => $l->t('Die Verlängerung von oidc-Tokens läuft nach %s Sekunden ab (refresh_expire_time). Wer Claude länger nicht nutzt, muss sich danach neu anmelden. Empfohlen sind mindestens 30 Tage.', $values),
				default => $code,
			};
		}

		return $texts;
	}

	private function l(): IL10N {
		return $this->l10nFactory->get(Application::APP_ID);
	}
}
