<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Test;

use Yu\NovaPoshtaApi\Client;
use Yu\NovaPoshtaApi\Transport\FakeTransport;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected const API_KEY = 'test-key-0000';

    protected FakeTransport $transport;
    protected MemoryLogger $logger;
    protected Client $client;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->logger = new MemoryLogger();
        $this->client = new Client(self::API_KEY, $this->transport, $this->logger, Client::DEFAULT_URL, [0, 0]);
    }

    protected static function fixture(string $name): string
    {
        $content = file_get_contents(__DIR__ . '/Fixtures/' . $name . '.json');
        self::assertIsString($content);

        return $content;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function fixtureArray(string $name): array
    {
        return json_decode(self::fixture($name), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    protected function lastProperties(): array
    {
        return $this->transport->getRequestPayload()['methodProperties'];
    }
}
