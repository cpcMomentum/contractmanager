<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Controller;

use OCA\ContractManager\Api\Capabilities;
use OCA\ContractManager\Controller\ApiV1Controller;
use OCA\ContractManager\Service\ApiContractService;
use OCA\ContractManager\Service\MobileAccess;
use OCA\ContractManager\Service\PermissionService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ApiV1ControllerTest extends TestCase {

	private IRequest $request;
	private ApiContractService $contracts;
	private Capabilities $capabilities;
	private PermissionService $permissions;
	private MobileAccess $access;
	/** @var array<string, mixed> */
	private array $params = [];

	private \Psr\Log\LoggerInterface $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParams')->willReturnCallback(fn (): array => $this->params);
		$this->contracts = $this->createMock(ApiContractService::class);
		$this->capabilities = $this->createMock(Capabilities::class);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->permissions->method('hasAccess')->willReturn(true);
		$this->access = $this->createMock(MobileAccess::class);
		$this->access->method('isOpenFor')->willReturn(true);
		$this->logger = $this->createMock(\Psr\Log\LoggerInterface::class);
	}

	private function controller(?string $userId = 'alice'): ApiV1Controller {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		return new ApiV1Controller($this->request, $this->contracts, $this->capabilities, $this->permissions, $this->access, $l, $this->logger, $userId);
	}

	/** @return array<string, string> only the headers the controller set; getHeaders() needs a running server */
	private function headersOf(\OCP\AppFramework\Http\Response $response): array {
		return (new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers'))->getValue($response);
	}

	// ---------- capabilities ----------

	public function testCapabilitiesAreAnswered(): void {
		$this->capabilities->method('forUser')->with('alice')->willReturn(['version' => '1.18.0']);

		$response = $this->controller()->capabilities();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['version' => '1.18.0'], $response->getData());
	}

	public function testCapabilitiesNeedNoVertragsWerkRole(): void {
		$permissions = $this->createMock(PermissionService::class);
		$permissions->expects($this->never())->method('hasAccess');
		$this->permissions = $permissions;
		$this->capabilities->method('forUser')->willReturn([]);

		$this->assertSame(Http::STATUS_OK, $this->controller()->capabilities()->getStatus());
	}

	// ---------- guards on every data endpoint ----------

	/** @return array<string, array{0: string, 1: list<mixed>}> */
	public static function dataEndpoints(): array {
		return [
			'list' => ['contracts', []],
			'detail' => ['contract', [1]],
			'document' => ['document', [1]],
			'deadlines' => ['deadlines', []],
			'costs' => ['costs', []],
		];
	}

	/** @param list<mixed> $args */
	#[DataProvider('dataEndpoints')]
	public function testNoRoleIsA403AndNeverReachesTheService(string $method, array $args): void {
		$permissions = $this->createMock(PermissionService::class);
		$permissions->method('hasAccess')->with('dave')->willReturn(false);
		$this->permissions = $permissions;
		$this->contracts->expects($this->never())->method($this->anything());

		$response = $this->controller('dave')->$method(...$args);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('FORBIDDEN', $response->getData()['code']);
	}

	private function closeMobileAccess(): void {
		$this->access = $this->createMock(MobileAccess::class);
		$this->access->method('isOpenFor')->with('alice')->willReturn(false);
	}

	/** @param list<mixed> $args */
	#[DataProvider('dataEndpoints')]
	public function testWithoutMobileAccessNoDataLeavesTheServer(string $method, array $args): void {
		$this->closeMobileAccess();
		$this->contracts->expects($this->never())->method($this->anything());

		$response = $this->controller()->$method(...$args);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('MOBILE_ACCESS_REQUIRED', $response->getData()['code']);
		$this->assertNotSame('', $response->getData()['error']);
	}

	/** @param list<mixed> $args */
	#[DataProvider('dataEndpoints')]
	public function testTheRoleIsCheckedBeforeTheMobileAccess(string $method, array $args): void {
		$this->permissions = $this->createMock(PermissionService::class);
		$this->permissions->method('hasAccess')->willReturn(false);
		$this->access = $this->createMock(MobileAccess::class);
		$this->access->expects($this->never())->method('isOpenFor');

		$this->assertSame('FORBIDDEN', $this->controller()->$method(...$args)->getData()['code']);
	}

	public function testCapabilitiesStayOpenWithoutMobileAccess(): void {
		$this->closeMobileAccess();
		$this->capabilities->method('forUser')->willReturn(['apiVersion' => 1]);

		$this->assertSame(Http::STATUS_OK, $this->controller()->capabilities()->getStatus());
	}

	public function testEveryDataRouteUnderApiV1IsCoveredByTheGateTests(): void {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$found = [];
		foreach ([...$routes['routes'], ...($routes['ocs'] ?? [])] as $route) {
			if (str_starts_with($route['url'], '/api/v1/') && !str_starts_with($route['url'], '/api/v1/license/') && $route['name'] !== 'apiV1#capabilities') {
				$found[] = $route['name'];
			}
		}

		$this->assertEqualsCanonicalizing(
			array_map(static fn (array $endpoint): string => 'apiV1#' . $endpoint[0], array_values(self::dataEndpoints())),
			$found,
		);
	}

	// ---------- list ----------

	public function testTheListIsABareArrayWithTheTotalInAHeader(): void {
		$this->params = ['search' => 'tele', 'limit' => '10', 'offset' => '20'];
		$this->contracts->expects($this->once())->method('list')
			->with('alice', $this->callback(fn ($q): bool => $q->search === 'tele' && $q->limit === 10 && $q->offset === 20))
			->willReturn(['items' => [['id' => 1]], 'total' => 41]);

		$response = $this->controller()->contracts();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([['id' => 1]], $response->getData());
		$this->assertSame('41', $this->headersOf($response)['X-Total-Count']);
	}

	public function testAnUnreadableParameterIsA400WithTheFieldName(): void {
		$this->params = ['limit' => 'many'];
		$this->contracts->expects($this->never())->method('list');

		$response = $this->controller()->contracts();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('VALIDATION_FAILED', $response->getData()['code']);
		$this->assertArrayHasKey('limit', $response->getData()['errors']);
	}

	// ---------- detail ----------

	public function testTheDetailIsReturnedBare(): void {
		$this->contracts->method('find')->with('alice', 7)->willReturn(['id' => 7, 'name' => 'Miete']);

		$response = $this->controller()->contract(7);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['id' => 7, 'name' => 'Miete'], $response->getData());
	}

	public function testAnInvisibleContractIsA404(): void {
		$this->contracts->method('find')->willReturn(null);

		$response = $this->controller()->contract(7);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('CONTRACT_NOT_FOUND', $response->getData()['code']);
	}

	// ---------- document ----------

	/** @return resource */
	private function stream(string $content) {
		$handle = fopen('php://memory', 'r+');
		fwrite($handle, $content);
		rewind($handle);
		return $handle;
	}

	private function pdf(string $name = 'miete.pdf', string $mime = 'application/pdf'): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getMimeType')->willReturn($mime);
		$file->method('getSize')->willReturn(5);
		$file->method('fopen')->with('r')->willReturn($this->stream('%PDF-'));
		return $file;
	}

	public function testAPdfIsStreamedInline(): void {
		$this->contracts->method('openDocument')->with('alice', 7)->willReturn($this->pdf());

		$response = $this->controller()->document(7);

		$this->assertInstanceOf(StreamResponse::class, $response);
		$headers = $this->headersOf($response);
		$this->assertSame('application/pdf', $headers['Content-Type']);
		$this->assertSame('5', $headers['Content-Length']);
		$this->assertSame('inline; filename="miete.pdf"; filename*=UTF-8\'\'miete.pdf', $headers['Content-Disposition']);
		$this->assertSame('nosniff', $headers['X-Content-Type-Options']);
	}

	public function testOtherFileTypesAreOfferedAsDownloadWithAGenericType(): void {
		$this->contracts->method('openDocument')->willReturn($this->pdf('seite.html', 'text/html'));

		$headers = $this->headersOf($this->controller()->document(7));

		$this->assertSame('application/octet-stream', $headers['Content-Type']);
		$this->assertStringStartsWith('attachment;', $headers['Content-Disposition']);
	}

	public function testTheFileNameCannotBreakOutOfTheHeader(): void {
		$this->contracts->method('openDocument')->willReturn($this->pdf("a\"b\r\nX-Evil: 1ü.pdf"));

		$disposition = $this->headersOf($this->controller()->document(7))['Content-Disposition'];

		$this->assertStringNotContainsString("\r", $disposition);
		$this->assertStringNotContainsString("\n", $disposition);
		$this->assertSame(1, preg_match('/^inline; filename="[A-Za-z0-9._ -]*"; filename\*=UTF-8\'\'[A-Za-z0-9._~%-]*$/', $disposition));
		$this->assertStringContainsString('%C3%BC', $disposition);
	}

	public function testNoDocumentIsA404(): void {
		$this->contracts->method('openDocument')->willReturn(null);

		$response = $this->controller()->document(7);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('DOCUMENT_NOT_FOUND', $response->getData()['code']);
	}

	public function testAnUnreadableStreamIsA404(): void {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('a.pdf');
		$file->method('getMimeType')->willReturn('application/pdf');
		$file->method('getSize')->willReturn(5);
		$file->method('fopen')->willReturn(false);
		$this->contracts->method('openDocument')->willReturn($file);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->document(7)->getStatus());
	}

	public function testALockedFileIsA404InsteadOfA500(): void {
		$file = $this->createMock(File::class);
		$file->method('fopen')->willThrowException(new \OCP\Lock\LockedException('/a.pdf'));
		$this->contracts->method('openDocument')->willReturn($file);
		$this->logger->expects($this->once())->method('warning');

		$response = $this->controller()->document(7);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('DOCUMENT_NOT_FOUND', $response->getData()['code']);
	}

	// ---------- deadlines ----------

	public function testDeadlinesUseTheWindowAndLimitAndReportTheTotal(): void {
		$this->params = ['days' => '30', 'limit' => '5'];
		$this->contracts->expects($this->once())->method('deadlines')->with('alice', 30, 5, 0)
			->willReturn(['items' => [['contractId' => 1]], 'total' => 9]);

		$response = $this->controller()->deadlines();

		$this->assertSame([['contractId' => 1]], $response->getData());
		$this->assertSame('9', $this->headersOf($response)['X-Total-Count']);
	}

	public function testDeadlinesPassTheOffset(): void {
		$this->params = ['limit' => '200', 'offset' => '200'];
		$this->contracts->expects($this->once())->method('deadlines')->with('alice', 90, 200, 200)
			->willReturn(['items' => [], 'total' => 450]);

		$response = $this->controller()->deadlines();

		$this->assertSame('450', $this->headersOf($response)['X-Total-Count']);
	}

	public function testABadOffsetIsA400(): void {
		$this->params = ['offset' => '-3'];

		$response = $this->controller()->deadlines();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertArrayHasKey('offset', $response->getData()['errors']);
	}

	public function testDeadlinesDefaultTo90DaysAnd50Rows(): void {
		$this->contracts->expects($this->once())->method('deadlines')->with('alice', 90, 50, 0)->willReturn(['items' => [], 'total' => 0]);

		$this->controller()->deadlines();
	}

	public function testABadWindowIsA400(): void {
		$this->params = ['days' => 'x'];

		$response = $this->controller()->deadlines();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertArrayHasKey('days', $response->getData()['errors']);
	}

	// ---------- costs ----------

	public function testCostsAreReturnedBare(): void {
		$this->contracts->method('costs')->with('alice')->willReturn(['totals' => []]);

		$this->assertSame(['totals' => []], $this->controller()->costs()->getData());
	}

	// ---------- routes ----------

	public function testEveryEndpointIsRoutedAsAReadOnlyGet(): void {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$found = [];
		foreach ($routes['routes'] as $route) {
			if (str_starts_with($route['name'], 'apiV1#')) {
				$found[$route['name']] = [$route['verb'], $route['url']];
			}
		}

		$this->assertSame([
			'apiV1#capabilities' => ['GET', '/api/v1/capabilities'],
			'apiV1#contracts' => ['GET', '/api/v1/contracts'],
			'apiV1#contract' => ['GET', '/api/v1/contracts/{id}'],
			'apiV1#document' => ['GET', '/api/v1/contracts/{id}/document'],
			'apiV1#deadlines' => ['GET', '/api/v1/deadlines'],
			'apiV1#costs' => ['GET', '/api/v1/costs'],
		], $found);
	}

	public function testEveryActionAllowsNonAdminsWithoutAWebSession(): void {
		foreach (['capabilities', 'contracts', 'contract', 'document', 'deadlines', 'costs'] as $action) {
			$attributes = array_map(
				static fn (\ReflectionAttribute $a): string => $a->getName(),
				(new \ReflectionMethod(ApiV1Controller::class, $action))->getAttributes(),
			);
			$this->assertContains(\OCP\AppFramework\Http\Attribute\NoAdminRequired::class, $attributes, $action);
		}
	}
}
