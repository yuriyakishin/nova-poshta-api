<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Transport;

use Yu\NovaPoshtaApi\Exception\TransportException;

interface TransportInterface
{
    /**
     * Sends a JSON body and returns the raw response body.
     *
     * @param string $url
     * @param string $body
     * @return string
     * @throws TransportException network error, timeout, HTTP status other than 2xx
     */
    public function post(string $url, string $body): string;

    /**
     * Downloads a resource (e.g. a print form) and returns its raw bytes.
     *
     * @param string $url
     * @return string
     * @throws TransportException network error, timeout, HTTP status other than 2xx
     */
    public function get(string $url): string;
}
