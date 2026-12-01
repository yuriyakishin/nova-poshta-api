# Models

All models live in `Yu\NovaPoshtaApi\Model\` and extend `Parameters`, an empty subclass of
`Laminas\Stdlib\Parameters` (an `\ArrayObject` with `ARRAY_AS_PROPS`).

## Working with `Parameters`

```php
use Yu\NovaPoshtaApi\Model\City;

$city = new City(['Ref' => 'r', 'Description' => 'Київ']);

$city->Ref;                 // 'r'      property access
$city['Description'];       // 'Київ'   array access
$city->Missing;             // null     missing field → null, no warning
$city['Missing'];           // null
$city->get('Missing', '-'); // '-'      default for missing keys (a key that exists with null returns null)
$city->Area = 'a';          // write as property …
$city->set('CityID', '4');  // … or via set() (chainable)
$city->toArray();           // ['Ref' => 'r', 'Description' => 'Київ', 'Area' => 'a', 'CityID' => '4']
$city->getArrayCopy();      // same as toArray()
count($city);               // 4
foreach ($city as $field => $value) { /* … */ }
```

Rules:
- Field names are exactly Nova Poshta's (case-sensitive): `CityRef`, not `cityRef`.
- No field is guaranteed. Always handle `null`.
- Values keep the API types after normalization: most scalars are strings (`"1"`, `"1000"`), some are
  `int`/`float`/`bool`, nested objects are arrays. Cast explicitly when storing.
- `@property` tags are honoured by IDEs and PHPStan (`Parameters` declares `__get/__set/__isset/__unset`
  for that; at runtime `ArrayObject::ARRAY_AS_PROPS` serves the access). A field **not** declared with
  `@property` on the model is reported by PHPStan as undefined — read it as `$model['Field']` (typed `mixed`).
- Models are mutable. `InternetDocumentApi::save()` returns a new object and never modifies the input.

## Normalization

Every value in a successful response `data` passes `Internal\ResponseNormalizer` (recursively, nested
arrays included) before a model is built:

| Input | Result |
|---|---|
| any string | trimmed (`"Біла Церква "` → `"Біла Церква"`) |
| `""`, whitespace only | `null` |
| `"00000000-0000-0000-0000-000000000000"` | `null` |
| `TotalMaxWeightAllowed`, `PlaceMaxWeightAllowed`, `MaxDeclaredCost` equal to 0 (`0`, `"0"`, `"0.00"`) | `null` = no limit |
| `ReceivingLimitationsOnDimensions` / `SendingLimitationsOnDimensions` | each zero `Width`/`Height`/`Length` → `null`; all null → whole field `null` |
| `Latitude`, `Longitude` | `float`, or `null` if not numeric |
| other zeros (`"0"`, `0`), `false` | kept as is |

Nothing else is converted: `"1"` stays `"1"`, `"29000"` stays a string, booleans stay booleans.
`Response::$info` and `warnings` are not normalized.

## `City` — `AddressGeneral.getCities` row

| Field | Example / meaning |
|---|---|
| `Ref` | city GUID — use it everywhere as `CityRef`, `CitySender`, `CityRecipient` |
| `Description`, `DescriptionRu` | `"Київ"`, `"Киев"` (Ru may be `null`) |
| `Area` | region GUID (may be `null`) |
| `AreaDescription`, `AreaDescriptionRu` | `"Київська"` |
| `SettlementType` | GUID |
| `SettlementTypeDescription`, `SettlementTypeDescriptionRu` | `"місто"`, `"город"` |
| `CityID` | numeric string, `"4"` |
| `IsBranch` | `"1"`/`"0"` |

No helper methods.

## `Warehouse` — `AddressGeneral.getWarehouses` row

Branch, postomat, drop-off point or fulfillment warehouse.

| Field | Meaning |
|---|---|
| `Ref`, `CityRef` | GUIDs |
| `Number` | string, `"1"`, `"10001"` |
| `Description`, `DescriptionRu` | full name, e.g. `"Відділення №1: вул. Тестова, 1"` |
| `ShortAddress`, `ShortAddressRu` | `"Київ, вул. Тестова, 1"` |
| `TypeOfWarehouse` | type GUID |
| `CategoryOfWarehouse` | `Branch` / `Postomat` / `DropOff` / `Fulfillment` / `Store` → `Enum\WarehouseCategory` |
| `PostMachineType` | e.g. `FullDayService`, `ForResidentsOfEntrance`; `null` for non-postomats |
| `WarehouseStatus` | e.g. `Working` |
| `DenyToSelect` | `"1"` = a waybill to this point is not allowed |
| `PostalCodeUA` | may lack the leading zero — use `getPostalCode()` |
| `TotalMaxWeightAllowed`, `PlaceMaxWeightAllowed` | kg as string, `null` = no limit |
| `MaxDeclaredCost` | UAH as string, `null` = no limit |
| `ReceivingLimitationsOnDimensions`, `SendingLimitationsOnDimensions` | `{Width, Height, Length}` in cm (int or `null` each), or `null` |
| `Schedule` | `{"Monday": "08:00-20:00", …}` |
| `Latitude`, `Longitude` | `float|null` |
| `PaymentAccess`, `CanGetMoneyTransfer` | `"1"`/`"0"` |
| `Phone` and others | any other NP field is available by name |

Constants: `Warehouse::STATUS_WORKING = 'Working'`, `Warehouse::POST_MACHINE_FOR_RESIDENTS = 'ForResidentsOfEntrance'`.

### Helpers

| Method | Exact semantics |
|---|---|
| `isSelectable(): bool` | `WarehouseStatus === 'Working'` (strict) **and** `DenyToSelect` is not `true`/`1`/`"1"`. Nothing else is checked (residents-only postomats and fulfillment points are selectable). |
| `isForResidentsOnly(): bool` | `PostMachineType === 'ForResidentsOfEntrance'`. Such postomats are meant to be shown with a note, not hidden. |
| `getPostalCode(): ?string` | `null` for `null`/`""`; trimmed; all-digit values left-padded with zeros to 5 (`"1001"` → `"01001"`, `7` → `"00007"`); longer or non-digit values returned as is (`"123456"`). |
| `getMaxWeight(): ?float` | `TotalMaxWeightAllowed` if numeric and > 0, else `PlaceMaxWeightAllowed` if numeric and > 0, else `null` (no limit). |

Dimension limit for a parcel: read `ReceivingLimitationsOnDimensions` (point receives the parcel for
the recipient); a `null` side means no limit on that side.

## `Street` — `AddressGeneral.getStreet` row

| Field | Example |
|---|---|
| `Ref` | GUID |
| `Description` | `"Хрещатик"` (Ukrainian only, there are no Ru fields) |
| `StreetsTypeRef` | `"Street"`, `"Lane"`, `"Line"`, … |
| `StreetsType` | `"вул."`, `"пров."`, … |

Display name: `StreetsType . ' ' . Description`.

## `DocumentPrice` — `InternetDocument.getDocumentPrice` result

| Field | Meaning |
|---|---|
| `Cost` | delivery cost, UAH (`int`/`float`/string) — always present when returned by the library |
| `AssessedCost` | declared value used for the calculation |
| `CostRedelivery` | cost of returning COD money (when `RedeliveryCalculate` is sent) |
| `CostPack` | packing cost |
| `TZoneInfo` | tariff zone info, array |

## `DeliveryDate` — `InternetDocument.getDocumentDeliveryDate` result

`DeliveryDate`: array `{date: "Y-m-d H:i:s.u", timezone_type: int, timezone: string}` (PHP `DateTime`
serialization). Always present when returned by the library.

## `InternetDocument` — waybill (ТТН)

Used both as the `save()` request and as its result. Values may be enums, `\DateTimeInterface`
(sent as `d.m.Y`), nested `Parameters` or arrays; `null` fields are not sent.

Request fields documented on the class (NP names): `PayerType`, `PaymentMethod`, `DateTime`, `CargoType`,
`ServiceType`, `Weight`, `SeatsAmount`, `Description`, `Cost`, `CitySender`, `Sender`, `SenderAddress`,
`ContactSender`, `SendersPhone`, `CityRecipient`, `RecipientAddress`, `RecipientName`, `RecipientType`,
`RecipientsPhone`, `OptionsSeat` (list of seats with `volumetricWidth`/`volumetricLength`/`volumetricHeight`/`weight`),
`BackwardDeliveryData` (cash on delivery), `AfterpaymentOnGoodsCost` (payment control amount).
Any other NP field can be set by name.

Result fields: `Ref`, `IntDocNumber` (the tracking number, e.g. `"20450000000001"`), `CostOnSite`,
`EstimatedDeliveryDate` (`"30.11.2026"`, `d.m.Y`), `TypeDocument`.

## `TrackingStatus` — `TrackingDocument.getStatusDocuments` row

| Field | Meaning |
|---|---|
| `Number` | waybill number |
| `StatusCode` | numeric string, `"9"` → use `getCode()` |
| `Status` | human text (Ukrainian) |
| `ScheduledDeliveryDate`, `ActualDeliveryDate`, `RecipientDateTime` | date strings, e.g. `"2026-11-29 12:00:00"` |
| `WarehouseRecipient`, `WarehouseRecipientRef` | destination point |
| `DocumentCost`, `AfterpaymentOnGoodsCost` | amounts |

Most fields beyond `Number`/`StatusCode`/`Status` are filled only when a matching phone was sent.

| Method | Semantics |
|---|---|
| `getCode(): ?TrackingStatusCode` | `TrackingStatusCode::fromApi($this['StatusCode'])`; unknown/absent → `null` |
| `isFinal(): bool` | `getCode()?->isFinal() ?? false` — unknown codes are never final |

## `Counterparty` — `CounterpartyGeneral.getCounterparties` row

`Ref`, `Description`, `Counterparty`, `City`, `CityDescription`, `FirstName`, `LastName`, `MiddleName`,
`CounterpartyFullName`, `OwnershipFormRef`, `OwnershipFormDescription`, `EDRPOU`,
`CounterpartyType` (`PrivatePerson`, `Organization`), `TrustedCounterpartyType`.
For a private-person sender most of these are `null` (empty strings and zero GUIDs normalized).
`Ref` is the `Sender` value of a waybill.

## `ContactPerson` — `getCounterpartyContactPersons` row

`Ref` (→ `ContactSender`), `Description` (full name), `FirstName`, `LastName`, `MiddleName`,
`Phones` (→ `SendersPhone`; format with several numbers is unverified), `Email`.

## `CounterpartyAddress` — `getCounterpartyAddresses` row

`Ref`, `Description`, `CityRef`, `CityDescription`, `StreetRef`, `StreetDescription`, `BuildingRef`,
`BuildingDescription`, `Flat`.

## `CounterpartyOptions` — `getCounterpartyOptions` row

What the sender's contract allows. Booleans are real `bool`s. Notable fields:

| Field | Meaning |
|---|---|
| `CanAfterpaymentOnGoodsCost` | payment control (`AfterpaymentOnGoodsCost`) is available — business contracts only |
| `AfterpaymentType` | e.g. `"PostFinance"` |
| `CanNonCashPayment` | `PaymentMethod::NonCash` allowed |
| `CanPayTheThirdPerson` | `PayerType::ThirdPerson` allowed |
| `CanSentFromPostomat` | sending from a postomat allowed |
| `PrintMarkingAllowedTypes` | `{"m70x100": false, "m85x85A4": true, "m100x100": true, …}` |

About 50 more boolean flags are present (see `tests/Fixtures/counterparty_options.json`).

`getAllowedMarkingTypes(): list<MarkingType>` — from `PrintMarkingAllowedTypes`: in map form keys whose
value is `true`/`1`/`"1"`; in list form (`["m100x100"]`) every entry. Unknown names are skipped; order as
in the answer; `[]` if the field is absent.
