<?php

declare(strict_types=1);

namespace OCA\ContractManager\AppInfo;

use OCA\ContractManager\Ai\Core\AiApp;
use OCA\ContractManager\Ai\VertragsWerkAi;
use OCA\ContractManager\Api\Capabilities;
use OCA\ContractManager\Listener\GroupDeletedListener;
use OCA\ContractManager\Listener\UserDeletedListener;
use OCA\ContractManager\Mcp\Core\McpApp;
use OCA\ContractManager\Mcp\Core\OidcTokenValidator;
use OCA\ContractManager\Mcp\Core\TokenValidator;
use OCA\ContractManager\Mcp\Core\ToolProvider;
use OCA\ContractManager\Mcp\VertragsWerkMcp;
use OCA\ContractManager\Mcp\VertragsWerkTools;
use OCA\ContractManager\Notification\Notifier;
use OCA\ContractManager\Search\ContractSearchProvider;
use OCA\ContractManager\Service\Seat\SeatService;
use OCA\ContractManager\Service\VertragsWerkSeat;
use OCA\ContractManager\SetupCheck\McpSetupCheck;
use OCA\ContractManager\UserMigration\ContractMigrator;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;
use Psr\Container\ContainerInterface;

class Application extends App implements IBootstrap {
    public const APP_ID = 'contractmanager';

    public function __construct() {
        parent::__construct(self::APP_ID);

        // Scoped PDF libraries (tcpdf, pdfparser) and the font path, see composer.json extra.strauss
        require_once dirname(__DIR__) . '/Pdf/autoload.php';
    }

    public function register(IRegistrationContext $context): void {
        $context->registerCapability(Capabilities::class);
        $context->registerSearchProvider(ContractSearchProvider::class);
        $context->registerUserMigrator(ContractMigrator::class);
        $context->registerEventListener(UserDeletedEvent::class, UserDeletedListener::class);
        $context->registerEventListener(GroupDeletedEvent::class, GroupDeletedListener::class);
        $context->registerNotifierService(Notifier::class);
        $context->registerSetupCheck(McpSetupCheck::class);
        $context->registerService(SeatService::class, static fn (ContainerInterface $c): SeatService => VertragsWerkSeat::create($c));
        $context->registerServiceAlias(AiApp::class, VertragsWerkAi::class);
        $context->registerServiceAlias(McpApp::class, VertragsWerkMcp::class);
        $context->registerServiceAlias(ToolProvider::class, VertragsWerkTools::class);
        $context->registerServiceAlias(TokenValidator::class, OidcTokenValidator::class);
    }

    public function boot(IBootContext $context): void {
        // Boot logic
    }
}
