<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Enum;

/**
 * AddressGeneral.getWarehouses "CategoryOfWarehouse".
 */
enum WarehouseCategory: string
{
    case Branch = 'Branch';
    case Postomat = 'Postomat';
    case DropOff = 'DropOff';
    case Fulfillment = 'Fulfillment';
    // pickup points in partner shops, the most common category after parcel lockers
    case Store = 'Store';
}
