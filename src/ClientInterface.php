<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi;

use Yu\NovaPoshtaApi\Exception\ApiException;
use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Exception\TransportException;

interface ClientInterface
{
    /**
     * Low-level call of any API method.
     *
     * @param string $modelName
     * @param string $calledMethod
     * @param array<string, mixed> $methodProperties may contain Parameters, enums and dates
     * @param bool $retryable retry on transport errors; only for read methods, never for save
     * @return Response
     * @throws ApiException success=false or errors
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function call(string $modelName, string $calledMethod, array $methodProperties = [], bool $retryable = false): Response;
}
