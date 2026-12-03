<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Mcp;

use OCA\ContractManager\Mcp\Core\ToolProvider;
use OCA\ContractManager\Mcp\Tools\CreateContract;
use OCA\ContractManager\Mcp\Tools\GetContract;
use OCA\ContractManager\Mcp\Tools\ListCategories;
use OCA\ContractManager\Mcp\Tools\ListContracts;
use OCA\ContractManager\Mcp\Tools\SetCancellation;
use OCA\ContractManager\Mcp\Tools\UpcomingDeadlines;
use OCA\ContractManager\Mcp\Tools\UpdateContract;

/** Bewusst ohne Löschen, Papierkorb, Archiv, Übertragen, Einstellungen und Berechtigungen. */
class VertragsWerkTools implements ToolProvider {

	public function __construct(
		private ListContracts $listContracts,
		private GetContract $getContract,
		private ListCategories $listCategories,
		private UpcomingDeadlines $upcomingDeadlines,
		private CreateContract $createContract,
		private UpdateContract $updateContract,
		private SetCancellation $setCancellation,
	) {
	}

	public function tools(): iterable {
		return [
			$this->listContracts,
			$this->getContract,
			$this->listCategories,
			$this->upcomingDeadlines,
			$this->createContract,
			$this->updateContract,
			$this->setCancellation,
		];
	}
}
