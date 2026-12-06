<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContractManager\Mcp;

use OCA\ContractManager\Db\Contract;
use OCA\ContractManager\Mcp\Core\DateArgument;
use OCA\ContractManager\Service\CategoryService;
use OCA\ContractManager\Service\ContractService;
use OCA\ContractManager\Service\NotFoundException;
use OCA\ContractManager\Service\SettingsService;
use OCA\ContractManager\Service\ValidationException;
use OCP\IUserManager;

/** Übersetzt Werkzeug-Argumente in die Felder des ContractService und schreibt nur über ihn. */
class ContractWriter {

	private const PERIOD = '/^(\d+)\s+(day|days|week|weeks|month|months|year|years)$/i';
	/** Wie die Spalte DECIMAL(10,2) und die Obergrenze im Formular. */
	private const COST = '/^(?!-0+(\.0{1,2})?$)-?\d{1,8}(\.\d{1,2})?$/';

	/** Argument => Feld im ContractService; ein leerer String leert ein optionales Feld. */
	private const FIELDS = [
		'name' => 'name',
		'vendor' => 'vendor',
		'start_date' => 'startDate',
		'end_date' => 'endDate',
		'contract_type' => 'contractType',
		'cancellation_period' => 'cancellationPeriod',
		'cancellation_deadline_type' => 'cancellationDeadlineType',
		'renewal_period' => 'renewalPeriod',
		'category_id' => 'categoryId',
		'cost' => 'cost',
		'currency' => 'currency',
		'cost_interval' => 'costInterval',
		'amount_type' => 'amountType',
		'reminder_enabled' => 'reminderEnabled',
		'reminder_days' => 'reminderDays',
		'notes' => 'notes',
		'responsible_user' => 'responsibleUser',
		'custom_field_1' => 'customField1',
		'custom_field_2' => 'customField2',
		'custom_field_3' => 'customField3',
		'cancelled_on' => 'cancelledOn',
		'cancelled_to' => 'cancelledTo',
	];

