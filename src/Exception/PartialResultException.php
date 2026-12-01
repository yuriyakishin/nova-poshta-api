<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Exception;

/**
 * A multi-request call failed part way; the results fetched before the failure are kept.
 */
class PartialResultException extends NovaPoshtaException
{
    /**
     * @param array<array-key, mixed> $result
     */
    public function __construct(
        private readonly array $result,
        NovaPoshtaException $previous,
    ) {
        parent::__construct($previous->getMessage(), (int)$previous->getCode(), $previous);
    }

    /**
     * Results received before the failure.
     *
     * @return array<array-key, mixed>
     */
    public function getResult(): array
    {
        return $this->result;
    }
}
