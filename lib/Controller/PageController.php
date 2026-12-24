<?php

declare(strict_types=1);

namespace OCA\ContractManager\Controller;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Service\SettingsService;
use OCA\ContractManager\Service\WerkPlusLinks;
use OCA\Viewer\Event\LoadViewer;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\Util;

class PageController extends Controller {

	public function __construct(
		IRequest $request,
		private ?string $userId,
		private IGroupManager $groupManager,
		private IInitialState $initialState,
		private SettingsService $settingsService,
		private IEventDispatcher $eventDispatcher,
		private IAppManager $appManager,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		$this->loadAssets();

		if (class_exists(LoadViewer::class)) {
			$this->eventDispatcher->dispatchTyped(new LoadViewer());
		}

		// Admin-Status über Initial State API bereitstellen
		$isAdmin = $this->userId !== null && $this->groupManager->isAdmin($this->userId);
		$this->initialState->provideInitialState('isAdmin', $isAdmin);
		$this->initialState->provideInitialState('werkplusLinks', WerkPlusLinks::forPage($this->appManager->getAppVersion(Application::APP_ID)));

		// Benutzer-Präferenzen über Initial State API bereitstellen
		if ($this->userId !== null) {
			$this->initialState->provideInitialState('userPreferences', [
				'sortBy' => $this->settingsService->getUserSortBy($this->userId),
				'sortDirection' => $this->settingsService->getUserSortDirection($this->userId),
				'filters' => $this->settingsService->getUserFilters($this->userId),
				'defaultAmountType' => $this->settingsService->getUserDefaultAmountType($this->userId),
				'defaultCurrency' => $this->settingsService->getUserDefaultCurrency($this->userId),
			]);
		}

		return new TemplateResponse(
			Application::APP_ID,
			'main'
		);
	}

	protected function loadAssets(): void {
		Util::addScript(Application::APP_ID, 'contractmanager-main');
		Util::addStyle(Application::APP_ID, 'contractmanager-main');
	}
}
