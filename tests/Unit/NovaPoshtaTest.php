<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit;

use PHPUnit\Framework\TestCase;
use Yu\NovaPoshtaApi\Exception\TransportException;
use Yu\NovaPoshtaApi\NovaPoshta;
use Yu\NovaPoshtaApi\Transport\FakeTransport;

final class NovaPoshtaTest extends TestCase
{
    public function testCreateWiresEverything(): void
    {
        $transport = (new FakeTransport())
            ->addSuccess([['Ref' => 'city']])
            ->addSuccess([['Number' => '1', 'StatusCode' => '9']])
            ->addResponse('%PDF-1.7');
        $np = NovaPoshta::create('key-1', $transport);

        self::assertSame('city', $np->address()->getCities()->items[0]->Ref);
        self::assertTrue($np->tracking()->getStatusDocuments(['1' => null])[1]->isFinal());
        self::assertSame('%PDF-1.7', $np->internetDocument()->printDocuments(['1']));
        self::assertSame('key-1', $transport->getRequestPayload(0)['apiKey']);
        self::assertStringEndsWith('/apiKey/key-1', $transport->getRequests()[2]['url']);
        self::assertSame($np->client(), $np->client());
        self::assertSame($np->counterparty(), $np->counterparty());
    }

    public function testCreateOptions(): void
    {
        $transport = (new FakeTransport())->addFailure()->addResponse('%PDF-1.7');
        $np = NovaPoshta::create('key', $transport, null, [], 'https://api.example.test/v2.0/json/', 'https://print.example.test');

        try {
            $np->address()->getCities();
            self::fail('TransportException expected');
        } catch (TransportException) {
        }
        self::assertSame(1, $transport->getRequestCount());
        self::assertSame('https://api.example.test/v2.0/json/', $transport->getRequests()[0]['url']);

        $np->internetDocument()->printDocuments(['1']);
        self::assertStringStartsWith('https://print.example.test/', $transport->getRequests()[1]['url']);
    }

    public function testCreateDefaultsToCurl(): void
    {
        self::assertInstanceOf(NovaPoshta::class, NovaPoshta::create('key'));
    }
}
