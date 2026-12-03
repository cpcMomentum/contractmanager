<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Mcp;

use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Service\ContractService;
use OCA\ContractManager\Service\ForbiddenException;
use OCA\ContractManager\Service\NotFoundException;
use OCA\ContractManager\Service\PermissionService;

/** Die einzige Tür der Werkzeuge zu Verträgen, über dieselben Prüfungen wie der ContractController. */
class ContractAccess {

	public function __construct(
		private ContractService $contracts,
		private PermissionService $permissions,
	) {
	}

	/**
	 * @return list<Contract>
	 */
	public function visible(string $userId, bool $archived): array {
		if (!$this->permissions->hasAccess($userId)) {
			return [];
		}
		$isAdmin = $this->permissions->isAdmin($userId);

		return array_values($archived
			? $this->contracts->findArchivedVisible($userId, $isAdmin)
			: $this->contracts->findAllVisible($userId, $isAdmin));
	}

	/** Null für fehlend, gelöscht und nicht sichtbar gleichermaßen, damit sich private Verträge nicht verraten. */
	public function readable(string $userId, int $id): ?Contract {
		if (!$this->permissions->hasAccess($userId)) {
			return null;
		}
		try {
			$contract = $this->contracts->find($id);
			$this->contracts->checkReadAccess($contract, $userId, $this->permissions->isAdmin($userId));
		} catch (NotFoundException|ForbiddenException) {
			return null;
		}

		return $contract->isDeleted() ? null : $contract;
	}

	public function canEdit(string $userId): bool {
		return $this->permissions->canEdit($userId);
	}

	/** @throws ForbiddenException wenn der Vertrag sichtbar, aber nicht bearbeitbar ist */
	public function checkWritable(string $userId, Contract $contract): void {
		$this->contracts->checkWriteAccess(
			$contract,
			$userId,
			$this->permissions->isAdmin($userId),
			$this->permissions->isEditor($userId),
		);
	}
}
