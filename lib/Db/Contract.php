<?php

declare(strict_types=1);

namespace OCA\ContractManager\Db;

use DateTime;
use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * @method int getId()
 * @method void setId(int $id)
 * @method string getName()
 * @method void setName(string $name)
 * @method string getVendor()
 * @method void setVendor(string $vendor)
 * @method string|null getVendorContactUid()
 * @method void setVendorContactUid(?string $vendorContactUid)
 * @method string getStatus()
 * @method void setStatus(string $status)
 * @method int|null getCategoryId()
 * @method void setCategoryId(?int $categoryId)
 * @method DateTime getStartDate()
 * @method void setStartDate(DateTime $startDate)
 * @method DateTime getEndDate()
 * @method void setEndDate(DateTime $endDate)
 * @method DateTime|null getCancelledOn()
 * @method DateTime|null getCancelledTo()
 * @method string|null getCancellationPeriod()
 * @method void setCancellationPeriod(?string $cancellationPeriod)
 * @method string getContractType()
 * @method void setContractType(string $contractType)
 * @method string|null getRenewalPeriod()
 * @method void setRenewalPeriod(?string $renewalPeriod)
 * @method string getCancellationDeadlineType()
 * @method void setCancellationDeadlineType(string $cancellationDeadlineType)
 * @method string|null getCost()
 * @method void setCost(?string $cost)
 * @method string|null getCurrency()
 * @method void setCurrency(?string $currency)
 * @method string|null getCostInterval()
 * @method void setCostInterval(?string $costInterval)
 * @method string|null getContractFolder()
 * @method void setContractFolder(?string $contractFolder)
 * @method string|null getMainDocument()
 * @method void setMainDocument(?string $mainDocument)
 * @method int getReminderEnabled()
 * @method void setReminderEnabled(int $reminderEnabled)
 * @method int|null getReminderDays()
 * @method void setReminderDays(?int $reminderDays)
 * @method string|null getNotes()
 * @method void setNotes(?string $notes)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $createdBy)
 * @method string|null getDeletedBy()
 * @method string|null getResponsibleUser()
 * @method void setResponsibleUser(?string $responsibleUser)
 * @method string|null getResponsibleGroup()
 * @method void setResponsibleGroup(?string $responsibleGroup)
 * @method DateTime getCreatedAt()
 * @method void setCreatedAt(DateTime $createdAt)
 * @method DateTime getUpdatedAt()
 * @method void setUpdatedAt(DateTime $updatedAt)
 * @method string|null getCustomField1()
 * @method void setCustomField1(?string $customField1)
 * @method string|null getCustomField2()
 * @method void setCustomField2(?string $customField2)
 * @method string|null getCustomField3()
 * @method void setCustomField3(?string $customField3)
 * @method int getArchived()
 * @method int getIsPrivate()
 * @method DateTime|null getDeletedAt()
 * @method string getAmountType()
 * @method void setAmountType(string $amountType)
 */
class Contract extends Entity implements JsonSerializable {

    public const STATUS_ACTIVE = 'active';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_ENDED = 'ended';

    public const TYPE_FIXED = 'fixed';
    public const TYPE_AUTO_RENEWAL = 'auto_renewal';

    public const DEADLINE_TYPE_NORMAL = 'normal';
    public const DEADLINE_TYPE_MONTH_END = 'month_end';

    public const AMOUNT_TYPE_NETTO = 'netto';
    public const AMOUNT_TYPE_BRUTTO = 'brutto';

    public const INTERVAL_WEEKLY = 'weekly';
    public const INTERVAL_MONTHLY = 'monthly';
    public const INTERVAL_QUARTERLY = 'quarterly';
    public const INTERVAL_SEMI_ANNUAL = 'semi_annual';
    public const INTERVAL_YEARLY = 'yearly';
    public const INTERVAL_ONE_TIME = 'one_time';

    protected string $name = '';
    protected string $vendor = '';
    protected ?string $vendorContactUid = null;
    protected string $status = self::STATUS_ACTIVE;
    protected ?int $categoryId = null;
    protected ?DateTime $startDate = null;
    protected ?DateTime $endDate = null;
    protected ?DateTime $cancelledOn = null;
    protected ?DateTime $cancelledTo = null;
    protected ?string $cancellationPeriod = null;
    protected string $contractType = self::TYPE_FIXED;
    protected ?string $renewalPeriod = null;
    protected string $cancellationDeadlineType = self::DEADLINE_TYPE_NORMAL;
    protected ?string $cost = null;
    protected ?string $currency = 'EUR';
    protected ?string $costInterval = null;
    protected ?string $contractFolder = null;
    protected ?string $mainDocument = null;
    protected int $reminderEnabled = 1;
    protected ?int $reminderDays = null;
    protected ?string $notes = null;
    protected ?string $customField1 = null;
    protected ?string $customField2 = null;
    protected ?string $customField3 = null;
    protected string $amountType = self::AMOUNT_TYPE_NETTO;
    protected int $archived = 0;
    protected int $isPrivate = 0;
    protected ?DateTime $deletedAt = null;
    protected ?string $deletedBy = null;
    protected string $createdBy = '';
    protected ?string $responsibleUser = null;
    protected ?string $responsibleGroup = null;
    protected ?DateTime $createdAt = null;
    protected ?DateTime $updatedAt = null;
    // Leading underscore keeps Entity from treating it as a column.
    private ?string $_responsibleGroupName = null;
    /** @var list<array{type: string, id: string, displayName: string}>|null */
    private ?array $_access = null;

