<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Model;

use Yu\NovaPoshtaApi\Enum\TrackingStatusCode;

/**
 * TrackingDocument.getStatusDocuments row.
 *
 * @property string|null $Number
 * @property string|null $StatusCode
 * @property string|null $Status
 * @property string|null $ScheduledDeliveryDate
 * @property string|null $ActualDeliveryDate
 * @property string|null $RecipientDateTime
 * @property string|null $WarehouseRecipient
 * @property string|null $WarehouseRecipientRef
 * @property mixed       $DocumentCost
 * @property mixed       $AfterpaymentOnGoodsCost
 */
class TrackingStatus extends Parameters
{
    /**
     * Null for codes this library does not know yet.
     *
     * @return TrackingStatusCode|null
     */
    public function getCode(): ?TrackingStatusCode
    {
        return TrackingStatusCode::fromApi($this['StatusCode']);
    }

    /**
     * Unknown codes are never final, so polling continues.
     *
     * @return bool
     */
    public function isFinal(): bool
    {
        return $this->getCode()?->isFinal() ?? false;
    }
}
