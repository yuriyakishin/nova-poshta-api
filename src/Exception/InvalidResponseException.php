<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Exception;

/**
 * The API answered, but the answer is not usable: invalid JSON, unexpected shape, missing data.
 */
class InvalidResponseException extends NovaPoshtaException
{
}
