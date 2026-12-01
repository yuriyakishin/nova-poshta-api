# Enums

All in `Yu\NovaPoshtaApi\Enum\`. Values are exactly the API strings/ints (case-sensitive).

- **Sending:** pass the enum case anywhere in `methodProperties` / a model; it is encoded to `->value`.
  A plain string with the same value works too.
- **Parsing an API value:** `Enum::tryFrom($value)` for string enums (unknown → `null`);
  `TrackingStatusCode::fromApi($value)` for tracking codes. Never use `from()` on API data: it throws on
  values the library does not know yet.

Verification column: **live** = seen in real API answers; **docs** = taken from Nova Poshta documentation /
reference lists, not yet confirmed on the live API.

## `ServiceType` (string) — `ServiceType`, `Common.getServiceTypes`

| Case | Value | Verification |
|---|---|---|
| `DoorsDoors` | `DoorsDoors` | docs |
| `DoorsWarehouse` | `DoorsWarehouse` | docs |
| `WarehouseWarehouse` | `WarehouseWarehouse` | docs |
| `WarehouseDoors` | `WarehouseDoors` | docs |
| `WarehousePostomat` | `WarehousePostomat` | docs — existence unconfirmed; delivery to a postomat may be `WarehouseWarehouse` with a postomat `RecipientAddress` |
| `DoorsPostomat` | `DoorsPostomat` | docs — same caveat |

Check the live list with `$np->client()->call('Common', 'getServiceTypes', [], retryable: true)`.

## `CargoType` (string) — `CargoType`, `Common.getCargoTypes`

`Cargo`, `Documents`, `TiresWheels`, `Pallet`, `Parcel` — docs (confirm with `Common.getCargoTypes`).
`Money` is **not** a case: it is the `CargoType` of a `BackwardDeliveryData` entry (cash on delivery) and is
passed as the plain string `'Money'`.

## `PayerType` (string) — `PayerType`, `Common.getTypesOfPayers`

`Sender`, `Recipient`, `ThirdPerson` — docs. `ThirdPerson` requires
`CounterpartyOptions['CanPayTheThirdPerson'] === true`.

## `PaymentMethod` (string) — `PaymentMethod`, `Common.getPaymentForms`

`Cash`, `NonCash` — docs. `NonCash` requires `CounterpartyOptions['CanNonCashPayment'] === true`.

## `WarehouseCategory` (string) — `Warehouse['CategoryOfWarehouse']`

`Branch`, `Postomat`, `DropOff`, `Fulfillment`, `Store` (pickup points in shops) — all values seen in a full import; other values may appear (→ `null`).

```php
use Yu\NovaPoshtaApi\Enum\WarehouseCategory;

$category = WarehouseCategory::tryFrom((string)$warehouse['CategoryOfWarehouse']);
$isPostomat = $category === WarehouseCategory::Postomat;
```

## `MarkingType` (string) — keys of `CounterpartyOptions['PrintMarkingAllowedTypes']`

| Case | Value | Print method / type (see api-reference) |
|---|---|---|
| `M70x100` | `m70x100` | `printMarking70x100` / `pdf` |
| `M70x100A4` | `m70x100A4` | `printMarking70x100` / `pdf8` |
| `M85x85A4` | `m85x85A4` | `printMarking85x85` / `pdf8` |
| `M100x100` | `m100x100` | `printMarking100x100` / `pdf` |
| `M100x130` | `m100x130` | `printMarking100x130` / `pdf` |

Values: **live** (keys of a real `getCounterpartyOptions` answer). Value is case-sensitive:
`MarkingType::tryFrom('M85x85A4')` is `null`. The method/type mapping is **docs** only.

## `TrackingStatusCode` (int) — `TrackingStatus['StatusCode']`

Codes from Nova Poshta documentation (**docs**); full Ukrainian texts in
[../tracking-statuses.md](../tracking-statuses.md).

| Code | Case | Group |
|---|---|---|
| 1 | `Created` | — |
| 2 | `Deleted` | final |
| 3 | `NotFound` | — (not final: a fresh waybill may not be visible yet) |
| 4 | `InSenderCity` | — |
| 41 | `InSenderCityLocal` | — |
| 5 | `OnTheWayToCity` | — |
| 6 | `InRecipientCity` | — |
| 7 | `ArrivedAtWarehouse` | — |
| 8 | `ArrivedAtPostomat` | — |
| 9 | `Received` | delivered |
| 10 | `ReceivedMoneyTransferPending` | delivered |
| 11 | `ReceivedMoneyTransferPaid` | delivered |
| 12 | `BeingPacked` | — |
| 15 | `OnTheWayToUkraine` | — |
| 101 | `OnTheWayToRecipient` | — |
| 102 | `RefusedReturnOrdered` | returned |
| 103 | `Refused` | returned |
| 104 | `AddressChanged` | — |
| 105 | `StorageStopped` | returned |
| 106 | `ReceivedReturnCreated` | delivered |
| 107 | `MovedFromPickupPoint` | — |
| 111 | `DeliveryFailed` | — |
| 112 | `DeliveryRescheduled` | — |
| 124 | `Destroyed` | lost |

Methods:

| Method | Semantics |
|---|---|
| `static fromApi(mixed $value): ?self` | `int` → `tryFrom`; string of digits (after trim) → `tryFrom((int))`; anything else (`null`, `"abc"`, `"-1"`, float) → `null`; unknown code → `null` |
| `isDelivered(): bool` | 9, 10, 11, 106 |
| `isReturned(): bool` | 102, 103, 105 |
| `isLost(): bool` | 124 |
| `isFinal(): bool` | delivered ∪ returned ∪ lost ∪ {2}. Stop polling when true. |

```php
use Yu\NovaPoshtaApi\Enum\TrackingStatusCode;

$code = TrackingStatusCode::fromApi(' 9 ');          // TrackingStatusCode::Received
$code?->isDelivered();                                // true
TrackingStatusCode::fromApi('999');                   // null → treat as "in progress"
```

Prefer `TrackingStatus::getCode()` / `TrackingStatus::isFinal()` on result rows.
