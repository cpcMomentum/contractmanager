<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Controller;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Mcp\Core\McpApp;
use OCA\ContractManager\Mcp\Core\McpSettings;
use OCA\ContractManager\Mcp\McpStatus;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/** Nur für Nextcloud-Admins (ohne NoAdminRequired). Clients und URL kommen per occ, siehe README. */
class McpSettingsController extends Controller {

	public function __construct(
		IRequest $request,
		private McpSettings $settings,
		private McpStatus $status,
		private McpApp $app,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	public function show(): JSONResponse {
		return new JSONResponse($this->status->status());
	}

	public function update(?bool $switchedOn = null): JSONResponse {
		if ($switchedOn === null) {
			return new JSONResponse(['error' => $this->l->t('Ungültige Eingabe')], Http::STATUS_BAD_REQUEST);
		}
		// Ausschalten geht immer; ein schon eingeschalteter Zugang bleibt ohne Lizenz gespeichert.
		if ($switchedOn && !$this->settings->isSwitchedOn() && !$this->app->licensed()) {
			return new JSONResponse(
				['error' => $this->l->t('Der KI-Zugriff über MCP ist Teil von WerkPlus.'), 'werkplusLimit' => true],
				Http::STATUS_PAYMENT_REQUIRED,
			);
		}
		$this->settings->setSwitchedOn($switchedOn);

		return new JSONResponse($this->status->status());
	}
}
