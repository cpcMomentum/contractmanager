<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use DateTime;
use OCA\ContractManager\Api\ContractListQuery;
use OCA\ContractManager\Controller\ReportController;
use OCA\ContractManager\Db\Category;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Mcp\ContractAccess;
use OCA\ContractManager\Service\ApiContractService;
use OCA\ContractManager\Service\CategoryService;
use OCA\ContractManager\Service\ContractDocumentService;
use OCA\ContractManager\Service\ContractService;
use OCA\ContractManager\Service\EntitlementService;
use OCA\ContractManager\Service\ForbiddenException;
use OCA\ContractManager\Service\NotFoundException;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\ReportService;
use OCA\ContractManager\Service\SettingsService;
use PHPUnit\Framework\TestCase;

class ApiContractServiceTest extends TestCase {

	use ReportTestHelper;

	private const TODAY = '2026-12-15';

	/** @var list<Contract> */
	private array $visible = [];
	/** @var list<Contract> */
	private array $archived = [];
	private ContractService $contracts;
	private PermissionService $permissions;
	private ReportService $reports;
	private ContractDocumentService $documents;
	private SettingsService $settings;
	private EntitlementService $entitlement;
	/** @var list<string> */
	private array $flags = [ReportController::FLAG];
	private ApiContractService $service;

	protected function setUp(): void {
		parent::setUp();
		$this->contracts = $this->createMock(ContractService::class);
		$this->contracts->method('findAllVisible')->willReturnCallback(fn () => $this->visible);
		$this->contracts->method('findArchivedVisible')->willReturnCallback(fn () => $this->archived);

		$this->permissions = $this->createMock(PermissionService::class);
		$this->permissions->method('isAdmin')->willReturn(false);
		$this->permissions->method('hasAccess')->willReturn(true);

		$categories = $this->createMock(CategoryService::class);
		$categories->method('findAll')->willReturn([self::category(1, 'Telekommunikation'), self::category(2, 'Miete')]);

		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getReminderDays1')->willReturn(30);

		$this->reports = $this->createMock(ReportService::class);
		$this->reports->method('today')->willReturn(new DateTime(self::TODAY));

		$this->documents = $this->createMock(ContractDocumentService::class);
		$this->documents->method('describe')->willReturn(['type' => 'none']);

		$this->entitlement = $this->createMock(EntitlementService::class);
		$this->entitlement->method('hasFeature')->willReturnCallback(fn (string $flag): bool => in_array($flag, $this->flags, true));

		$this->service = new ApiContractService(
			$this->contracts,
			$this->permissions,
			new ContractAccess($this->contracts, $this->permissions),
			$this->figuresFor($this),
			$this->settings,
			$categories,
			$this->reports,
			$this->documents,
			$this->entitlement,
		);

		$this->visible = [$this->rent(), $this->mobile(), $this->newspaper()];
	}

	private static function category(int $id, string $name): Category {
		$category = new Category();
		$category->setId($id);
		$category->setName($name);
		return $category;
	}

	private function mobile(): Contract {
		return self::contract([
			'name' => 'Mobilfunk', 'vendor' => 'Telekom', 'categoryId' => 1,
			'contractType' => Contract::TYPE_AUTO_RENEWAL, 'endDate' => '2027-03-31', 'cancellationPeriod' => '3 months',
			'renewalPeriod' => '12 months', 'cost' => '39.90', 'costInterval' => 'monthly',
		], 11);
	}

	private function rent(): Contract {
		return self::contract([
			'name' => 'Büromiete', 'vendor' => 'Immo AG', 'categoryId' => 2,
			'endDate' => '2027-06-30', 'cost' => '1200', 'costInterval' => 'monthly',
		], 12);
	}

	private function newspaper(): Contract {
		return self::contract([
			'name' => 'Zeitung', 'vendor' => 'Verlag', 'status' => Contract::STATUS_CANCELLED,
			'endDate' => '2027-01-31', 'cancelledOn' => '2026-11-01', 'cancelledTo' => '2027-01-31',
			'cost' => '20', 'costInterval' => 'monthly',
		], 13);
	}

	/** @return list<int> */
	private function ids(array $result): array {
		return array_map(static fn (array $row): int => $row['id'], $result['items']);
	}

	private function query(array $params = []): ContractListQuery {
		return ContractListQuery::parse($params);
	}

	// ---------- list ----------

