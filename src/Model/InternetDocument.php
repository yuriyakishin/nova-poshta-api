<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Model;

/**
 * Waybill (ТТН): request for InternetDocument.save, and its result.
 * Values may be enums, nested Parameters or dates; they are encoded on send.
 *
 * Request fields:
 * @property mixed $PayerType       PayerType
 * @property mixed $PaymentMethod   PaymentMethod
 * @property mixed $DateTime        send date, \DateTimeInterface or "d.m.Y"
 * @property mixed $CargoType       CargoType
 * @property mixed $ServiceType     ServiceType
 * @property mixed $Weight
 * @property mixed $SeatsAmount
 * @property mixed $Description
 * @property mixed $Cost            declared cost, UAH
 * @property mixed $CitySender
 * @property mixed $Sender
 * @property mixed $SenderAddress
 * @property mixed $ContactSender
 * @property mixed $SendersPhone
 * @property mixed $Recipient        Ref from CounterpartyApi::saveRecipient()
 * @property mixed $ContactRecipient Recipient::getContactPersonRef()
 * @property mixed $CityRecipient
 * @property mixed $RecipientAddress point Ref, or Ref from AddressApi::save() for door delivery
 * @property mixed $RecipientsPhone
 * @property mixed $OptionsSeat           list of seats with volumetricWidth/Length/Height/weight
 * @property mixed $BackwardDeliveryData  cash on delivery
 * @property mixed $AfterpaymentOnGoodsCost  payment control amount
 *
 * Result fields:
 * @property string|null $Ref
 * @property string|null $IntDocNumber
 * @property mixed       $CostOnSite
 * @property string|null $EstimatedDeliveryDate
 * @property string|null $TypeDocument
 */
class InternetDocument extends Parameters
{
}
