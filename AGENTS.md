# AGENTS.md — yu-dev/nova-poshta-api

Framework-agnostic PHP 8.1+ client for the Nova Poshta API v2.0 (`https://api.novaposhta.ua/v2.0/json/`).
Namespace `Yu\NovaPoshtaApi\` → `src/`. No database, cache, config or framework code: an API key and a
transport go in, normalized models come out. Consumers (Magento module, Sylius plugin, …) own storage,
caching, scheduling and UI.

## Golden rules (do not break)

1. **Never expose a print URL.** `printDocuments()` / `printMarkings()` build a GET URL that contains the
   API key (`.../apiKey/<key>`). Download the bytes on the server and serve the bytes; never put the URL in
   HTML, JSON, redirects, logs or exception messages.
2. **Write calls are never retried:** `InternetDocument.save`/`delete`, `Counterparty.save`
   (`saveRecipient()`), `Address.save`. A retry after a timeout can create a
   duplicate waybill. Never wrap `save()` in your own retry loop either; on `TransportException` the waybill
   may or may not exist — check before creating again.
3. **Never trust `info.totalCount`.** It is exposed (`Page::$totalCount`, `Response::getTotalCount()`) but
   is wrong in real answers. Paging stops on an empty or short page (`Page::hasMore()`), never on the count.
4. **`Limit` is always a number.** An empty `Limit` makes `getStreet` return every street of the city.
   The library always sends `Page`/`Limit` itself and overrides any you pass in `$properties`.
5. **Models are flexible `Parameters` with Nova Poshta field names** (`$w['CityRef']`, `$w->CityRef`).
   There are no getters per field and no fixed schema. A missing field reads as `null`, never throws.
6. **Responses are normalized:** strings trimmed; `""` and `00000000-0000-0000-0000-000000000000` → `null`;
   `0` in `TotalMaxWeightAllowed` / `PlaceMaxWeightAllowed` / `MaxDeclaredCost` and zero dimensions → `null`
   ("no limit"); `Latitude`/`Longitude` → `float|null`. Numeric strings otherwise stay strings
   (`"1000"`, `"1"`). Compare with that in mind.
7. **Unknown enum values are not errors.** Parse with `tryFrom()` / `TrackingStatusCode::fromApi()` →
   `null`. An unknown tracking code is not final (keep polling).
8. **Empty input → no request:** `getStreet()` with < 2 characters, `getStatusDocuments([])`, `delete([])`
   return empty results without calling the API. `printDocuments([])` / `printMarkings([])` throw
   `\InvalidArgumentException` instead.
9. **Never log or put in exceptions the API key or request data** (phones, names = personal data).
   The client logs only model, method, attempts, duration, success, error codes, warnings. A custom
   transport must keep its exception messages free of URLs and bodies (use the same approach as
   `Transport\UrlRedactor`).
10. **Depend on interfaces** (`ClientInterface`, `Api\*ApiInterface`, `Transport\TransportInterface`) in
    consumer code; concrete classes are `final`.
11. `getStatusDocuments()` takes a **map** `number => phone|null`, not a list (a list throws
    `InvalidArgumentException`). Build it with `array_fill_keys($numbers, null)`.
12. `$w->CityRef` and `$w['CityRef']` both pass PHPStan for fields declared with `@property`; a field not
    declared on the model is reported by PHPStan — use array access for it.

## Where things are

| Path | What |
|---|---|
| `src/NovaPoshta.php` | Facade: `NovaPoshta::create($apiKey, ?$transport, ?$logger, $retryDelays, $url, $printUrl)`; `address()`, `internetDocument()`, `tracking()`, `counterparty()`, `client()` |
| `src/Client.php`, `src/ClientInterface.php` | Low-level `call($modelName, $calledMethod, $props, $retryable)`; JSON, errors, retries, logging |
| `src/Response.php`, `src/Page.php` | Call result; one page of a list |
| `src/Api/` | `AddressApi`, `InternetDocumentApi`, `TrackingDocumentApi`, `CounterpartyApi` + interfaces |
| `src/Model/` | `Parameters` (base) and models: `City`, `Warehouse`, `Street`, `DocumentPrice`, `DeliveryDate`, `InternetDocument`, `TrackingStatus`, `Counterparty`, `ContactPerson`, `CounterpartyAddress`, `CounterpartyOptions` |
| `src/Enum/` | `CargoType`, `MarkingType`, `PayerType`, `PaymentMethod`, `ServiceType`, `TrackingStatusCode`, `WarehouseCategory` |
| `src/Exception/` | `NovaPoshtaException` ← `TransportException`, `InvalidResponseException`, `ApiException` |
| `src/Transport/` | `TransportInterface`, `CurlTransport` (default), `Psr18Transport`, `FakeTransport` (tests) |
| `src/Internal/` | `RequestEncoder`, `ResponseNormalizer` — `@internal`, do not use from consumers |
| `tests/Fixtures/*.json` | Example API answers (anonymized), the best reference for field shapes |
| `docs/tracking-statuses.md` | Tracking codes table |

## Commands

```bash
composer install
vendor/bin/phpunit            # unit tests, no network
vendor/bin/phpstan analyse    # level 8, src/ + tests/StaticAnalysis
```

## Detailed docs (`docs/agents/`)

| Page | Read when |
|---|---|
| [getting-started.md](docs/agents/getting-started.md) | Installing, constructing the client, Symfony/Sylius wiring, testing a consumer with `FakeTransport` |
| [api-reference.md](docs/agents/api-reference.md) | Exact signature, NP method, request properties, return, exceptions and retry of every public method |
| [models.md](docs/agents/models.md) | Fields of each model, normalization, `Warehouse` / `TrackingStatus` / `CounterpartyOptions` helpers |
| [enums.md](docs/agents/enums.md) | Enum values, parsing, helper methods, verification status |
| [errors-and-retries.md](docs/agents/errors-and-retries.md) | Exception hierarchy, retry policy, logging, key redaction, how to handle each error |
| [pagination.md](docs/agents/pagination.md) | `Page`, `iterate*()` generators, stop rules, loop guard |
| [recipes.md](docs/agents/recipes.md) | End-to-end tasks: directory import, warehouse filtering, street autocomplete, price/date, waybill with COD, printing, tracking |
| [known-unverified.md](docs/agents/known-unverified.md) | Behaviour not yet confirmed on the live API — do not rely on it blindly |
