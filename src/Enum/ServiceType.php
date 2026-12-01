<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Enum;

/**
 * Delivery technology ("ServiceType"), Common.getServiceTypes.
 */
enum ServiceType: string
{
    case DoorsDoors = 'DoorsDoors';
    case DoorsWarehouse = 'DoorsWarehouse';
    case WarehouseWarehouse = 'WarehouseWarehouse';
    case WarehouseDoors = 'WarehouseDoors';
    case WarehousePostomat = 'WarehousePostomat';
    case DoorsPostomat = 'DoorsPostomat';
}
