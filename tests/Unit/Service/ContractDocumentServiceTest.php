<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Service\ContractDocumentService;
use OCA\ContractManager\Service\DownloadPolicy;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContractDocumentServiceTest extends TestCase {

	private IRootFolder $root;
	private Folder $home;
	private ContractDocumentService $service;
	private DownloadPolicy $downloads;
	private \Psr\Log\LoggerInterface $logger;
	private bool $downloadAllowed = true;

	protected function setUp(): void {
		parent::setUp();
		// getUserFolder() returns IUserFolder on NC dev-master, which NC 32-34 lack
		$this->home = $this->createMock(interface_exists(\OCP\Files\IUserFolder::class) ? \OCP\Files\IUserFolder::class : Folder::class);
		$this->root = $this->createMock(IRootFolder::class);
		$this->root->method('getUserFolder')->willReturnCallback(fn (string $uid) => $this->home);
		$this->logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$this->downloads = $this->createMock(DownloadPolicy::class);
		$this->downloads->method('allows')->willReturnCallback(fn (): bool => $this->downloadAllowed);
		$this->service = new ContractDocumentService($this->root, $this->downloads, $this->logger);
	}

	private function contract(?string $document): Contract {
		$contract = new Contract();
		$contract->setId(5);
		$contract->setMainDocument($document);
		return $contract;
	}

	private function file(bool $readable = true): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('miete.pdf');
		$file->method('getMimeType')->willReturn('application/pdf');
		$file->method('getSize')->willReturn(2048);
		$file->method('getId')->willReturn(77);
		$file->method('isReadable')->willReturn($readable);
		return $file;
	}

	public function testNoDocument(): void {
		$this->assertSame(['type' => 'none'], $this->service->describe($this->contract(null), 'alice'));
		$this->assertSame(['type' => 'none'], $this->service->describe($this->contract(''), 'alice'));
		$this->assertSame(['type' => 'none'], $this->service->describe($this->contract('   '), 'alice'));
	}

	public function testALinkIsHandedOverAsIs(): void {
		$this->root->expects($this->never())->method('getUserFolder');

		$this->assertSame(
			['type' => 'url', 'url' => 'https://example.org/vertrag.pdf'],
			$this->service->describe($this->contract('https://example.org/vertrag.pdf'), 'alice'),
		);
	}

	#[DataProvider('notAWebLink')]
	public function testOnlyWebLinksCount(string $value): void {
		$this->assertSame('unavailable', $this->service->describe($this->contract($value), 'alice')['type']);
	}

	/** @return array<string, array{string}> */
	public static function notAWebLink(): array {
		return [
			'javascript' => ['javascript:alert(1)'],
			'file scheme' => ['file:///etc/passwd'],
			'data' => ['data:text/html;base64,AAAA'],
			'broken http' => ['http://'],
		];
	}

	public function testAPathIsResolvedInTheFilesOfTheRequestingUser(): void {
		$this->home->expects($this->once())->method('get')->with('Verträge/miete.pdf')->willReturn($this->file());

		$this->assertSame(
			['type' => 'file', 'name' => 'miete.pdf', 'mimeType' => 'application/pdf', 'size' => 2048, 'fileId' => 77],
			$this->service->describe($this->contract('/Verträge/miete.pdf'), 'alice'),
		);
	}

	public function testThePathIsLookedUpForTheGivenUserOnly(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->expects($this->once())->method('getUserFolder')->with('carol')->willReturn($this->home);
		$this->home->method('get')->willReturn($this->file());

		(new ContractDocumentService($root, $this->downloads, $this->logger))->describe($this->contract('/a.pdf'), 'carol');
	}

	public function testAPathTheUserCannotSeeIsUnavailableButKeepsItsName(): void {
		$this->home->method('get')->willThrowException(new NotFoundException());

		$this->assertSame(
			['type' => 'unavailable', 'name' => 'miete.pdf'],
			$this->service->describe($this->contract('/Verträge/miete.pdf'), 'alice'),
		);
	}

	public function testAPermissionErrorIsUnavailableToo(): void {
		$this->home->method('get')->willThrowException(new NotPermittedException());

		$this->assertSame('unavailable', $this->service->describe($this->contract('/a.pdf'), 'alice')['type']);
	}

	public function testAViewOnlyShareIsUnavailableAndNeverStreamed(): void {
		$this->home->method('get')->willReturn($this->file());
		$this->downloadAllowed = false;

		$this->assertSame('unavailable', $this->service->describe($this->contract('/Verträge/miete.pdf'), 'alice')['type']);
		$this->assertNull($this->service->open($this->contract('/Verträge/miete.pdf'), 'alice'));
	}

	public function testThePolicyIsAskedAboutTheFileItself(): void {
		$file = $this->file();
		$policy = $this->createMock(DownloadPolicy::class);
		$policy->expects($this->once())->method('allows')->with($file)->willReturn(true);
		$this->home->method('get')->with('Verträge/miete.pdf')->willReturn($file);

		$this->assertSame($file, (new ContractDocumentService($this->root, $policy, $this->logger))->open($this->contract('/Verträge/miete.pdf'), 'alice'));
	}

	public function testAFileTheAccountDoesNotHaveIsNoLogEntry(): void {
		$this->home->method('get')->willThrowException(new \OCP\Files\NotFoundException('/alice/files/a.pdf'));
		$this->logger->expects($this->never())->method($this->anything());

		$this->assertSame('unavailable', $this->service->describe($this->contract('/a.pdf'), 'alice')['type']);
	}

	public function testAStorageErrorIsUnavailableInsteadOfA500(): void {
		$this->home->method('get')->willThrowException(new \OCP\Files\InvalidPathException('offline'));
		$this->logger->expects($this->atLeastOnce())->method('warning');

		$this->assertSame('unavailable', $this->service->describe($this->contract('/a.pdf'), 'alice')['type']);
		$this->assertNull($this->service->open($this->contract('/a.pdf'), 'alice'));
	}

	public function testAFolderIsNotADocument(): void {
		$this->home->method('get')->willReturn($this->createMock(Folder::class));

		$this->assertSame('unavailable', $this->service->describe($this->contract('/Verträge'), 'alice')['type']);
	}

	public function testAnUnreadableFileIsUnavailable(): void {
		$this->home->method('get')->willReturn($this->file(false));

		$this->assertSame('unavailable', $this->service->describe($this->contract('/a.pdf'), 'alice')['type']);
	}

	#[DataProvider('traversal')]
	public function testPathsThatLeaveTheHomeFolderNeverReachTheFilesystem(string $path): void {
		$this->home->expects($this->never())->method('get');

		$this->assertSame('unavailable', $this->service->describe($this->contract($path), 'alice')['type']);
		$this->assertNull($this->service->open($this->contract($path), 'alice'));
	}

	/** @return array<string, array{string}> */
	public static function traversal(): array {
		return [
			'parent' => ['/../other/secret.pdf'],
			'inside' => ['/Verträge/../../x.pdf'],
			'nul byte' => ["/a.pdf\0.txt"],
		];
	}

	public function testOpenReturnsTheFile(): void {
		$file = $this->file();
		$this->home->method('get')->willReturn($file);

		$this->assertSame($file, $this->service->open($this->contract('/a.pdf'), 'alice'));
	}

	public function testOpenIsNullForLinksAndMissingDocuments(): void {
		$this->assertNull($this->service->open($this->contract('https://example.org/a.pdf'), 'alice'));
		$this->assertNull($this->service->open($this->contract(null), 'alice'));
	}

	public function testOpenIsNullWhenTheFileIsGone(): void {
		$this->home->method('get')->willThrowException(new NotFoundException());

		$this->assertNull($this->service->open($this->contract('/a.pdf'), 'alice'));
	}

	public function testOpenIsNullForAFolder(): void {
		$this->home->method('get')->willReturn($this->createMock(Folder::class));

		$this->assertNull($this->service->open($this->contract('/Verträge'), 'alice'));
	}
}
