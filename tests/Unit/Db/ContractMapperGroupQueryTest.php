<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Db;

use OCA\ContractManager\Db\ContractMapper;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/** Builds the real queries against a recording query builder and compares the WHERE text. */
class ContractMapperGroupQueryTest extends TestCase {

	/** @var list<string> */
	private array $wheres = [];
	/** @var array<string, mixed> */
	private array $params = [];
	/** @var array<string, string> */
	private array $sets = [];

	private function mapper(): ContractMapper {
		$this->wheres = [];
		$this->params = [];
		$this->sets = [];
		$expr = $this->createMock(IExpressionBuilder::class);
		$compose = static function (string $glue): \Closure {
			return static function (...$parts) use ($glue): ICompositeExpression {
				return new class($glue, $parts) implements ICompositeExpression {
					/** @param list<mixed> $parts */
					public function __construct(private string $glue, private array $parts) {
					}

					public function addMultiple(array $parts = []): ICompositeExpression {
						return $this;
					}

					public function add($part): ICompositeExpression {
						return $this;
					}

					public function count(): int {
						return count($this->parts);
					}

					public function getType(): string {
						return $this->glue;
					}

					public function __toString(): string {
						return '(' . implode($this->glue, array_map('strval', $this->parts)) . ')';
					}
				};
			};
		};
		$expr->method('orX')->willReturnCallback($compose(' OR '));
		$expr->method('andX')->willReturnCallback($compose(' AND '));
		foreach (['eq' => '=', 'neq' => '<>', 'iLike' => 'ILIKE', 'in' => 'IN', 'lt' => '<', 'lte' => '<='] as $method => $op) {
			$expr->method($method)->willReturnCallback(static fn ($a, $b): string => $a . ' ' . $op . ' ' . $b);
		}
		$expr->method('isNull')->willReturnCallback(static fn ($a): string => $a . ' IS NULL');
		$expr->method('isNotNull')->willReturnCallback(static fn ($a): string => $a . ' IS NOT NULL');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(function ($value) {
			$name = ':p' . count($this->params);
			$this->params[$name] = $value;
			return $name;
		});
		$qb->method('func')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IFunctionBuilder::class));
		$qb->method('getSQL')->willReturn('SUBQUERY');
		$qb->method('createFunction')->willReturnCallback(static fn (string $sql): \OCP\DB\QueryBuilder\IQueryFunction => new class($sql) implements \OCP\DB\QueryBuilder\IQueryFunction {
			public function __construct(private string $sql) {
			}

			public function __toString(): string {
				return $this->sql;
			}
		});
		foreach (['select', 'selectDistinct', 'from', 'orderBy', 'addOrderBy', 'setMaxResults', 'setFirstResult', 'update'] as $method) {
			$qb->method($method)->willReturnSelf();
		}
		$qb->method('set')->willReturnCallback(function (string $column, string $value) use ($qb) {
			$this->sets[$column] = $value;
			return $qb;
		});
		$record = function ($condition) use ($qb) {
			$this->wheres[] = (string)$condition;
			return $qb;
		};
		$qb->method('where')->willReturnCallback($record);
		$qb->method('andWhere')->willReturnCallback($record);
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(false);
		$result->method('fetchOne')->willReturn(0);
		$result->method('fetchAll')->willReturn([]);
		$qb->method('executeQuery')->willReturn($result);
		$qb->method('executeStatement')->willReturn(0);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('escapeLikeParameter')->willReturnArgument(0);

		return new class($db) extends ContractMapper {
			protected function findEntities(IQueryBuilder $query): array {
				return [];
			}
		};
	}

	private function where(): string {
		return implode(' AND ', $this->wheres);
	}

	public function testVisibleListsMatchTheCallersGroupsWhenGiven(): void {
		foreach (['findAllVisible', 'findArchivedVisible', 'findVisibleVendors'] as $method) {
			$mapper = $this->mapper();
			$mapper->$method('anna', false, ['finance', 'sales']);

			$this->assertStringContainsString('responsible_group IN', $this->where(), $method);
			$this->assertContains(['finance', 'sales'], $this->params, $method);
			$this->assertStringContainsString('responsible_user =', $this->where(), $method);
			$this->assertStringContainsString('created_by =', $this->where(), $method);
		}
	}

	public function testVisibleListsHaveNoGroupConditionWithoutGroups(): void {
		foreach (['findAllVisible', 'findArchivedVisible', 'findVisibleVendors'] as $method) {
			$this->mapper()->$method('anna', false);

			$this->assertStringNotContainsString('responsible_group', $this->where(), $method);
		}
	}

	public function testAdminQueryHasNoVisibilityFilter(): void {
		$this->mapper()->findAllVisible('admin', true, ['finance']);

		$this->assertStringNotContainsString('responsible_group', $this->where());
	}

	public function testTrashAndSearchHonourGroups(): void {
		$this->mapper()->findDeletedRestorableBy('anna', false, ['finance']);
		$this->assertStringContainsString('responsible_group IN', $this->where());

		$this->mapper()->search('x', 'anna', false, null, null, ['finance']);
		$this->assertStringContainsString('responsible_group IN', $this->where());

		$this->mapper()->search('x', 'anna');
		$this->assertStringNotContainsString('responsible_group IN', $this->where());
	}

	public function testEffectiveOwnerCountsTheCreatorOnlyWithoutAGroupWhileGroupsAreActive(): void {
		$this->mapper()->countByEffectiveOwner('carla', true);
		$this->assertStringContainsString('responsible_group IS NULL', $this->where());

		$this->mapper()->countByEffectiveOwner('carla', false);
		$this->assertStringNotContainsString('responsible_group', $this->where());
		$this->assertStringContainsString('responsible_user IS NULL AND created_by =', $this->where());
	}

	public function testReassignClearsAStoredGroupAndHonoursTheFlag(): void {
		$this->mapper()->reassignResponsible('carla', 'dora', true);
		$this->assertArrayHasKey('responsible_group', $this->sets);
		$this->assertNull($this->params[$this->sets['responsible_group']]);
		$this->assertStringContainsString('responsible_group IS NULL', $this->where());

		$this->mapper()->reassignOnOwnerDeletion('carla', 'dora', false);
		$this->assertArrayHasKey('responsible_group', $this->sets);
		$this->assertStringNotContainsString('responsible_group IS NULL', $this->where());
	}

	public function testDeletedGroupIsClearedWhereverItIsStored(): void {
		$this->mapper()->clearResponsibleGroup('finance');

		$this->assertNull($this->params[$this->sets['responsible_group']]);
		$this->assertStringContainsString('responsible_group = ', $this->where());
		$this->assertContains('finance', $this->params);
	}

	public function testAccessEntriesAreIgnoredWhileTheyDoNotCount(): void {
		foreach (['findAllVisible', 'findArchivedVisible', 'findVisibleVendors'] as $method) {
			$mapper = $this->mapper();
			$mapper->$method('anna', false, [], null);

			$this->assertStringNotContainsString('a.participant', $this->where(), $method);
			$this->assertStringNotContainsString('id IN', $this->where(), $method);
		}
	}

	public function testVisibleListsIncludeContractsSharedWithTheCallerOrTheirGroups(): void {
		foreach (['findAllVisible', 'findArchivedVisible', 'findVisibleVendors'] as $method) {
			$mapper = $this->mapper();
			$mapper->$method('anna', false, [], ['finance']);

			$where = $this->where();
			$this->assertStringContainsString('id IN SUBQUERY', $where, $method);
			$this->assertStringContainsString('a.participant =', $where, $method);
			$this->assertStringContainsString('a.participant IN', $where, $method);
			$this->assertContains('anna', $this->params, $method);
			$this->assertContains(['finance'], $this->params, $method);
		}
	}

	public function testCallerWithoutGroupsIsMatchedByNameOnly(): void {
		$mapper = $this->mapper();
		$mapper->findAllVisible('anna', false, [], []);

		$this->assertStringContainsString('a.participant =', $this->where());
		$this->assertStringNotContainsString('a.participant IN', $this->where());
	}

	public function testSearchIncludesSharedContracts(): void {
		$mapper = $this->mapper();
		$mapper->search('strom', 'anna', false, null, null, [], ['finance']);

		$this->assertStringContainsString('id IN SUBQUERY', $this->where());
	}

	public function testAdminsQueryIsNotNarrowedByEntries(): void {
		$mapper = $this->mapper();
		$mapper->findAllVisible('admin', true, [], ['finance']);

		$this->assertStringNotContainsString('id IN', $this->where());
	}

	public function testOnlyEditorsSeeSharedContractsInTheTrash(): void {
		$mapper = $this->mapper();
		$mapper->findDeletedRestorableBy('anna', false, [], ['finance']);
		$this->assertStringNotContainsString('id IN', $this->where());

		$mapper = $this->mapper();
		$mapper->findDeletedRestorableBy('anna', true, [], ['finance']);
		$this->assertStringContainsString('id IN SUBQUERY', $this->where());
	}

	public function testReminderCandidatesIncludeCancelledContractsWithAnEndOrCancelledToDate(): void {
		$this->mapper()->findContractsNeedingReminder();

		$where = $this->where();
		$this->assertStringContainsString('status IN', $where);
		$this->assertContains(['active', 'cancelled'], $this->params);
		$this->assertStringContainsString('end_date IS NOT NULL OR cancelled_to IS NOT NULL', $where);
		$this->assertStringContainsString('reminder_enabled =', $where);
		$this->assertStringContainsString('archived =', $where);
		$this->assertStringContainsString('deleted_at IS NULL', $where);
	}
}
