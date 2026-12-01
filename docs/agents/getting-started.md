# Getting started

## Install

```bash
composer require yu-dev/nova-poshta-api
```

Requirements: PHP 8.1+, `ext-curl`, `ext-json`, `laminas/laminas-stdlib ^3.11`, `psr/log ^1.1|^2|^3`.
`Psr18Transport` additionally needs `psr/http-client` and `psr/http-factory` (only suggested, not required)
plus an implementation (e.g. `symfony/http-client` + `nyholm/psr7`).

While the package is not on Packagist, add it as a path repository in the consumer's `composer.json`:

```json
{
    "repositories": [{"type": "path", "url": "../nova-poshta-api"}],
    "require": {"yu-dev/nova-poshta-api": "*@dev"}
}
```

## Quick start

```php
use Yu\NovaPoshtaApi\NovaPoshta;

$np = NovaPoshta::create('your-api-key');   // CurlTransport, NullLogger, retry delays [1, 2] s

$cities = $np->address()->getCities(['FindByString' => 'Київ'], 1, 20);
foreach ($cities as $city) {
    echo $city['Ref'], ' ', $city['Description'], PHP_EOL;
}
```

`NovaPoshta::create(string $apiKey, ?TransportInterface $transport = null, ?LoggerInterface $logger = null, array $retryDelays = Client::DEFAULT_RETRY_DELAYS, string $url = Client::DEFAULT_URL, string $printUrl = InternetDocumentApi::DEFAULT_PRINT_URL): NovaPoshta`
builds one `Client` and the four API groups on the same transport:

| Accessor | Returns | NP model |
|---|---|---|
| `address()` | `Api\AddressApiInterface` | `AddressGeneral` |
| `internetDocument()` | `Api\InternetDocumentApiInterface` | `InternetDocument` (+ print forms on `my.novaposhta.ua`) |
| `tracking()` | `Api\TrackingDocumentApiInterface` | `TrackingDocument` |
| `counterparty()` | `Api\CounterpartyApiInterface` | `CounterpartyGeneral` |
| `client()` | `ClientInterface` | any model, low-level |

Accessors always return the same instance. One `NovaPoshta` (one `Client`) = one API key.

## Custom construction

`NovaPoshta::create()` takes the retry delays, the API URL and the print host as optional arguments:

```php
$np = NovaPoshta::create($apiKey, $transport, $logger, retryDelays: [0, 0]);   // e.g. in tests
```

Build the graph by hand only when you need to replace one of the API objects:

```php
use Psr\Log\LoggerInterface;
use Yu\NovaPoshtaApi\Api\AddressApi;
use Yu\NovaPoshtaApi\Api\CounterpartyApi;
use Yu\NovaPoshtaApi\Api\InternetDocumentApi;
use Yu\NovaPoshtaApi\Api\TrackingDocumentApi;
use Yu\NovaPoshtaApi\Client;
use Yu\NovaPoshtaApi\NovaPoshta;
use Yu\NovaPoshtaApi\Transport\CurlTransport;

function buildNovaPoshta(string $apiKey, LoggerInterface $logger, float $timeout, array $retryDelays): NovaPoshta
{
    $transport = new CurlTransport(timeout: $timeout, connectTimeout: 2.0);
    $client = new Client(
        $apiKey,
        $transport,
        $logger,
        Client::DEFAULT_URL,       // 'https://api.novaposhta.ua/v2.0/json/'
        $retryDelays,              // one entry per retry; [] = never retry
    );

    return new NovaPoshta(
        $client,
        new AddressApi($client),
        new InternetDocumentApi($client, $transport, $apiKey),   // 4th arg: print host, default 'https://my.novaposhta.ua'
        new TrackingDocumentApi($client),
        new CounterpartyApi($client),
    );
}

// fast client for checkout, patient client for background import
$checkout = buildNovaPoshta($apiKey, $logger, 4.0, [0.5]);
$import = buildNovaPoshta($apiKey, $logger, 30.0, Client::DEFAULT_RETRY_DELAYS);
```

Constructor signatures (reference only, not runnable code):

