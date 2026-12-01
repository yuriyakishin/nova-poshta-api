<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Transport;

use Yu\NovaPoshtaApi\Exception\TransportException;

/**
 * In-memory transport for tests: replays queued responses and records requests.
 */
final class FakeTransport implements TransportInterface
{
    /** @var list<string|TransportException> */
    private array $queue = [];

    /** @var list<array{method: string, url: string, body: string|null}> */
    private array $requests = [];

    /**
     * Queue a raw answer body.
     *
     * @param string $body
     * @return $this
     */
    public function addResponse(string $body): self
    {
        $this->queue[] = $body;

        return $this;
    }

    /**
     * Queue an answer encoded as JSON.
     *
     * @param array<mixed> $response
     * @return $this
     */
    public function addJsonResponse(array $response): self
    {
        return $this->addResponse(json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Queues a successful API answer with the given data rows.
     *
     * @param array<mixed> $data
     * @param array<string, mixed> $info
     * @return $this
     */
    public function addSuccess(array $data = [], array $info = []): self
    {
        return $this->addJsonResponse([
            'success' => true,
            'data' => $data,
            'errors' => [],
            'warnings' => [],
            'info' => $info,
            'errorCodes' => [],
            'warningCodes' => [],
        ]);
    }

    /**
     * Queue a transport failure.
     *
     * @param TransportException|string $error
     * @return $this
     */
    public function addFailure(string|TransportException $error = 'Connection timed out'): self
    {
        $this->queue[] = is_string($error) ? new TransportException($error) : $error;

        return $this;
    }

    /**
     * @inheritdoc
     */
    public function post(string $url, string $body): string
    {
        $this->requests[] = ['method' => 'POST', 'url' => $url, 'body' => $body];

        return $this->next();
    }

    /**
     * @inheritdoc
     */
    public function get(string $url): string
    {
        $this->requests[] = ['method' => 'GET', 'url' => $url, 'body' => null];

        return $this->next();
    }

    /**
     * All requests sent so far.
     *
     * @return list<array{method: string, url: string, body: string|null}>
     */
    public function getRequests(): array
    {
        return $this->requests;
    }

    /**
     * Number of requests sent so far.
     *
     * @return int
     */
    public function getRequestCount(): int
    {
        return count($this->requests);
    }

    /**
     * Decoded JSON body of the request at $index (last one by default).
     *
     * @param int $index
     * @return array<string, mixed>
     */
    public function getRequestPayload(int $index = -1): array
    {
        $request = $this->requests[$index < 0 ? count($this->requests) + $index : $index] ?? null;
        if ($request === null || $request['body'] === null) {
            throw new \LogicException('No POST request at this index');
        }

        return json_decode($request['body'], true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Whether queued answers are left unused.
     *
     * @return bool
     */
    public function hasPendingResponses(): bool
    {
        return $this->queue !== [];
    }

    /**
     * Take the next queued answer.
     *
     * @return string
     * @throws TransportException
     * @throws \LogicException
     */
    private function next(): string
    {
        if ($this->queue === []) {
            throw new \LogicException('FakeTransport: no queued response for this request');
        }
        $next = array_shift($this->queue);
        if ($next instanceof TransportException) {
            throw $next;
        }

        return $next;
    }
}
