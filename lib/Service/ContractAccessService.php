<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Db\AccessEntry;
use OCA\ContractManager\Db\AccessEntryMapper;
use OCA\ContractManager\Db\Contract;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\L10N\IFactory;

/** One place decides whether stored access entries count, so they only open a contract while the flag holds. */
class ContractAccessService {

	public const FLAG = 'vw_contract_access';
	public const MAX_ENTRIES = 50;

	/** @var array<int, list<AccessEntry>> */
	private array $entryCache = [];

	public function __construct(
		private EntitlementService $entitlement,
		private AccessEntryMapper $mapper,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private IFactory $l10nFactory,
	) {
	}

	public function active(): bool {
		return $this->entitlement->hasFeature(self::FLAG);
	}

	/**
	 * Groups of the caller for the visibility queries; null while entries do not count.
	 *
	 * @return string[]|null
	 */
	public function accessGroupIds(string $userId): ?array {
		if (!$this->active()) {
			return null;
		}
		$user = $this->userManager->get($userId);

		return $user === null ? [] : array_values($this->groupManager->getUserGroupIds($user));
	}

	public function grants(Contract $contract, string $userId): bool {
		$id = $contract->getId();
		if ($id === null || !$this->active()) {
			return false;
		}
		foreach ($this->entries($id) as $entry) {
			if ($entry->getType() === AccessEntry::TYPE_USER && $entry->getParticipant() === $userId) {
				return true;
			}
			if ($entry->getType() === AccessEntry::TYPE_GROUP && $this->groupManager->isInGroup($userId, $entry->getParticipant())) {
				return true;
			}
		}

		return false;
	}

	/** @return list<AccessEntry> */
	public function entries(int $contractId): array {
		return $this->entryCache[$contractId] ??= $this->mapper->findByContract($contractId);
	}

	/**
	 * Loads the entries of many contracts in one query, so lists do not ask once per contract.
	 *
	 * @param Contract[] $contracts
	 */
	public function preload(array $contracts): void {
		$ids = [];
		foreach ($contracts as $contract) {
			$id = $contract->getId();
			if ($id !== null && !array_key_exists($id, $this->entryCache)) {
				$ids[] = $id;
			}
		}
		if ($ids === []) {
			return;
		}
		$found = $this->mapper->findByContracts($ids);
		foreach ($ids as $id) {
			$this->entryCache[$id] = $found[$id] ?? [];
		}
	}

	/**
	 * Entries as the frontend shows them, with display names.
	 *
	 * @return list<array{type: string, id: string, displayName: string}>
	 */
	public function describe(int $contractId): array {
		$out = [];
		foreach ($this->entries($contractId) as $entry) {
			$id = $entry->getParticipant();
			if ($entry->getType() === AccessEntry::TYPE_GROUP) {
				$out[] = ['type' => 'group', 'id' => $id, 'displayName' => $this->groupManager->get($id)?->getDisplayName() ?? $id];
			} else {
				$out[] = ['type' => 'user', 'id' => $id, 'displayName' => $this->userManager->getDisplayName($id) ?? $id];
			}
		}

		return $out;
	}

	/**
	 * Checks the requested entries against the stored ones. Without the flag only stored entries may stay.
	 *
	 * @param mixed $requested null keeps the stored entries untouched
	 * @return list<array{type: int, id: string}>|null null when nothing is to be written
	 * @throws ContractAccessNotLicensedException
	 * @throws ValidationException
	 */
	public function resolve(mixed $requested, ?int $contractId): ?array {
		if ($requested === null) {
			return null;
		}
		$l = $this->l10nFactory->get(Application::APP_ID);
		if (!is_array($requested)) {
			throw new ValidationException(['access' => $l->t('Ungültige Freigaben.')]);
		}

		$stored = [];
		if ($contractId !== null) {
			foreach ($this->entries($contractId) as $entry) {
				$stored[$entry->getType() . ':' . $entry->getParticipant()] = true;
			}
		}

		$entries = [];
		foreach ($requested as $item) {
			$type = is_array($item) ? ($item['type'] ?? null) : null;
			$id = is_array($item) && is_string($item['id'] ?? null) ? trim($item['id']) : '';
			if (!in_array($type, ['user', 'group'], true) || $id === '' || strlen($id) > 64) {
				throw new ValidationException(['access' => $l->t('Ungültige Freigaben.')]);
			}
			$typeId = $type === 'group' ? AccessEntry::TYPE_GROUP : AccessEntry::TYPE_USER;
			$key = $typeId . ':' . $id;
			if (isset($entries[$key])) {
				continue;
			}
			if (!isset($stored[$key])) {
				if (!$this->active()) {
					throw new ContractAccessNotLicensedException($l->t('Sichtbarkeit für weitere Personen und Gruppen ist Teil von WerkPlus.'));
				}
				$exists = $typeId === AccessEntry::TYPE_GROUP
					? $this->groupManager->groupExists($id)
					: $this->userManager->userExists($id);
				if (!$exists) {
					throw new ValidationException(['access' => $typeId === AccessEntry::TYPE_GROUP
						? $l->t('Die Gruppe existiert nicht.')
						: $l->t('Die Person existiert nicht.')]);
				}
			}
			$entries[$key] = ['type' => $typeId, 'id' => $id];
		}
		if (count($entries) > self::MAX_ENTRIES) {
			throw new ValidationException(['access' => $l->t('Höchstens %d Freigaben je Vertrag.', [self::MAX_ENTRIES])]);
		}

		return array_values($entries);
	}

	/** @param list<array{type: int, id: string}> $entries */
	public function save(int $contractId, array $entries): void {
		$this->mapper->replaceForContract($contractId, $entries);
		unset($this->entryCache[$contractId]);
	}

	public function deleteForContract(int $contractId): void {
		$this->mapper->deleteByContract($contractId);
		unset($this->entryCache[$contractId]);
	}
}