```php
new Client(
    string $apiKey,                       // #[\SensitiveParameter]
    TransportInterface $transport,
    ?LoggerInterface $logger = null,      // NullLogger when null
    string $url = Client::DEFAULT_URL,
    array $retryDelays = Client::DEFAULT_RETRY_DELAYS,   // [1, 2] seconds, int|float
);

new CurlTransport(
    float $timeout = 10.0,                // whole request, seconds
    float $connectTimeout = 5.0,
    ?string $proxy = null,                // e.g. 'http://user:pass@proxy:3128'
    ?string $caFile = null,               // CA bundle path when the system one is missing/outdated
    string $userAgent = 'yu-dev/nova-poshta-api',
);

new InternetDocumentApi(
    ClientInterface $client,
    TransportInterface $transport,        // used directly for print downloads (GET)
    string $apiKey,                       // put into the print URL
    string $printUrl = InternetDocumentApi::DEFAULT_PRINT_URL,   // 'https://my.novaposhta.ua'
);

new Psr18Transport(
    Psr\Http\Client\ClientInterface $client,
    Psr\Http\Message\RequestFactoryInterface $requestFactory,
    Psr\Http\Message\StreamFactoryInterface $streamFactory,
);
```

`CurlTransport` verifies TLS (`VERIFYPEER`, `VERIFYHOST=2`), accepts gzip, follows up to 3 redirects on
GET only, and throws `TransportException` on cURL errors and non-2xx statuses.

## Symfony / Sylius wiring via `Psr18Transport`

`Symfony\Component\HttpClient\Psr18Client` implements the PSR-18 client and both PSR-17 factories, so the
same service fills all three arguments. It needs a PSR-17 implementation installed (`nyholm/psr7`).

`config/services.xml`:

```xml
<services>
    <!-- timeouts belong to the Symfony HTTP client -->
    <service id="yu_nova_poshta.http_client" class="Symfony\Contracts\HttpClient\HttpClientInterface">
        <factory service="http_client" method="withOptions"/>
        <argument type="collection">
            <argument key="timeout">10</argument>
        </argument>
    </service>

    <service id="yu_nova_poshta.psr18_client" class="Symfony\Component\HttpClient\Psr18Client">
        <argument type="service" id="yu_nova_poshta.http_client"/>
    </service>

    <service id="Yu\NovaPoshtaApi\Transport\Psr18Transport">
        <argument type="service" id="yu_nova_poshta.psr18_client"/>
        <argument type="service" id="yu_nova_poshta.psr18_client"/>
        <argument type="service" id="yu_nova_poshta.psr18_client"/>
    </service>

    <service id="Yu\NovaPoshtaApi\NovaPoshta">
        <factory class="Yu\NovaPoshtaApi\NovaPoshta" method="create"/>
        <argument>%env(NOVA_POSHTA_API_KEY)%</argument>
        <argument type="service" id="Yu\NovaPoshtaApi\Transport\Psr18Transport"/>
        <argument type="service" id="logger"/>
    </service>

    <!-- autowirable API groups -->
    <service id="Yu\NovaPoshtaApi\Api\AddressApiInterface">
        <factory service="Yu\NovaPoshtaApi\NovaPoshta" method="address"/>
    </service>
    <service id="Yu\NovaPoshtaApi\Api\InternetDocumentApiInterface">
        <factory service="Yu\NovaPoshtaApi\NovaPoshta" method="internetDocument"/>
    </service>
    <service id="Yu\NovaPoshtaApi\Api\TrackingDocumentApiInterface">
        <factory service="Yu\NovaPoshtaApi\NovaPoshta" method="tracking"/>
    </service>
    <service id="Yu\NovaPoshtaApi\Api\CounterpartyApiInterface">
        <factory service="Yu\NovaPoshtaApi\NovaPoshta" method="counterparty"/>
    </service>
</services>
```

Plain PHP equivalent:

```php
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Yu\NovaPoshtaApi\NovaPoshta;
use Yu\NovaPoshtaApi\Transport\Psr18Transport;

$psr18 = new Psr18Client(HttpClient::create(['timeout' => 10]));
$np = NovaPoshta::create($apiKey, new Psr18Transport($psr18, $psr18, $psr18), $logger);
```

Notes:
- If the API key is configured per channel (stored in the DB, not in env), create the `NovaPoshta` in your
  own factory service at runtime instead of a container parameter.
- `Psr18Transport` never chains the PSR-18 exception (it carries the request with the API key) and redacts
  `apiKey` from the message.
