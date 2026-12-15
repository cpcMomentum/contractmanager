<?php

declare(strict_types=1);

namespace OCA\ContractManager\Tests\Unit\Service;

use OCA\ContractManager\Service\DownloadPolicy;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class DownloadPolicyTest extends TestCase {

	public function testWithoutFilesSharingEverythingIsAllowed(): void {
		$this->assertFalse(class_exists('OCA\\Files_Sharing\\ViewOnly', false), 'the unit suite runs without Files_Sharing');

		$this->assertTrue((new DownloadPolicy())->allows($this->createMock(Folder::class), 'a.pdf'));
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testItAsksFilesSharingAndFollowsItsAnswer(): void {
		eval('namespace OCA\\Files_Sharing { class ViewOnly {
			public static array $seen = [];
			public static bool $answer = true;
			public function __construct(public $folder) {}
			public function check(array $paths): bool { self::$seen = $paths; return self::$answer; }
		} }');
		$home = $this->createMock(Folder::class);
		$policy = new DownloadPolicy();

		$this->assertTrue($policy->allows($home, 'Verträge/miete.pdf'));
		$this->assertSame(['Verträge/miete.pdf'], \OCA\Files_Sharing\ViewOnly::$seen);

		\OCA\Files_Sharing\ViewOnly::$answer = false;
		$this->assertFalse($policy->allows($home, 'Verträge/miete.pdf'));
	}
}
