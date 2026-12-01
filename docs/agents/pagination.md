# Pagination

## `Page<T>`

```php
final class Page implements \IteratorAggregate, \Countable
{
    public readonly array $items;        // list<T>
    public readonly ?int $totalCount;    // info.totalCount as reported — UNRELIABLE, informational only
    public readonly int $page;           // page number requested
    public readonly int $limit;          // page size requested (CounterpartyApi: always 100)
    public function hasMore(): bool;     // $limit > 0 && count($items) >= $limit
    public function isEmpty(): bool;     // $items === []
    public function count(): int;
    public function getIterator(): \ArrayIterator;
}
```

- `hasMore()` is true **only for a full page**. A full last page gives `hasMore() === true`; the next
  request then returns an empty page. That costs one extra request and is intended.
- `totalCount` is ignored by every stop rule. Real answers had `totalCount: 2` for one row; it may also be
  `null` (when `info` is `[]`) or `0`.
- `getStreet()` with a too-short query returns `new Page([], 0, $page, $limit)`.

Returned by: `getCities`, `getWarehouses`, `getStreet`, `getCounterparties`,
`getCounterpartyContactPersons`.

## Generators

`AddressApiInterface::iterateCities(array $properties = [], int $pageSize = 500)` and
`iterateWarehouses(...)` walk pages `1, 2, 3, …`:

1. Fetch page N (with retries).
2. Empty page → stop.
3. If the page brings no row not already seen in this iteration →
   `InvalidResponseException('Pagination is not advancing at page N')` (loop guard against an API that
   ignores `Page` or cycles over several pages). Rows are identified by `Ref`, rows without `Ref` by
   their whole content.
4. Yield every item of the page (keys `0, 1, 2, …` continue across pages).
5. Page shorter than `$pageSize` → stop; otherwise N+1.

Properties:
- Lazy: a request happens only when iteration reaches that page. Stopping the `foreach` early stops requests.
- Argument errors (`$pageSize < 1`) are thrown on the call, before iteration.
- Errors on page N > 1 are thrown mid-iteration after earlier items were yielded — an importer must treat
  the run as failed (do not delete rows "missing" from a partial run).
- Max useful page size is not confirmed on the live API; 500 is the default.

There are no generators for counterparties/contact persons (small lists). Loop manually:

```php
$page = 1;
do {
    $contacts = $np->counterparty()->getCounterpartyContactPersons($senderRef, $page++);
    foreach ($contacts as $contact) {
        // ...
    }
} while ($contacts->hasMore());
```

## Manual paging of cities/warehouses

```php
$pageNumber = 1;
do {
    $page = $np->address()->getWarehouses(['CityRef' => $cityRef], $pageNumber++, 200);
    foreach ($page as $warehouse) {
        // ...
    }
} while ($page->hasMore());
```

Manual loops have no repeat guard; add one (remember seen `Ref`s) if you rely on it.
