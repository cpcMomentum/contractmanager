<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Db\Contract;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\L10N\IFactory;

/** One place decides who is responsible, so a stored group only counts while the flag holds. */
class ResponsibilityService {

	public const FLAG = 'vw_group_responsible';

	/** @var array<string, string[]> */
	private array $memberCache = [];

	public function __construct(
		private EntitlementService $entitlement,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private IFactory $l10nFactory,
	) {
	}

	public function groupsActive(): bool {
		return $this->entitlement->hasFeature(self::FLAG);
	}

	public function isResponsible(Contract $contract, string $userId): bool {
		$user = $contract->getResponsibleUser();
		if ($user !== null && $user !== '') {
			return $user === $userId;
		}
		$group = $this->activeGroup($contract);
		if ($group !== null) {
			return $this->groupManager->isInGroup($userId, $group);
		}

		return $contract->getCreatedBy() === $userId;
	}

	/** @return string[] */
	public function effectiveOwnerUids(Contract $contract): array {
		$user = $contract->getResponsibleUser();
		if ($user !== null && $user !== '') {
			return [$user];
		}
		$group = $this->activeGroup($contract);
		if ($group !== null) {
			$members = $this->groupMemberUids($group);
			if ($members !== []) {
				return $members;
			}
		}

		return [$contract->getCreatedBy()];
	}

	/** @return string[] empty while groups do not count */
	public function userGroupIds(string $userId): array {
		if (!$this->groupsActive()) {
			return [];
		}
		$user = $this->userManager->get($userId);

		return $user === null ? [] : array_values($this->groupManager->getUserGroupIds($user));
	}

	public function groupHasNoMembers(string $groupId): bool {
		return $this->groupMemberUids($groupId) === [];
	}

	public function groupExists(string $groupId): bool {
		return $this->groupManager->groupExists($groupId);
	}

	/**
	 * @throws GroupResponsibleNotLicensedException neue oder andere Gruppe ohne Flag
	 * @throws ValidationException Gruppe existiert nicht
	 */
	public function resolveGroup(?string $requestedUser, ?string $requestedGroup, ?string $storedGroup): ?string {
		if ($requestedUser !== null && $requestedUser !== '') {
			return null;
		}
		$requested = $requestedGroup === null ? '' : trim($requestedGroup);
		if ($requested === '') {
			return null;
		}
		$stored = $storedGroup === null || $storedGroup === '' ? null : $storedGroup;
		if ($requested === $stored) {
			return $requested;
		}
		if (!$this->groupsActive()) {
			throw new GroupResponsibleNotLicensedException($this->l10nFactory->get(Application::APP_ID)->t('Gruppen als Verantwortliche gehören zu WerkPlus.'));
		}
		if (strlen($requested) > 64 || !$this->groupManager->groupExists($requested)) {
			throw new ValidationException(['responsibleGroup' => $this->l10nFactory->get(Application::APP_ID)->t('Die Gruppe existiert nicht.')]);
		}

		return $requested;
	}

	/**
	 * Members are read once per group and service instance, so a cron run does not repeat getUsers() per contract.
	 *
	 * @return string[]
	 */
	private function groupMemberUids(string $group): array {
		if (!array_key_exists($group, $this->memberCache)) {
			$uids = [];
			$entity = $this->groupManager->get($group);
			foreach ($entity !== null ? $entity->getUsers() : [] as $member) {
				$uids[(string)$member->getUID()] = true;
			}
			$this->memberCache[$group] = array_map('strval', array_keys($uids));
		}

		return $this->memberCache[$group];
	}

	private function activeGroup(Contract $contract): ?string {
		$group = $contract->getResponsibleGroup();
		if ($group === null || $group === '' || !$this->groupsActive()) {
			return null;
		}

		return $group;
	}
}
