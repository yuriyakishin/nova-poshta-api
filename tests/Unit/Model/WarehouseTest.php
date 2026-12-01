<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit\Model;

use Yu\NovaPoshtaApi\Api\AddressApi;
use Yu\NovaPoshtaApi\Enum\WarehouseCategory;
use Yu\NovaPoshtaApi\Model\Warehouse;
use Yu\NovaPoshtaApi\Test\TestCase;

final class WarehouseTest extends TestCase
{
    /** @var list<Warehouse> */
    private array $warehouses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transport->addResponse(self::fixture('warehouses'));
        $this->warehouses = (new AddressApi($this->client))->getWarehouses()->items;
    }

    public function testBranch(): void
    {
        $branch = $this->warehouses[0];

        self::assertTrue($branch->isSelectable());
        self::assertFalse($branch->isForResidentsOnly());
        self::assertSame('01001', $branch->getPostalCode());
        self::assertSame(1000.0, $branch->getMaxWeight(), 'falls back to place limit when total is 0');
        self::assertNull($branch->TotalMaxWeightAllowed);
        self::assertNull($branch->MaxDeclaredCost);
        self::assertNull($branch->ReceivingLimitationsOnDimensions);
        self::assertSame(['Width' => 170, 'Height' => 170, 'Length' => 300], $branch->SendingLimitationsOnDimensions);
        self::assertSame(50.4501, $branch->Latitude);
        self::assertSame(30.5234, $branch->Longitude);
        self::assertNull($branch->Phone);
        self::assertNull($branch->PostMachineType);
        self::assertSame(WarehouseCategory::Branch, WarehouseCategory::tryFrom((string)$branch->CategoryOfWarehouse));
    }

    public function testResidentsPostomat(): void
    {
        $postomat = $this->warehouses[1];

        self::assertTrue($postomat->isSelectable(), 'residents-only postomats are shown, not filtered');
        self::assertTrue($postomat->isForResidentsOnly());
        self::assertSame('01001', $postomat->getPostalCode());
        self::assertSame(20.0, $postomat->getMaxWeight());
        self::assertSame('29000', $postomat->MaxDeclaredCost);
        self::assertNull($postomat->Latitude);
        self::assertSame(['Width' => 40, 'Height' => 30, 'Length' => 60], $postomat->ReceivingLimitationsOnDimensions);
    }

    public function testDenyToSelect(): void
    {
        $dropOff = $this->warehouses[2];

        self::assertFalse($dropOff->isSelectable());
        self::assertNull($dropOff->getPostalCode());
        self::assertNull($dropOff->getMaxWeight());
    }

    public function testNotWorking(): void
    {
        self::assertFalse($this->warehouses[3]->isSelectable());
    }

    public function testEmptyModel(): void
    {
        $warehouse = new Warehouse();

        self::assertFalse($warehouse->isSelectable());
        self::assertFalse($warehouse->isForResidentsOnly());
        self::assertNull($warehouse->getPostalCode());
        self::assertNull($warehouse->getMaxWeight());
    }

    public function testPostalCodeEdgeCases(): void
    {
        self::assertSame('00007', (new Warehouse(['PostalCodeUA' => '7']))->getPostalCode());
        self::assertSame('07363', (new Warehouse(['PostalCodeUA' => 7363]))->getPostalCode());
        self::assertSame('123456', (new Warehouse(['PostalCodeUA' => '123456']))->getPostalCode());
    }

    public function testBooleanDenyToSelect(): void
    {
        self::assertFalse((new Warehouse(['WarehouseStatus' => 'Working', 'DenyToSelect' => true]))->isSelectable());
        self::assertTrue((new Warehouse(['WarehouseStatus' => 'Working', 'DenyToSelect' => false]))->isSelectable());
    }
}
