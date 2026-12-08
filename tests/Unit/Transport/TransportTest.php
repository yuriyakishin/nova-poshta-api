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
    /** @var resource|null */
    private $server = null;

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

    public function testCurlHandleWorksAfterError(): void
    {
        $transport = new CurlTransport(timeout: 2, connectTimeout: 1);

        for ($i = 0; $i < 2; $i++) {
            try {
                $transport->post('http://127.0.0.1:1/', '{}');
                self::fail('TransportException expected');
            } catch (TransportException $e) {
                self::assertStringStartsWith('cURL error 7:', $e->getMessage());
            }
        }
    }

    public function testCurlReusedHandleDropsPreviousOptions(): void
    {
        $url = $this->startEchoServer();
        $transport = new CurlTransport(timeout: 5, connectTimeout: 2);

        $post = json_decode($transport->post($url, '{"a":1}'), true, 512, JSON_THROW_ON_ERROR);
        $get = json_decode($transport->get($url), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(['method' => 'POST', 'body' => '{"a":1}', 'contentType' => 'application/json'], $post);
        self::assertSame(['method' => 'GET', 'body' => '', 'contentType' => null], $get);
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

    /**
     * Start the PHP built-in server with the echo router; stopped when the test ends.
     *
     * @return string
     */
    private function startEchoServer(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            self::markTestSkipped('No free local port');
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $process = proc_open(
            [PHP_BINARY, '-S', $address, dirname(__DIR__, 2) . '/Fixtures/server/echo.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes
        );
        if ($process === false) {
            self::markTestSkipped('Cannot start the PHP built-in server');
        }
        $this->server = $process;

        for ($i = 0; $i < 50; $i++) {
            $probe = @fsockopen('127.0.0.1', (int)substr($address, strrpos($address, ':') + 1), $errno, $error, 0.1);
            if ($probe !== false) {
                fclose($probe);

                return 'http://' . $address . '/';
            }
            usleep(100_000);
        }
        self::markTestSkipped('The PHP built-in server did not start');
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
            $this->server = null;
        }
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
