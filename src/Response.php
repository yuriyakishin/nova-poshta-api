<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi;

/**
 * A successful (success=true, no errors) API answer with normalized data.
 */
final class Response
{
    /**
     * @param array<mixed>         $data     normalized "data"
     * @param list<string>         $warnings
     * @param array<string, mixed> $info     "info"; the API may send [] instead of an object
     */
    public function __construct(
        public readonly array $data,
        public readonly array $warnings = [],
        public readonly array $info = [],
    ) {
    }

    /**
     * "info.totalCount". Unreliable: never use it alone to stop paging.
     *
     * @return int|null
     */
    public function getTotalCount(): ?int
    {
        $count = $this->info['totalCount'] ?? null;

        return is_numeric($count) ? (int)$count : null;
    }

    /**
     * Data rows that are objects; scalars in "data" are skipped.
     *
     * @return list<array<string, mixed>>
     */
    public function getRows(): array
    {
        return array_values(array_filter($this->data, 'is_array'));
    }

    /**
     * First data row, or null when there is none.
     *
     * @return array<string, mixed>|null
     */
    public function getFirstRow(): ?array
    {
        return $this->getRows()[0] ?? null;
    }
}
