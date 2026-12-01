# Errors, retries, logging

## Hierarchy

```
\RuntimeException
└── Yu\NovaPoshtaApi\Exception\NovaPoshtaException        base of everything the API layer throws
    ├── TransportException          network error, timeout, HTTP status outside 2xx
    ├── InvalidResponseException    answered, but unusable
    ├── ApiException                success=false or non-empty "errors"
    └── PartialResultException      a multi-request call failed part way; getResult() + getPrevious()

\InvalidArgumentException           programming errors in arguments (not a NovaPoshtaException)
\LogicException                     FakeTransport misuse in tests only
```

## When each is thrown

| Exception | Thrown when | Retried |
|---|---|---|
| `TransportException` | cURL error (`"cURL error 28: …"`), PSR-18 `ClientExceptionInterface`, HTTP status not 2xx (`"Unexpected HTTP status 503"`) — for API calls and print downloads | yes for retryable calls, max 2 retries |
| `InvalidResponseException` | body is not JSON; JSON has no `success`; `getDocumentPrice` without `Cost`; `getDocumentDeliveryDate` without `DeliveryDate`; `save` without `Ref`; `getCounterpartyOptions` without data; print form empty or not `%PDF`; `iterate*()` sees a page starting with the previous page's first `Ref` | no |
| `ApiException` | `success !== true`, or `errors` non-empty even with `success: true` | only rate limiting (`isRateLimited()`), for retryable calls |
| `\InvalidArgumentException` | `$page < 1`, `$limit`/`$pageSize < 1`; print with no refs; unknown print format | — (no request made) |

`ApiException` accessors:

| Method | Returns |
|---|---|
| `getErrors(): list<string>` | error texts. NP sends a list or a `code => text` map; both are flattened to texts |
| `getErrorCodes(): list<string>` | `errorCodes`, e.g. `["20000200068"]` |
| `getModelName(): string` | e.g. `InternetDocument` |
| `getCalledMethod(): string` | e.g. `save` |
| `isRateLimited(): bool` | error code `ApiException::RATE_LIMIT_ERROR_CODE` (`20000401501`, "To many requests") — nothing was done |
| `getMessage()` | `"Nova Poshta InternetDocument.save failed: RecipientsPhone is invalid; Weight is invalid"` (`Unknown error` when no texts) |

Error texts come from Nova Poshta (Ukrainian/English/Russian depending on the method); match on
**codes**, not texts.

## Retry policy

- Only `Client::call(..., retryable: true)` retries: on `TransportException` and on a rate-limited
  `ApiException` (code `20000401501`, seen on the live API on the second `getWarehouses` page in a row).
- Delays: `Client::DEFAULT_RETRY_DELAYS = [1, 2]` seconds → up to 3 attempts. Configurable via the
  5th `Client` constructor argument (`[]` = no retries, `[0, 0]` = immediate, for tests).
- Retryable in the library: every `AddressApi`, `CounterpartyApi`, `TrackingDocumentApi` method,
  `getDocumentPrice`, `getDocumentDeliveryDate`.
- **Not** retryable: `save`, `delete`, print downloads (`printDocuments`, `printMarkings` call the
  transport directly), and `client()->call()` unless you pass `retryable: true`.
- `iterate*()`: each page request is retried independently; a page that finally fails ends the
  iteration with the exception (items already yielded stay yielded).
- `getStatusDocuments()`: each chunk of 100 is retried independently; a later chunk that finally fails
  throws `PartialResultException` (extends `NovaPoshtaException`) with the earlier results in `getResult()`.
- Other `ApiException`s (validation, wrong key) are not retried. For long jobs (directory import) pass
  longer delays, e.g. `[2, 5, 10]`: the length of the rate-limit window is unknown.

## Logging (PSR-3)

Logger is optional (`NullLogger`). Records written by `Client::call()`:

| Level | Message | Context |
|---|---|---|
| `warning` | `Nova Poshta API transport error` | `model`, `method`, `attempt`, `will_retry`, `error` (exception message) |
| `info` | `Nova Poshta API call` | `model`, `method`, `attempts`, `duration_ms`, `success: true` |
| `warning` | `Nova Poshta API warnings` | same + `warnings` (list of texts) |
| `error` (`warning` when a rate-limited call will be retried) | `Nova Poshta API call failed` | `model`, `method`, `attempts`, `duration_ms`, `success: false`, `error_codes`, `will_retry` |
| `error` | `Nova Poshta API invalid response` | `model`, `method`, `attempts`, `duration_ms`, `success: false`, `error` |

Print downloads are not logged by the library (they bypass `Client`); log them in the consumer if needed —
without the URL.

## Key and personal-data guarantees

- The API key is never written to logs. `apiKey` parameters are `#[\SensitiveParameter]` (hidden in stack
  traces on PHP 8.2+).
- `methodProperties` (phones, names, addresses) are never logged.
- `TransportException` messages never contain URLs or bodies: `CurlTransport` and `Psr18Transport` pass
  messages through `Transport\UrlRedactor::redact()` (`apiKey/<x>`, `apiKey=<x>`, `"apiKey":"<x>"` →
  `***`), and `Psr18Transport` does not chain the PSR-18 exception (it holds the request).
- `InvalidResponseException` for print forms never includes the body or URL.
- What a consumer must still do: never log/echo print URLs or `FakeTransport::getRequests()` output
  outside tests; keep the key out of exception messages of custom transports.

## How a consumer should handle each

```php
use Yu\NovaPoshtaApi\Exception\ApiException;
use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Exception\NovaPoshtaException;
use Yu\NovaPoshtaApi\Exception\TransportException;

try {
    $price = $np->internetDocument()->getDocumentPrice($request);
    $rate = (float)$price['Cost'];
} catch (ApiException $e) {
    // wrong input or account problem: no rate; log codes, show a generic message
    $logger->warning('NP price failed', ['codes' => $e->getErrorCodes()]);
    $rate = null;
} catch (TransportException | InvalidResponseException $e) {
    // NP down or answered garbage (already retried): fall back (cached/fixed price) or hide the method
    $rate = null;
}
```

| Situation | Recommended handling |
|---|---|
| Checkout (rates, warehouses) | catch `NovaPoshtaException`, never let it reach the customer as a 500; fall back or hide the method |
| Directory import (cron) | let `TransportException` fail the run and keep the previous data; don't delete local rows on failure |
| `save()` → `ApiException` | show `getErrors()` to the admin (texts from NP are safe to show); no waybill was created |
| `save()` → `TransportException` / `InvalidResponseException` | outcome unknown: do **not** call `save()` again automatically; look for the waybill first (e.g. `InternetDocument.getDocumentList` via `client()->call()`) or ask the admin |
| `delete()` | compare returned refs with input; missing ones were not deleted |
| Print | `InvalidResponseException` "not a PDF" usually means a wrong/foreign ref or a key without access |
| Tracking cron | catch per batch, keep previous statuses, retry on the next run |
| Wrong/expired key | `ApiException` on every call — surface it in admin, stop the cron (exact codes are not catalogued by the library) |
