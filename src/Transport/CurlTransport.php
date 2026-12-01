<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Transport;

use Yu\NovaPoshtaApi\Exception\TransportException;

/**
 * Default transport based on ext-curl.
 */
final class CurlTransport implements TransportInterface
{
    /**
     * @param float       $timeout        whole request, seconds
     * @param float       $connectTimeout seconds
     * @param string|null $proxy          e.g. "http://user:pass@proxy:3128"
     * @param string|null $caFile         path to a CA bundle, when the system one is missing or outdated
     */
    public function __construct(
        private readonly float $timeout = 10.0,
        private readonly float $connectTimeout = 5.0,
        private readonly ?string $proxy = null,
        private readonly ?string $caFile = null,
        private readonly string $userAgent = 'yu-dev/nova-poshta-api',
    ) {
    }

    /**
     * @inheritdoc
     */
    public function post(string $url, string $body): string
    {
        return $this->send($url, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        ]);
    }

    /**
     * @inheritdoc
     */
    public function get(string $url): string
    {
        return $this->send($url, [
            CURLOPT_HTTPGET => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
        ]);
    }

    /**
     * Send a cURL request and return the body of a 2xx answer.
     *
     * @param string $url
     * @param array<int, mixed> $options
     * @return string
     * @throws TransportException
     */
    private function send(string $url, array $options): string
    {
        $handle = curl_init();
        if ($handle === false) {
            throw new TransportException('Unable to initialize cURL');
        }

        $options += [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => (int)($this->timeout * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => (int)($this->connectTimeout * 1000),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_ENCODING => '',
        ];
        if ($this->proxy !== null && $this->proxy !== '') {
            $options[CURLOPT_PROXY] = $this->proxy;
        }
        if ($this->caFile !== null && $this->caFile !== '') {
            $options[CURLOPT_CAINFO] = $this->caFile;
        }
        curl_setopt_array($handle, $options);

        $result = curl_exec($handle);
        $errno = curl_errno($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        if ($errno !== 0 || !is_string($result)) {
            // curl_error() may echo the URL, which can carry the API key
            throw new TransportException(sprintf(
                'cURL error %d: %s',
                $errno,
                UrlRedactor::redact(curl_error($handle)),
            ));
        }
        if ($status < 200 || $status >= 300) {
            throw new TransportException(sprintf('Unexpected HTTP status %d', $status));
        }

        return $result;
    }
}
