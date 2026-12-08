<?php

declare(strict_types=1);

namespace OCA\ContractManager\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\AppFramework\Db\TTransactional;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Contract>
 */
class ContractMapper extends QBMapper {

    use TTransactional;

    public function __construct(IDBConnection $db) {
        parent::__construct($db, 'contractmgr_contracts', Contract::class);
    }

    /**
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public function transactional(callable $fn): mixed {
        return $this->atomic($fn, $this->db);
    }

    /**
     * Find all visible, non-archived, non-deleted contracts
     *
     * Visibility rules:
     * - Admin sees all contracts
     * - Others see non-private contracts + their own private contracts
     *
     * @param string[] $groupIds groups of the caller whose members count as responsible; empty while the group feature is off
     * @param string[]|null $accessGroupIds groups of the caller for access entries; null while entries do not count
     * @return Contract[]
     */
    public function findAllVisible(string $userId, bool $isAdmin, array $groupIds = [], ?array $accessGroupIds = null): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('archived', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNull('deleted_at'));

        if (!$isAdmin) {
            // Non-admins see: all non-private OR their own contracts
            $qb->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq('is_private', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)),
                    $qb->expr()->eq('created_by', $qb->createNamedParameter($userId)),
                    $qb->expr()->eq('responsible_user', $qb->createNamedParameter($userId)),
                    ...$this->groupCondition($qb, $groupIds),
                    ...$this->accessCondition($qb, $userId, $accessGroupIds)
                )
            );
        }

        $qb->orderBy('end_date', 'ASC');
        return $this->findEntities($qb);
    }

    /**
     * Return distinct vendor names from contracts the user may see.
     * Used to power autocomplete suggestions in the contract form.
     *
     * @param string[] $groupIds see findAllVisible()
     * @return string[] sorted ascending, case-insensitive duplicates collapsed
     */
    public function findVisibleVendors(string $userId, bool $isAdmin, array $groupIds = [], ?array $accessGroupIds = null): array {
        $qb = $this->db->getQueryBuilder();
        $qb->selectDistinct('vendor')
            ->from($this->getTableName())
            ->where($qb->expr()->isNotNull('vendor'))
            ->andWhere($qb->expr()->neq('vendor', $qb->createNamedParameter('')))
            ->andWhere($qb->expr()->isNull('deleted_at'));

        if (!$isAdmin) {
            $qb->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq('is_private', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)),
                    $qb->expr()->eq('created_by', $qb->createNamedParameter($userId)),
                    $qb->expr()->eq('responsible_user', $qb->createNamedParameter($userId)),
                    ...$this->groupCondition($qb, $groupIds),
                    ...$this->accessCondition($qb, $userId, $accessGroupIds)
                )
            );
        }

        $result = $qb->executeQuery();
        $vendors = [];
        while ($row = $result->fetch()) {
            $vendors[] = $row['vendor'];
        }
        $result->closeCursor();

        // Case-insensitive sort, deduplicated (DISTINCT alone is case-sensitive in most DBs)
        $unique = [];
        foreach ($vendors as $v) {
            $unique[mb_strtolower($v)] = $v;
        }
        $values = array_values($unique);
        usort($values, fn($a, $b) => strcasecmp($a, $b));
        return $values;
    }

    /**
     * Find all visible archived contracts (not deleted)
     *
     * @param string[] $groupIds see findAllVisible()
     * @return Contract[]
     */
    public function findArchivedVisible(string $userId, bool $isAdmin, array $groupIds = [], ?array $accessGroupIds = null): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('archived', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNull('deleted_at'));

        if (!$isAdmin) {
            $qb->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq('is_private', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)),
                    $qb->expr()->eq('created_by', $qb->createNamedParameter($userId)),
                    $qb->expr()->eq('responsible_user', $qb->createNamedParameter($userId)),
                    ...$this->groupCondition($qb, $groupIds),
                    ...$this->accessCondition($qb, $userId, $accessGroupIds)
                )
            );
        }

        $qb->orderBy('updated_at', 'DESC');
        return $this->findEntities($qb);
    }

    /**
     * Trashed contracts a non-admin may restore, i.e. what their trash shows (#438).
     *
     * Mirrors ContractService::checkRestoreAccess(): the creator and the
     * responsible user always, and editors additionally every non-private
     * contract — whoever could have deleted it may also bring it back. Private
     * contracts stay limited to creator and responsible user, exactly like the
     * regular visibility rule.
     *
     * @param bool $includeShared true for editors: also non-private contracts of others
     * @param string[] $groupIds see findAllVisible()
     * @return Contract[]
     */
    public function findDeletedRestorableBy(string $userId, bool $includeShared, array $groupIds = [], ?array $accessGroupIds = null): array {
        $qb = $this->db->getQueryBuilder();
        $own = [
            $qb->expr()->eq('created_by', $qb->createNamedParameter($userId)),
            $qb->expr()->eq('responsible_user', $qb->createNamedParameter($userId)),
            ...$this->groupCondition($qb, $groupIds),
        ];
        if ($includeShared) {
            $own[] = $qb->expr()->eq('is_private', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT));
            array_push($own, ...$this->accessCondition($qb, $userId, $accessGroupIds));
        }
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->isNotNull('deleted_at'))
            ->andWhere($qb->expr()->orX(...$own))
            ->orderBy('deleted_at', 'DESC');

        return $this->findEntities($qb);
    }

    /**
     * Find all deleted contracts (admin trash view)
     *
     * @return Contract[]
     */
    public function findAllDeleted(): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->isNotNull('deleted_at'))
            ->orderBy('deleted_at', 'DESC');

        return $this->findEntities($qb);
    }

    /**
     * Find expired deleted contracts for auto-cleanup
     * Returns contracts deleted more than X days ago, excluding admin users
     *
     * @param \DateTime $cutoffDate Contracts deleted before this date are expired
     * @param string[] $excludeUserIds User IDs to exclude (e.g., admins)
     * @return Contract[]
     */
    public function findExpiredDeleted(\DateTime $cutoffDate, array $excludeUserIds = []): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->isNotNull('deleted_at'))
            ->andWhere($qb->expr()->lt('deleted_at', $qb->createNamedParameter($cutoffDate, IQueryBuilder::PARAM_DATE)));

        if (!empty($excludeUserIds)) {
            $qb->andWhere(
                $qb->expr()->notIn('created_by', $qb->createNamedParameter($excludeUserIds, IQueryBuilder::PARAM_STR_ARRAY))
            );
        }

        return $this->findEntities($qb);
    }

    /**
     * @deprecated Use findAllVisible() instead
     * Find all non-archived contracts for a user (legacy method)
     *
     * @return Contract[]
     */
    public function findAll(string $userId): array {
        return $this->findAllVisible($userId, false);
    }

    /**
     * @deprecated Use findArchivedVisible() instead
     * Find all archived contracts for a user (legacy method)
     *
     * @return Contract[]
     */
    public function findArchived(string $userId): array {
        return $this->findArchivedVisible($userId, false);
    }

    /**
     * All contracts strictly OWNED by the user (created_by), active and
     * archived, excluding trash. Unlike findAllVisible() this does NOT return
     * other users' non-private contracts — used for user-migration export so
     * that only the user's own data leaves their account.
     *
     * @return Contract[]
     */
    public function findAllByOwner(string $userId): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('created_by', $qb->createNamedParameter($userId)))
            ->andWhere($qb->expr()->isNull('deleted_at'))
            ->orderBy('id', 'ASC');

        return $this->findEntities($qb);
    }

    /**
     * @throws DoesNotExistException
     * @throws MultipleObjectsReturnedException
     */
    public function find(int $id): Contract {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

        return $this->findEntity($qb);
    }

    /**
     * Find contracts by status
     *
     * @return Contract[]
     */
    public function findByStatus(string $status): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('status', $qb->createNamedParameter($status)))
            ->orderBy('end_date', 'ASC');

        return $this->findEntities($qb);
    }

    /**
     * Find contracts by category
     *
     * @return Contract[]
     */
    public function findByCategory(int $categoryId): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('category_id', $qb->createNamedParameter($categoryId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('archived', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
            ->orderBy('end_date', 'ASC');

        return $this->findEntities($qb);
    }

    /**
     * Find active contracts with reminder enabled that need notification
     *
     * @return Contract[]
     */
    public function findForReminder(\DateTime $deadlineDate): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('status', $qb->createNamedParameter(Contract::STATUS_ACTIVE)))
            ->andWhere($qb->expr()->eq('reminder_enabled', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->lte('end_date', $qb->createNamedParameter($deadlineDate, IQueryBuilder::PARAM_DATE)))
            ->orderBy('end_date', 'ASC');

        return $this->findEntities($qb);
    }

    /**
     * Find contracts that potentially need a reminder
     * Returns active, non-archived, non-deleted contracts with reminders enabled
     *
     * @return Contract[]
     */
    public function findContractsNeedingReminder(): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->in('status', $qb->createNamedParameter([Contract::STATUS_ACTIVE, Contract::STATUS_CANCELLED], IQueryBuilder::PARAM_STR_ARRAY)))
            ->andWhere($qb->expr()->eq('reminder_enabled', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('archived', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNull('deleted_at'))
            ->andWhere($qb->expr()->orX(
                $qb->expr()->isNotNull('end_date'),
                $qb->expr()->isNotNull('cancelled_to'),
            ))
            ->orderBy('end_date', 'ASC');

        return $this->findEntities($qb);
    }

    /**
     * Find active fixed contracts whose end date has passed
     *
     * @param \DateTime $today Today as a calendar day in the server's timezone (#512)
     * @return Contract[]
     */
    public function findExpiredActiveFixed(\DateTime $today): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('status', $qb->createNamedParameter(Contract::STATUS_ACTIVE)))
            ->andWhere($qb->expr()->eq('contract_type', $qb->createNamedParameter(Contract::TYPE_FIXED)))
            ->andWhere($qb->expr()->eq('archived', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->lt('end_date', $qb->createNamedParameter($today, IQueryBuilder::PARAM_DATE)))
            ->andWhere($qb->expr()->isNull('deleted_at'));

        return $this->findEntities($qb);
    }

    /**
     * Find cancelled contracts whose effective termination date has passed.
     *
     * A contract counts as "due" when it has a "cancelled on" date and the
     * effective end is reached: the "cancelled to" date if set (e.g. special
     * termination right), otherwise the regular end date.
     *
     * @return Contract[]
     */
    public function findCancelledDue(\DateTime $now): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->isNotNull('cancelled_on'))
            ->andWhere($qb->expr()->neq('status', $qb->createNamedParameter(Contract::STATUS_ENDED)))
            ->andWhere($qb->expr()->eq('archived', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNull('deleted_at'))
            ->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->andX(
                        $qb->expr()->isNotNull('cancelled_to'),
                        $qb->expr()->lte('cancelled_to', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATE))
                    ),
                    $qb->expr()->andX(
                        $qb->expr()->isNull('cancelled_to'),
                        $qb->expr()->isNotNull('end_date'),
                        $qb->expr()->lte('end_date', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATE))
                    )
                )
            );

        return $this->findEntities($qb);
    }

    /**
     * Search contracts by name or vendor
     *
     * Respects visibility rules:
     * - Admin sees all contracts
     * - Others see non-private contracts + their own private contracts
     *
     * @param int|null $limit Maximum number of results
     * @param int|null $offset Result offset for pagination
     * @param string[] $groupIds see findAllVisible()
     * @return Contract[]
     */
    public function search(string $query, string $userId, bool $isAdmin = false, ?int $limit = null, ?int $offset = null, array $groupIds = [], ?array $accessGroupIds = null): array {
        $qb = $this->db->getQueryBuilder();
        $searchPattern = '%' . $this->db->escapeLikeParameter($query) . '%';

        $qb->select('*')
            ->from($this->getTableName())
            ->andWhere($qb->expr()->isNull('deleted_at'))
            ->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->iLike('name', $qb->createNamedParameter($searchPattern)),
                    $qb->expr()->iLike('vendor', $qb->createNamedParameter($searchPattern)),
                    $qb->expr()->iLike('responsible_user', $qb->createNamedParameter($searchPattern)),
                    $qb->expr()->iLike('responsible_group', $qb->createNamedParameter($searchPattern))
                )
            );

        if (!$isAdmin) {
            $qb->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq('is_private', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)),
                    $qb->expr()->eq('created_by', $qb->createNamedParameter($userId)),
                    $qb->expr()->eq('responsible_user', $qb->createNamedParameter($userId)),
                    ...$this->groupCondition($qb, $groupIds),
                    ...$this->accessCondition($qb, $userId, $accessGroupIds)
                )
            );
        }

        if ($limit !== null) {
            $qb->setMaxResults($limit);
        }
        if ($offset !== null) {
            $qb->setFirstResult($offset);
        }

        $qb->orderBy('end_date', 'ASC');

        return $this->findEntities($qb);
    }

    /** A stored group replaces the creator while groups count, so such rows belong to no single person. */
    private function effectiveOwnerExpr(IQueryBuilder $qb, string $userId, bool $groupsActive): \OCP\DB\QueryBuilder\ICompositeExpression {
        $creator = [
            $qb->expr()->isNull('responsible_user'),
            $qb->expr()->eq('created_by', $qb->createNamedParameter($userId)),
        ];
        if ($groupsActive) {
            $creator[] = $qb->expr()->isNull('responsible_group');
        }

        return $qb->expr()->orX(
            $qb->expr()->eq('responsible_user', $qb->createNamedParameter($userId)),
            $qb->expr()->andX(...$creator)
        );
    }

    /**
     * @param string[] $groupIds
     * @return list<string>
     */
    private function groupCondition(IQueryBuilder $qb, array $groupIds): array {
        if ($groupIds === []) {
            return [];
        }
        return [$qb->expr()->in('responsible_group', $qb->createNamedParameter(array_values($groupIds), IQueryBuilder::PARAM_STR_ARRAY))];
    }

    /** @param string[]|null $accessGroupIds @return list<string> */
    private function accessCondition(IQueryBuilder $qb, string $userId, ?array $accessGroupIds): array {
        if ($accessGroupIds === null) {
            return [];
        }
        $sub = $this->db->getQueryBuilder();
        $match = [$sub->expr()->andX(
            $sub->expr()->eq('a.type', $qb->createNamedParameter(AccessEntry::TYPE_USER, IQueryBuilder::PARAM_INT)),
            $sub->expr()->eq('a.participant', $qb->createNamedParameter($userId))
        )];
        if ($accessGroupIds !== []) {
            $match[] = $sub->expr()->andX(
                $sub->expr()->eq('a.type', $qb->createNamedParameter(AccessEntry::TYPE_GROUP, IQueryBuilder::PARAM_INT)),
                $sub->expr()->in('a.participant', $qb->createNamedParameter(array_values($accessGroupIds), IQueryBuilder::PARAM_STR_ARRAY))
            );
        }
        $sub->select('a.contract_id')
            ->from(AccessEntryMapper::TABLE, 'a')
            ->where($sub->expr()->orX(...$match));

        return [$qb->expr()->in('id', $qb->createFunction($sub->getSQL()))];
    }

    /**
     * Count contracts whose effective owner is the given user (excludes trash).
     */
    public function countByEffectiveOwner(string $userId, bool $groupsActive = false): int {
        $qb = $this->db->getQueryBuilder();
        $qb->select($qb->func()->count('*', 'cnt'))
            ->from($this->getTableName())
            ->where($qb->expr()->isNull('deleted_at'))
            ->andWhere($this->effectiveOwnerExpr($qb, $userId, $groupsActive));
        $result = $qb->executeQuery();
        $count = (int)$result->fetchOne();
        $result->closeCursor();
        return $count;
    }

    /** @return array<string, int> group id => contracts created by the user that only a stored group is responsible for */
    public function countGroupContractsByCreator(string $userId): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('responsible_group', $qb->func()->count('*', 'cnt'))
            ->from($this->getTableName())
            ->where($qb->expr()->isNull('deleted_at'))
            ->andWhere($qb->expr()->eq('created_by', $qb->createNamedParameter($userId)))
            ->andWhere($qb->expr()->isNull('responsible_user'))
            ->andWhere($qb->expr()->isNotNull('responsible_group'))
            ->groupBy('responsible_group');
        $result = $qb->executeQuery();
        $counts = [];
        while (($row = $result->fetch()) !== false) {
            $counts[(string)$row['responsible_group']] = (int)$row['cnt'];
        }
        $result->closeCursor();
        return $counts;
    }

    /**
     * Reassign responsibility for all contracts whose effective owner is $from
     * to $to (excludes trash). createdBy is left untouched.
     *
     * @return int Number of contracts updated
     */
    public function reassignResponsible(string $from, string $to, bool $groupsActive = false): int {
        $qb = $this->db->getQueryBuilder();
        $qb->update($this->getTableName())
            ->set('responsible_user', $qb->createNamedParameter($to))
            ->set('responsible_group', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
            ->where($qb->expr()->isNull('deleted_at'))
            ->andWhere($this->effectiveOwnerExpr($qb, $from, $groupsActive));
        return $qb->executeStatement();
    }

    /**
     * Reassign responsibility after the owner's account was deleted (#299).
     *
     * Differs from reassignResponsible() in one point: private contracts are
     * left alone. The user marked them private on purpose, and handing them to
     * another non-admin would reverse that decision after the fact. They stay
     * put and remain visible to admins, who decide what happens to them.
     *
     * Trash rows are excluded as well, but for a different reason: the trash
     * view filters on createdBy, not on responsibleUser, so reassigning them
     * would have no visible effect at all. They are instead kept from being
     * auto-purged by TrashCleanupJob.
     *
     * createdBy is never touched - it documents who created the contract.
     *
     * @return int Number of contracts updated
     */
    public function reassignOnOwnerDeletion(string $from, string $to, bool $groupsActive = false): int {
        $qb = $this->db->getQueryBuilder();
        $qb->update($this->getTableName())
            ->set('responsible_user', $qb->createNamedParameter($to))
            ->set('responsible_group', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
            ->where($qb->expr()->isNull('deleted_at'))
            ->andWhere($qb->expr()->eq('is_private', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
            ->andWhere($this->effectiveOwnerExpr($qb, $from, $groupsActive));
        return $qb->executeStatement();
    }

    /**
     * @return int Number of contracts updated; the creator counts again
     */
    public function clearResponsibleGroup(string $groupId): int {
        $qb = $this->db->getQueryBuilder();
        $qb->update($this->getTableName())
            ->set('responsible_group', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
            ->where($qb->expr()->eq('responsible_group', $qb->createNamedParameter($groupId)));
        return $qb->executeStatement();
    }
}
