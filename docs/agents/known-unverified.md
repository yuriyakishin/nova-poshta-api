# Known and unverified behaviour

What the library relies on, split into confirmed on the live API and not yet confirmed. Treat everything in
the second list as an assumption: verify before building features that depend on it, and keep the
consumer tolerant (nullable fields, `tryFrom`, no hard failure on unknown values).

## Confirmed on the live API

- `AddressGeneral.getStreet` works with a city `Ref` from `getCities` + `FindByString` (beginning of a
  word). Answer rows: `Description`, `Ref`, `StreetsTypeRef` (`Street`/`Lane`/`Line`…), `StreetsType`
  (`вул.`, `пров.`); Ukrainian only. Strings come with trailing spaces (hence trimming).
- `getStreet` with an empty `Limit` returns every street of the city (hence numeric `Limit` always).
- `searchSettlementStreets` needs a `SettlementRef`, which `getCities` does not return — that is why
  `getStreet` is used.
- `info` can be `[]` instead of an object.
- `info.totalCount` is unreliable (contact persons: `totalCount: 2` with one row).
- `getCounterpartyOptions` answer shape (see `tests/Fixtures/counterparty_options.json`): for a
  private-person contract `CanAfterpaymentOnGoodsCost = false`, `AfterpaymentType = "PostFinance"`;
  `PrintMarkingAllowedTypes` is a map `{"m100x100": true, …}` with the five `MarkingType` keys.
- Empty strings and the zero GUID appear in real answers (counterparties, cities).
- `Common.getServiceTypes` returns exactly the six `ServiceType` cases (incl. `WarehousePostomat`, `DoorsPostomat`);
  `Common.getCargoTypes` returns exactly the five `CargoType` cases.
- A full `getWarehouses` import (2026-11-27, 55 476 points) has five `CategoryOfWarehouse` values: `Postomat`
  40 324, `Store` 9 118 ("Пункт приймання-видачі" in shops, same `TypeOfWarehouse` as branches), `Branch` 3 623,
  `DropOff` 2 334, `Fulfillment` 77. The API rate-limits page bursts (code `20000401501`) and sometimes drops
  connections (`SSL connection timeout`) during a long import.
- Tracking: an unknown number comes back as a row with `StatusCode` 3 and `Status` "Номер не знайдено" (not missing).
- `getCities` and `getWarehouses` work with the model name `AddressGeneral` and `Limit = 500`: the full
  import above pages through both with these settings. Whether 500 is the fastest page size is not measured.
- `InternetDocument.save` without a recipient counterparty (only `RecipientName` + `RecipientType` +
  `RecipientsPhone` + `CityRecipient` + `RecipientAddress`) is rejected: "Recipient not selected;
  ContactRecipient not selected". Save the recipient first (`saveRecipient()`), then pass its refs.
- `getCities` with `Page` sent as a JSON number fails with "Page is invalid format"; the request encoder
  therefore sends every int/float as a string (`1` → `"1"`, `1.5` → `"1.5"`), as the NP documentation examples do.

## Not verified yet

| Topic | Assumption in the library / docs | How to check |
|---|---|---|
| Recipient save | `Counterparty.save` (model `Counterparty`) with `CounterpartyType: PrivatePerson`, `CounterpartyProperty: Recipient` answers with the counterparty and `ContactPerson.data[0].Ref`; names may have to be Cyrillic | one `saveRecipient()` call |
| Door address save | `Address.save` (model `Address`) with `CounterpartyRef`, `StreetRef`, `BuildingNumber`, `Flat` answers with `Ref` | one `save()` call |
| Doors waybill | for `*Doors` service types `RecipientAddress` is the `Ref` from `Address.save` of the recipient | test `save` + `delete` with courier delivery |
| Counterparty paging | lists are paged by the API in pages of 100 (`CounterpartyApiInterface::PAGE_SIZE`), no `Limit` | sender with > 100 contacts |
| `ContactPerson['Phones']` | format with several numbers (separator) unknown | contact with two phones |
| `delete` answer | rows `[{"Ref": "…"}]` for each deleted waybill | test `save` + `delete` |
| Print URLs | `/orders/printDocument/orders/{refs}/type/{pdf|html}/apiKey/{key}` and marking methods/types (`printMarking85x85` + `pdf8`, `printMarking70x100` + `pdf8` for A4, …); refs or numbers both accepted; errors come as HTTP 200 HTML/JSON | download each format once |
| Tracking | extended fields need a matching phone; `Number` in the answer equals the requested number exactly | tracking call with known, unknown and phone-less numbers |
| Tracking codes | the 24 codes and their grouping (final/delivered/returned/lost) come from NP documentation | observe real transitions |
| `PostMachineType` | `ForResidentsOfEntrance` marks residents-only postomats | full import |
| `RedeliveryCalculate` | `{CargoType: "Money", Amount}` in `getDocumentPrice` returns `CostRedelivery` | price call with COD |
| `getDocumentDeliveryDate` | `DeliveryDate` is a PHP-style `{date, timezone_type, timezone}` object | live call |
| `BackwardDeliveryData` | `PayerType` + `CargoType: "Money"` + `RedeliveryString` is the full COD entry | test `save` |
| Error codes | rate limit = `20000401501` (confirmed); wrong key, invalid phone not catalogued | — |
| Finding a waybill after a `save` timeout | e.g. `InternetDocument.getDocumentList` via `client()->call()` | live call |
