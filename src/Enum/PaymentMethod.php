<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Enum;

/**
 * "PaymentMethod", Common.getPaymentForms.
 */
enum PaymentMethod: string
{
    case Cash = 'Cash';
    case NonCash = 'NonCash';
}