	public function testTheListRowCarriesTheFiguresTheAppShows(): void {
		$result = $this->service->list('alice', $this->query());

		$row = $result['items'][0];
		$this->assertSame(11, $row['id']);
		$this->assertSame('Mobilfunk', $row['name']);
		$this->assertSame('Telekom', $row['vendor']);
		$this->assertSame('ending_soon', $row['displayStatus']);
		$this->assertSame('Telekommunikation', $row['categoryName']);
		$this->assertSame('2026-12-31', $row['nextCancellationDeadline']);
		$this->assertSame('2027-03-31', $row['runsUntil']);
		$this->assertSame('39.90', $row['cost']);
		$this->assertSame('EUR', $row['currency']);
		$this->assertSame('monthly', $row['costInterval']);
		$this->assertEqualsWithDelta(39.9, $row['monthlyCost'], 0.001);
		$this->assertFalse($row['hasDocument']);
		$this->assertArrayNotHasKey('notes', $row);
	}

	public function testTheMonthlyCostIsRoundedToCents(): void {
		$this->visible = [self::contract(['cost' => '100', 'costInterval' => 'quarterly'], 20)];

		$this->assertSame(33.33, $this->service->list('alice', $this->query())['items'][0]['monthlyCost']);
	}

	public function testByDefaultTheNextDateComesFirstAndContractsWithoutOneLast(): void {
		$undated = self::contract(['name' => 'Ohne Datum'], 14);
		$this->visible[] = $undated;

		$this->assertSame([11, 13, 12, 14], $this->ids($this->service->list('alice', $this->query())));
	}

	public function testSortByNameIgnoresCase(): void {
		$this->visible[] = self::contract(['name' => 'abo'], 14);

		$this->assertSame([14, 12, 11, 13], $this->ids($this->service->list('alice', $this->query(['sort' => 'name']))));
	}

	public function testSortByNameFoldsUmlautsIntoTheirBaseLetter(): void {
		$this->visible = [self::contract(['name' => 'Zeitung'], 21), self::contract(['name' => 'Ärzte'], 22), self::contract(['name' => 'Abo'], 23), self::contract(['name' => 'Łódź Bau'], 24)];

		$this->assertSame([23, 22, 24, 21], $this->ids($this->service->list('alice', $this->query(['sort' => 'name']))));
	}

	public function testEqualNamesPageInAStableOrderById(): void {
		$this->visible = [self::contract(['name' => 'Abo'], 32), self::contract(['name' => 'Abo'], 31), self::contract(['name' => 'abo'], 30)];

		$this->assertSame([30, 31, 32], $this->ids($this->service->list('alice', $this->query(['sort' => 'name']))));
		$this->assertSame([30, 31, 32], $this->ids($this->service->list('alice', $this->query(['sort' => 'endDate']))));
	}

	public function testSortByEndDate(): void {
		$this->assertSame([13, 11, 12], $this->ids($this->service->list('alice', $this->query(['sort' => 'endDate']))));
	}

	public function testSearchMatchesNameVendorAndCategoryIgnoringCase(): void {
		$this->assertSame([11], $this->ids($this->service->list('alice', $this->query(['search' => 'TELEKOM']))));
		$this->assertSame([12], $this->ids($this->service->list('alice', $this->query(['search' => 'büro']))));
		$this->assertSame([12], $this->ids($this->service->list('alice', $this->query(['search' => 'miete']))));
	}

	public function testASearchWithoutAHitIsAnEmptyListNotAnError(): void {
		$result = $this->service->list('alice', $this->query(['search' => 'gibt es nicht']));

		$this->assertSame([], $result['items']);
		$this->assertSame(0, $result['total']);
	}

	public function testPagingCutsTheItemsButTotalCountsAll(): void {
		$result = $this->service->list('alice', $this->query(['limit' => '1', 'offset' => '1']));

		$this->assertSame([13], $this->ids($result));
		$this->assertSame(3, $result['total']);
	}

	public function testAnOffsetPastTheEndIsEmpty(): void {
		$result = $this->service->list('alice', $this->query(['offset' => '10']));

		$this->assertSame([], $result['items']);
		$this->assertSame(3, $result['total']);
	}

	public function testStatusFilterUsesTheDisplayStatus(): void {
		$this->assertSame([11], $this->ids($this->service->list('alice', $this->query(['status' => 'ending_soon']))));
		$this->assertSame([13], $this->ids($this->service->list('alice', $this->query(['status' => 'cancelled']))));
		$this->assertSame([12], $this->ids($this->service->list('alice', $this->query(['status' => 'active']))));
	}

