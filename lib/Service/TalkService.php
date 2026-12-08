<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

use OCA\ContractManager\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use Psr\Log\LoggerInterface;

/**
 * Service for sending messages to Nextcloud Talk
 *
 * Uses the Talk Bot API to send messages as a system/bot user
 *
 * EXPERIMENTAL: This service uses internal Talk APIs (OCA\Talk\*) which are
 * not part of Nextcloud's public API contract and may change without notice
 * between Talk versions. If Talk integration fails after an update, this
 * service may need to be adapted to the new internal API.
 *
 * Alternative approach for production use: Implement HTTP-based Talk OCS API
 * (POST /ocs/v2.php/apps/spreed/api/v1/chat/{token}) with proper authentication.
 */
class TalkService {

	public function __construct(
		private IAppManager $appManager,
		private LoggerInterface $logger,
		private IFactory $l10nFactory,
		private IUserManager $userManager,
	) {
	}

	/**
	 * Check if Talk app is installed and enabled
	 */
	public function isTalkAvailable(): bool {
		return $this->appManager->isEnabledForUser('spreed');
	}

	/**
	 * Send a message to a Talk chat identified by its token
	 *
	 * @param string $chatToken The target chat token
	 * @param string $message The message to send
	 * @return bool True if message was sent successfully
	 */
	public function sendMessage(string $chatToken, string $message): bool {
		if (!$this->isTalkAvailable()) {
			$this->logger->warning('Talk app is not available', [
				'app' => Application::APP_ID,
			]);
			return false;
		}

		if ($chatToken === '') {
			return false;
		}

		return $this->sendToChat($chatToken, $message);
	}

	/**
	 * Send a reminder message for a contract to a specific chat
	 *
	 * @param string $chatToken The target chat token
	 * @param string $contractName The contract name
	 * @param string $deadline The deadline date formatted
	 * @param string $reminderType 'first' or 'final'
	 * @param string $contractType Reminder wording: 'auto_renewal', 'fixed' or 'cancelled' (Contract::STATUS_CANCELLED)
	 * @return bool True if message was sent successfully
	 */
	public function sendReminderMessage(string $chatToken, string $contractName, string $deadline, string $reminderType, string $contractType = 'auto_renewal', ?string $userId = null): bool {
		$user = $userId !== null ? $this->userManager->get($userId) : null;
		$l = $this->l10nFactory->get(Application::APP_ID, $user !== null ? $this->l10nFactory->getUserLanguage($user) : null);

		if ($contractType === 'cancelled') {
			$title = $l->t('Gekündigter Vertrag läuft aus');
			$body = $l->t('Der Vertrag „%1$s" ist gekündigt und läuft am **%2$s** aus. Wenn du ihn weiter brauchst, kümmere dich rechtzeitig darum, ihn zu verlängern.', [$contractName, $deadline]);
			if ($reminderType === 'first') {
				$footer = $l->t('Dies ist die erste Erinnerung.');
				$message = "📋 **$title**\n\n$body\n\n_{$footer}_";
			} else {
				$footer = $l->t('Dies ist die letzte Erinnerung.');
				$message = "⚠️ **$title**\n\n$body\n\n_{$footer}_";
			}
		} elseif ($contractType === 'auto_renewal') {
			if ($reminderType === 'first') {
				$title = $l->t('Kündigungserinnerung');
				$body = $l->t('Der Vertrag „%1$s" muss bis zum **%2$s** gekündigt werden.', [$contractName, $deadline]);
				$footer = $l->t('Dies ist die erste Erinnerung.');
				$message = "📋 **$title**\n\n$body\n\n_{$footer}_";
			} else {
				$title = $l->t('Letzte Kündigungserinnerung');
				$body = $l->t('Der Vertrag „%1$s" muss bis zum **%2$s** gekündigt werden!', [$contractName, $deadline]);
				$footer = $l->t('Dies ist die letzte Erinnerung vor Ablauf der Kündigungsfrist.');
				$message = "⚠️ **$title**\n\n$body\n\n_{$footer}_";
			}
		} else {
			if ($reminderType === 'first') {
				$title = $l->t('Vertrag läuft aus');
				$body = $l->t('Der Vertrag „%1$s" läuft am **%2$s** aus.', [$contractName, $deadline]);
				$footer = $l->t('Dies ist die erste Erinnerung.');
				$message = "📋 **$title**\n\n$body\n\n_{$footer}_";
			} else {
				$title = $l->t('Vertrag läuft aus');
				$body = $l->t('Der Vertrag „%1$s" läuft am **%2$s** aus!', [$contractName, $deadline]);
				$footer = $l->t('Dies ist die letzte Erinnerung.');
				$message = "⚠️ **$title**\n\n$body\n\n_{$footer}_";
			}
		}

		return $this->sendMessage($chatToken, $message);
	}

	/**
	 * Send a message to a specific Talk chat using the internal Talk API
	 *
	 * @param string $chatToken The chat token
	 * @param string $message The message to send
	 * @return bool True if message was sent successfully
	 */
	private function sendToChat(string $chatToken, string $message): bool {
		try {
			// Get the Talk chat manager directly
			$chatManager = \OCP\Server::get(\OCA\Talk\Chat\ChatManager::class);

			// Get the room by token
			$roomManager = \OCP\Server::get(\OCA\Talk\Manager::class);
			$room = $roomManager->getRoomByToken($chatToken);

			// Send message as guest (triggers unread counter)
			$chatManager->sendMessage(
				$room,
				null, // No specific attendee
				'guests', // Actor type - triggers unread notifications
				'Verträge', // Actor ID (display name)
				$message,
				// tz-ok: Zeitstempel der Chat-Nachricht, kein Kalendertag
				new \DateTime(),
				null, // No parent message (replyTo)
				'', // No reference ID
				false, // Not silent
				true // rateLimitGuestMentions
			);

			$this->logger->info('Talk message sent successfully', [
				'app' => Application::APP_ID,
				'chatToken' => $this->anonymizeToken($chatToken),
			]);
			return true;

		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			$this->logger->error('Talk chat not found', [
				'app' => Application::APP_ID,
				'chatToken' => $this->anonymizeToken($chatToken),
				'exception' => $e,
			]);
			return false;
		} catch (\Exception $e) {
			$this->logger->error('Exception while sending Talk message: ' . $e->getMessage(), [
				'app' => Application::APP_ID,
				'chatToken' => $this->anonymizeToken($chatToken),
				'exception' => $e,
			]);
			return false;
		}
	}

	/**
	 * Anonymize a token for logging (show only first 3 chars)
	 */
	private function anonymizeToken(string $token): string {
		if (strlen($token) <= 3) {
			return '***';
		}
		return substr($token, 0, 3) . '***';
	}
}
