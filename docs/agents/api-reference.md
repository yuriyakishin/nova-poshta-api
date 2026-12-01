# API reference

Every public method of the library. In examples `$np` is a `Yu\NovaPoshtaApi\NovaPoshta`.

Common behaviour of all methods that call the JSON API (everything except print downloads):

- Request body: `{"apiKey", "modelName", "calledMethod", "methodProperties"}`, POSTed to `Client::DEFAULT_URL`.
- `methodProperties` is encoded by `Internal\RequestEncoder`: `BackedEnum` → `->value`;
  `\DateTimeInterface` → `d.m.Y`; `Parameters` / any `\ArrayObject` → array (recursively); **`null` values
  are dropped** at every level; empty properties are sent as `{}`; unicode and slashes are not escaped;
  floats keep `.0` (`1.0` stays `1.0`).
- The response must be JSON with a `success` field, else `InvalidResponseException`. `success !== true` or a
  non-empty `errors` → `ApiException`. `warnings` are logged and kept in `Response::$warnings`, never thrown.
- `data` is normalized (see [models.md](models.md#normalization)).
- "Retried" = up to 2 retries on `TransportException` only, after 1 s and 2 s (`Client::DEFAULT_RETRY_DELAYS`).
  `ApiException` and `InvalidResponseException` are never retried.
- All library exceptions extend `Exception\NovaPoshtaException`. Argument errors are plain
  `\InvalidArgumentException` (not a `NovaPoshtaException`).

## `NovaPoshta` (facade)

```php
final class NovaPoshta
{
    public function __construct(ClientInterface $client, AddressApiInterface $address,
        InternetDocumentApiInterface $internetDocument, TrackingDocumentApiInterface $tracking,
        CounterpartyApiInterface $counterparty);
    public static function create(
        string $apiKey,
        ?TransportInterface $transport = null,
        ?LoggerInterface $logger = null,
        array $retryDelays = Client::DEFAULT_RETRY_DELAYS,   // [] = no retries, [0, 0] = immediate
        string $url = Client::DEFAULT_URL,
        string $printUrl = InternetDocumentApi::DEFAULT_PRINT_URL,
    ): self;
    public function client(): ClientInterface;
    public function address(): AddressApiInterface;
    public function internetDocument(): InternetDocumentApiInterface;
    public function tracking(): TrackingDocumentApiInterface;
    public function counterparty(): CounterpartyApiInterface;
}
```

`create()` defaults to `new CurlTransport()` and `NullLogger`. See [getting-started.md](getting-started.md).

## `ClientInterface::call()` — any API method

```php
public function call(string $modelName, string $calledMethod, array $methodProperties = [], bool $retryable = false): Response;
```

- Use for NP methods the library has no wrapper for. Pass `retryable: true` only for read methods.
- Returns `Response` (below). Throws `ApiException`, `InvalidResponseException`, `TransportException`.

```php
$response = $np->client()->call('Common', 'getCargoTypes', [], retryable: true);
foreach ($response->getRows() as $row) {
    echo $row['Ref'], ' ', $row['Description'], PHP_EOL;
}
```

### `Response`

```php
final class Response
{
    public readonly array $data;      // normalized "data" (any shape)
    public readonly array $warnings;  // list<string>
    public readonly array $info;      // "info"; [] when the API sends [] instead of an object
    public function getTotalCount(): ?int;    // info.totalCount if numeric, else null. UNRELIABLE
    public function getRows(): array;         // list of array rows in data; scalars skipped, re-indexed
    public function getFirstRow(): ?array;    // getRows()[0] ?? null
}
```

## `AddressApiInterface` — `$np->address()`

All methods send `modelName = "AddressGeneral"`, are retried, and return models from `Model\`.
Constant: `AddressApiInterface::DEFAULT_PAGE_SIZE = 500`. `AddressApi::MIN_STREET_QUERY_LENGTH = 2`.

### `getCities(array $properties = [], int $page = 1, int $limit = 500): Page<City>`

- NP: `AddressGeneral.getCities`.
- Sent: `$properties` + `Page` + `Limit` (yours in `$properties` are overwritten).
  Useful properties (NP): `FindByString` (name prefix), `Ref` (one city).
- `$page < 1` or `$limit < 1` → `\InvalidArgumentException` before any request.

```php
$page = $np->address()->getCities(['FindByString' => 'Київ'], 1, 20);
$city = $page->items[0] ?? null;
echo $city?->Ref, ' ', $city?->Description, ' (', $city?->AreaDescription, ')', PHP_EOL;
```

### `iterateCities(array $properties = [], int $pageSize = 500): \Generator<int, City>`

- Calls `getCities($properties, 1..n, $pageSize)` lazily. Stops on an empty page or a page shorter than
  `$pageSize`. Throws `InvalidResponseException('Pagination is not advancing at page N')` if a page starts with
  the same `Ref` as the previous one. See [pagination.md](pagination.md).
- `$pageSize < 1` → `\InvalidArgumentException` immediately (on call, not on first iteration).
- Generator keys are sequential `0, 1, 2, …` across all pages, so `iterator_to_array()` is safe — but it
  loads everything into memory; prefer `foreach` with batching for big imports.

```php
foreach ($np->address()->iterateCities() as $city) {
    // $city is a Yu\NovaPoshtaApi\Model\City
}
```

### `getWarehouses(array $properties = [], int $page = 1, int $limit = 500): Page<Warehouse>`

- NP: `AddressGeneral.getWarehouses`. Same paging rules as `getCities`.
- Useful properties (NP): `CityRef`, `TypeOfWarehouseRef`, `FindByString`, `Ref`, `WarehouseId`.

```php
$page = $np->address()->getWarehouses(['CityRef' => $cityRef], 1, 50);
foreach ($page as $warehouse) {
    echo $warehouse->Number, ' ', $warehouse->Description, PHP_EOL;
}
```

### `iterateWarehouses(array $properties = [], int $pageSize = 500): \Generator<int, Warehouse>`

Same as `iterateCities` for warehouses. Without `CityRef` it walks all points of the country.

```php
$all = iterator_to_array($np->address()->iterateWarehouses(['CityRef' => $cityRef]), false);
```

### `getStreet(string $cityRef, string $findByString, int $page = 1, int $limit = 20): Page<Street>`

- NP: `AddressGeneral.getStreet`. Search by the beginning of a word in one city.
- `$cityRef` is a city `Ref` from `getCities` (not a `SettlementRef`).
- `$findByString` is trimmed. Fewer than 2 characters (counted as UTF-8 characters) → returns
  `new Page([], 0, $page, $limit)` **without a request**.
- Sent exactly: `{CityRef, FindByString, Page, Limit}`; `Limit` is always numeric.
- Page/limit validated as above.

```php
$streets = $np->address()->getStreet($cityRef, 'Хре');
foreach ($streets as $street) {
    echo $street->StreetsType, ' ', $street->Description, PHP_EOL;   // "вул. Хрещатик"
}
```

### `save(string $counterpartyRef, string $streetRef, string $buildingNumber, ?string $flat = null): CounterpartyAddress`

- NP: `Address.save` (model name from the NP documentation, not yet confirmed live — see known-unverified.md).
- Saves a door address of a counterparty; used for the recipient of courier delivery.
- Sent exactly: `{CounterpartyRef, StreetRef, BuildingNumber, Flat}`; a missing flat is sent as `""`.
- **Never retried** (write call). Throws `InvalidResponseException('Address.save returned no Ref')`.
- The returned `Ref` is the waybill `RecipientAddress` for `*Doors` service types.

```php
$address = $np->address()->save($recipient->Ref, $streetRef, '12', '5');
$recipientAddressRef = $address->Ref;
```

## `InternetDocumentApiInterface` — `$np->internetDocument()`

`modelName = "InternetDocument"`. Constants: `PRINT_FORMAT_PDF = 'pdf'`, `PRINT_FORMAT_HTML = 'html'`;
`InternetDocumentApi::DEFAULT_PRINT_URL = 'https://my.novaposhta.ua'`.

### `getDocumentPrice(Parameters $properties): DocumentPrice`

- NP: `InternetDocument.getDocumentPrice`. Retried.
- Sent: `$properties` as is (encoded). NP fields: `CitySender`, `CityRecipient` (city Refs), `Weight` (kg),
  `ServiceType`, `Cost` (declared value, UAH), `CargoType`, `SeatsAmount`; optional `OptionsSeat`,
  `RedeliveryCalculate` (`{CargoType: "Money", Amount: …}`) for the COD fee.
- Throws `InvalidResponseException('getDocumentPrice returned no price')` when the first row is missing or
  has no `Cost` (`null`/`""`). A missing price is never turned into 0.

```php
use Yu\NovaPoshtaApi\Enum\CargoType;
use Yu\NovaPoshtaApi\Enum\ServiceType;
use Yu\NovaPoshtaApi\Model\Parameters;

$price = $np->internetDocument()->getDocumentPrice(new Parameters([
    'CitySender' => $senderCityRef,
    'CityRecipient' => $recipientCityRef,
    'ServiceType' => ServiceType::WarehouseWarehouse,
    'CargoType' => CargoType::Parcel,
    'Weight' => 1.5,
    'Cost' => 500,
    'SeatsAmount' => 1,
]));
$deliveryCost = (float)$price['Cost'];
```

### `getDocumentDeliveryDate(Parameters $properties): DeliveryDate`

- NP: `InternetDocument.getDocumentDeliveryDate`. Retried.
- NP fields: `DateTime` (send date — pass a `\DateTimeInterface`, encoded as `d.m.Y`), `ServiceType`,
  `CitySender`, `CityRecipient`.
- Throws `InvalidResponseException('getDocumentDeliveryDate returned no date')` when there is no `DeliveryDate`.
- `DeliveryDate['DeliveryDate']` is an array `{date: "2026-11-30 00:00:00.000000", timezone_type: 3, timezone: "Europe/Kyiv"}`.

```php
$result = $np->internetDocument()->getDocumentDeliveryDate(new Parameters([
    'DateTime' => new \DateTimeImmutable('tomorrow'),
    'ServiceType' => ServiceType::WarehouseWarehouse,
    'CitySender' => $senderCityRef,
    'CityRecipient' => $recipientCityRef,
]));
$raw = $result['DeliveryDate'];
$date = new \DateTimeImmutable($raw['date'], new \DateTimeZone($raw['timezone'] ?? 'Europe/Kyiv'));
```

### `save(InternetDocument $document): InternetDocument`

- NP: `InternetDocument.save`. **Never retried** (`retryable = false`): one transport attempt only.
- Sent: `$document->getArrayCopy()` encoded (enums, dates, nested `Parameters` allowed; `null` dropped).
- Returns a **new** `InternetDocument` built from the first result row: `Ref`, `IntDocNumber`, `CostOnSite`,
  `EstimatedDeliveryDate` (`d.m.Y` string), `TypeDocument`. The input object is not modified.
- Throws `ApiException` on validation errors (e.g. invalid phone), `InvalidResponseException` when no `Ref`
  comes back, `TransportException` on network errors — in the last case the waybill may have been created.
- Warnings (e.g. about the phone) are only logged and available nowhere else through `save()`; use
  `client()->call('InternetDocument', 'save', ...)` if you need `Response::$warnings`.
- Field list and a full example: [recipes.md](recipes.md#create-a-waybill-with-cash-on-delivery).

```php
$created = $np->internetDocument()->save($document);
echo $created['IntDocNumber'], ' ', $created['Ref'], PHP_EOL;
```

### `delete(array $refs): array`

- NP: `InternetDocument.delete` with `{DocumentRefs: [...]}`. **Not retried.**
- Input refs are cast to string, trimmed, empties removed, duplicates removed. Empty after cleanup →
  returns `[]` **without a request**.
- Returns `list<string>` of `Ref` values present in the answer rows (what NP confirmed). Compare with the
  input to find refs that were not deleted.

```php
$deleted = $np->internetDocument()->delete([$created['Ref']]);
$failed = array_diff([$created['Ref']], $deleted);
```

### `printDocuments(array $refs, string $format = 'pdf'): string`

- GET `{printUrl}/orders/printDocument/orders/{ref1,ref2}/type/{pdf|html}/apiKey/{key}` through the
  transport directly (not through `Client`: **not retried, not logged**).
- `$refs`: waybill Refs or numbers; cleaned like `delete()`; one file for all of them. Each ref is
  `rawurlencode`d, joined with `,`.
- `$format` other than `'pdf'`/`'html'` → `\InvalidArgumentException`. Empty refs → `\InvalidArgumentException`.
- Empty body → `InvalidResponseException('Print form is empty')`. For `pdf`, a body not starting with `%PDF`
  → `InvalidResponseException('Print form is not a PDF')` (the endpoint answers 200 with HTML/JSON on errors).
  HTML is not checked.
- Returns raw bytes. Store or stream them; **never** send the URL to a browser.

```php
use Yu\NovaPoshtaApi\Api\InternetDocumentApiInterface;

$pdf = $np->internetDocument()->printDocuments([$created['Ref']]);
$html = $np->internetDocument()->printDocuments([$created['Ref']], InternetDocumentApiInterface::PRINT_FORMAT_HTML);
```

### `printMarkings(array $refs, MarkingType $type = MarkingType::M100x100): string`

- Same download rules as `printDocuments`, always expects a PDF.
- `MarkingType` → URL method / type:

| `MarkingType` | method | type |
|---|---|---|
| `M100x100` (default) | `printMarking100x100` | `pdf` |
| `M85x85A4` | `printMarking85x85` | `pdf8` |
| `M70x100` | `printMarking70x100` | `pdf` |
| `M70x100A4` | `printMarking70x100` | `pdf8` |
| `M100x130` | `printMarking100x130` | `pdf` |

- Allowed formats per sender contract: `CounterpartyOptions::getAllowedMarkingTypes()`.

```php
use Yu\NovaPoshtaApi\Enum\MarkingType;

$labels = $np->internetDocument()->printMarkings([$created['Ref']], MarkingType::M85x85A4);
```

## `TrackingDocumentApiInterface` — `$np->tracking()`

Constant: `MAX_DOCUMENTS_PER_REQUEST = 100`.

### `getStatusDocuments(array $documents): array<string|int, TrackingStatus>`

- NP: `TrackingDocument.getStatusDocuments`. Retried (each chunk separately).
- `$documents` is a map **waybill number => phone or null**. The phone (sender's or recipient's) unlocks
  full details; it is trimmed and omitted when empty. Sent: `{Documents: [{DocumentNumber, Phone?}, ...]}`.
- Split into requests of 100 documents, in input order. `[]` → `[]` without a request.
- Result keyed by the `Number` field of each answer row (rows without `Number` are skipped). PHP turns
  numeric string keys into `int`: use `$result[$number]` lookups or cast keys with `(string)`.
- Numbers NP does not know come back with `StatusCode` 3 (`NotFound`), not as missing entries — but do not
  assume every input number is present in the result.
- A plain list (`['2045…', '2045…']`) throws `InvalidArgumentException` before any request.
- If the first chunk fails, its exception is thrown as is. If a later chunk fails,
  `PartialResultException` is thrown: `getResult()` holds the statuses of the earlier chunks,
  `getPrevious()` the original error.

```php
$numbers = ['20450000000001', '20450000000002'];
$statuses = $np->tracking()->getStatusDocuments(array_fill_keys($numbers, null));
foreach ($numbers as $number) {
    $status = $statuses[$number] ?? null;
    echo $number, ': ', $status?->Status ?? 'no answer', PHP_EOL;
}
```

**Wrong:** `getStatusDocuments($numbers)` with a list sends `DocumentNumber` `"0"`, `"1"`, … .

## `CounterpartyApiInterface` — `$np->counterparty()`

`modelName = "CounterpartyGeneral"`, sender side. All methods retried.
Constants: `PROPERTY_SENDER = 'Sender'`, `PAGE_SIZE = 100` (the API pages these lists itself; no `Limit` is sent).

### `getCounterparties(array $properties = [], int $page = 1): Page<Counterparty>`

- NP: `getCounterparties`. Sent: `['CounterpartyProperty' => 'Sender'] + $properties`, then `Page` (always yours).
  `$properties` may override `CounterpartyProperty` and add `FindByString`.
- `Page::$limit` is 100, so `hasMore()` is true only for a page of 100 rows.

```php
$senders = $np->counterparty()->getCounterparties();
$senderRef = $senders->items[0]['Ref'] ?? null;
```

### `getCounterpartyContactPersons(string $counterpartyRef, int $page = 1): Page<ContactPerson>`

- NP: `getCounterpartyContactPersons`, sent `{Ref, Page}`.

```php
$contacts = $np->counterparty()->getCounterpartyContactPersons($senderRef);
foreach ($contacts as $contact) {
    echo $contact->Description, ' ', $contact->Phones, PHP_EOL;
}
```

### `getCounterpartyAddresses(string $counterpartyRef): list<CounterpartyAddress>`

- NP: `getCounterpartyAddresses`, sent `{Ref, CounterpartyProperty: "Sender"}`.
- Saved sender addresses (for courier pickup). An empty list is a normal answer.

```php
$addresses = $np->counterparty()->getCounterpartyAddresses($senderRef);
```

### `getCounterpartyOptions(string $counterpartyRef): CounterpartyOptions`

- NP: `getCounterpartyOptions`, sent `{Ref}`.
- Throws `InvalidResponseException('getCounterpartyOptions returned no options')` when `data` is empty.

```php
$options = $np->counterparty()->getCounterpartyOptions($senderRef);
$canPaymentControl = $options['CanAfterpaymentOnGoodsCost'] === true;
$labelTypes = $options->getAllowedMarkingTypes();   // list<MarkingType>
```

### `saveRecipient(string $firstName, string $lastName, string $phone, ?string $middleName = null): Recipient`

- NP: `Counterparty.save` (model name from the NP documentation, not yet confirmed live — see
  known-unverified.md), sent `{FirstName, MiddleName, LastName, Phone, CounterpartyType: PrivatePerson,
  CounterpartyProperty: Recipient}`; a missing middle name is sent as `""`.
- **Never retried** (write call). Nova Poshta returns the existing recipient for the same person.
- `Recipient::$Ref` → waybill `Recipient`; `Recipient::getContactPersonRef()` → waybill `ContactRecipient`.
- Throws `InvalidResponseException` when the answer has no `Ref` or no contact person `Ref`.

```php
$recipient = $np->counterparty()->saveRecipient('Іван', 'Іваненко', '380500000000');
$recipientRef = $recipient->Ref;
$contactRecipientRef = $recipient->getContactPersonRef();
```

## `Page<T>`

See [pagination.md](pagination.md). Public: `items` (`list<T>`), `totalCount` (`?int`, unreliable), `page`,
`limit`, `hasMore()`, `isEmpty()`, `count()`, iterable.

## Transports

```php
interface TransportInterface
{
    public function post(string $url, string $body): string;   // JSON API call; raw body
    public function get(string $url): string;                  // print forms; raw bytes
}
```

Both throw `TransportException` on network errors, timeouts and HTTP statuses outside 2xx. Implementations:
`CurlTransport`, `Psr18Transport`, `FakeTransport` — see [getting-started.md](getting-started.md).
A custom transport must not include URLs or request bodies in exception messages (both may contain the key).
