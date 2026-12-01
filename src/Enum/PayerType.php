<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Enum;

/**
 * Who pays for delivery ("PayerType"), Common.getTypesOfPayers.
 */
enum PayerType: string
{
    case Sender = 'Sender';
    case Recipient = 'Recipient';
    case ThirdPerson = 'ThirdPerson';
}