	public function testCategoryFilter(): void {
		$this->assertSame([12], $this->ids($this->service->list('alice', $this->query(['categoryId' => '2']))));
	}

	public function testFiltersCombineWithAnd(): void {
		$this->assertSame([], $this->ids($this->service->list('alice', $this->query(['categoryId' => '2', 'search' => 'telekom']))));
	}

	public function testTheArchiveIsAListOfItsOwn(): void {
		$old = self::contract(['name' => 'Alter Vertrag', 'status' => Contract::STATUS_ENDED], 20);
		$old->setArchived(true);
		$this->archived = [$old];

		$this->assertSame([20], $this->ids($this->service->list('alice', $this->query(['archived' => 'true']))));
		$this->assertTrue($this->service->list('alice', $this->query(['archived' => 'true']))['items'][0]['archived']);
	}

	public function testTheListOnlyEverStartsFromWhatTheUserMaySee(): void {
		$this->visible = [];

		$this->assertSame(0, $this->service->list('alice', $this->query())['total']);
	}

	public function testAnAdminSeesWhatTheAdminListSees(): void {
		$permissions = $this->createMock(PermissionService::class);
		$permissions->method('isAdmin')->with('root')->willReturn(true);
		$contracts = $this->createMock(ContractService::class);
		$contracts->expects($this->once())->method('findAllVisible')->with('root', true)->willReturn([]);
		$service = new ApiContractService($contracts, $permissions, new ContractAccess($contracts, $permissions), $this->figuresFor($this), $this->settings, $this->createMock(CategoryService::class), $this->reports, $this->documents, $this->entitlement);

		$service->list('root', $this->query());
	}

	public function testAContractWithADocumentSaysSo(): void {
		$withDoc = $this->rent();
		$withDoc->setMainDocument('/Verträge/miete.pdf');
		$this->visible = [$withDoc];

		$this->assertTrue($this->service->list('alice', $this->query())['items'][0]['hasDocument']);
	}

	// ---------- detail ----------

	public function testTheDetailAddsTermsNotesAndTheDocument(): void {
		$contract = $this->mobile();
		$contract->setNotes('PIN im Tresor');
		$contract->setCustomField1('K-4711');
		$contract->setReminderDays(10);
		$contract->setResponsibleUser('bob');
		$contract->setCreatedBy('alice');
		$contract->setCreatedAt(new DateTime('2026-01-02T03:04:05+00:00'));
		$contract->setUpdatedAt(new DateTime('2026-02-03T04:05:06+00:00'));
		$this->contracts->method('find')->with(11)->willReturn($contract);
		$this->settings->method('getCustomFieldEnabled')->willReturnMap([[1, true], [2, false], [3, false]]);
		$this->settings->method('getCustomFieldLabel')->willReturnMap([[1, 'Kundennummer']]);

		$detail = $this->service->find('alice', 11);

		$this->assertSame('3 months', $detail['cancellationPeriod']);
		$this->assertSame('12 months', $detail['renewalPeriod']);
		$this->assertSame('normal', $detail['cancellationDeadlineType']);
		$this->assertSame('PIN im Tresor', $detail['notes']);
		$this->assertSame(10, $detail['reminderDays']);
		$this->assertTrue($detail['reminderEnabled']);
		$this->assertSame([['label' => 'Kundennummer', 'value' => 'K-4711']], $detail['customFields']);
		$this->assertSame('bob', $detail['responsibleUser']);
		$this->assertSame('2026-01-02T03:04:05+00:00', $detail['createdAt']);
		$this->assertSame(['type' => 'none'], $detail['document']);
		// The contract's own lead time of 10 days has not started yet.
		$this->assertSame('active', $detail['displayStatus']);
	}

	public function testAContractTheUserMayNotReadLooksLikeAMissingOne(): void {
		$this->contracts->method('find')->willReturn($this->mobile());
		$this->contracts->method('checkReadAccess')->willThrowException(new ForbiddenException());

		$this->assertNull($this->service->find('alice', 11));
	}

	public function testAnUnknownContractIsNull(): void {
		$this->contracts->method('find')->willThrowException(new NotFoundException());

		$this->assertNull($this->service->find('alice', 99));
	}

	public function testATrashedContractIsNull(): void {
		$trashed = $this->mobile();
		$trashed->setDeletedAt(new DateTime('2026-12-01'));
		$this->contracts->method('find')->willReturn($trashed);

		$this->assertNull($this->service->find('alice', 11));
	}

