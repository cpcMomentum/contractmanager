<?php

declare(strict_types=1);

namespace OCA\ContractManager\Notification;

use OCA\ContractManager\AppInfo\Application;
use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Db\ContractMapper;
use OCA\ContractManager\Service\EntitlementService;
use OCA\ContractManager\Service\PermissionService;
use OCA\ContractManager\Service\TrialNoticeService;
use OCA\ContractManager\Service\WerkPlusLinks;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeFormatter;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\IAction;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

class Notifier implements INotifier {

	public const SUBJECT_USER_DELETED = 'user_deleted';
	public const SUBJECT_CONTRACT_TRASHED = 'contract_trashed';
	public const SUBJECT_TRIAL = 'werkplus_trial';
	public const SUBJECT_WERKPLUS_END = 'werkplus_end';
	public const SUBJECT_DEADLINE = 'deadline_reminder';
	public const OBJECT_WERKPLUS_END = 'werkplus_end';

	public function __construct(
		private IURLGenerator $urlGenerator,
		private IFactory $l10nFactory,
		private ContractMapper $contractMapper,
		private IUserManager $userManager,
		private IDateTimeFormatter $dates,
		private IDateTimeZone $timeZones,
		private ITimeFactory $timeFactory,
		private EntitlementService $entitlement,
		private PermissionService $permissions,
	) {
	}

	public function getID(): string {
		return Application::APP_ID;
	}

