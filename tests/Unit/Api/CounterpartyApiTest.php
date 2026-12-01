<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit\Api;

use Yu\NovaPoshtaApi\Api\CounterpartyApi;
use Yu\NovaPoshtaApi\Enum\MarkingType;
use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Exception\TransportException;
use Yu\NovaPoshtaApi\Model\ContactPerson;
use Yu\NovaPoshtaApi\Model\Counterparty;
use Yu\NovaPoshtaApi\Test\TestCase;

final class CounterpartyApiTest extends TestCase
{
    private CounterpartyApi $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new CounterpartyApi($this->client);
    }

    public function testGetCounterpartiesDefaultsToSender(): void
    {
        $this->transport->addResponse(self::fixture('counterparties'));
        $page = $this->api->getCounterparties();

        $payload = $this->transport->getRequestPayload();
        self::assertSame('CounterpartyGeneral', $payload['modelName']);
        self::assertSame('getCounterparties', $payload['calledMethod']);
        self::assertSame(['CounterpartyProperty' => 'Sender', 'Page' => '1'], $payload['methodProperties']);

        $counterparty = $page->items[0];
        self::assertInstanceOf(Counterparty::class, $counterparty);
        self::assertSame('PrivatePerson', $counterparty->CounterpartyType);
        self::assertNull($counterparty->City, 'zero GUID must become null');
        self::assertNull($counterparty->LastName);
        self::assertFalse($page->hasMore());
    }

    public function testPropertiesCanOverrideDefaults(): void
    {
        $this->transport->addSuccess();
        $this->api->getCounterparties(['CounterpartyProperty' => 'ThirdPerson', 'FindByString' => 'x'], 2);

        self::assertSame(['CounterpartyProperty' => 'ThirdPerson', 'FindByString' => 'x', 'Page' => '2'], $this->lastProperties());
    }

    public function testContactPersonsIgnoreTotalCount(): void
    {
        $this->transport->addResponse(self::fixture('contact_persons'));
        $page = $this->api->getCounterpartyContactPersons('cp-ref');

        self::assertSame(['Ref' => 'cp-ref', 'Page' => '1'], $this->lastProperties());
        self::assertSame(2, $page->totalCount);
        self::assertCount(1, $page);
        self::assertFalse($page->hasMore());
        self::assertInstanceOf(ContactPerson::class, $page->items[0]);
        self::assertSame('380500000000', $page->items[0]->Phones);
        self::assertNull($page->items[0]->Email);
    }

    public function testEmptyAddressesAreNotAnError(): void
    {
        $this->transport->addResponse(self::fixture('counterparty_addresses_empty'));

        self::assertSame([], $this->api->getCounterpartyAddresses('cp-ref'));
        self::assertSame(['Ref' => 'cp-ref', 'CounterpartyProperty' => 'Sender'], $this->lastProperties());
    }

    public function testOptions(): void
    {
        $this->transport->addResponse(self::fixture('counterparty_options'));
        $options = $this->api->getCounterpartyOptions('cp-ref');

        self::assertSame(['Ref' => 'cp-ref'], $this->lastProperties());
        self::assertFalse($options->CanAfterpaymentOnGoodsCost);
        self::assertSame('PostFinance', $options->AfterpaymentType);
        self::assertSame([MarkingType::M85x85A4, MarkingType::M100x100], $options->getAllowedMarkingTypes());
    }

    public function testOptionsWithoutDataAreInvalid(): void
    {
        $this->transport->addSuccess([]);

        $this->expectException(InvalidResponseException::class);
        $this->api->getCounterpartyOptions('cp-ref');
    }

    public function testSaveRecipient(): void
    {
        $this->transport->addResponse(self::fixture('recipient_save'));
        $recipient = $this->api->saveRecipient('Іван', 'Іваненко', '380500000000', 'Іванович');

        $payload = $this->transport->getRequestPayload();
        self::assertSame('Counterparty', $payload['modelName']);
        self::assertSame('save', $payload['calledMethod']);
        self::assertSame([
            'FirstName' => 'Іван',
            'MiddleName' => 'Іванович',
            'LastName' => 'Іваненко',
            'Phone' => '380500000000',
            'CounterpartyType' => 'PrivatePerson',
            'CounterpartyProperty' => 'Recipient',
        ], $payload['methodProperties']);
        self::assertSame('cccccccc-2222-3333-4444-555555555555', $recipient->Ref);
        self::assertSame('dddddddd-2222-3333-4444-555555555555', $recipient->getContactPersonRef());
    }

    public function testSaveRecipientWithoutMiddleNameSendsEmptyString(): void
    {
        $this->transport->addResponse(self::fixture('recipient_save'));
        $this->api->saveRecipient('Іван', 'Іваненко', '380500000000');

        self::assertSame('', $this->lastProperties()['MiddleName']);
    }

    public function testSaveRecipientWithoutContactPersonIsInvalid(): void
    {
        $this->transport->addSuccess([['Ref' => 'cccccccc-2222-3333-4444-555555555555']]);

        $this->expectException(InvalidResponseException::class);
        $this->api->saveRecipient('Іван', 'Іваненко', '380500000000');
    }

    public function testSaveRecipientIsNeverRetried(): void
    {
        $this->transport->addFailure('Operation timed out')->addResponse(self::fixture('recipient_save'));

        try {
            $this->api->saveRecipient('Іван', 'Іваненко', '380500000000');
            self::fail('TransportException expected');
        } catch (TransportException) {
            self::assertSame(1, $this->transport->getRequestCount());
        }
    }
}
