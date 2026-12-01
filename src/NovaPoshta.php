<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi;

use Psr\Log\LoggerInterface;
use Yu\NovaPoshtaApi\Api\AddressApi;
use Yu\NovaPoshtaApi\Api\AddressApiInterface;
use Yu\NovaPoshtaApi\Api\CounterpartyApi;
use Yu\NovaPoshtaApi\Api\CounterpartyApiInterface;
use Yu\NovaPoshtaApi\Api\InternetDocumentApi;
use Yu\NovaPoshtaApi\Api\InternetDocumentApiInterface;
use Yu\NovaPoshtaApi\Api\TrackingDocumentApi;
use Yu\NovaPoshtaApi\Api\TrackingDocumentApiInterface;
use Yu\NovaPoshtaApi\Transport\CurlTransport;
use Yu\NovaPoshtaApi\Transport\TransportInterface;

/**
 * Entry point: one object with every API group for one API key.
 */
final class NovaPoshta
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly AddressApiInterface $address,
        private readonly InternetDocumentApiInterface $internetDocument,
        private readonly TrackingDocumentApiInterface $tracking,
        private readonly CounterpartyApiInterface $counterparty,
    ) {
    }

    /**
     * Client with the default cURL transport unless another one is given.
     *
     * @param string $apiKey
     * @param TransportInterface|null $transport
     * @param LoggerInterface|null $logger
     * @param list<int|float> $retryDelays seconds before each retry of a retryable call; [] disables retries
     * @param string $url
     * @param string $printUrl
     * @return self
     */
    public static function create(
        #[\SensitiveParameter] string $apiKey,
        ?TransportInterface $transport = null,
        ?LoggerInterface $logger = null,
        array $retryDelays = Client::DEFAULT_RETRY_DELAYS,
        string $url = Client::DEFAULT_URL,
        string $printUrl = InternetDocumentApi::DEFAULT_PRINT_URL,
    ): self {
        $transport ??= new CurlTransport();
        $client = new Client($apiKey, $transport, $logger, $url, $retryDelays);

        return new self(
            $client,
            new AddressApi($client),
            new InternetDocumentApi($client, $transport, $apiKey, $printUrl),
            new TrackingDocumentApi($client),
            new CounterpartyApi($client),
        );
    }

    /**
     * Low-level client for calls the library does not wrap.
     *
     * @return ClientInterface
     */
    public function client(): ClientInterface
    {
        return $this->client;
    }

    /**
     * Cities, points and streets.
     *
     * @return AddressApiInterface
     */
    public function address(): AddressApiInterface
    {
        return $this->address;
    }

    /**
     * Waybills: price, delivery date, save, delete, print.
     *
     * @return InternetDocumentApiInterface
     */
    public function internetDocument(): InternetDocumentApiInterface
    {
        return $this->internetDocument;
    }

    /**
     * Tracking statuses.
     *
     * @return TrackingDocumentApiInterface
     */
    public function tracking(): TrackingDocumentApiInterface
    {
        return $this->tracking;
    }

    /**
     * Sender counterparties, contacts, addresses and options.
     *
     * @return CounterpartyApiInterface
     */
    public function counterparty(): CounterpartyApiInterface
    {
        return $this->counterparty;
    }
}