	public function getName(): string {
		return 'Verträge';
	}

	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw new UnknownNotificationException();
		}

		try {
			return $this->prepareContractNotification($notification, $languageCode);
		} catch (UnknownNotificationException $e) {
			// Genuinely unknown subject — let NC handle it.
			throw $e;
		} catch (\InvalidArgumentException $e) {
			// Safety net: an NC INotification setter rejected a value while
			// building a known notification. The concrete #357 cause (a relative
			// icon URL) is fixed below with getAbsoluteURL(), so this should no
			// longer fire in normal operation; it stays to guard against any
			// other setter rejection on a future NC version. NC 34+ deprecates
			// letting \InvalidArgumentException escape prepare(), so convert it
			// and discard the undisplayable notification cleanly.
			throw new UnknownNotificationException();
		}
	}

	/**
	 * The contract a trash notification refers to, as long as it still lies in
	 * the trash from this very deletion (#438).
	 *
	 * Lazy cleanup instead of retracting: OCP offers no public way to withdraw
	 * a notification since NC 33. Once the contract is restored, deleted for
	 * good, or trashed again (by anyone), this notification is obsolete and
	 * AlreadyProcessedException makes Nextcloud drop it.
	 *
	 * @param array<string, mixed> $params
	 * @throws AlreadyProcessedException
	 */
	private function findStillTrashed(INotification $notification, array $params): Contract {
		try {
			$contract = $this->contractMapper->find((int)$notification->getObjectId());
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			throw new AlreadyProcessedException();
		}

		if (!$contract->isDeleted()
			|| $contract->getDeletedBy() !== ($params['deletedBy'] ?? null)
			|| $contract->getDeletedAt()?->format('c') !== ($params['deletedAt'] ?? null)) {
			throw new AlreadyProcessedException();
		}

		return $contract;
	}

	/**
	 * The contract a deadline reminder refers to, as long as the reminder is still true and its recipient may still see the contract.
	 *
	 * @param array<string, mixed> $params
	 * @throws AlreadyProcessedException
	 */
	private function findStillDue(INotification $notification, array $params): Contract {
		try {
			$contract = $this->contractMapper->find((int)$notification->getObjectId());
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			throw new AlreadyProcessedException();
		}

		$userId = $notification->getUser();
		$now = $this->timeFactory->getTime();
		$today = (new \DateTimeImmutable('@' . $now))->setTimezone($this->timeZones->getTimeZone($now, $userId))->format('Y-m-d');

		if ($contract->isDeleted()
			|| $contract->getArchived() === 1
			|| $contract->getStatus() === Contract::STATUS_ENDED
			|| ($params['kind'] ?? '') !== $this->currentKind($contract)
			|| (string)($params['deadline'] ?? '') < $today
			|| !$this->permissions->hasAccess($userId)
			|| !$this->permissions->canUserSeeContract($contract, $userId)) {
			throw new AlreadyProcessedException();
		}

		return $contract;
	}

	/** The wording the reminder would be sent with now, as ReminderService picks it. */
	private function currentKind(Contract $contract): string {
		return match (true) {
			$contract->getStatus() === Contract::STATUS_CANCELLED => 'cancelled',
			$contract->getContractType() === Contract::TYPE_AUTO_RENEWAL => 'cancellation',
			default => 'expiry',
		};
	}

	/**
	 * Build a known VertragsWerk notification. Any \InvalidArgumentException
	 * raised by an NC setter while building it (e.g. a value NC rejects on a
	 * given version) is caught and handled by prepare().
	 */
	private function prepareContractNotification(INotification $notification, string $languageCode): INotification {
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$params = $notification->getSubjectParameters();

		switch ($notification->getSubject()) {
			case self::SUBJECT_USER_DELETED:
				$notification->setParsedSubject(
					$l->t('Konto %1$s gelöscht: %2$d Verträge übertragen, %3$d brauchen eine Zuordnung', [
						$params['deletedUser'],
						(int)$params['reassigned'],
						(int)$params['needsAttention'],
					])
				);
				$notification->setParsedMessage(
					((int)$params['needsAttention']) > 0
						? $l->t('Die verbliebenen Verträge findest du über den Filter „Ohne aktiven Eigentümer".')
						: $l->t('Alle Verträge wurden übertragen, es ist nichts weiter zu tun.')
				);
				break;

			case self::SUBJECT_CONTRACT_TRASHED:
				$contract = $this->findStillTrashed($notification, $params);
				$deletedBy = (string)($params['deletedBy'] ?? '');
				$notification->setParsedSubject(
					$l->t('%1$s hat deinen Vertrag „%2$s“ in den Papierkorb gelegt', [
						$this->userManager->getDisplayName($deletedBy) ?? $deletedBy,
						$contract->getName(),
					])
				);
				$notification->setParsedMessage(
					$l->t('Du kannst ihn im Papierkorb wiederherstellen.')
				);
				break;

			case self::SUBJECT_DEADLINE:
				$contract = $this->findStillDue($notification, $params);
				$deadline = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)($params['deadline'] ?? ''), new \DateTimeZone('UTC'));
				if ($deadline === false) {
					throw new AlreadyProcessedException();
				}
				// A bare calendar day, formatted in UTC so no zone can move it.
				$day = $this->dates->formatDate($deadline->getTimestamp(), 'long', new \DateTimeZone('UTC'), $l);
				$notification->setParsedSubject(match ($params['kind'] ?? '') {
					'cancellation' => $l->t('Kündigungsfrist für „%1$s“ endet am %2$s', [$contract->getName(), $day]),
					'cancelled' => $l->t('Gekündigter Vertrag „%1$s“ läuft am %2$s aus', [$contract->getName(), $day]),
					default => $l->t('Vertrag „%1$s“ läuft am %2$s aus', [$contract->getName(), $day]),
				});
				if (($params['reminderType'] ?? '') === 'final') {
					$notification->setParsedMessage($l->t('Letzte Erinnerung vor Fristablauf.'));
				}
				break;

			case self::SUBJECT_TRIAL:
				$trialEnd = (int)($params['trialEnd'] ?? 0);
				$isEnd = ($params['stage'] ?? '') === TrialNoticeService::STAGE_END;
				if (!$this->isCurrentTrialNotice((string)($params['stage'] ?? ''), $trialEnd)) {
					throw new AlreadyProcessedException();
				}
				if ($isEnd) {
					$notification->setParsedSubject($l->t('Der WerkPlus-Testzeitraum ist beendet.'));
					$notification->setParsedMessage($l->t('VertragsWerk läuft im freien Umfang weiter, deine Daten bleiben erhalten.'));
				} else {
					// Zeitzone des Empfängers, sonst zeigt die Glocke beim Testende kurz vor Mitternacht den Vortag.
					$timeZone = $this->timeZones->getTimeZone($trialEnd, $notification->getUser());
					$notification->setParsedSubject($l->t('Der WerkPlus-Testzeitraum endet am %s.', [
						$this->dates->formatDate($trialEnd, 'long', $timeZone, $l),
					]));
					$notification->setParsedMessage($l->t('Danach läuft VertragsWerk im freien Umfang weiter, deine Daten bleiben erhalten.'));
				}
				$buy = $notification->createAction();
				$buy->setLabel('buy')
					->setParsedLabel($l->t('Jetzt kaufen'))
					->setLink(WerkPlusLinks::BUY, IAction::TYPE_WEB)
					->setPrimary(true);
				$notification->addParsedAction($buy);
				break;

			case self::SUBJECT_WERKPLUS_END:
				if ($this->entitlement->tier() === 'werkplus') {
					throw new AlreadyProcessedException();
				}
				$features = implode(', ', array_values(array_intersect_key(self::featureLabels($l), array_flip(EntitlementService::GATED_FLAGS))));
				$notification->setParsedSubject($l->t('WerkPlus ist für diese Nextcloud nicht mehr aktiv. %s sind jetzt aus, deine gespeicherten Daten bleiben erhalten.', [$features]));
				$renew = $notification->createAction();
				$renew->setLabel('renew')
					->setParsedLabel($l->t('WerkPlus verlängern'))
					->setLink(WerkPlusLinks::BUY, IAction::TYPE_WEB)
					->setPrimary(true);
				$notification->addParsedAction($renew);
				break;

			default:
				throw new UnknownNotificationException();
		}

		// #357: NC 34's setIcon() rejects anything that is not an absolute
		// http(s) URL, and imagePath() returns a relative path. Passing the raw
		// imagePath() throws InvalidValueException (⊂ \InvalidArgumentException),
		// which aborts prepare() before setLink() — the notification then loses
		// both its icon and its link (and NC 34 logs the throw on every cycle).
		// Wrap it in getAbsoluteURL() so the icon is a valid absolute URL.
		$notification->setIcon(
			$this->urlGenerator->getAbsoluteURL(
				$this->urlGenerator->imagePath(Application::APP_ID, 'app.svg')
			)
		);
		$notification->setLink(
			$this->urlGenerator->linkToRouteAbsolute('contractmanager.page.index')
		);

		return $notification;
	}

	/** @return array<string, string> literale t()-Aufrufe, damit die Extraktion die Texte findet */
	public static function featureLabels(IL10N $l): array {
		return [
			'vw_reports' => $l->t('Berichte'),
			'vw_mcp' => $l->t('KI-Zugriff über MCP'),
			'vw_group_responsible' => $l->t('Gruppen als Verantwortliche'),
			'vw_contract_access' => $l->t('Sichtbarkeit für weitere Personen und Gruppen'),
		];
	}

	// Nach Kauf, nächster Stufe oder neuem Testzeitraum ist die Erinnerung überholt.
	private function isCurrentTrialNotice(string $stage, int $trialEnd): bool {
		$now = $this->timeFactory->getTime();
		$trialEndsAt = $this->entitlement->trialEndsAt();
		return match ($stage) {
			TrialNoticeService::STAGE_7D => $trialEndsAt === $trialEnd && $now < $trialEnd - 86400,
			TrialNoticeService::STAGE_1D => $trialEndsAt === $trialEnd && $now < $trialEnd,
			TrialNoticeService::STAGE_END => !($this->entitlement->tier() === 'werkplus' && $trialEndsAt === null),
			default => false,
		};
	}
}
