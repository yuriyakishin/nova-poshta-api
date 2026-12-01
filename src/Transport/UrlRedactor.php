<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Transport;

/**
 * Removes API keys from text that may end up in exceptions or logs.
 *
 * @internal
 */
final class UrlRedactor
{
    /**
     * Hide the API key in a URL or message before it is logged or thrown.
     *
     * @param string $text
     * @return string
     */
    public static function redact(string $text): string
    {
        return (string)preg_replace('~(apiKey[/=:"\s]+)[^/&"\s]+~i', '$1***', $text);
    }
}
