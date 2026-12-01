<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Api;

use Yu\NovaPoshtaApi\Exception\NovaPoshtaException;
use Yu\NovaPoshtaApi\Model\City;
use Yu\NovaPoshtaApi\Model\CounterpartyAddress;
use Yu\NovaPoshtaApi\Model\Street;
use Yu\NovaPoshtaApi\Model\Warehouse;
use Yu\NovaPoshtaApi\Page;

/**
 * NP models Address / AddressGeneral. Read methods are retried on transport errors.
 */
interface AddressApiInterface
{
    public const DEFAULT_PAGE_SIZE = 500;

    /**
     * One page of cities.
     *
     * @param array<string, mixed> $properties extra methodProperties, e.g. FindByString, Ref
     * @param int $page
     * @param int $limit
     * @return Page<City>
     * @throws NovaPoshtaException
     */
    public function getCities(array $properties = [], int $page = 1, int $limit = self::DEFAULT_PAGE_SIZE): Page;

    /**
     * All cities, page by page.
     *
     * @param array<string, mixed> $properties
     * @param int $pageSize
     * @return \Generator<int, City>
     * @throws NovaPoshtaException
     */
    public function iterateCities(array $properties = [], int $pageSize = self::DEFAULT_PAGE_SIZE): \Generator;

    /**
     * One page of branches, parcel lockers and pickup points.
     *
     * @param array<string, mixed> $properties extra methodProperties, e.g. CityRef, TypeOfWarehouseRef
     * @param int $page
     * @param int $limit
     * @return Page<Warehouse>
     * @throws NovaPoshtaException
     */
    public function getWarehouses(array $properties = [], int $page = 1, int $limit = self::DEFAULT_PAGE_SIZE): Page;

    /**
     * All points, page by page.
     *
     * @param array<string, mixed> $properties
     * @param int $pageSize
     * @return \Generator<int, Warehouse>
     * @throws NovaPoshtaException
     */
    public function iterateWarehouses(array $properties = [], int $pageSize = self::DEFAULT_PAGE_SIZE): \Generator;

    /**
     * Streets of a city by the beginning of a word. Queries shorter than 2 characters
     * return an empty page without a request.
     *
     * @param string $cityRef City Ref from getCities (not a SettlementRef)
     * @param string $findByString
     * @param int $page
     * @param int $limit
     * @return Page<Street>
     * @throws NovaPoshtaException
     */
    public function getStreet(string $cityRef, string $findByString, int $page = 1, int $limit = 20): Page;

    /**
     * Saves a door address of a counterparty (a recipient for courier delivery). Never retried.
     *
     * @param string $counterpartyRef
     * @param string $streetRef Ref from getStreet
     * @param string $buildingNumber
     * @param string|null $flat
     * @return CounterpartyAddress Ref goes to RecipientAddress of a waybill
     * @throws NovaPoshtaException
     */
    public function save(
        string $counterpartyRef,
        string $streetRef,
        string $buildingNumber,
        ?string $flat = null
    ): CounterpartyAddress;
}
