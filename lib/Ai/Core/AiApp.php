<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * KI-Kit aus nc-app-tooling: nur per nc-ai-sync ändern, --check meldet jede Abweichung.
 */

namespace OCA\ContractManager\Ai\Core;

/** Was die App dem Kern vorgibt; Freischaltungen (z. B. per Flag) entscheidet allein die App. */
interface AiApp {

	/** Schlüsselraum der Einstellungen und App-ID der Assistent-Aufgaben. */
	public function appId(): string;

	/**
	 * @return list<string> erlaubte Quellen aus AiSettings::SOURCES, in Anzeigereihenfolge
	 */
	public function allowedSources(): array;
}
