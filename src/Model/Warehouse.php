<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Model;

/**
 * AddressGeneral.getWarehouses row: branch, postomat, drop-off or fulfillment point.
 *
 * @property string|null $Ref
 * @property string|null $CityRef
 * @property string|null $Number
 * @property string|null $Phone
 * @property string|null $Description
 * @property string|null $DescriptionRu
 * @property string|null $ShortAddress
 * @property string|null $ShortAddressRu
 * @property string|null $TypeOfWarehouse
 * @property string|null $CategoryOfWarehouse  see WarehouseCategory
 * @property string|null $PostMachineType      e.g. FullDayService, ForResidentsOfEntrance
 * @property string|null $WarehouseStatus      e.g. Working
 * @property string|null $DenyToSelect         "1" = waybill to this point is not allowed
 * @property string|null $PostalCodeUA
 * @property string|null $TotalMaxWeightAllowed  kg, null = no limit
 * @property string|null $PlaceMaxWeightAllowed  kg, null = no limit
 * @property string|null $MaxDeclaredCost        UAH, null = no limit
 * @property array{Width: int|null, Height: int|null, Length: int|null}|null $ReceivingLimitationsOnDimensions cm
 * @property array{Width: int|null, Height: int|null, Length: int|null}|null $SendingLimitationsOnDimensions cm
 * @property array<string, string>|null $Schedule
 * @property float|null  $Latitude
 * @property float|null  $Longitude
 * @property string|null $PaymentAccess
 * @property string|null $CanGetMoneyTransfer
 */
class Warehouse extends Parameters
{
    public const STATUS_WORKING = 'Working';
    public const POST_MACHINE_FOR_RESIDENTS = 'ForResidentsOfEntrance';

    /**
     * A waybill can be created to this point.
     *
     * @return bool
     */
    public function isSelectable(): bool
    {
        return $this['WarehouseStatus'] === self::STATUS_WORKING && !self::flag($this['DenyToSelect']);
    }

    /**
     * Postomat inside a residential building: only residents can reach it.
     *
     * @return bool
     */
    public function isForResidentsOnly(): bool
    {
        return $this['PostMachineType'] === self::POST_MACHINE_FOR_RESIDENTS;
    }

    /**
     * The API sometimes drops the leading zero ("4114" instead of "04114").
     *
     * @return string|null
     */
    public function getPostalCode(): ?string
    {
        $code = $this['PostalCodeUA'];
        if ($code === null || $code === '') {
            return null;
        }
        $code = trim((string)$code);

        return ctype_digit($code) ? str_pad($code, 5, '0', STR_PAD_LEFT) : $code;
    }

    /**
     * Max weight in kg: the total limit, or the per-place limit if no total; null = no limit.
     *
     * @return float|null
     */
    public function getMaxWeight(): ?float
    {
        foreach (['TotalMaxWeightAllowed', 'PlaceMaxWeightAllowed'] as $field) {
            $value = $this[$field];
            if (is_numeric($value) && (float)$value > 0) {
                return (float)$value;
            }
        }

        return null;
    }

    /**
     * Convert an API flag ("1", 1, true) to bool.
     *
     * @param mixed $value
     * @return bool
     */
    private static function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }
}
