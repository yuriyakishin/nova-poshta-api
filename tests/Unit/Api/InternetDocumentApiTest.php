<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit\Api;

use Yu\NovaPoshtaApi\Api\InternetDocumentApi;
use Yu\NovaPoshtaApi\Enum\CargoType;
use Yu\NovaPoshtaApi\Enum\MarkingType;
use Yu\NovaPoshtaApi\Enum\PayerType;
use Yu\NovaPoshtaApi\Enum\PaymentMethod;
use Yu\NovaPoshtaApi\Enum\ServiceType;
use Yu\NovaPoshtaApi\Exception\ApiException;
use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Exception\TransportException;
use Yu\NovaPoshtaApi\Model\InternetDocument;
use Yu\NovaPoshtaApi\Model\Parameters;
use Yu\NovaPoshtaApi\Test\TestCase;

final class InternetDocumentApiTest extends TestCase
{
    private InternetDocumentApi $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new InternetDocumentApi($this->client, $this->transport, self::API_KEY);
    }

    public function testGetDocumentPrice(): void
    {
        $this->transport->addResponse(self::fixture('document_price'));
        $price = $this->api->getDocumentPrice(new Parameters([
            'CitySender' => 'a',
            'CityRecipient' => 'b',
            'Weight' => 0.5,
            'ServiceType' => ServiceType::WarehouseWarehouse,
            'Cost' => 100,
            'CargoType' => CargoType::Parcel,
            'SeatsAmount' => 1,
        ]));

        $payload = $this->transport->getRequestPayload();
        self::assertSame('InternetDocument', $payload['modelName']);
        self::assertSame('getDocumentPrice', $payload['calledMethod']);
        self::assertSame('WarehouseWarehouse', $payload['methodProperties']['ServiceType']);
        self::assertSame('Parcel', $payload['methodProperties']['CargoType']);
        self::assertSame('0.5', $payload['methodProperties']['Weight']);
        self::assertSame(85, $price->Cost);
    }

    public function testPriceWithoutDataIsInvalidNotZero(): void
    {
        $this->transport->addSuccess([]);

        $this->expectException(InvalidResponseException::class);
        $this->api->getDocumentPrice(new Parameters());
    }

    public function testPriceIsRetried(): void
    {
        $this->transport->addFailure()->addResponse(self::fixture('document_price'));

        self::assertSame(85, $this->api->getDocumentPrice(new Parameters())->Cost);
        self::assertSame(2, $this->transport->getRequestCount());
    }

    public function testGetDocumentDeliveryDate(): void
    {
        $this->transport->addResponse(self::fixture('delivery_date'));
        $date = $this->api->getDocumentDeliveryDate(new Parameters(['DateTime' => new \DateTimeImmutable('2026-11-28')]));

        self::assertSame('28.11.2026', $this->lastProperties()['DateTime']);
        self::assertSame('getDocumentDeliveryDate', $this->transport->getRequestPayload()['calledMethod']);
        self::assertSame('2026-11-30 00:00:00.000000', $date->DeliveryDate['date']);
    }

    public function testDeliveryDateWithoutDataIsInvalid(): void
    {
        $this->transport->addSuccess([]);

        $this->expectException(InvalidResponseException::class);
        $this->api->getDocumentDeliveryDate(new Parameters());
    }

    public function testSave(): void
    {
        $this->transport->addResponse(self::fixture('save'));

        $document = new InternetDocument();
        $document->PayerType = PayerType::Recipient;
        $document->PaymentMethod = PaymentMethod::Cash;
        $document->CargoType = CargoType::Parcel;
        $document->ServiceType = ServiceType::WarehouseWarehouse;
        $document->RecipientName = 'Іваненко Іван';
        $document->RecipientsPhone = '380500000000';
        $document->BackwardDeliveryData = [
            new Parameters(['PayerType' => PayerType::Recipient, 'CargoType' => 'Money', 'RedeliveryString' => '500']),
        ];

        $result = $this->api->save($document);

        $payload = $this->transport->getRequestPayload();
        self::assertSame('save', $payload['calledMethod']);
        self::assertSame([
            'PayerType' => 'Recipient',
            'PaymentMethod' => 'Cash',
            'CargoType' => 'Parcel',
            'ServiceType' => 'WarehouseWarehouse',
            'RecipientName' => 'Іваненко Іван',
            'RecipientsPhone' => '380500000000',
            'BackwardDeliveryData' => [['PayerType' => 'Recipient', 'CargoType' => 'Money', 'RedeliveryString' => '500']],
        ], $payload['methodProperties']);

        self::assertInstanceOf(InternetDocument::class, $result);
        self::assertNotSame($document, $result);
        self::assertSame('bbbbbbbb-1111-2222-3333-444444444444', $result->Ref);
        self::assertSame('20450000000001', $result->IntDocNumber);
        self::assertSame(85, $result->CostOnSite);
        self::assertSame('30.11.2026', $result->EstimatedDeliveryDate);
    }

    public function testSaveIsNeverRetried(): void
    {
        $this->transport->addFailure('Operation timed out')->addResponse(self::fixture('save'));

        try {
            $this->api->save(new InternetDocument(['Weight' => 1]));
            self::fail('TransportException expected');
        } catch (TransportException) {
            self::assertSame(1, $this->transport->getRequestCount());
            self::assertTrue($this->transport->hasPendingResponses());
        }
    }

    public function testSaveApiError(): void
    {
        $this->transport->addResponse(self::fixture('error_map'));

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('RecipientsPhone is invalid');
        $this->api->save(new InternetDocument());
    }

    public function testSaveWithoutRefIsInvalid(): void
    {
        $this->transport->addSuccess([]);

        $this->expectException(InvalidResponseException::class);
        $this->api->save(new InternetDocument());
    }

    public function testDelete(): void
    {
        $this->transport->addResponse(self::fixture('delete'));
        $deleted = $this->api->delete(['bbbbbbbb-1111-2222-3333-444444444444', 'cccccccc-1111-2222-3333-444444444444', '']);

        self::assertSame(
            ['DocumentRefs' => ['bbbbbbbb-1111-2222-3333-444444444444', 'cccccccc-1111-2222-3333-444444444444']],
            $this->lastProperties(),
        );
        self::assertSame('delete', $this->transport->getRequestPayload()['calledMethod']);
        self::assertSame(['bbbbbbbb-1111-2222-3333-444444444444'], $deleted);
    }

    public function testDeleteNothingMakesNoRequest(): void
    {
        self::assertSame([], $this->api->delete([]));
        self::assertSame(0, $this->transport->getRequestCount());
    }

    public function testDeleteIsNotRetried(): void
    {
        $this->transport->addFailure()->addResponse(self::fixture('delete'));

        $this->expectException(TransportException::class);
        try {
            $this->api->delete(['r']);
        } finally {
            self::assertSame(1, $this->transport->getRequestCount());
        }
    }

    public function testPrintDocuments(): void
    {
        $this->transport->addResponse("%PDF-1.4\nfake");
        $bytes = $this->api->printDocuments(['20450000000001', '20450000000002']);

        self::assertSame("%PDF-1.4\nfake", $bytes);
        $request = $this->transport->getRequests()[0];
        self::assertSame('GET', $request['method']);
        self::assertSame(
            'https://my.novaposhta.ua/orders/printDocument/orders/20450000000001,20450000000002/type/pdf/apiKey/' . self::API_KEY,
            $request['url'],
        );
    }

    public function testPrintHtmlIsNotCheckedForPdf(): void
    {
        $this->transport->addResponse('<html>ТТН</html>');

        self::assertSame('<html>ТТН</html>', $this->api->printDocuments(['1'], InternetDocumentApi::PRINT_FORMAT_HTML));
        self::assertStringContainsString('/type/html/', $this->transport->getRequests()[0]['url']);
    }

    public function testPrintMarkings(): void
    {
        $this->transport->addResponse('%PDF-1.4')->addResponse('%PDF-1.4');

        $this->api->printMarkings(['1']);
        $this->api->printMarkings(['1'], MarkingType::M85x85A4);

        $requests = $this->transport->getRequests();
        self::assertStringStartsWith('https://my.novaposhta.ua/orders/printMarking100x100/orders/1/type/pdf/apiKey/', $requests[0]['url']);
        self::assertStringStartsWith('https://my.novaposhta.ua/orders/printMarking85x85/orders/1/type/pdf8/apiKey/', $requests[1]['url']);
    }

    public function testPrintErrorPageIsRejectedWithoutLeakingKey(): void
    {
        $this->transport->addResponse('{"success":false,"errors":["Document not found"]}');

        try {
            $this->api->printDocuments(['1']);
            self::fail('InvalidResponseException expected');
        } catch (InvalidResponseException $e) {
            self::assertStringNotContainsString(self::API_KEY, $e->getMessage());
        }
    }

    public function testPrintTransportFailure(): void
    {
        $this->transport->addFailure('Unexpected HTTP status 500');

        $this->expectException(TransportException::class);
        $this->api->printDocuments(['1']);
    }

    public function testPrintRequiresRefs(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->api->printDocuments([' ']);
    }

    public function testPrintRejectsUnknownFormat(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->api->printDocuments(['1'], 'xls');
    }
}
