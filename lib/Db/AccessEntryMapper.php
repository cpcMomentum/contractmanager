<?php

declare(strict_types=1);

namespace OCA\ContractManager\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\AppFramework\Db\TTransactional;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<AccessEntry>
 */
class AccessEntryMapper extends QBMapper {

	use TTransactional;

	public const TABLE = 'contractmgr_acl';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, self::TABLE, AccessEntry::class);
	}

	/** @return list<AccessEntry> */
	public function findByContract(int $contractId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('contract_id', $qb->createNamedParameter($contractId, IQueryBuilder::PARAM_INT)))
			->orderBy('type', 'ASC')
			->addOrderBy('participant', 'ASC');
		return array_values($this->findEntities($qb));
	}

	/**
	 * @param int[] $contractIds
	 * @return array<int, list<AccessEntry>>
	 */
	public function findByContracts(array $contractIds): array {
		$byContract = [];
		foreach (array_chunk(array_values(array_unique($contractIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->in('contract_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->orderBy('type', 'ASC')
				->addOrderBy('participant', 'ASC');
			foreach ($this->findEntities($qb) as $entry) {
				$byContract[$entry->getContractId()][] = $entry;
			}
		}
		return $byContract;
	}

	/**
	 * Replace the entries of a contract with exactly the given ones.
	 *
	 * @param list<array{type: int, id: string}> $entries
	 */
	public function replaceForContract(int $contractId, array $entries): void {
		$this->atomic(function () use ($contractId, $entries): void {
			$this->deleteByContract($contractId);
			foreach ($entries as $entry) {
				$row = new AccessEntry();
				$row->setContractId($contractId);
				$row->setType($entry['type']);
				$row->setParticipant($entry['id']);
				$this->insert($row);
			}
		}, $this->db);
	}

	public function deleteByContract(int $contractId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('contract_id', $qb->createNamedParameter($contractId, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}

	public function deleteByParticipant(int $type, string $participant): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('type', $qb->createNamedParameter($type, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('participant', $qb->createNamedParameter($participant)));
		return $qb->executeStatement();
	}
}
