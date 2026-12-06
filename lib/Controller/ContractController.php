<?php

declare(strict_types=1);

namespace OCA\ContractManager\Controller;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Service\ContractAccessNotLicensedException;
use OCA\ContractManager\Service\ContractAccessService;
use OCA\ContractManager\Service\ContractService;
use OCA\ContractManager\Service\ForbiddenException;
use OCA\ContractManager\Service\GroupResponsibleNotLicensedException;
use OCA\ContractManager\Service\NotFoundException;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\ResponsibilityService;
use OCA\ContractManager\Service\ValidationException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserManager;

class ContractController extends Controller {

	public function __construct(
		IRequest $request,
		private ContractService $service,
		private PermissionService $permissionService,
		private IL10N $l,
		private IUserManager $userManager,
		private IGroupManager $groupManager,
		private ResponsibilityService $responsibility,
		private ContractAccessService $contractAccess,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Reading contracts requires a VertragsWerk role (admin, editor or viewer).
	 *
	 * The app is enabled for every Nextcloud account by default, so being able
	 * to open it is no permission on its own. Returns the 403 response to send,
	 * or null when the user may read.
	 */
	private function denyWithoutRole(): ?JSONResponse {
		if ($this->userId === null || !$this->permissionService->hasAccess($this->userId)) {
			return new JSONResponse(['error' => $this->l->t('Kein Zugriff')], Http::STATUS_FORBIDDEN);
		}
		return null;
	}

	/**
	 * Search users for the "responsible" picker. Available to anyone who may
	 * edit contracts (not just admins, unlike the settings principal search).
	 */
	#[NoAdminRequired]
	public function searchUsers(string $query = ''): JSONResponse {
		if ($this->userId === null || !$this->permissionService->canEdit($this->userId)) {
			return new JSONResponse(['error' => $this->l->t('Kein Zugriff')], Http::STATUS_FORBIDDEN);
		}
		$results = [];
		foreach ($this->userManager->search($query, 25) as $user) {
			$results[] = [
				'id' => 'user:' . $user->getUID(),
				'uid' => $user->getUID(),
				'displayName' => $user->getDisplayName(),
				'type' => 'user',
			];
		}
		return new JSONResponse($results);
	}

	/** Empty without the WerkPlus flag, so the picker offers nothing the server would refuse. */
	#[NoAdminRequired]
	public function searchGroups(string $query = '', string $purpose = 'responsible'): JSONResponse {
		if ($this->userId === null || !$this->permissionService->canEdit($this->userId)) {
			return new JSONResponse(['error' => $this->l->t('Kein Zugriff')], Http::STATUS_FORBIDDEN);
		}
		$results = [];
		if ($purpose === 'access' ? $this->contractAccess->active() : $this->responsibility->groupsActive()) {
			foreach ($this->groupManager->search($query, 25) as $group) {
				// Some backends (the Guests app) return their group for any query.
				if ($query !== '' && mb_stripos($group->getGID() . ' ' . $group->getDisplayName(), $query) === false) {
					continue;
				}
				$results[] = [
					'id' => 'group:' . $group->getGID(),
					'gid' => $group->getGID(),
					'displayName' => $group->getDisplayName(),
					'type' => 'group',
				];
			}
		}
		return new JSONResponse($results);
	}

	/**
	 * Get all visible contracts
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		if ($denied = $this->denyWithoutRole()) {
			return $denied;
		}
		$isAdmin = $this->permissionService->isAdmin($this->userId);
		return new JSONResponse(
			$this->withOwnerStatus($this->withGroupNames($this->service->findAllVisible($this->userId, $isAdmin)), $isAdmin)
		);
	}

	/** @param Contract[] $contracts @return Contract[] */
	private function withGroupNames(array $contracts): array {
		$names = [];
		// Wer nur liest, braucht die Liste der Freigegebenen nicht.
		$canEdit = $this->userId !== null && $this->permissionService->canEdit($this->userId);
		if ($canEdit) {
			$this->contractAccess->preload($contracts);
		}
		foreach ($contracts as $contract) {
			$contract->setAccess($canEdit && $contract->getId() !== null ? $this->contractAccess->describe($contract->getId()) : null);
			$gid = $contract->getResponsibleGroup();
			if ($gid === null || $gid === '') {
				continue;
			}
			if (!array_key_exists($gid, $names)) {
				$names[$gid] = $this->groupManager->get($gid)?->getDisplayName();
			}
			$contract->setResponsibleGroupName($names[$gid]);
		}
		return $contracts;
	}

	/** Contract and entries are written together, so a failed entry write never leaves half a save behind. */
	private function writeWithAccess(\Closure $write, ?array $entries): Contract {
		return $this->service->transactional(function () use ($write, $entries): Contract {
			$contract = $write();
			if ($entries !== null && $contract->getId() !== null) {
				$this->contractAccess->save($contract->getId(), $entries);
			}
			return $contract;
		});
	}

	private function withGroupName(Contract $contract): Contract {
		return $this->withGroupNames([$contract])[0];
	}

	/**
	 * Flag contracts whose effective owner no longer has an account (#299).
	 *
	 * Admins only: the filter is an admin clean-up tool, and whether some
	 * account still exists has no business being in everyone's contract list.
	 *
	 * Resolved per request instead of stored in a column - being orphaned is a
	 * statement about the user database, not a property of the contract, and a
	 * stored flag would drift the moment an account is created or removed.
	 *
	 * @param \OCA\ContractManager\Db\Contract[] $contracts
	 * @return array<int, array<string, mixed>|\OCA\ContractManager\Db\Contract>
	 */
	private function withOwnerStatus(array $contracts, bool $isAdmin): array {
		if (!$isAdmin) {
			return $contracts;
		}

		$exists = [];
		$groupsActive = $this->responsibility->groupsActive();
		$resolve = function (string $uid) use (&$exists): bool {
			if ($uid === '') {
				return false;
			}
			if (!array_key_exists($uid, $exists)) {
				$exists[$uid] = $this->userManager->userExists($uid);
			}
			return $exists[$uid];
		};

		return array_map(function ($contract) use ($resolve, $groupsActive): array {
			$responsible = $contract->getResponsibleUser();
			$group = $contract->getResponsibleGroup();
			if (($responsible === null || $responsible === '') && $groupsActive && $group !== null && $group !== '') {
				$anyone = false;
				if ($this->responsibility->groupExists($group)) {
					foreach ($this->responsibility->effectiveOwnerUids($contract) as $uid) {
						if ($resolve((string)$uid)) {
							$anyone = true;
							break;
						}
					}
				}

				return $contract->jsonSerialize() + ['ownerMissing' => !$anyone];
			}
			$owner = ($responsible !== null && $responsible !== '')
				? $responsible
				: (string)$contract->getCreatedBy();

			return $contract->jsonSerialize() + ['ownerMissing' => !$resolve($owner)];
		}, $contracts);
	}

	/**
	 * Get all visible archived contracts
	 */
	#[NoAdminRequired]
	public function archived(): JSONResponse {
		if ($denied = $this->denyWithoutRole()) {
			return $denied;
		}
		$isAdmin = $this->permissionService->isAdmin($this->userId);
		return new JSONResponse(
			$this->withOwnerStatus($this->withGroupNames($this->service->findArchivedVisible($this->userId, $isAdmin)), $isAdmin)
		);
	}

	/**
	 * Get contracts in trash: admin sees all, others what they may restore (#438)
	 */
	#[NoAdminRequired]
	public function trash(): JSONResponse {
		if ($denied = $this->denyWithoutRole()) {
			return $denied;
		}
		$isAdmin = $this->permissionService->isAdmin($this->userId);

		if ($isAdmin) {
			return new JSONResponse($this->withGroupNames($this->service->findAllDeleted()));
		}

		$isEditor = $this->permissionService->isEditor($this->userId);
		return new JSONResponse($this->withGroupNames($this->service->findDeletedRestorableBy($this->userId, $isEditor)));
	}

	/**
	 * Get user permissions info for frontend
	 */
	#[NoAdminRequired]
	public function permissions(): JSONResponse {
		return new JSONResponse($this->permissionService->getPermissionInfo($this->userId)
			+ ['groupResponsibleAvailable' => $this->responsibility->groupsActive(), 'contractAccessAvailable' => $this->contractAccess->active()]);
	}

	/**
	 * Distinct vendor names from contracts visible to the user.
	 * Powers the autocomplete in the contract form.
	 */
	#[NoAdminRequired]
	public function vendors(): JSONResponse {
		if ($denied = $this->denyWithoutRole()) {
			return $denied;
		}
		$isAdmin = $this->permissionService->isAdmin($this->userId);
		return new JSONResponse($this->service->findVisibleVendors($this->userId, $isAdmin));
	}

	/**
	 * Get a single contract
	 */
	#[NoAdminRequired]
	public function show(int $id): JSONResponse {
		if ($denied = $this->denyWithoutRole()) {
			return $denied;
		}
		try {
			$contract = $this->service->find($id);
			$isAdmin = $this->permissionService->isAdmin($this->userId);

			$this->service->checkReadAccess($contract, $this->userId, $isAdmin);

			return new JSONResponse($this->withGroupName($contract));
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $this->l->t('Vertrag nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}

	/**
	 * Get the current user's reminder opt-out state for a contract.
	 * Anyone who may read the contract can manage their own opt-out.
	 */
	#[NoAdminRequired]
	public function getReminderOptOut(int $id): JSONResponse {
		if ($denied = $this->denyWithoutRole()) {
			return $denied;
		}
		if ($this->userId === null) {
			return new JSONResponse(['error' => $this->l->t('Nicht angemeldet')], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$contract = $this->service->find($id);
			$isAdmin = $this->permissionService->isAdmin($this->userId);
			$this->service->checkReadAccess($contract, $this->userId, $isAdmin);

			return new JSONResponse(['optedOut' => $this->service->isReminderOptedOut($id, $this->userId)]);
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $this->l->t('Vertrag nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}

	/**
	 * Set the current user's reminder opt-out state for a contract.
	 */
	#[NoAdminRequired]
	public function setReminderOptOut(int $id, bool $optedOut): JSONResponse {
		if ($denied = $this->denyWithoutRole()) {
			return $denied;
		}
		if ($this->userId === null) {
			return new JSONResponse(['error' => $this->l->t('Nicht angemeldet')], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$contract = $this->service->find($id);
			$isAdmin = $this->permissionService->isAdmin($this->userId);
			$this->service->checkReadAccess($contract, $this->userId, $isAdmin);

			$this->service->setReminderOptOut($id, $this->userId, $optedOut);

			return new JSONResponse(['optedOut' => $this->service->isReminderOptedOut($id, $this->userId)]);
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $this->l->t('Vertrag nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}

	/**
	 * Create a new contract (Editor or Admin)
	 */
	#[NoAdminRequired]
	public function create(
		string $name,
		string $vendor,
		string $startDate,
		?string $endDate,
		string $contractType,
		?string $cancellationPeriod = null,
		?int $categoryId = null,
		?string $renewalPeriod = null,
		?string $cost = null,
		?string $currency = null,
		?string $costInterval = null,
		?string $contractFolder = null,
		?string $mainDocument = null,
		bool $reminderEnabled = true,
		?int $reminderDays = null,
		?string $notes = null,
		bool $isPrivate = false,
		?string $customField1 = null,
		?string $customField2 = null,
		?string $customField3 = null,
		string $amountType = 'netto',
		?string $cancelledOn = null,
		?string $cancelledTo = null,
		?string $responsibleUser = null,
		string $cancellationDeadlineType = 'normal',
		?string $vendorContactUid = null,
		?string $responsibleGroup = null,
		?array $access = null,
	): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse(['error' => $this->l->t('Nicht angemeldet')], Http::STATUS_UNAUTHORIZED);
		}
		// Check if user can create contracts
		if (!$this->permissionService->canEdit($this->userId)) {
			return new JSONResponse(['error' => $this->l->t('Keine Berechtigung zum Erstellen')], Http::STATUS_FORBIDDEN);
		}

		try {
			$this->service->validate([
				'name' => $name,
				'vendor' => $vendor,
				'startDate' => $startDate,
				'endDate' => $endDate,
				'cancelledOn' => $cancelledOn,
				'cancelledTo' => $cancelledTo,
				'customField1' => $customField1,
				'customField2' => $customField2,
				'customField3' => $customField3,
			]);

			$accessEntries = $this->contractAccess->resolve($access, null);

			$contract = $this->writeWithAccess(fn (): Contract => $this->service->create(
				$name,
				$vendor,
				$startDate,
				$endDate,
				$contractType,
				$this->userId,
				$cancellationPeriod,
				$categoryId,
				$renewalPeriod,
				$cost,
				$currency,
				$costInterval,
				$contractFolder,
				$mainDocument,
				$reminderEnabled,
				$reminderDays,
				$notes,
				$isPrivate,
				$customField1,
				$customField2,
				$customField3,
				$amountType,
				$cancelledOn,
				$cancelledTo,
				$responsibleUser,
				$cancellationDeadlineType,
				$vendorContactUid,
				$responsibleGroup,
			), $accessEntries);

			return new JSONResponse($this->withGroupName($contract), Http::STATUS_CREATED);
		} catch (GroupResponsibleNotLicensedException|ContractAccessNotLicensedException $e) {
			return new JSONResponse(['error' => $e->getMessage(), 'werkplusLimit' => true], Http::STATUS_PAYMENT_REQUIRED);
		} catch (ValidationException $e) {
			return new JSONResponse(['errors' => $e->getErrors()], Http::STATUS_BAD_REQUEST);
		}
	}

	/**
	 * Update a contract (Editor or Admin, with visibility rules)
	 */
	#[NoAdminRequired]
	public function update(
		int $id,
		string $name,
		string $vendor,
		string $startDate,
		?string $endDate,
		string $contractType,
		?string $cancellationPeriod = null,
		?int $categoryId = null,
		?string $status = null,
		?string $renewalPeriod = null,
		?string $cost = null,
		?string $currency = null,
		?string $costInterval = null,
		?string $contractFolder = null,
		?string $mainDocument = null,
		bool $reminderEnabled = true,
		?int $reminderDays = null,
		?string $notes = null,
		?bool $isPrivate = null,
		?string $customField1 = null,
		?string $customField2 = null,
		?string $customField3 = null,
		string $amountType = 'netto',
		?string $cancelledOn = null,
		?string $cancelledTo = null,
		?string $responsibleUser = null,
		string $cancellationDeadlineType = 'normal',
		?string $vendorContactUid = null,
		?string $responsibleGroup = null,
		?array $access = null,
	): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse(['error' => $this->l->t('Nicht angemeldet')], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$contract = $this->service->find($id);
			$isAdmin = $this->permissionService->isAdmin($this->userId);
			$isEditor = $this->permissionService->isEditor($this->userId);

			$this->service->checkWriteAccess($contract, $this->userId, $isAdmin, $isEditor);

			$this->service->validate([
				'name' => $name,
				'vendor' => $vendor,
				'startDate' => $startDate,
				'endDate' => $endDate,
				'status' => $status,
				'notes' => $notes,
				'cancelledOn' => $cancelledOn,
				'cancelledTo' => $cancelledTo,
				'customField1' => $customField1,
				'customField2' => $customField2,
				'customField3' => $customField3,
			]);

			$accessEntries = $this->contractAccess->resolve($access, $id);

			$updatedContract = $this->writeWithAccess(fn (): Contract => $this->service->update(
				$id,
				$name,
				$vendor,
				$startDate,
				$endDate,
				$contractType,
				$cancellationPeriod,
				$categoryId,
				$status,
				$renewalPeriod,
				$cost,
				$currency,
				$costInterval,
				$contractFolder,
				$mainDocument,
				$reminderEnabled,
				$reminderDays,
				$notes,
				$isPrivate,
				$customField1,
				$customField2,
				$customField3,
				$amountType,
				$cancelledOn,
				$cancelledTo,
				$responsibleUser,
				$cancellationDeadlineType,
				$vendorContactUid,
				$responsibleGroup,
			), $accessEntries);

			return new JSONResponse($this->withGroupName($updatedContract));
		} catch (GroupResponsibleNotLicensedException|ContractAccessNotLicensedException $e) {
			return new JSONResponse(['error' => $e->getMessage(), 'werkplusLimit' => true], Http::STATUS_PAYMENT_REQUIRED);
		} catch (ValidationException $e) {
			return new JSONResponse(['errors' => $e->getErrors()], Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $this->l->t('Vertrag nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}

	/**
	 * Soft-delete a contract (move to trash)
	 */
	#[NoAdminRequired]
	public function destroy(int $id): JSONResponse {
		try {
			$contract = $this->service->find($id);
			$isAdmin = $this->permissionService->isAdmin($this->userId);
			$isEditor = $this->permissionService->isEditor($this->userId);

			$this->service->checkWriteAccess($contract, $this->userId, $isAdmin, $isEditor);
			$this->service->softDelete($id, $this->userId);

			return new JSONResponse(['success' => true]);
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $this->l->t('Vertrag nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}

	/**
	 * Restore a contract from trash (#438: admin, creator, responsible user, or an editor for non-private contracts)
	 */
	#[NoAdminRequired]
	public function restoreFromTrash(int $id): JSONResponse {
		try {
			$contract = $this->service->find($id);
			$isAdmin = $this->permissionService->isAdmin($this->userId);
			$isEditor = $this->permissionService->isEditor($this->userId);

			$this->service->checkRestoreAccess($contract, $this->userId, $isAdmin, $isEditor);
			$restoredContract = $this->service->restoreFromTrash($id);

			return new JSONResponse($this->withGroupName($restoredContract));
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $this->l->t('Vertrag nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}

	/**
	 * Permanently delete a contract (Admin only)
	 * No #[NoAdminRequired] attribute = Nextcloud enforces admin check
	 */
	public function deletePermanently(int $id): JSONResponse {
		try {
			$this->service->deletePermanently($id);
			return new JSONResponse(['success' => true]);
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $this->l->t('Vertrag nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Empty trash (permanently delete all trashed contracts) (Admin only)
	 * No #[NoAdminRequired] attribute = Nextcloud enforces admin check
	 */
	public function emptyTrash(): JSONResponse {
		$count = $this->service->emptyTrash();
		return new JSONResponse(['success' => true, 'deleted' => $count]);
	}

	/**
	 * Reassign a contract's category (drag-and-drop in the sidebar, #359).
	 * A null categoryId removes the category. Only the category is touched,
	 * so this is a light alternative to the full update() endpoint.
	 */
	#[NoAdminRequired]
	public function setCategory(int $id, ?int $categoryId = null): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse(['error' => $this->l->t('Nicht angemeldet')], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$contract = $this->service->find($id);
			$isAdmin = $this->permissionService->isAdmin($this->userId);
			$isEditor = $this->permissionService->isEditor($this->userId);

			$this->service->checkWriteAccess($contract, $this->userId, $isAdmin, $isEditor);
			$updatedContract = $this->service->setCategory($id, $categoryId);

			return new JSONResponse($this->withGroupName($updatedContract));
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $this->l->t('Vertrag nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}

	/**
	 * Archive a contract
	 */
	#[NoAdminRequired]
	public function archive(int $id): JSONResponse {
		try {
			$contract = $this->service->find($id);
			$isAdmin = $this->permissionService->isAdmin($this->userId);
			$isEditor = $this->permissionService->isEditor($this->userId);

			$this->service->checkWriteAccess($contract, $this->userId, $isAdmin, $isEditor);
			$archivedContract = $this->service->archive($id);

			return new JSONResponse($this->withGroupName($archivedContract));
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $this->l->t('Vertrag nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}

	/**
	 * Restore a contract from archive
	 */
	#[NoAdminRequired]
	public function restore(int $id): JSONResponse {
		try {
			$contract = $this->service->find($id);
			$isAdmin = $this->permissionService->isAdmin($this->userId);
			$isEditor = $this->permissionService->isEditor($this->userId);

			$this->service->checkWriteAccess($contract, $this->userId, $isAdmin, $isEditor);
			$restoredContract = $this->service->restore($id);

			return new JSONResponse($this->withGroupName($restoredContract));
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $this->l->t('Vertrag nicht gefunden')], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}

	/**
	 * Preview how many contracts would be transferred from a user (Admin only).
	 * No #[NoAdminRequired] = Nextcloud enforces admin.
	 */
	public function transferPreview(string $from): JSONResponse {
		return new JSONResponse(['count' => $this->service->countByEffectiveOwner($from)]);
	}

	/**
	 * Transfer responsibility for all of $from's contracts to $to (Admin only).
	 * No #[NoAdminRequired] = Nextcloud enforces admin.
	 */
	public function transfer(string $from, string $to): JSONResponse {
		if ($from === '' || $to === '') {
			return new JSONResponse(['error' => $this->l->t('Beide Konten sind erforderlich')], Http::STATUS_BAD_REQUEST);
		}
		if ($from === $to) {
			return new JSONResponse(['error' => $this->l->t('Quelle und Ziel müssen sich unterscheiden')], Http::STATUS_BAD_REQUEST);
		}
		$count = $this->service->transferResponsibility($from, $to);
		return new JSONResponse(['transferred' => $count]);
	}
}
