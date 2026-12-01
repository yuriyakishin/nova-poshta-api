<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Enum;

/**
 * TrackingDocument.getStatusDocuments "StatusCode". See docs/tracking-statuses.md.
 */
enum TrackingStatusCode: int
{
    case Created = 1;
    case Deleted = 2;
    case NotFound = 3;
    case InSenderCity = 4;
    case InSenderCityLocal = 41;
    case OnTheWayToCity = 5;
    case InRecipientCity = 6;
    case ArrivedAtWarehouse = 7;
    case ArrivedAtPostomat = 8;
    case Received = 9;
    case ReceivedMoneyTransferPending = 10;
    case ReceivedMoneyTransferPaid = 11;
    case BeingPacked = 12;
    case OnTheWayToUkraine = 15;
    case OnTheWayToRecipient = 101;
    case RefusedReturnOrdered = 102;
    case Refused = 103;
    case AddressChanged = 104;
    case StorageStopped = 105;
    case ReceivedReturnCreated = 106;
    case MovedFromPickupPoint = 107;
    case DeliveryFailed = 111;
    case DeliveryRescheduled = 112;
    case Destroyed = 124;

    /**
     * Parses the raw API value ("9", 9, null); unknown codes give null.
     *
     * @param mixed $value
     * @return self|null
     */
    public static function fromApi(mixed $value): ?self
    {
        if (is_int($value)) {
            return self::tryFrom($value);
        }
        if (is_string($value) && ctype_digit(trim($value))) {
            return self::tryFrom((int)trim($value));
        }

        return null;
    }

    /**
     * Whether the recipient has received the parcel.
     *
     * @return bool
     */
    public function isDelivered(): bool
    {
        return match ($this) {
            self::Received,
            self::ReceivedMoneyTransferPending,
            self::ReceivedMoneyTransferPaid,
            self::ReceivedReturnCreated => true,
            default => false,
        };
    }

    /**
     * Refused or storage period ended: goes back to the sender.
     *
     * @return bool
     */
    public function isReturned(): bool
    {
        return match ($this) {
            self::RefusedReturnOrdered, self::Refused, self::StorageStopped => true,
            default => false,
        };
    }

    /**
     * Whether the parcel is lost.
     *
     * @return bool
     */
    public function isLost(): bool
    {
        return $this === self::Destroyed;
    }

    /**
     * No further status changes expected: stop polling.
     * NotFound (3) is not final: a fresh waybill may not be visible yet.
     *
     * @return bool
     */
    public function isFinal(): bool
    {
        return $this->isDelivered() || $this->isReturned() || $this->isLost() || $this === self::Deleted;
    }
}
