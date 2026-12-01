# Recipes

End-to-end consumer tasks. Storage is shown through small consumer-side interfaces (`CityStore`, …) —
replace them with your repositories/entities. `$np` is a `Yu\NovaPoshtaApi\NovaPoshta`.

## Import all cities and warehouses into a local DB in batches

Rules: walk with generators (no `iterator_to_array` on the whole country), upsert in batches by `Ref`,
remove stale rows **only after a complete run**, keep the old data if anything fails.

```php
use Yu\NovaPoshtaApi\Api\AddressApiInterface;
use Yu\NovaPoshtaApi\Model\City;
use Yu\NovaPoshtaApi\Model\Warehouse;

interface CityStore
{
    /** @param list<array<string, mixed>> $rows */
    public function upsert(array $rows, \DateTimeImmutable $runAt): void;
    public function deleteNotSeenSince(\DateTimeImmutable $runAt): int;
    /** @param array<string, int> $countsByCityRef */
    public function updateWarehouseCounts(array $countsByCityRef): void;
}

interface WarehouseStore
{
    /** @param list<array<string, mixed>> $rows */
    public function upsert(array $rows, \DateTimeImmutable $runAt): void;
    public function deleteNotSeenSince(\DateTimeImmutable $runAt): int;
}

final class DirectoryImporter
{
    private const BATCH = 500;

    public function __construct(
        private readonly AddressApiInterface $address,
        private readonly CityStore $cities,
        private readonly WarehouseStore $warehouses,
    ) {
    }

    /**
     * @throws \Yu\NovaPoshtaApi\Exception\NovaPoshtaException nothing is deleted then
     */
    public function run(): void
    {
        $runAt = new \DateTimeImmutable();

        $batch = [];
        foreach ($this->address->iterateCities() as $city) {
            $batch[] = self::cityRow($city);
            if (count($batch) >= self::BATCH) {
                $this->cities->upsert($batch, $runAt);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $this->cities->upsert($batch, $runAt);
        }

        $counts = [];
        $batch = [];
        foreach ($this->address->iterateWarehouses() as $warehouse) {
            if ($warehouse['Ref'] === null || $warehouse['CityRef'] === null) {
                continue;
            }
            $batch[] = self::warehouseRow($warehouse);
            if ($warehouse->isSelectable()) {
                $cityRef = (string)$warehouse['CityRef'];
                $counts[$cityRef] = ($counts[$cityRef] ?? 0) + 1;
            }
            if (count($batch) >= self::BATCH) {
                $this->warehouses->upsert($batch, $runAt);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $this->warehouses->upsert($batch, $runAt);
        }

        // reached only when both walks completed
        $this->warehouses->deleteNotSeenSince($runAt);
        $this->cities->deleteNotSeenSince($runAt);
        $this->cities->updateWarehouseCounts($counts);
    }

    /** @return array<string, mixed> */
    private static function cityRow(City $city): array
    {
        return [
            'ref' => $city['Ref'],
            'name_ua' => $city['Description'],
            'name_ru' => $city['DescriptionRu'],
            'type_ua' => $city['SettlementTypeDescription'],
            'area_ref' => $city['Area'],
            'area_ua' => $city['AreaDescription'],
            'np_city_id' => is_numeric($city['CityID']) ? (int)$city['CityID'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function warehouseRow(Warehouse $w): array
    {
        $dims = $w['ReceivingLimitationsOnDimensions'];

        return [
            'ref' => $w['Ref'],
            'city_ref' => $w['CityRef'],
            'number' => is_numeric($w['Number']) ? (int)$w['Number'] : null,
            'category' => $w['CategoryOfWarehouse'],
            'type_ref' => $w['TypeOfWarehouse'],
            'post_machine_type' => $w['PostMachineType'],
            'status' => $w['WarehouseStatus'],
            'deny_to_select' => in_array($w['DenyToSelect'], [true, 1, '1'], true),
            'name_ua' => $w['Description'],
            'name_ru' => $w['DescriptionRu'],
            'address_ua' => $w['ShortAddress'],
            'postcode' => $w->getPostalCode(),
            'max_weight_total' => is_numeric($w['TotalMaxWeightAllowed']) ? (float)$w['TotalMaxWeightAllowed'] : null,
            'max_weight_place' => is_numeric($w['PlaceMaxWeightAllowed']) ? (float)$w['PlaceMaxWeightAllowed'] : null,
            'max_width' => is_array($dims) ? $dims['Width'] ?? null : null,
            'max_height' => is_array($dims) ? $dims['Height'] ?? null : null,
            'max_length' => is_array($dims) ? $dims['Length'] ?? null : null,
            'max_declared_cost' => is_numeric($w['MaxDeclaredCost']) ? (float)$w['MaxDeclaredCost'] : null,
            'schedule' => is_array($w['Schedule']) ? json_encode($w['Schedule'], JSON_UNESCAPED_UNICODE) : null,
            'latitude' => $w['Latitude'],
            'longitude' => $w['Longitude'],
        ];
    }
}
```

