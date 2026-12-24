<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Service\DownloadPolicy;
use OCP\Files\File;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\Share\IAttributes;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DownloadPolicyTest extends TestCase {

	public function testAnOwnFileIsAllowed(): void {
		$storage = $this->createMock(IStorage::class);
		$storage->method('instanceOfStorage')->with(ISharedStorage::class)->willReturn(false);

		$this->assertTrue((new DownloadPolicy())->allows($this->fileOn($storage)));
	}

	/** @return array<string, array{?bool, bool}> */
	public static function downloadAttributes(): array {
		return ['nicht gesetzt' => [null, true], 'erlaubt' => [true, true], 'gesperrt' => [false, false]];
	}

	#[DataProvider('downloadAttributes')]
	public function testASharedFileFollowsTheDownloadAttribute(?bool $attribute, bool $allowed): void {
		$attributes = $this->createMock(IAttributes::class);
		$attributes->method('getAttribute')->with('permissions', 'download')->willReturn($attribute);

		$this->assertSame($allowed, (new DownloadPolicy())->allows($this->sharedFile($attributes)));
	}

	public function testAShareWithoutAttributesIsAllowed(): void {
		$this->assertTrue((new DownloadPolicy())->allows($this->sharedFile(null)));
	}

	private function sharedFile(?IAttributes $attributes): File {
		$share = $this->createMock(IShare::class);
		$share->method('getAttributes')->willReturn($attributes);
		$storage = $this->createMock(ISharedStorage::class);
		$storage->method('instanceOfStorage')->with(ISharedStorage::class)->willReturn(true);
		$storage->method('getShare')->willReturn($share);

		return $this->fileOn($storage);
	}

	private function fileOn(IStorage $storage): File {
		$file = $this->createMock(File::class);
		$file->method('getStorage')->willReturn($storage);

		return $file;
	}
}
