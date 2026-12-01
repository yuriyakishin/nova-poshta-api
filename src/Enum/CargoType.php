<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Enum;

/**
 * "CargoType", Common.getCargoTypes.
 */
enum CargoType: string
{
    case Cargo = 'Cargo';
    case Documents = 'Documents';
    case TiresWheels = 'TiresWheels';
    case Pallet = 'Pallet';
    case Parcel = 'Parcel';
}
