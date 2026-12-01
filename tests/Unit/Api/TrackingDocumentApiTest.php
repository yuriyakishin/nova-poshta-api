<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit\Api;

use Yu\NovaPoshtaApi\Api\TrackingDocumentApi;
use Yu\NovaPoshtaApi\Enum\TrackingStatusCode;
use Yu\NovaPoshtaApi\Exception\PartialResultException;
use Yu\NovaPoshtaApi\Exception\TransportException;
use Yu\NovaPoshtaApi\Model\TrackingStatus;
use Yu\NovaPoshtaApi\Test\TestCase;

final class TrackingDocumentApiTest extends TestCase
{
    private TrackingDocumentApi $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new TrackingDocumentApi($this->client);
    }

    public function testRequestAndResult(): void
    {
        $this->transport->addResponse(self::fixture('tracking'));
        $statuses = $this->api->getStatusDocuments([
            '20450000000001' => '380500000000',
            '20450000000002' => null,
            '20450000000003' => '',
            '20450000000004' => null,
        ]);

        $payload = $this->transport->getRequestPayload();
        self::assertSame('TrackingDocument', $payload['modelName']);
        self::assertSame('getStatusDocuments', $payload['calledMethod']);
        self::assertSame([
            ['DocumentNumber' => '20450000000001', 'Phone' => '380500000000'],
            ['DocumentNumber' => '20450000000002'],
            ['DocumentNumber' => '20450000000003'],
            ['DocumentNumber' => '20450000000004'],
        ], $payload['methodProperties']['Documents']);

        self::assertCount(4, $statuses);
        self::assertContainsOnlyInstancesOf(TrackingStatus::class, $statuses);
        self::assertSame(TrackingStatusCode::Received, $statuses['20450000000001']->getCode());
        self::assertTrue($statuses['20450000000001']->isFinal());
        self::assertFalse($statuses['20450000000002']->isFinal());
        self::assertSame(TrackingStatusCode::NotFound, $statuses['20450000000003']->getCode());
        self::assertFalse($statuses['20450000000003']->isFinal());
        self::assertNull($statuses['20450000000004']->getCode());
        self::assertFalse($statuses['20450000000004']->isFinal());
    }

    public function testChunksBy100(): void
    {
        $documents = [];
        for ($i = 1; $i <= 250; $i++) {
            $documents[(string)(20450000000000 + $i)] = null;
        }
        $this->transport->addSuccess([['Number' => '20450000000001', 'StatusCode' => '1']])
            ->addSuccess([['Number' => '20450000000101', 'StatusCode' => '1']])
            ->addSuccess([['Number' => '20450000000201', 'StatusCode' => '1']]);

        $statuses = $this->api->getStatusDocuments($documents);

        self::assertSame(3, $this->transport->getRequestCount());
        self::assertCount(100, $this->transport->getRequestPayload(0)['methodProperties']['Documents']);
        self::assertCount(100, $this->transport->getRequestPayload(1)['methodProperties']['Documents']);
        self::assertCount(50, $this->transport->getRequestPayload(2)['methodProperties']['Documents']);
        self::assertSame('20450000000101', $this->transport->getRequestPayload(1)['methodProperties']['Documents'][0]['DocumentNumber']);
        self::assertCount(3, $statuses);
    }

    public function testEmptyInputMakesNoRequest(): void
    {
        self::assertSame([], $this->api->getStatusDocuments([]));
        self::assertSame(0, $this->transport->getRequestCount());
    }

    public function testIsRetried(): void
    {
        $this->transport->addFailure()->addResponse(self::fixture('tracking'));

        self::assertCount(4, $this->api->getStatusDocuments(['20450000000001' => null]));
        self::assertSame(2, $this->transport->getRequestCount());
    }

    public function testRejectsPlainList(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->api->getStatusDocuments(['20450000000001', '20450000000002']);
    }

    public function testKeepsEarlierChunksWhenLaterOneFails(): void
    {
        $documents = [];
        for ($i = 1; $i <= 150; $i++) {
            $documents[(string)(20450000000000 + $i)] = null;
        }
        $this->transport->addSuccess([['Number' => '20450000000001', 'StatusCode' => '9']])
            ->addFailure()->addFailure()->addFailure();

        try {
            $this->api->getStatusDocuments($documents);
            self::fail('PartialResultException expected');
        } catch (PartialResultException $e) {
            self::assertSame(['20450000000001'], array_map('strval', array_keys($e->getResult())));
            self::assertInstanceOf(TransportException::class, $e->getPrevious());
        }
    }

    public function testFirstChunkFailureIsNotPartial(): void
    {
        $this->transport->addFailure()->addFailure()->addFailure();

        $this->expectException(TransportException::class);
        $this->api->getStatusDocuments(['20450000000001' => null]);
    }
}