Notes:
- Selectable = `WarehouseStatus === 'Working'` and not `DenyToSelect`. Do not filter anything else out at
  import time (residents-only postomats, fulfillment points stay; mark them in UI).
- Run it from a console command/cron with a patient client (long timeout, default retries). The whole
  country is tens of thousands of warehouses: memory stays flat with batches.
- A per-city refresh is the same loop with `iterateWarehouses(['CityRef' => $cityRef])`.

## Selectable warehouses and postomats for a parcel

Weight in kg, sizes in cm. A point fits when every known limit is respected; `null` limits mean no limit.

```php
use Yu\NovaPoshtaApi\Enum\WarehouseCategory;
use Yu\NovaPoshtaApi\Model\Warehouse;

/**
 * @param iterable<Warehouse> $warehouses
 * @param array{Width: int, Height: int, Length: int}|null $size
 * @return list<Warehouse>
 */
function pointsForParcel(iterable $warehouses, WarehouseCategory $category, float $weightKg, ?float $declaredCost = null, ?array $size = null): array
{
    $result = [];
    foreach ($warehouses as $warehouse) {
        if (!$warehouse->isSelectable()
            || WarehouseCategory::tryFrom((string)$warehouse['CategoryOfWarehouse']) !== $category) {
            continue;
        }
        $maxWeight = $warehouse->getMaxWeight();
        if ($maxWeight !== null && $weightKg > $maxWeight) {
            continue;
        }
        $maxCost = $warehouse['MaxDeclaredCost'];
        if ($declaredCost !== null && is_numeric($maxCost) && $declaredCost > (float)$maxCost) {
            continue;
        }
        $limits = $warehouse['ReceivingLimitationsOnDimensions'];
        if ($size !== null && is_array($limits) && !fitsDimensions($size, $limits)) {
            continue;
        }
        $result[] = $warehouse;
    }
    usort($result, static fn (Warehouse $a, Warehouse $b): int => (int)$a['Number'] <=> (int)$b['Number']);

    return $result;
}

/**
 * Side by side check; a null limit means no limit on that side.
 *
 * @param array{Width: int, Height: int, Length: int} $size
 * @param array<string, int|null> $limits
 */
function fitsDimensions(array $size, array $limits): bool
{
    foreach (['Width', 'Height', 'Length'] as $side) {
        $max = $limits[$side] ?? null;
        if ($max !== null && $size[$side] > $max) {
            return false;
        }
    }

    return true;
}

$cityWarehouses = $np->address()->iterateWarehouses(['CityRef' => $cityRef]);
$postomats = pointsForParcel($cityWarehouses, WarehouseCategory::Postomat, 2.5, 1200.0, ['Width' => 20, 'Height' => 10, 'Length' => 30]);
foreach ($postomats as $postomat) {
    $label = $postomat['Description'] . ($postomat->isForResidentsOnly() ? ' (residents only)' : '');
}
```

In production apply the same rules to your local table instead of calling the API at checkout.

## Street autocomplete (courier delivery)

```php
use Yu\NovaPoshtaApi\Api\AddressApiInterface;
use Yu\NovaPoshtaApi\Exception\NovaPoshtaException;

/**
 * @return list<array{ref: string, label: string}>
 */
function suggestStreets(AddressApiInterface $address, string $cityRef, string $query): array
{
    try {
        $page = $address->getStreet($cityRef, $query, 1, 20);   // < 2 chars → empty, no request
    } catch (NovaPoshtaException) {
        return [];   // autocomplete must never break the form
    }

    $result = [];
    foreach ($page as $street) {
        if ($street['Ref'] === null || $street['Description'] === null) {
            continue;
        }
        $result[] = [
            'ref' => (string)$street['Ref'],
            'label' => trim($street['StreetsType'] . ' ' . $street['Description']),
        ];
    }

    return $result;
}
```

Use a fast client (short timeout, one retry at most) for this endpoint, debounce on the client side and
cache answers per `(cityRef, lowercase query)` for a while.

## Price and delivery date

