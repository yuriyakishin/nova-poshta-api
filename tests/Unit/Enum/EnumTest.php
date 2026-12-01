<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit\Enum;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yu\NovaPoshtaApi\Enum\CargoType;
use Yu\NovaPoshtaApi\Enum\MarkingType;
use Yu\NovaPoshtaApi\Enum\PayerType;
use Yu\NovaPoshtaApi\Enum\PaymentMethod;
use Yu\NovaPoshtaApi\Enum\ServiceType;
use Yu\NovaPoshtaApi\Enum\TrackingStatusCode;
use Yu\NovaPoshtaApi\Enum\WarehouseCategory;

final class EnumTest extends TestCase
{
    public function testTrackingCodesFromDocs(): void
    {
        $codes = array_map(static fn (TrackingStatusCode $c): int => $c->value, TrackingStatusCode::cases());

        self::assertSame(
            [1, 2, 3, 4, 41, 5, 6, 7, 8, 9, 10, 11, 12, 15, 101, 102, 103, 104, 105, 106, 107, 111, 112, 124],
            $codes,
        );
    }

    public function testFinalCodes(): void
    {
        $final = array_values(array_map(
            static fn (TrackingStatusCode $c): int => $c->value,
            array_filter(TrackingStatusCode::cases(), static fn (TrackingStatusCode $c): bool => $c->isFinal()),
        ));
        sort($final);

        self::assertSame([2, 9, 10, 11, 102, 103, 105, 106, 124], $final);
    }

    public function testGroups(): void
    {
        foreach ([9, 10, 11, 106] as $code) {
            self::assertTrue(TrackingStatusCode::from($code)->isDelivered());
        }
        foreach ([102, 103, 105] as $code) {
            self::assertTrue(TrackingStatusCode::from($code)->isReturned());
        }
        self::assertTrue(TrackingStatusCode::Destroyed->isLost());
        self::assertFalse(TrackingStatusCode::NotFound->isFinal());
        self::assertFalse(TrackingStatusCode::Created->isFinal());
    }

    /**
     * @return iterable<string, array{mixed, TrackingStatusCode|null}>
     */
    public static function apiValues(): iterable
    {
        yield 'string' => ['9', TrackingStatusCode::Received];
        yield 'int' => [106, TrackingStatusCode::ReceivedReturnCreated];
        yield 'padded' => [' 41 ', TrackingStatusCode::InSenderCityLocal];
        yield 'unknown' => ['999', null];
        yield 'null' => [null, null];
        yield 'text' => ['abc', null];
        yield 'negative' => ['-1', null];
    }

    #[DataProvider('apiValues')]
    public function testFromApi(mixed $value, ?TrackingStatusCode $expected): void
    {
        self::assertSame($expected, TrackingStatusCode::fromApi($value));
    }

    public function testStringEnumsTryFrom(): void
    {
        self::assertSame(WarehouseCategory::Postomat, WarehouseCategory::tryFrom('Postomat'));
        self::assertSame(WarehouseCategory::Store, WarehouseCategory::tryFrom('Store'));
        self::assertNull(WarehouseCategory::tryFrom('Kiosk'));
        self::assertSame(ServiceType::WarehouseDoors, ServiceType::tryFrom('WarehouseDoors'));
        self::assertNull(ServiceType::tryFrom('warehousewarehouse'));
        self::assertSame(PayerType::ThirdPerson, PayerType::tryFrom('ThirdPerson'));
        self::assertSame(PaymentMethod::NonCash, PaymentMethod::tryFrom('NonCash'));
        self::assertSame(CargoType::Parcel, CargoType::tryFrom('Parcel'));
        self::assertNull(CargoType::tryFrom('Money'));
        self::assertSame(MarkingType::M85x85A4, MarkingType::tryFrom('m85x85A4'));
        self::assertNull(MarkingType::tryFrom('M85x85A4'));
    }
}
