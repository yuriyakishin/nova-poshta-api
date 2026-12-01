<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Internal;

/**
 * Cleans API data: trims strings, "" and the zero GUID become null,
 * zero limits become null ("no limit"), coordinates become float.
 *
 * @internal
 */
final class ResponseNormalizer
{
    public const EMPTY_GUID = '00000000-0000-0000-0000-000000000000';

    /** Fields where 0 means "not set / no limit". */
    private const ZERO_IS_NULL = [
        'TotalMaxWeightAllowed' => true,
        'PlaceMaxWeightAllowed' => true,
        'MaxDeclaredCost' => true,
    ];

    /** Dimension objects whose zero Width/Height/Length mean "no limit". */
    private const DIMENSIONS = [
        'ReceivingLimitationsOnDimensions' => true,
        'SendingLimitationsOnDimensions' => true,
    ];

    private const COORDINATES = [
        'Latitude' => true,
        'Longitude' => true,
    ];

    /**
     * Normalize answer data recursively.
     *
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public function normalize(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            $result[$key] = $this->value(is_string($key) ? $key : null, $value);
        }

        return $result;
    }

    /**
     * Normalize one value: trim strings, empty and zero GUID become null.
     *
     * @param string|null $key
     * @param mixed $value
     * @return mixed
     */
    private function value(?string $key, mixed $value): mixed
    {
        if (is_array($value)) {
            $value = $this->normalize($value);
            if ($key !== null && isset(self::DIMENSIONS[$key])) {
                return $this->dimensions($value);
            }

            return $value;
        }
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '' || $value === self::EMPTY_GUID) {
                return null;
            }
        }
        if ($key === null) {
            return $value;
        }
        if (isset(self::COORDINATES[$key])) {
            return is_numeric($value) ? (float)$value : null;
        }
        if (isset(self::ZERO_IS_NULL[$key]) && $this->isZero($value)) {
            return null;
        }

        return $value;
    }

    /**
     * Size limits with zero dimensions as null; null when all are zero.
     *
     * @param array<mixed> $dimensions
     * @return array<mixed>|null
     */
    private function dimensions(array $dimensions): ?array
    {
        $hasValue = false;
        foreach ($dimensions as $name => $size) {
            if ($this->isZero($size)) {
                $dimensions[$name] = null;
            }
            $hasValue = $hasValue || $dimensions[$name] !== null;
        }

        return $hasValue ? $dimensions : null;
    }

    /**
     * Whether the value is a numeric zero.
     *
     * @param mixed $value
     * @return bool
     */
    private function isZero(mixed $value): bool
    {
        return (is_int($value) || is_float($value) || is_string($value)) && is_numeric($value) && (float)$value === 0.0;
    }
}