```php
use Yu\NovaPoshtaApi\Api\InternetDocumentApiInterface;
use Yu\NovaPoshtaApi\Enum\CargoType;
use Yu\NovaPoshtaApi\Enum\ServiceType;
use Yu\NovaPoshtaApi\Exception\NovaPoshtaException;
use Yu\NovaPoshtaApi\Model\Parameters;

/**
 * @return array{cost: float, codFee: float|null, date: \DateTimeImmutable|null}|null null = cannot quote
 */
function quote(
    InternetDocumentApiInterface $documents,
    string $senderCityRef,
    string $recipientCityRef,
    ServiceType $serviceType,
    float $weightKg,
    float $declaredCost,
    ?float $codAmount = null,
): ?array {
    $request = new Parameters([
        'CitySender' => $senderCityRef,
        'CityRecipient' => $recipientCityRef,
        'ServiceType' => $serviceType,
        'CargoType' => CargoType::Parcel,
        'Weight' => $weightKg,
        'Cost' => $declaredCost,
        'SeatsAmount' => 1,
        // null is dropped from the request, so no COD → the key is simply not sent
        'RedeliveryCalculate' => $codAmount === null ? null : ['CargoType' => 'Money', 'Amount' => $codAmount],
    ]);

    try {
        $price = $documents->getDocumentPrice($request);
    } catch (NovaPoshtaException) {
        return null;
    }

    $date = null;
    try {
        $delivery = $documents->getDocumentDeliveryDate(new Parameters([
            'DateTime' => new \DateTimeImmutable('today'),
            'ServiceType' => $serviceType,
            'CitySender' => $senderCityRef,
            'CityRecipient' => $recipientCityRef,
        ]));
        $raw = $delivery['DeliveryDate'];
        if (is_array($raw) && isset($raw['date'])) {
            $date = new \DateTimeImmutable($raw['date'], new \DateTimeZone($raw['timezone'] ?? 'Europe/Kyiv'));
        }
    } catch (NovaPoshtaException) {
        // a date is optional for the customer
    }

    return [
        'cost' => (float)$price['Cost'],
        'codFee' => is_numeric($price['CostRedelivery']) ? (float)$price['CostRedelivery'] : null,
        'date' => $date,
    ];
}
```

Cache quotes (key: cities, service type, rounded weight, declared cost, COD) — tariffs change rarely and
checkout recalculates often. Never show 0 when `quote()` returns `null`.

## Create a waybill with cash on delivery

Sender data comes from the contract once (admin settings): counterparty `Ref`, contact person `Ref` and
phone, sender city `Ref`, sender warehouse `Ref`.

```php
$senders = $np->counterparty()->getCounterparties();
$sender = $senders->items[0];
$contact = $np->counterparty()->getCounterpartyContactPersons((string)$sender['Ref'])->items[0];
$options = $np->counterparty()->getCounterpartyOptions((string)$sender['Ref']);
// store: $sender['Ref'], $contact['Ref'], $contact['Phones'], plus chosen sender CityRef / warehouse Ref
```

Waybill to a warehouse, recipient pays delivery, cash on delivery of 1250 UAH:

```php
use Yu\NovaPoshtaApi\Enum\CargoType;
use Yu\NovaPoshtaApi\Enum\PayerType;
use Yu\NovaPoshtaApi\Enum\PaymentMethod;
use Yu\NovaPoshtaApi\Enum\ServiceType;
use Yu\NovaPoshtaApi\Exception\ApiException;
use Yu\NovaPoshtaApi\Exception\NovaPoshtaException;
use Yu\NovaPoshtaApi\Model\InternetDocument;
use Yu\NovaPoshtaApi\Model\Parameters;

$document = new InternetDocument([
    'PayerType' => PayerType::Recipient,
    'PaymentMethod' => PaymentMethod::Cash,
    'DateTime' => new \DateTimeImmutable('today'),          // sent as d.m.Y
    'CargoType' => CargoType::Parcel,
    'ServiceType' => ServiceType::WarehouseWarehouse,
    'Weight' => 1.2,
    'SeatsAmount' => 1,
    'OptionsSeat' => [
        new Parameters(['weight' => 1.2, 'volumetricWidth' => 20, 'volumetricLength' => 30, 'volumetricHeight' => 10]),
    ],
    'Description' => 'Order #1001',
    'Cost' => 1250,                                         // declared value, UAH

    'Sender' => $senderRef,
    'ContactSender' => $contactRef,
    'SendersPhone' => $senderPhone,
    'CitySender' => $senderCityRef,
    'SenderAddress' => $senderWarehouseRef,

    // recipient saved first: $recipient = $np->counterparty()->saveRecipient('Ім\'я', 'Прізвище', '380000000000');
    // a name and phone alone are rejected: "Recipient not selected; ContactRecipient not selected"
    'Recipient' => $recipient->Ref,
    'ContactRecipient' => $recipient->getContactPersonRef(),
    'RecipientsPhone' => '380000000000',
    'CityRecipient' => $recipientCityRef,
    'RecipientAddress' => $recipientWarehouseRef,   // *Doors: Ref from $np->address()->save(...)

    // cash on delivery (classic COD, available to private-person contracts)
    'BackwardDeliveryData' => [
        new Parameters([
            'PayerType' => PayerType::Recipient,            // who pays the money-transfer fee
            'CargoType' => 'Money',
            'RedeliveryString' => '1250',
        ]),
    ],
]);

// business contracts with CanAfterpaymentOnGoodsCost === true may use payment control instead of COD:
// $document['AfterpaymentOnGoodsCost'] = 1250; unset($document['BackwardDeliveryData']);

try {
    $created = $np->internetDocument()->save($document);   // exactly one attempt
} catch (ApiException $e) {
    $errors = $e->getErrors();                              // show to the admin; nothing was created
    throw $e;
} catch (NovaPoshtaException $e) {
    // timeout / garbage answer: the waybill MAY exist — do not resubmit automatically
    throw $e;
}

$ref = (string)$created['Ref'];
$number = (string)$created['IntDocNumber'];                 // tracking number for the customer
$costOnSite = $created['CostOnSite'];
$estimated = $created['EstimatedDeliveryDate'] === null
    ? null
    : \DateTimeImmutable::createFromFormat('!d.m.Y', (string)$created['EstimatedDeliveryDate']);
```

