<?php

declare(strict_types=1);

namespace OCA\ContractManager\Service;

use Exception;

/** A new group assignment was attempted without the WerkPlus flag vw_group_responsible. */
class GroupResponsibleNotLicensedException extends Exception {
}
