<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Yu\NovaPoshtaApi\Exception\ApiException;
use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Exception\TransportException;
use Yu\NovaPoshtaApi\Internal\RequestEncoder;
use Yu\NovaPoshtaApi\Internal\ResponseNormalizer;
use Yu\NovaPoshtaApi\Transport\TransportInterface;

final class Client implements ClientInterface
{
    public const DEFAULT_URL = 'https://api.novaposhta.ua/v2.0/json/';

    /** Pauses before each retry, seconds; a retry follows a network error or a rate-limit answer. */
    public const DEFAULT_RETRY_DELAYS = [1, 2];

    private readonly LoggerInterface $logger;
    private readonly RequestEncoder $encoder;
    private readonly ResponseNormalizer $normalizer;

    /**
     * @param list<int|float> $retryDelays one entry per retry of a retryable call
     */
    public function __construct(
        #[\SensitiveParameter] private readonly string $apiKey,
        private readonly TransportInterface $transport,
        ?LoggerInterface $logger = null,
        private readonly string $url = self::DEFAULT_URL,
        private readonly array $retryDelays = self::DEFAULT_RETRY_DELAYS,
    ) {
        $this->logger = $logger ?? new NullLogger();
        $this->encoder = new RequestEncoder();
        $this->normalizer = new ResponseNormalizer();
    }

    /**
     * @inheritdoc
     */
    public function call(string $modelName, string $calledMethod, array $methodProperties = [], bool $retryable = false): Response
    {
        $properties = $this->encoder->encode($methodProperties);
        $body = json_encode([
            'apiKey' => $this->apiKey,
            'modelName' => $modelName,
            'calledMethod' => $calledMethod,
            // the API expects an object, json_encode([]) would give a list
            'methodProperties' => $properties === [] ? new \stdClass() : $properties,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        $context = ['model' => $modelName, 'method' => $calledMethod];
        $started = microtime(true);
        $attempt = 0;

        while (true) {
            $attempt++;
            $delay = $retryable ? ($this->retryDelays[$attempt - 1] ?? null) : null;
            try {
                $raw = $this->transport->post($this->url, $body);
            } catch (TransportException $e) {
                $this->logger->warning('Nova Poshta API transport error', $context + [
                    'attempt' => $attempt,
                    'will_retry' => $delay !== null,
                    'error' => $e->getMessage(),
                ]);
                if ($delay === null) {
                    throw $e;
                }
                $this->pause($delay);
                continue;
            }

            try {
                $response = $this->parse($raw, $modelName, $calledMethod);
                break;
            } catch (ApiException $e) {
                $willRetry = $delay !== null && $e->isRateLimited();
                // a rate-limited call that is retried is not a failure yet
                $this->logger->log($willRetry ? 'warning' : 'error', 'Nova Poshta API call failed', $context + [
                    'attempts' => $attempt,
                    'duration_ms' => $this->elapsedMs($started),
                    'success' => false,
                    'error_codes' => $e->getErrorCodes(),
                    'will_retry' => $willRetry,
                ]);
                if (!$willRetry) {
                    throw $e;
                }
                $this->pause($delay);
            } catch (InvalidResponseException $e) {
                $this->logger->error('Nova Poshta API invalid response', $context + [
                    'attempts' => $attempt,
                    'duration_ms' => $this->elapsedMs($started),
                    'success' => false,
                    'error' => $e->getMessage(),
                ]);
                throw $e;
            }
        }

        $context += ['attempts' => $attempt, 'duration_ms' => $this->elapsedMs($started)];

        $this->logger->info('Nova Poshta API call', $context + ['success' => true]);
        if ($response->warnings !== []) {
            $this->logger->warning('Nova Poshta API warnings', $context + ['warnings' => $response->warnings]);
        }

        return $response;
    }

    /**
     * Wait before a retry.
     *
     * @param int|float $seconds
     * @return void
     */
    private function pause(int|float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int)($seconds * 1_000_000));
        }
    }

    /**
     * Milliseconds since the start time.
     *
     * @param float $started
     * @return int
     */
    private function elapsedMs(float $started): int
    {
        return (int)round((microtime(true) - $started) * 1000);
    }

    /**
     * Decode the answer; an unsuccessful one becomes an exception.
     *
     * @param string $raw
     * @param string $modelName
     * @param string $calledMethod
     * @return Response
     * @throws InvalidResponseException
     * @throws ApiException
     */
    private function parse(string $raw, string $modelName, string $calledMethod): Response
    {
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidResponseException('Nova Poshta response is not valid JSON: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($decoded) || !array_key_exists('success', $decoded)) {
            throw new InvalidResponseException('Nova Poshta response has no "success" field');
        }

        $errors = $this->messages($decoded['errors'] ?? []);
        if ($decoded['success'] !== true || $errors !== []) {
            throw new ApiException($errors, $this->messages($decoded['errorCodes'] ?? []), $modelName, $calledMethod);
        }

        $data = $decoded['data'] ?? [];
        $info = $decoded['info'] ?? [];

        return new Response(
            $this->normalizer->normalize(is_array($data) ? $data : []),
            $this->messages($decoded['warnings'] ?? []),
            is_array($info) ? $info : [],
        );
    }

    /**
     * Errors and warnings come as a list or as a code => text map.
     *
     * @param mixed $value
     * @return list<string>
     */
    private function messages(mixed $value): array
    {
        if (is_string($value)) {
            $value = [$value];
        }
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        array_walk_recursive($value, static function (mixed $item) use (&$result): void {
            if (is_scalar($item) && (string)$item !== '') {
                $result[] = (string)$item;
            }
        });

        return $result;
    }
}