    public function __construct() {
        $this->addType('id', 'integer');
        $this->addType('categoryId', 'integer');
        $this->addType('startDate', 'datetime');
        $this->addType('endDate', 'datetime');
        $this->addType('cancelledOn', 'datetime');
        $this->addType('cancelledTo', 'datetime');
        $this->addType('reminderEnabled', 'integer');
        $this->addType('reminderDays', 'integer');
        $this->addType('createdAt', 'datetime');
        $this->addType('updatedAt', 'datetime');
        $this->addType('archived', 'integer');
        $this->addType('isPrivate', 'integer');
        $this->addType('deletedAt', 'datetime');
    }

    /**
     * Custom setter for archived to handle bool/int conversion
     */
    public function setArchived(bool|int $archived): void {
        $value = is_bool($archived) ? ($archived ? 1 : 0) : $archived;
        $this->archived = $value;
        $this->markFieldUpdated('archived');
    }

    /**
     * Custom setter for isPrivate to handle bool/int conversion
     */
    public function setIsPrivate(bool|int $isPrivate): void {
        $value = is_bool($isPrivate) ? ($isPrivate ? 1 : 0) : $isPrivate;
        $this->isPrivate = $value;
        $this->markFieldUpdated('isPrivate');
    }

    /**
     * Custom setter for cancelledOn (nullable)
     */
    public function setCancelledOn(?DateTime $cancelledOn): void {
        $this->cancelledOn = $cancelledOn;
        $this->markFieldUpdated('cancelledOn');
    }

    /**
     * Custom setter for cancelledTo (nullable)
     */
    public function setCancelledTo(?DateTime $cancelledTo): void {
        $this->cancelledTo = $cancelledTo;
        $this->markFieldUpdated('cancelledTo');
    }

    /**
     * Custom setter for deletedAt
     */
    public function setDeletedAt(?DateTime $deletedAt): void {
        $this->deletedAt = $deletedAt;
        $this->markFieldUpdated('deletedAt');
    }

    /**
     * Custom setter for deletedBy (#438): who moved the contract to the trash.
     * NULL when it is not in the trash, or when it was trashed before the
     * column existed.
     */
    public function setDeletedBy(?string $deletedBy): void {
        $this->deletedBy = $deletedBy;
        $this->markFieldUpdated('deletedBy');
    }

    /** Single-person owner; group members come from ResponsibilityService, never from here. */
    public function getEffectiveOwner(): string {
        $responsible = $this->responsibleUser;
        return ($responsible !== null && $responsible !== '') ? $responsible : $this->createdBy;
    }

    /**
     * Check if contract is in trash
     */
    public function isDeleted(): bool {
        return $this->deletedAt !== null;
    }

    /**
     * Force every column to be written on the next insert().
     *
     * Entity::setter short-circuits when a value equals the current one
     * ($args[0] === $this->$name), so a field left at its PHP default is not
     * marked dirty and QBMapper::insert would omit it, falling back to the DB
     * column default. For user-migration import we persist a fully-populated
     * entity wholesale and want the exact imported values (including nulls in
     * columns that have a non-null DB default, e.g. currency), so we mark all
     * data fields dirty explicitly.
     */
    public function markAllFieldsUpdated(): void {
        foreach (array_keys(get_object_vars($this)) as $field) {
            // Skip Entity's internal bookkeeping (_updatedFields, _fieldTypes)
            // and the primary key: marking "id" dirty makes QBMapper::insert()
            // emit an explicit "id = NULL", which fails the NOT NULL/default
            // sequence constraint on PostgreSQL instead of auto-assigning.
            if (str_starts_with($field, '_') || $field === 'id') {
                continue;
            }
            $this->markFieldUpdated($field);
        }
    }

    public function setResponsibleGroupName(?string $name): void {
        $this->_responsibleGroupName = $name;
    }

    /** @param list<array{type: string, id: string, displayName: string}>|null $access */
    public function setAccess(?array $access): void {
        $this->_access = $access;
    }

    public function jsonSerialize(): array {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'vendor' => $this->vendor,
            'vendorContactUid' => $this->vendorContactUid,
            'status' => $this->status,
            'categoryId' => $this->categoryId,
            'startDate' => $this->startDate?->format('Y-m-d'),
            'endDate' => $this->endDate?->format('Y-m-d'),
            'cancelledOn' => $this->cancelledOn?->format('Y-m-d'),
            'cancelledTo' => $this->cancelledTo?->format('Y-m-d'),
            'cancellationPeriod' => $this->cancellationPeriod,
            'contractType' => $this->contractType,
            'renewalPeriod' => $this->renewalPeriod,
            'cancellationDeadlineType' => $this->cancellationDeadlineType,
            'cost' => $this->cost,
            'amountType' => $this->amountType,
            'currency' => $this->currency,
            'costInterval' => $this->costInterval,
            'contractFolder' => $this->contractFolder,
            'mainDocument' => $this->mainDocument,
            'reminderEnabled' => (bool) $this->reminderEnabled,
            'reminderDays' => $this->reminderDays,
            'notes' => $this->notes,
            'customField1' => $this->customField1,
            'customField2' => $this->customField2,
            'customField3' => $this->customField3,
            'archived' => (bool) $this->archived,
            'isPrivate' => (bool) $this->isPrivate,
            'deletedAt' => $this->deletedAt?->format('c'),
            'deletedBy' => $this->deletedBy,
            'createdBy' => $this->createdBy,
            'responsibleUser' => $this->responsibleUser,
            'responsibleGroup' => $this->responsibleGroup,
            'responsibleGroupName' => $this->_responsibleGroupName,
            'access' => $this->_access,
            'createdAt' => $this->createdAt?->format('c'),
            'updatedAt' => $this->updatedAt?->format('c'),
        ];
    }
}
