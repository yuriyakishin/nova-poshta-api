<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Api;

use Yu\NovaPoshtaApi\Exception\NovaPoshtaException;
use Yu\NovaPoshtaApi\Model\ContactPerson;
use Yu\NovaPoshtaApi\Model\Counterparty;
use Yu\NovaPoshtaApi\Model\CounterpartyAddress;
use Yu\NovaPoshtaApi\Model\CounterpartyOptions;
use Yu\NovaPoshtaApi\Model\Recipient;
use Yu\NovaPoshtaApi\Page;

/**
 * NP model CounterpartyGeneral, sender side only.
 */
interface CounterpartyApiInterface
{
    public const PROPERTY_SENDER = 'Sender';
    public const PROPERTY_RECIPIENT = 'Recipient';

    /** The API pages these lists itself and takes no Limit. */
    public const PAGE_SIZE = 100;

    /**
     * One page of counterparties of the account.
     *
     * @param array<string, mixed> $properties CounterpartyProperty defaults to Sender
     * @param int $page
     * @return Page<Counterparty>
     * @throws NovaPoshtaException
     */
    public function getCounterparties(array $properties = [], int $page = 1): Page;

    /**
     * One page of contact persons of the counterparty.
     *
     * @param string $counterpartyRef
     * @param int $page
     * @return Page<ContactPerson>
     * @throws NovaPoshtaException
     */
    public function getCounterpartyContactPersons(string $counterpartyRef, int $page = 1): Page;

    /**
     * Saved sender addresses (for courier pickup); an empty list is normal.
     *
     * @param string $counterpartyRef
     * @return list<CounterpartyAddress>
     * @throws NovaPoshtaException
     */
    public function getCounterpartyAddresses(string $counterpartyRef): array;

    /**
     * Options of the counterparty: payment control, allowed marking types and others.
     *
     * @param string $counterpartyRef
     * @return CounterpartyOptions
     * @throws NovaPoshtaException
     */
    public function getCounterpartyOptions(string $counterpartyRef): CounterpartyOptions;

    /**
     * Saves a private-person recipient and its contact person. Never retried.
     *
     * Nova Poshta answers with the existing recipient when the same person was saved before.
     *
     * @param string $firstName
     * @param string $lastName
     * @param string $phone 380XXXXXXXXX
     * @param string|null $middleName
     * @return Recipient Ref and getContactPersonRef() go to Recipient and ContactRecipient of a waybill
     * @throws NovaPoshtaException
     */
    public function saveRecipient(
        string $firstName,
        string $lastName,
        string $phone,
        ?string $middleName = null
    ): Recipient;
}