Persist `Ref` + `IntDocNumber` immediately (you need `Ref` for print/delete).

### Print the waybill and labels

```php
use Yu\NovaPoshtaApi\Enum\MarkingType;

$pdf = $np->internetDocument()->printDocuments([$ref]);
file_put_contents($storageDir . '/' . $ref . '.pdf', $pdf);   // serve this file to the admin, never the NP URL

$allowed = $options->getAllowedMarkingTypes();
$type = in_array(MarkingType::M100x100, $allowed, true) ? MarkingType::M100x100 : ($allowed[0] ?? MarkingType::M100x100);
$labels = $np->internetDocument()->printMarkings([$ref], $type);
file_put_contents($storageDir . '/' . $ref . '-label.pdf', $labels);
```

Download the PDF right after `save()` and keep it; downloads are not retried by the library, so catch
`NovaPoshtaException` and let the admin retry the download.

### Delete

```php
$deleted = $np->internetDocument()->delete([$ref]);
if (!in_array($ref, $deleted, true)) {
    // not deleted (already in transit, foreign ref, …)
}
```

## Bulk tracking update and final statuses

```php
use Yu\NovaPoshtaApi\Api\TrackingDocumentApiInterface;
use Yu\NovaPoshtaApi\Exception\NovaPoshtaException;

interface ShipmentStore
{
    /** @return array<string, string|null> waybill number => recipient phone, only rows with is_final = 0 */
    public function findOpen(int $limit): array;
    public function updateStatus(string $number, ?int $code, ?string $text, bool $isFinal): void;
}

function updateTracking(TrackingDocumentApiInterface $tracking, ShipmentStore $store): void
{
    $open = $store->findOpen(1000);
    foreach (array_chunk($open, TrackingDocumentApiInterface::MAX_DOCUMENTS_PER_REQUEST, true) as $chunk) {
        try {
            $statuses = $tracking->getStatusDocuments($chunk);
        } catch (NovaPoshtaException) {
            continue;   // keep previous statuses; next run retries
        }
        foreach (array_keys($chunk) as $number) {
            $status = $statuses[$number] ?? null;
            if ($status === null) {
                continue;
            }
            $store->updateStatus(
                (string)$number,
                $status->getCode()?->value,
                $status['Status'] === null ? null : (string)$status['Status'],
                $status->isFinal(),
            );
        }
    }
}
```

- Chunking yourself (as above) lets the remaining batches continue after one fails.
  `getStatusDocuments()` also chunks internally; on a later failure it throws `PartialResultException`
  whose `getResult()` keeps the statuses already fetched.
- `array_chunk(..., true)` preserves keys, but PHP has already turned numeric-string keys into `int`;
  cast back with `(string)$number`.
- Final = `isFinal()`: delivered (9, 10, 11, 106), returned (102, 103, 105), lost (124), deleted (2).
  `NotFound` (3) and unknown codes are not final — add your own cut-off (e.g. stop polling a number that
  stays `NotFound` for several days).
- Use `$status->getCode()?->isDelivered()` / `isReturned()` to drive order state changes.