	public function testTheReadCheckGetsTheAdminFlag(): void {
		$permissions = $this->createMock(PermissionService::class);
		$permissions->method('isAdmin')->willReturn(true);
		$permissions->method('hasAccess')->willReturn(true);
		$contracts = $this->createMock(ContractService::class);
		$contracts->method('find')->willReturn($this->mobile());
		$contracts->expects($this->once())->method('checkReadAccess')->with($this->isInstanceOf(Contract::class), 'root', true);
		$service = new ApiContractService($contracts, $permissions, new ContractAccess($contracts, $permissions), $this->figuresFor($this), $this->settings, $this->createMock(CategoryService::class), $this->reports, $this->documents, $this->entitlement);

		$this->assertNotNull($service->find('root', 11));
	}

	// ---------- document ----------

	public function testTheDocumentIsOnlyOpenedForAReadableContract(): void {
		$this->contracts->method('find')->willThrowException(new NotFoundException());
		$this->documents->expects($this->never())->method('open');

		$this->assertNull($this->service->openDocument('alice', 99));
	}

	public function testTheDocumentIsOpenedForTheRequestingUser(): void {
		$contract = $this->rent();
		$this->contracts->method('find')->willReturn($contract);
		$file = $this->createMock(\OCP\Files\File::class);
		$documents = $this->createMock(ContractDocumentService::class);
		$documents->expects($this->once())->method('open')->with($contract, 'alice')->willReturn($file);
		$service = new ApiContractService($this->contracts, $this->permissions, new ContractAccess($this->contracts, $this->permissions), $this->figuresFor($this), $this->settings, $this->createMock(CategoryService::class), $this->reports, $documents, $this->entitlement);

		$this->assertSame($file, $service->openDocument('alice', 12));
	}

	// ---------- deadlines ----------

	public function testDeadlinesListWhatFallsDueInTheWindowEarliestFirst(): void {
		$rows = $this->service->deadlines('alice', 90, 50);

		$this->assertSame([
			['contractId' => 11, 'name' => 'Mobilfunk', 'vendor' => 'Telekom', 'kind' => 'cancellation_deadline', 'date' => '2026-12-31', 'daysLeft' => 16, 'cancellationPeriod' => '3 months', 'renewalPeriod' => '12 months'],
			['contractId' => 13, 'name' => 'Zeitung', 'vendor' => 'Verlag', 'kind' => 'end', 'date' => '2027-01-31', 'daysLeft' => 47, 'cancellationPeriod' => null, 'renewalPeriod' => null],
		], $rows['items']);
		$this->assertSame(2, $rows['total']);
	}

	public function testTheWindowEdgeIsExclusive(): void {
		// 2026-12-15 + 16 days = 2026-12-31 is the first day outside.
		$this->assertSame([], $this->service->deadlines('alice', 16, 50)['items']);
		$this->assertCount(1, $this->service->deadlines('alice', 17, 50)['items']);
	}

	public function testAnAutoRenewalAlsoListsItsRenewalDay(): void {
		$rows = $this->service->deadlines('alice', 120, 50)['items'];

		$kinds = array_map(static fn (array $r): string => $r['kind'] . '@' . $r['date'], $rows);
		$this->assertContains('renewal@2027-03-31', $kinds);
	}

	public function testDeadlinesAreCutAtTheLimitButTotalCountsAll(): void {
		$rows = $this->service->deadlines('alice', 90, 1);

		$this->assertCount(1, $rows['items']);
		$this->assertSame(2, $rows['total']);
	}

	public function testDeadlinesPageThroughEveryRowOnceInAStableOrder(): void {
		$this->visible = [];
		for ($id = 1; $id <= 450; $id++) {
			$this->visible[] = self::contract(['name' => 'Gleich', 'endDate' => '2026-12-20'], 451 - $id);
		}

		$seen = [];
		foreach ([0, 200, 400] as $offset) {
			$page = $this->service->deadlines('alice', 30, 200, $offset);
			$this->assertSame(450, $page['total']);
			$seen = array_merge($seen, array_column($page['items'], 'contractId'));
		}

		$this->assertSame(range(1, 450), $seen);
	}

	public function testAnOffsetBeyondTheEndIsEmptyButKeepsTheTotal(): void {
		$page = $this->service->deadlines('alice', 90, 50, 10);

		$this->assertSame([], $page['items']);
		$this->assertSame(2, $page['total']);
	}

