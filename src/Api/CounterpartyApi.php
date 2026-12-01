<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Api;

use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Model\ContactPerson;
use Yu\NovaPoshtaApi\Model\Counterparty;
use Yu\NovaPoshtaApi\Model\CounterpartyAddress;
use Yu\NovaPoshtaApi\Model\CounterpartyOptions;
use Yu\NovaPoshtaApi\Page;

final class CounterpartyApi extends AbstractApi implements CounterpartyApiInterface
{
    public const MODEL = 'CounterpartyGeneral';

    /**
     * @inheritdoc
     */
    public function getCounterparties(array $properties = [], int $page = 1): Page
    {
        self::assertPageArgs($page, self::PAGE_SIZE);
        $properties = array_merge(['CounterpartyProperty' => self::PROPERTY_SENDER], $properties, ['Page' => $page]);
        $response = $this->client->call(self::MODEL, 'getCounterparties', $properties, true);

        return $this->page($response, Counterparty::class, $page, self::PAGE_SIZE);
    }

    /**
     * @inheritdoc
     */
    public function getCounterpartyContactPersons(string $counterpartyRef, int $page = 1): Page
    {
        self::assertPageArgs($page, self::PAGE_SIZE);
        $response = $this->client->call(self::MODEL, 'getCounterpartyContactPersons', [
            'Ref' => $counterpartyRef,
            'Page' => $page,
        ], true);

        return $this->page($response, ContactPerson::class, $page, self::PAGE_SIZE);
    }

    /**
     * @inheritdoc
     */
    public function getCounterpartyAddresses(string $counterpartyRef): array
    {
        $response = $this->client->call(self::MODEL, 'getCounterpartyAddresses', [
            'Ref' => $counterpartyRef,
            'CounterpartyProperty' => self::PROPERTY_SENDER,
        ], true);

        return $this->models($response, CounterpartyAddress::class);
    }

    /**
     * @inheritdoc
     */
    public function getCounterpartyOptions(string $counterpartyRef): CounterpartyOptions
    {
        $row = $this->client->call(self::MODEL, 'getCounterpartyOptions', ['Ref' => $counterpartyRef], true)->getFirstRow();
        if ($row === null) {
            throw new InvalidResponseException('getCounterpartyOptions returned no options');
        }

        return new CounterpartyOptions($row);
    }
}
