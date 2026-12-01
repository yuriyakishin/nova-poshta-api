<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Internal;

/**
 * Turns methodProperties into plain JSON-ready arrays: nested Parameters/ArrayObject
 * become arrays, enums become their values, dates become "d.m.Y", numbers become strings, nulls are dropped.
 *
 * @internal
 */
final class RequestEncoder
{
    public const DATE_FORMAT = 'd.m.Y';

    /**
     * Encode methodProperties for the API.
     *
     * @param array<mixed> $properties
     * @return array<mixed>
     */
    public function encode(array $properties): array
    {
        $result = [];
        foreach ($properties as $key => $value) {
            $value = $this->value($value);
            if ($value !== null) {
                $result[$key] = $value;
            }
        }

        return array_is_list($properties) ? array_values($result) : $result;
    }

    /**
     * Encode one value: nested data, enums and dates; numbers go as strings.
     *
     * @param mixed $value
     * @return mixed
     */
    private function value(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \ArrayObject => $this->encode($value->getArrayCopy()),
            is_array($value) => $this->encode($value),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format(self::DATE_FORMAT),
            // the API rejects some numeric fields sent as JSON numbers ("Page is invalid format")
            is_int($value), is_float($value) => (string)$value,
            default => $value,
        };
    }
}
