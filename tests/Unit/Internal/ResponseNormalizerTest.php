<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit\Internal;

use PHPUnit\Framework\TestCase;
use Yu\NovaPoshtaApi\Internal\ResponseNormalizer;

final class ResponseNormalizerTest extends TestCase
{
    public function testRules(): void
    {
        $result = (new ResponseNormalizer())->normalize([[
            'Description' => '  1-а Тестова ',
            'Empty' => '',
            'Spaces' => '   ',
            'City' => '00000000-0000-0000-0000-000000000000',
            'Ref' => '8d5a980d-391c-11dd-90d9-001a92567626',
            'Latitude' => '50.450100000000000',
            'Longitude' => '',
            'TotalMaxWeightAllowed' => '0',
            'PlaceMaxWeightAllowed' => 30,
            'MaxDeclaredCost' => '0.00',
            'ReceivingLimitationsOnDimensions' => ['Width' => 0, 'Height' => 0, 'Length' => 0],
            'SendingLimitationsOnDimensions' => ['Width' => 40, 'Height' => 0, 'Length' => '60'],
            'Number' => '0',
            'Flag' => false,
            'Count' => 0,
            'Nested' => ['Inner' => ' x ', 'List' => ['', 'y']],
        ]]);

        self::assertSame([[
            'Description' => '1-а Тестова',
            'Empty' => null,
            'Spaces' => null,
            'City' => null,
            'Ref' => '8d5a980d-391c-11dd-90d9-001a92567626',
            'Latitude' => 50.4501,
            'Longitude' => null,
            'TotalMaxWeightAllowed' => null,
            'PlaceMaxWeightAllowed' => 30,
            'MaxDeclaredCost' => null,
            'ReceivingLimitationsOnDimensions' => null,
            'SendingLimitationsOnDimensions' => ['Width' => 40, 'Height' => null, 'Length' => '60'],
            // zeros outside limit fields are real values
            'Number' => '0',
            'Flag' => false,
            'Count' => 0,
            'Nested' => ['Inner' => 'x', 'List' => [null, 'y']],
        ]], $result);
    }
}
