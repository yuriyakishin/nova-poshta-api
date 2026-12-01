<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Yu\NovaPoshtaApi\Model\City;
use Yu\NovaPoshtaApi\Model\CounterpartyOptions;
use Yu\NovaPoshtaApi\Enum\MarkingType;

final class ParametersTest extends TestCase
{
    public function testPropertyAndArrayAccess(): void
    {
        $city = new City(['Ref' => 'r', 'Description' => 'Київ']);

        self::assertSame('r', $city->Ref);
        self::assertSame('Київ', $city['Description']);
        self::assertNull($city->Missing);
        self::assertNull($city['Missing']);

        $city->Area = 'a';
        self::assertSame('a', $city['Area']);
        self::assertSame(['Ref' => 'r', 'Description' => 'Київ', 'Area' => 'a'], $city->toArray());

        self::assertTrue(isset($city->Area));
        unset($city->Area);
        self::assertFalse(isset($city->Area));
        self::assertNull($city['Area']);
    }

    public function testAllowedMarkingTypesListForm(): void
    {
        $options = new CounterpartyOptions(['PrintMarkingAllowedTypes' => ['m100x100', 'unknown', 'm70x100']]);

        self::assertSame([MarkingType::M100x100, MarkingType::M70x100], $options->getAllowedMarkingTypes());
        self::assertSame([], (new CounterpartyOptions())->getAllowedMarkingTypes());
    }
}
