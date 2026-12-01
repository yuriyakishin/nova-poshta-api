<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit\Api;

use Yu\NovaPoshtaApi\Api\AddressApi;
use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Exception\TransportException;
use Yu\NovaPoshtaApi\Model\City;
use Yu\NovaPoshtaApi\Model\CounterpartyAddress;
use Yu\NovaPoshtaApi\Model\Street;
use Yu\NovaPoshtaApi\Model\Warehouse;
use Yu\NovaPoshtaApi\Test\TestCase;

final class AddressApiTest extends TestCase
{
    private AddressApi $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new AddressApi($this->client);
    }

    public function testGetCities(): void
    {
        $this->transport->addResponse(self::fixture('cities'));
        $page = $this->api->getCities(['FindByString' => 'Ки'], 2, 50);

        $payload = $this->transport->getRequestPayload();
        self::assertSame('AddressGeneral', $payload['modelName']);
        self::assertSame('getCities', $payload['calledMethod']);
        self::assertSame(['FindByString' => 'Ки', 'Page' => '2', 'Limit' => '50'], $payload['methodProperties']);

        self::assertCount(2, $page);
        self::assertContainsOnlyInstancesOf(City::class, $page->items);
        self::assertSame('Київ', $page->items[0]->Description);
        self::assertSame(2, $page->totalCount);
        self::assertSame(2, $page->page);
        self::assertSame(50, $page->limit);
        self::assertFalse($page->hasMore());
    }

    public function testPageArgumentsOverrideProperties(): void
    {
        $this->transport->addSuccess();
        $this->api->getWarehouses(['CityRef' => 'c', 'Page' => '9', 'Limit' => ''], 1, 500);

        self::assertSame(['CityRef' => 'c', 'Page' => '1', 'Limit' => '500'], $this->lastProperties());
        self::assertSame('getWarehouses', $this->transport->getRequestPayload()['calledMethod']);
    }

    public function testReadsAreRetried(): void
    {
        $this->transport->addFailure()->addResponse(self::fixture('warehouses'));

        $page = $this->api->getWarehouses();

        self::assertSame(2, $this->transport->getRequestCount());
        self::assertContainsOnlyInstancesOf(Warehouse::class, $page->items);
    }

    public function testIterationStopsOnShortPage(): void
    {
        // totalCount claims 2, yet pages are full: it must be ignored
        $this->transport
            ->addSuccess([['Ref' => 'a'], ['Ref' => 'b']], ['totalCount' => 2])
            ->addSuccess([['Ref' => 'c'], ['Ref' => 'd']], ['totalCount' => 2])
            ->addSuccess([['Ref' => 'e']], ['totalCount' => 2]);

        $refs = array_map(static fn (City $c): ?string => $c->Ref, iterator_to_array($this->api->iterateCities([], 2)));

        self::assertSame(['a', 'b', 'c', 'd', 'e'], $refs);
        self::assertSame(3, $this->transport->getRequestCount());
        self::assertSame('3', $this->transport->getRequestPayload(2)['methodProperties']['Page']);
        self::assertSame('2', $this->transport->getRequestPayload(2)['methodProperties']['Limit']);
    }

    public function testIterationStopsOnEmptyPage(): void
    {
        $this->transport
            ->addSuccess([['Ref' => 'a'], ['Ref' => 'b']], ['totalCount' => 100])
            ->addSuccess([], []);

        $items = iterator_to_array($this->api->iterateWarehouses(['CityRef' => 'c'], 2));

        self::assertCount(2, $items);
        self::assertSame(2, $this->transport->getRequestCount());
        self::assertSame('c', $this->transport->getRequestPayload(1)['methodProperties']['CityRef']);
    }

    public function testIterationDoesNotStopOnSmallTotalCount(): void
    {
        $this->transport
            ->addSuccess([['Ref' => 'a']], ['totalCount' => 0])
            ->addSuccess([], []);

        self::assertCount(1, iterator_to_array($this->api->iterateCities([], 1)));
        self::assertSame(2, $this->transport->getRequestCount());
    }

    public function testIterationFailsWhenPagesRepeat(): void
    {
        $this->transport
            ->addSuccess([['Ref' => 'a'], ['Ref' => 'b']])
            ->addSuccess([['Ref' => 'a'], ['Ref' => 'b']]);

        $this->expectException(InvalidResponseException::class);
        iterator_to_array($this->api->iterateCities([], 2));
    }

    public function testIterationFailsWhenPagesCycle(): void
    {
        $this->transport
            ->addSuccess([['Ref' => 'a'], ['Ref' => 'b']])
            ->addSuccess([['Ref' => 'c'], ['Ref' => 'd']])
            ->addSuccess([['Ref' => 'a'], ['Ref' => 'b']]);

        $this->expectException(InvalidResponseException::class);
        iterator_to_array($this->api->iterateCities([], 2));
    }

    public function testIterationFailsWhenRowsWithoutRefRepeat(): void
    {
        $this->transport
            ->addSuccess([['Description' => 'x'], ['Description' => 'y']])
            ->addSuccess([['Description' => 'x'], ['Description' => 'y']]);

        $this->expectException(InvalidResponseException::class);
        iterator_to_array($this->api->iterateCities([], 2));
    }

    public function testIterationPropagatesErrors(): void
    {
        $this->transport
            ->addSuccess([['Ref' => 'a']])
            ->addFailure()->addFailure()->addFailure();

        $this->expectException(TransportException::class);
        iterator_to_array($this->api->iterateCities([], 1));
    }

    public function testGetStreet(): void
    {
        $this->transport->addResponse(self::fixture('streets'));
        $page = $this->api->getStreet('city-ref', ' 1-а ', 1, 20);

        $payload = $this->transport->getRequestPayload();
        self::assertSame('AddressGeneral', $payload['modelName']);
        self::assertSame('getStreet', $payload['calledMethod']);
        self::assertSame(['CityRef' => 'city-ref', 'FindByString' => '1-а', 'Page' => '1', 'Limit' => '20'], $payload['methodProperties']);

        self::assertContainsOnlyInstancesOf(Street::class, $page->items);
        self::assertSame('1-а Тестова', $page->items[0]->Description);
        self::assertSame('вул.', $page->items[0]->StreetsType);
        self::assertSame('Lane', $page->items[1]->StreetsTypeRef);
    }

    public function testShortStreetQueryMakesNoRequest(): void
    {
        foreach (['', ' ', 'К', ' ї '] as $query) {
            $page = $this->api->getStreet('city-ref', $query);
            self::assertTrue($page->isEmpty());
            self::assertFalse($page->hasMore());
        }
        self::assertSame(0, $this->transport->getRequestCount());
    }

    public function testTwoMultibyteCharactersAreEnough(): void
    {
        $this->transport->addSuccess();
        $this->api->getStreet('city-ref', 'Ки');

        self::assertSame(1, $this->transport->getRequestCount());
    }

    public function testInvalidPageArguments(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->api->getCities([], 0);
    }

    public function testSaveAddress(): void
    {
        $this->transport->addResponse(self::fixture('address_save'));
        $address = $this->api->save('cccccccc-2222-3333-4444-555555555555', 'street-ref', '1', '2');

        $payload = $this->transport->getRequestPayload();
        self::assertSame('Address', $payload['modelName']);
        self::assertSame('save', $payload['calledMethod']);
        self::assertSame([
            'CounterpartyRef' => 'cccccccc-2222-3333-4444-555555555555',
            'StreetRef' => 'street-ref',
            'BuildingNumber' => '1',
            'Flat' => '2',
        ], $payload['methodProperties']);
        self::assertInstanceOf(CounterpartyAddress::class, $address);
        self::assertSame('eeeeeeee-2222-3333-4444-555555555555', $address->Ref);
    }

    public function testSaveAddressWithoutRefIsInvalid(): void
    {
        $this->transport->addSuccess([]);

        $this->expectException(InvalidResponseException::class);
        $this->api->save('cp', 'street-ref', '1');
    }

    public function testSaveAddressIsNeverRetried(): void
    {
        $this->transport->addFailure('Operation timed out')->addResponse(self::fixture('address_save'));

        try {
            $this->api->save('cp', 'street-ref', '1');
            self::fail('TransportException expected');
        } catch (TransportException) {
            self::assertSame(1, $this->transport->getRequestCount());
        }
    }
}
