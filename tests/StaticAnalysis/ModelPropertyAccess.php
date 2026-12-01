<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\StaticAnalysis;

use Yu\NovaPoshtaApi\Model\InternetDocument;
use Yu\NovaPoshtaApi\Model\Warehouse;

/**
 * Not run by PHPUnit: PHPStan analyses it to keep @property access on models valid.
 */
final class ModelPropertyAccess
{
    public function read(Warehouse $warehouse): ?string
    {
        return $warehouse->CityRef;
    }

    public function write(InternetDocument $document): void
    {
        $document->Description = 'Parcel';
        unset($document->Description);
    }

    public function check(Warehouse $warehouse): bool
    {
        return isset($warehouse->Ref);
    }
}
