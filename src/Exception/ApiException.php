<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Exception;

/**
 * The API returned success=false or a non-empty errors list.
 */
class ApiException extends NovaPoshtaException
{
    /** "To many requests": nothing was done, the same request may be sent again later. */
    public const RATE_LIMIT_ERROR_CODE = '20000401501';

    /**
     * @param list<string> $errors
     * @param list<string> $errorCodes
     */
    public function __construct(
        private readonly array $errors,
        private readonly array $errorCodes,
        private readonly string $modelName,
        private readonly string $calledMethod,
    ) {
        $text = $errors === [] ? 'Unknown error' : implode('; ', $errors);
        parent::__construct(sprintf('Nova Poshta %s.%s failed: %s', $modelName, $calledMethod, $text));
    }

    /**
     * Error messages from the answer.
     *
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Error codes from the answer.
     *
     * @return list<string>
     */
    public function getErrorCodes(): array
    {
        return $this->errorCodes;
    }

    /**
     * Whether Nova Poshta rejected the call for too many requests.
     *
     * @return bool
     */
    public function isRateLimited(): bool
    {
        return in_array(self::RATE_LIMIT_ERROR_CODE, $this->errorCodes, true);
    }

    /**
     * Nova Poshta model of the failed call.
     *
     * @return string
     */
    public function getModelName(): string
    {
        return $this->modelName;
    }

    /**
     * Nova Poshta method of the failed call.
     *
     * @return string
     */
    public function getCalledMethod(): string
    {
        return $this->calledMethod;
    }
}
