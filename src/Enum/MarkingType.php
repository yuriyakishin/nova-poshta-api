<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Enum;

/**
 * Label format, as keys of getCounterpartyOptions "PrintMarkingAllowedTypes".
 */
enum MarkingType: string
{
    case M70x100 = 'm70x100';
    case M70x100A4 = 'm70x100A4';
    case M85x85A4 = 'm85x85A4';
    case M100x100 = 'm100x100';
    case M100x130 = 'm100x130';
}
