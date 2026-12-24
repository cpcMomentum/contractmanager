<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Tests\Unit\Controller;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Controller\PageController;
use OCA\ContractManager\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

class PageControllerTest extends TestCase {

	public function testThePageHandsOverTheSourceLinkWithTheInstalledVersion(): void {
		$provided = [];
		$state = $this->createMock(IInitialState::class);
		$state->method('provideInitialState')->willReturnCallback(function (string $key, mixed $value) use (&$provided): void {
			$provided[$key] = $value;
		});
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->with(Application::APP_ID)->willReturn('1.18.0');

		$page = new class(
			$this->createMock(IRequest::class),
			'alice',
			$groups,
			$state,
			$this->createMock(SettingsService::class),
			$this->createMock(IEventDispatcher::class),
			$apps,
		) extends PageController {
			protected function loadAssets(): void {
			}
		};
		$page->index();

		$this->assertFalse($provided['isAdmin']);
		$this->assertSame(
			'https://werkwolke.de/quellcode?app=vertragswerk&version=1.18.0',
			$provided['werkplusLinks']['source'],
		);
	}
}