	public function testTheOffsetSkipsFromTheEarliestDeadline(): void {
		$page = $this->service->deadlines('alice', 90, 50, 1);

		$this->assertSame([13], array_column($page['items'], 'contractId'));
	}

	public function testTodayCountsAsDaysLeftZero(): void {
		$this->visible = [self::contract(['name' => 'Heute', 'endDate' => '2026-12-15'], 30)];

		$this->assertSame(0, $this->service->deadlines('alice', 7, 50)['items'][0]['daysLeft']);
	}

	// ---------- costs ----------

	public function testTheCostOverviewKeepsTotalsAndCategoriesButNotTheVendors(): void {
		$sum = static fn (?string $label, float $monthly): array => ['label' => $label, 'currency' => 'EUR', 'amountType' => 'netto', 'count' => 2, 'costs' => $monthly, 'income' => 0.0, 'monthly' => $monthly, 'yearly' => $monthly * 12];
		$this->reports = $this->createMock(ReportService::class);
		$this->reports->method('today')->willReturn(new DateTime(self::TODAY));
		$this->reports->expects($this->once())->method('costOverview')->with('alice', false)->willReturn([
			'today' => new DateTime(self::TODAY),
			'hasIncome' => false,
			'byCategory' => [$sum('Miete', 1200.0), $sum(null, 39.9)],
			'byVendor' => [$sum('Telekom', 39.9)],
			'totals' => [$sum(null, 1239.9)],
			'irregular' => [['name' => 'Jahresbeitrag'], ['name' => 'Wartung']],
		]);
		$service = new ApiContractService($this->contracts, $this->permissions, new ContractAccess($this->contracts, $this->permissions), $this->figuresFor($this), $this->settings, $this->createMock(CategoryService::class), $this->reports, $this->documents, $this->entitlement);

		$costs = $service->costs('alice');

		$this->assertSame('2026-12-15', $costs['today']);
		$this->assertFalse($costs['hasIncome']);
		$this->assertSame(2, $costs['irregularCount']);
		$this->assertSame([
			['currency' => 'EUR', 'amountType' => 'netto', 'count' => 2, 'costs' => 1239.9, 'income' => 0.0, 'monthly' => 1239.9, 'yearly' => 14878.8],
		], $costs['totals']);
		$this->assertSame('Miete', $costs['byCategory'][0]['label']);
		$this->assertNull($costs['byCategory'][1]['label']);
		$this->assertTrue($costs['byCategoryAvailable']);
		$this->assertArrayNotHasKey('byVendor', $costs);
	}

	public function testWithoutWerkPlusOnlyTheTotalsAreHandedOut(): void {
		$this->flags = [];
		$sum = ['label' => 'Miete', 'currency' => 'EUR', 'amountType' => 'netto', 'count' => 1, 'costs' => 1200.0, 'income' => 0.0, 'monthly' => 1200.0, 'yearly' => 14400.0];
		$this->reports->method('costOverview')->willReturn([
			'today' => new DateTime(self::TODAY), 'hasIncome' => false, 'byCategory' => [$sum], 'byVendor' => [$sum], 'totals' => [$sum], 'irregular' => [],
		]);

		$costs = $this->service->costs('alice');

		$this->assertSame(1200.0, $costs['totals'][0]['monthly']);
		$this->assertSame([], $costs['byCategory']);
		$this->assertFalse($costs['byCategoryAvailable']);
		$this->assertStringNotContainsString('Miete', json_encode($costs));
	}

	public function testMoneyIsRoundedToCents(): void {
		$this->reports = $this->createMock(ReportService::class);
		$this->reports->method('costOverview')->willReturn([
			'today' => new DateTime(self::TODAY), 'hasIncome' => false, 'byCategory' => [], 'byVendor' => [], 'irregular' => [],
			'totals' => [['label' => null, 'currency' => 'EUR', 'amountType' => 'brutto', 'count' => 1, 'costs' => 10.123456, 'income' => 0.0, 'monthly' => 10.123456, 'yearly' => 121.481472]],
		]);
		$service = new ApiContractService($this->contracts, $this->permissions, new ContractAccess($this->contracts, $this->permissions), $this->figuresFor($this), $this->settings, $this->createMock(CategoryService::class), $this->reports, $this->documents, $this->entitlement);

		$total = $service->costs('alice')['totals'][0];

		$this->assertSame(10.12, $total['monthly']);
		$this->assertSame(121.48, $total['yearly']);
	}
}