	public function __construct(
		private ContractService $contracts,
		private CategoryService $categories,
		private IUserManager $users,
		private SettingsService $settings,
	) {
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public static function schemaProperties(): array {
		$text = static fn (int $max, string $description): array => ['type' => 'string', 'maxLength' => $max, 'description' => $description];

		return [
			'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500, 'description' => 'Contract name, e.g. "Mobile phone Anna".'],
			'vendor' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500, 'description' => 'Contract partner, e.g. "Telekom".'],
			'start_date' => $text(10, 'Start date, YYYY-MM-DD.'),
			'end_date' => $text(10, 'End of the current term, YYYY-MM-DD; "" for none. Needed for reminders and deadlines.'),
			'contract_type' => ['type' => 'string', 'enum' => [Contract::TYPE_FIXED, Contract::TYPE_AUTO_RENEWAL], 'description' => '"fixed" ends at end_date, "auto_renewal" renews by renewal_period unless cancelled.'],
			'cancellation_period' => $text(30, 'Notice period before end_date, e.g. "3 months"; "" for none.'),
			'cancellation_deadline_type' => ['type' => 'string', 'enum' => [Contract::DEADLINE_TYPE_NORMAL, Contract::DEADLINE_TYPE_MONTH_END], 'description' => '"month_end" moves the cancellation deadline to the end of its month.'],
			'renewal_period' => $text(30, 'How long an auto_renewal contract renews for, e.g. "12 months"; "" for none.'),
			'category_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Category id from list_categories; 0 for none.'],
			'cost' => $text(20, 'Amount per cost_interval as a decimal number with a dot, e.g. "39.99"; a negative amount is income the contract brings in, e.g. "-850.00" for rent received; "" for none.'),
			'currency' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 3, 'description' => 'ISO currency code, default EUR.'],
			'cost_interval' => ['type' => 'string', 'enum' => ['', Contract::INTERVAL_WEEKLY, Contract::INTERVAL_MONTHLY, Contract::INTERVAL_QUARTERLY, Contract::INTERVAL_SEMI_ANNUAL, Contract::INTERVAL_YEARLY, Contract::INTERVAL_ONE_TIME], 'description' => 'How often cost is paid; "" for none.'],
			'amount_type' => ['type' => 'string', 'enum' => [Contract::AMOUNT_TYPE_NETTO, Contract::AMOUNT_TYPE_BRUTTO], 'description' => 'Whether cost is net or gross.'],
			'reminder_enabled' => ['type' => 'boolean', 'description' => 'Send reminders before the cancellation deadline (needs end_date).'],
			'reminder_days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 365, 'description' => 'Days before the deadline for the first reminder; 0 uses the instance default.'],
			'notes' => $text(5000, 'Free-text notes; "" clears them.'),
			'responsible_user' => $text(64, 'Nextcloud user id of the responsible person; "" for none: an empty value clears only the person and keeps a group stored in the web UI. They also see the contract if it is private. A non-empty value replaces a group set in the web UI.'),
			'custom_field_1' => $text(500, 'Custom field 1, see the labels in get_contract.'),
			'custom_field_2' => $text(500, 'Custom field 2, see the labels in get_contract.'),
			'custom_field_3' => $text(500, 'Custom field 3, see the labels in get_contract.'),
		];
	}

	/**
	 * @return array<string, mixed> die Felder eines neuen Vertrags vor den Argumenten
	 */
	public static function defaults(): array {
		return [
			'name' => '', 'vendor' => '', 'startDate' => '', 'endDate' => null,
			'contractType' => Contract::TYPE_FIXED, 'cancellationPeriod' => null,
			'cancellationDeadlineType' => Contract::DEADLINE_TYPE_NORMAL, 'renewalPeriod' => null,
			'categoryId' => null, 'cost' => null, 'currency' => 'EUR', 'costInterval' => null,
			'amountType' => Contract::AMOUNT_TYPE_NETTO, 'reminderEnabled' => true, 'reminderDays' => null,
			'notes' => null, 'responsibleUser' => null, 'responsibleGroup' => null, 'customField1' => null, 'customField2' => null,
			'customField3' => null, 'cancelledOn' => null, 'cancelledTo' => null,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function fieldsOf(Contract $contract): array {
		return [
			'name' => $contract->getName(),
			'vendor' => $contract->getVendor(),
			'startDate' => ContractPresenter::date($contract->getStartDate()) ?? '',
			'endDate' => ContractPresenter::date($contract->getEndDate()),
			'contractType' => $contract->getContractType(),
			'cancellationPeriod' => $contract->getCancellationPeriod() ?: null,
			'cancellationDeadlineType' => $contract->getCancellationDeadlineType(),
			'renewalPeriod' => $contract->getRenewalPeriod(),
			'categoryId' => $contract->getCategoryId(),
			'cost' => $contract->getCost(),
			'currency' => $contract->getCurrency(),
			'costInterval' => $contract->getCostInterval(),
			'amountType' => $contract->getAmountType(),
			'reminderEnabled' => (bool)$contract->getReminderEnabled(),
			'reminderDays' => $contract->getReminderDays(),
			'notes' => $contract->getNotes(),
			'responsibleUser' => $contract->getResponsibleUser(),
			'responsibleGroup' => $contract->getResponsibleGroup(),
			'customField1' => $contract->getCustomField1(),
			'customField2' => $contract->getCustomField2(),
			'customField3' => $contract->getCustomField3(),
			'cancelledOn' => ContractPresenter::date($contract->getCancelledOn()),
			'cancelledTo' => ContractPresenter::date($contract->getCancelledTo()),
			'status' => $contract->getStatus(),
			'isPrivate' => (bool)$contract->getIsPrivate(),
			'vendorContactUid' => $contract->getVendorContactUid(),
			'contractFolder' => $contract->getContractFolder(),
			'mainDocument' => $contract->getMainDocument(),
		];
	}

	/**
	 * @param array<string, mixed> $fields
	 * @param array<string, mixed> $arguments
	 * @return array{0: array<string, mixed>, 1: list<string>} Felder mit den Argumenten, und Fehler für das Modell
	 */
	public function apply(array $fields, array $arguments): array {
		$errors = [];
		foreach (self::FIELDS as $argument => $field) {
			if (!array_key_exists($argument, $arguments)) {
				continue;
			}
			$value = $arguments[$argument];
			if ($value === '' && !in_array($argument, ['name', 'vendor', 'start_date'], true)) {
				$value = null;
			}
			$fields[$field] = match ($argument) {
				'category_id', 'reminder_days' => $value === 0 ? null : $value,
				'currency' => is_string($value) ? strtoupper($value) : $value,
				'cancellation_period', 'renewal_period' => is_string($value) ? trim($value) : $value,
				default => $value,
			};
		}

		// Nur übergebene Werte prüfen: gespeicherte Altwerte aus Import oder KI-Auslesen darf das Modell nicht reparieren müssen.
		$passed = static fn (string $argument): bool => array_key_exists($argument, $arguments) && $arguments[$argument] !== '';
		// Eine Person ersetzt die Gruppe; eine Gruppe lässt sich hier nie setzen.
		if ($passed('responsible_user')) {
			$fields['responsibleGroup'] = null;
		}

		foreach (['start_date' => 'startDate', 'end_date' => 'endDate', 'cancelled_on' => 'cancelledOn', 'cancelled_to' => 'cancelledTo'] as $argument => $field) {
			if ($passed($argument) && !self::isDate($fields[$field])) {
				$errors[] = $argument . ' must be a date in the form YYYY-MM-DD.';
			}
		}
		foreach (['cancellation_period' => 'cancellationPeriod', 'renewal_period' => 'renewalPeriod'] as $argument => $field) {
			if ($passed($argument) && preg_match(self::PERIOD, (string)$fields[$field]) !== 1) {
				$errors[] = $argument . ' must look like "3 months", "14 days", "2 weeks" or "1 year".';
			}
		}
		if ($passed('cost') && preg_match(self::COST, (string)$fields['cost']) !== 1) {
			$errors[] = 'cost must be a decimal number with a dot and at most two decimals, up to 99999999.99, e.g. "39.99" or "-850.00" for income.';
		}
		if ($passed('currency') && preg_match('/^[A-Z]{3}$/', (string)$fields['currency']) !== 1) {
			$errors[] = 'currency must be a three-letter code such as EUR.';
		}
		if ($passed('category_id') && $fields['categoryId'] !== null && !$this->categoryExists($fields['categoryId'])) {
			$errors[] = 'category_id does not exist; see list_categories.';
		}
		if ($passed('responsible_user') && !$this->users->userExists((string)$fields['responsibleUser'])) {
			$errors[] = 'responsible_user is not a Nextcloud user id.';
		}
		for ($i = 1; $i <= 3; $i++) {
			if (array_key_exists('custom_field_' . $i, $arguments) && !$this->settings->getCustomFieldEnabled($i)) {
				$errors[] = 'custom_field_' . $i . ' is switched off in VertragsWerk.';
			}
		}

		return [$fields, $errors];
	}

	/**
	 * @param array<string, mixed> $fields
	 * @throws ValidationException
	 */
	public function create(string $userId, array $fields, bool $private): Contract {
		$this->contracts->validate($fields);

		return $this->contracts->create(
			$fields['name'], $fields['vendor'], $fields['startDate'], $fields['endDate'], $fields['contractType'], $userId,
			$fields['cancellationPeriod'], $fields['categoryId'], $fields['renewalPeriod'], $fields['cost'], $fields['currency'],
			$fields['costInterval'], null, null, $fields['reminderEnabled'], $fields['reminderDays'], $fields['notes'], $private,
			$fields['customField1'], $fields['customField2'], $fields['customField3'], $fields['amountType'],
			$fields['cancelledOn'], $fields['cancelledTo'], $fields['responsibleUser'], $fields['cancellationDeadlineType'], null,
			$fields['responsibleGroup'],
		);
	}

	// Sichtbarkeit (null), Ordner, Dokument und Adressbuch-Verknüpfung bleiben, wie sie sind.
	/** @param array<string, mixed> $fields */
	public function update(int $id, array $fields): Contract {
		$this->contracts->validate($fields);

		return $this->contracts->update(
			$id, $fields['name'], $fields['vendor'], $fields['startDate'], $fields['endDate'], $fields['contractType'],
			$fields['cancellationPeriod'], $fields['categoryId'], null, $fields['renewalPeriod'], $fields['cost'],
			$fields['currency'], $fields['costInterval'], $fields['contractFolder'], $fields['mainDocument'],
			$fields['reminderEnabled'], $fields['reminderDays'], $fields['notes'], null,
			$fields['customField1'], $fields['customField2'], $fields['customField3'], $fields['amountType'],
			$fields['cancelledOn'], $fields['cancelledTo'], $fields['responsibleUser'], $fields['cancellationDeadlineType'],
			$fields['vendorContactUid'], $fields['responsibleGroup'],
		);
	}

	/**
	 * @param array<string, string> $errors ValidationException::getErrors()
	 */
	public static function describe(array $errors): string {
		$parts = [];
		foreach ($errors as $field => $message) {
			$parts[] = strtolower((string)preg_replace('/([A-Z])/', '_$1', (string)$field)) . ': ' . $message;
		}

		return 'The contract was not saved. ' . implode(' ', $parts);
	}

	private function categoryExists(int $id): bool {
		try {
			$this->categories->find($id);
		} catch (NotFoundException) {
			return false;
		}

		return true;
	}

	private static function isDate(mixed $value): bool {
		return is_string($value) && DateArgument::parse($value, DateArgument::DATE, new \DateTimeZone('UTC')) !== null;
	}
}