- Retries are done by `Client`, not by the transport. Do not enable retries in the Symfony client
  (`RetryableHttpClient`) — it would also retry `save`.

## Testing consumer code with `FakeTransport`

`FakeTransport` replays queued responses in order and records every request. It throws `\LogicException`
when a request arrives with nothing queued.

| Method | Effect |
|---|---|
| `addSuccess(array $data = [], array $info = [])` | Queue `{"success":true,"data":...,"info":...}` |
| `addJsonResponse(array $response)` | Queue any JSON (e.g. an error answer) |
| `addResponse(string $body)` | Queue raw bytes (fixture file, PDF bytes, broken JSON) |
| `addFailure(string\|TransportException $error = 'Connection timed out')` | Next request throws `TransportException` |
| `getRequests()` | `list<array{method: 'POST'\|'GET', url: string, body: ?string}>` |
| `getRequestCount()` | Number of requests made |
| `getRequestPayload(int $index = -1)` | Decoded JSON body (`apiKey`, `modelName`, `calledMethod`, `methodProperties`); `-1` = last |
| `hasPendingResponses()` | Something is still queued |

All methods that queue return `$this` (chainable).

**Retry delays in tests:** the default delays are real (1 s, 2 s). When a test queues `addFailure()` for
a read call, pass `retryDelays: [0, 0]` to `NovaPoshta::create()` or build the `Client` with `[0, 0]`
(as below), or the test sleeps.

Complete working example (PHPUnit):

```php
<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Yu\NovaPoshtaApi\Api\AddressApi;
use Yu\NovaPoshtaApi\Api\CounterpartyApi;
use Yu\NovaPoshtaApi\Api\InternetDocumentApi;
use Yu\NovaPoshtaApi\Api\TrackingDocumentApi;
use Yu\NovaPoshtaApi\Client;
use Yu\NovaPoshtaApi\Exception\ApiException;
use Yu\NovaPoshtaApi\NovaPoshta;
use Yu\NovaPoshtaApi\Transport\FakeTransport;

final class WarehouseImportTest extends TestCase
{
    private FakeTransport $transport;
    private NovaPoshta $np;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $client = new Client('test-key', $this->transport, null, Client::DEFAULT_URL, [0, 0]);
        $this->np = new NovaPoshta(
            $client,
            new AddressApi($client),
            new InternetDocumentApi($client, $this->transport, 'test-key'),
            new TrackingDocumentApi($client),
            new CounterpartyApi($client),
        );
    }

    public function testSelectableWarehousesOfACity(): void
    {
        $this->transport
            ->addFailure()   // first attempt times out, read calls are retried
            ->addSuccess([
                ['Ref' => 'w-1', 'Number' => '1', 'WarehouseStatus' => 'Working', 'DenyToSelect' => '0', 'PostalCodeUA' => '1001'],
                ['Ref' => 'w-2', 'Number' => '2', 'WarehouseStatus' => 'Working', 'DenyToSelect' => '1'],
            ]);

        $selectable = [];
        foreach ($this->np->address()->iterateWarehouses(['CityRef' => 'city-ref'], 100) as $warehouse) {
            if ($warehouse->isSelectable()) {
                $selectable[] = $warehouse['Ref'];
            }
        }

        self::assertSame(['w-1'], $selectable);
        self::assertSame(2, $this->transport->getRequestCount());
        $payload = $this->transport->getRequestPayload();
        self::assertSame('getWarehouses', $payload['calledMethod']);
        self::assertSame(['CityRef' => 'city-ref', 'Page' => 1, 'Limit' => 100], $payload['methodProperties']);
    }

    public function testApiErrorIsReported(): void
    {
        $this->transport->addJsonResponse([
            'success' => false,
            'data' => [],
            'errors' => ['API key expired'],
            'errorCodes' => ['20000200068'],
        ]);

        try {
            $this->np->address()->getCities();
            self::fail('ApiException expected');
        } catch (ApiException $e) {
            self::assertSame(['20000200068'], $e->getErrorCodes());
        }
    }
}
```

Alternatives:
- Mock the interfaces (`AddressApiInterface`, …) with PHPUnit and pass them to `new NovaPoshta(...)`
  (the constructor is public; `NovaPoshta` itself is `final` and cannot be mocked).
- Reuse the anonymized answers in `tests/Fixtures/*.json` with `addResponse(file_get_contents(...))`.
