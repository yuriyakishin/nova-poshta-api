<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Api;

use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Model\City;
use Yu\NovaPoshtaApi\Model\CounterpartyAddress;
use Yu\NovaPoshtaApi\Model\Street;
use Yu\NovaPoshtaApi\Model\Warehouse;
use Yu\NovaPoshtaApi\Page;

final class AddressApi extends AbstractApi implements AddressApiInterface
{
    public const MODEL = 'AddressGeneral';
    /** Model of the write call in the Nova Poshta documentation. */
    public const SAVE_MODEL = 'Address';
    public const MIN_STREET_QUERY_LENGTH = 2;

    /**
     * @inheritdoc
     */
    public function getCities(array $properties = [], int $page = 1, int $limit = self::DEFAULT_PAGE_SIZE): Page
    {
        self::assertPageArgs($page, $limit);
        $response = $this->client->call(self::MODEL, 'getCities', self::paged($properties, $page, $limit), true);

        return $this->page($response, City::class, $page, $limit);
    }

    /**
     * @inheritdoc
     */
    public function iterateCities(array $properties = [], int $pageSize = self::DEFAULT_PAGE_SIZE): \Generator
    {
        self::assertPageArgs(1, $pageSize);

        return $this->iterate(fn (int $page): Page => $this->getCities($properties, $page, $pageSize));
    }

    /**
     * @inheritdoc
     */
    public function getWarehouses(array $properties = [], int $page = 1, int $limit = self::DEFAULT_PAGE_SIZE): Page
    {
        self::assertPageArgs($page, $limit);
        $response = $this->client->call(self::MODEL, 'getWarehouses', self::paged($properties, $page, $limit), true);

        return $this->page($response, Warehouse::class, $page, $limit);
    }

    /**
     * @inheritdoc
     */
    public function iterateWarehouses(array $properties = [], int $pageSize = self::DEFAULT_PAGE_SIZE): \Generator
    {
        self::assertPageArgs(1, $pageSize);

        return $this->iterate(fn (int $page): Page => $this->getWarehouses($properties, $page, $pageSize));
    }

    /**
     * @inheritdoc
     */
    public function getStreet(string $cityRef, string $findByString, int $page = 1, int $limit = 20): Page
    {
        self::assertPageArgs($page, $limit);
        $query = trim($findByString);
        if (preg_match('/^.{' . self::MIN_STREET_QUERY_LENGTH . '}/us', $query) !== 1) {
            return new Page([], 0, $page, $limit);
        }

        $response = $this->client->call(self::MODEL, 'getStreet', [
            'CityRef' => $cityRef,
            'FindByString' => $query,
            'Page' => $page,
            // must be a number: an empty Limit returns every street of the city
            'Limit' => $limit,
        ], true);

        return $this->page($response, Street::class, $page, $limit);
    }

    /**
     * Add Page and Limit to the properties; they always override the caller values.
     *
     * @param array<string, mixed> $properties
     * @param int $page
     * @param int $limit
     * @return array<string, mixed>
     */
    private static function paged(array $properties, int $page, int $limit): array
    {
        return array_merge($properties, ['Page' => $page, 'Limit' => $limit]);
    }

    /**
     * @inheritdoc
     */
    public function save(
        string $counterpartyRef,
        string $streetRef,
        string $buildingNumber,
        ?string $flat = null
    ): CounterpartyAddress {
        $row = $this->client->call(self::SAVE_MODEL, 'save', [
            'CounterpartyRef' => $counterpartyRef,
            'StreetRef' => $streetRef,
            'BuildingNumber' => $buildingNumber,
            'Flat' => (string)$flat,
        ], false)->getFirstRow();
        if ($row === null || !isset($row['Ref'])) {
            throw new InvalidResponseException('Address.save returned no Ref');
        }

        return new CounterpartyAddress($row);
    }
}
