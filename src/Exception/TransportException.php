<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Exception;

/**
 * Network error, timeout or non-2xx HTTP status.
 *
 * Messages never contain request URLs or bodies: print URLs and request bodies carry the API key.
 */
class TransportException extends NovaPoshtaException
{
}
