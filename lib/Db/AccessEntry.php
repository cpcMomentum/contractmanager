<?php

declare(strict_types=1);

namespace OCA\ContractManager\Db;

use OCP\AppFramework\Db\Entity;

/**
 * A person or group who may additionally see one restricted contract.
 *
 * @method int getContractId()
 * @method void setContractId(int $contractId)
 * @method string getParticipant()
 * @method void setParticipant(string $participant)
 * @method int getType()
 * @method void setType(int $type)
 */
class AccessEntry extends Entity {

	public const TYPE_USER = 0;
	public const TYPE_GROUP = 1;

	protected int $contractId = 0;
	protected string $participant = '';
	protected int $type = self::TYPE_USER;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('contractId', 'integer');
		$this->addType('type', 'integer');
	}
}
