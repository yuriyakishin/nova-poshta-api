<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Model;

/**
 * Base of all models: fields by Nova Poshta names, as properties or array keys.
 * A missing field reads as null.
 *
 * @extends \Laminas\Stdlib\Parameters<string, mixed>
 */
class Parameters extends \Laminas\Stdlib\Parameters
{
    // ARRAY_AS_PROPS serves property access before these run; they exist so that
    // static analysers apply the @property tags of subclasses
    /**
     * Read a field; a missing one is null.
     *
     * @param string $name
     * @return mixed
     */
    public function __get(string $name): mixed
    {
        return $this->offsetGet($name);
    }

    /**
     * Write a field.
     *
     * @param string $name
     * @param mixed $value
     * @return void
     */
    public function __set(string $name, mixed $value): void
    {
        $this->offsetSet($name, $value);
    }

    /**
     * Whether the field exists.
     *
     * @param string $name
     * @return bool
     */
    public function __isset(string $name): bool
    {
        return $this->offsetExists($name);
    }

    /**
     * Remove a field.
     *
     * @param string $name
     * @return void
     */
    public function __unset(string $name): void
    {
        $this->offsetUnset($name);
    }
}
