<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi;

/**
 * One page of a paginated list.
 *
 * @template T
 * @implements \IteratorAggregate<int, T>
 */
final class Page implements \IteratorAggregate, \Countable
{
    /**
     * @param list<T> $items
     * @param int|null $totalCount "info.totalCount" as reported, unreliable
     */
    public function __construct(
        public readonly array $items,
        public readonly ?int $totalCount,
        public readonly int $page,
        public readonly int $limit,
    ) {
    }

    /**
     * True only for a full page: totalCount is not trusted.
     *
     * @return bool
     */
    public function hasMore(): bool
    {
        return $this->limit > 0 && count($this->items) >= $this->limit;
    }

    /**
     * Whether the page has no items.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * @inheritdoc
     */
    public function count(): int
    {
        return count($this->items);
    }

    /**
     * Iterate over the items.
     *
     * @return \ArrayIterator<int, T>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->items);
    }
}
