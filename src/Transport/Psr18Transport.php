<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Transport;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Yu\NovaPoshtaApi\Exception\TransportException;

/**
 * Adapter for any PSR-18 client (e.g. symfony/http-client's Psr18Client).
 *
 * Needs psr/http-client and psr/http-factory, which are only suggested by this package.
 */
final class Psr18Transport implements TransportInterface
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {
    }

    /**
     * @inheritdoc
     */
    public function post(string $url, string $body): string
    {
        $request = $this->requestFactory->createRequest('POST', $url)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json')
            ->withBody($this->streamFactory->createStream($body));

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            // not chained: request exceptions keep the request, whose body carries the API key
            throw new TransportException(UrlRedactor::redact($e->getMessage()));
        }

        return $this->body($response);
    }

    /**
     * @inheritdoc
     */
    public function get(string $url): string
    {
        try {
            $response = $this->client->sendRequest($this->requestFactory->createRequest('GET', $url));
        } catch (ClientExceptionInterface $e) {
            // not chained: request exceptions keep the request, whose URL carries the API key
            throw new TransportException(UrlRedactor::redact($e->getMessage()));
        }

        return $this->body($response);
    }

    /**
     * Body of a successful HTTP answer.
     *
     * @param ResponseInterface $response
     * @return string
     * @throws TransportException
     */
    private function body(ResponseInterface $response): string
    {
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new TransportException(sprintf('Unexpected HTTP status %d', $status));
        }

        return (string)$response->getBody();
    }
}
