<?php

declare(strict_types=1);

namespace OCA\ContractManager\Listener;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Db\AccessEntry;
use OCA\ContractManager\Db\AccessEntryMapper;
use OCA\ContractManager\Db\ContractMapper;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;
use Psr\Log\LoggerInterface;

/**
 * @template-implements IEventListener<GroupDeletedEvent>
 */
class GroupDeletedListener implements IEventListener {

	public function __construct(
		private ContractMapper $contractMapper,
		private AccessEntryMapper $accessEntries,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!($event instanceof GroupDeletedEvent)) {
			return;
		}

		$gid = $event->getGroup()->getGID();
		try {
			$this->accessEntries->deleteByParticipant(AccessEntry::TYPE_GROUP, $gid);
		} catch (\Throwable $e) {
			$this->logger->error('Failed to remove access entries of deleted group: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'gid' => $gid,
				'exception' => $e,
			]);
		}
		try {
			$cleared = $this->contractMapper->clearResponsibleGroup($gid);
			if ($cleared > 0) {
				$this->logger->info('Cleared deleted group as responsible', [
					'app' => Application::APP_ID,
					'gid' => $gid,
					'contracts' => $cleared,
				]);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Failed to clear deleted group as responsible: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'gid' => $gid,
				'exception' => $e,
			]);
		}
	}
}
