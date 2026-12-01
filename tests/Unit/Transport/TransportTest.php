<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test\Unit\Transport;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Yu\NovaPoshtaApi\Exception\TransportException;
use Yu\NovaPoshtaApi\Transport\CurlTransport;
use Yu\NovaPoshtaApi\Transport\FakeTransport;
use Yu\NovaPoshtaApi\Transport\Psr18Transport;
use Yu\NovaPoshtaApi\Transport\UrlRedactor;

final class TransportTest extends TestCase
{
    public function testPsr18Post(): void
    {
        $client = $this->psrClient(new Response(200, [], '{"success":true}'));
        $transport = new Psr18Transport($client, new Psr17Factory(), new Psr17Factory());

        self::assertSame('{"success":true}', $transport->post('https://api.example/json/', '{"a":1}'));
        self::assertSame('POST', $client->last?->getMethod());
        self::assertSame('application/json', $client->last?->getHeaderLine('Content-Type'));
        self::assertSame('{"a":1}', (string)$client->last?->getBody());
    }

    public function testPsr18Get(): void
    {
        $client = $this->psrClient(new Response(200, [], '%PDF'));
        $transport = new Psr18Transport($client, new Psr17Factory(), new Psr17Factory());

        self::assertSame('%PDF', $transport->get('https://print.example/x'));
        self::assertSame('GET', $client->last?->getMethod());
    }

    public function testPsr18HttpError(): void
    {
        $transport = new Psr18Transport($this->psrClient(new Response(503)), new Psr17Factory(), new Psr17Factory());

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('503');
        $transport->post('https://api.example/json/', '{}');
    }

    public function testPsr18ClientErrorIsRedacted(): void
    {
        $error = new class ('Failed "https://print.example/orders/x/apiKey/secret-key"') extends \RuntimeException implements ClientExceptionInterface {
        };
        $transport = new Psr18Transport($this->psrClient($error), new Psr17Factory(), new Psr17Factory());

        try {
            $transport->get('https://print.example/orders/x/apiKey/secret-key');
            self::fail('TransportException expected');
        } catch (TransportException $e) {
            self::assertStringNotContainsString('secret-key', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }

    public function testCurlConnectionError(): void
    {
        $transport = new CurlTransport(timeout: 2, connectTimeout: 1);

        try {
            // port 1 on loopback refuses immediately, no network needed
            $transport->get('http://127.0.0.1:1/orders/x/apiKey/secret-key');
            self::fail('TransportException expected');
        } catch (TransportException $e) {
            self::assertStringStartsWith('cURL error', $e->getMessage());
            self::assertStringNotContainsString('secret-key', $e->getMessage());
        }
    }

    public function testRedactor(): void
    {
        self::assertSame('/orders/1/apiKey/***', UrlRedactor::redact('/orders/1/apiKey/abc123'));
        self::assertSame('{"apiKey":"***"}', UrlRedactor::redact('{"apiKey":"abc123"}'));
        self::assertSame('?apiKey=***&x=1', UrlRedactor::redact('?apiKey=abc123&x=1'));
    }

    public function testFakeTransportWithoutResponse(): void
    {
        $this->expectException(\LogicException::class);
        (new FakeTransport())->post('u', '{}');
    }

    private function psrClient(ResponseInterface|\Throwable $result): ClientInterface
    {
        return new class ($result) implements ClientInterface {
            public ?RequestInterface $last = null;

            public function __construct(private readonly ResponseInterface|\Throwable $result)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->last = $request;
                if ($this->result instanceof \Throwable) {
                    throw $this->result;
                }

                return $this->result;
            }
        };
    }
}
