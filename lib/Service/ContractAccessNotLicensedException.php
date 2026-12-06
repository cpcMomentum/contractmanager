<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

use Exception;

/** A new access entry was attempted without the WerkPlus flag vw_contract_access. */
class ContractAccessNotLicensedException extends Exception {
}
