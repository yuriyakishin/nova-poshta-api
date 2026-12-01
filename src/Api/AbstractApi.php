<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Api;

use Yu\NovaPoshtaApi\ClientInterface;
use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Model\Parameters;
use Yu\NovaPoshtaApi\Page;
use Yu\NovaPoshtaApi\Response;

/**
 * @internal
 */
abstract class AbstractApi
{
    public function __construct(protected readonly ClientInterface $client)
    {
    }

    /**
     * Answer rows as models of the class.
     *
     * @template T of Parameters
     * @param Response $response
     * @param class-string<T> $class
     * @return list<T>
     */
    protected function models(Response $response, string $class): array
    {
        return array_map(static fn (array $row): Parameters => new $class($row), $response->getRows());
    }

    /**
     * Answer rows as a page of models of the class.
     *
     * @template T of Parameters
     * @param Response $response
     * @param class-string<T> $class
     * @param int $page
     * @param int $limit
     * @return Page<T>
     */
    protected function page(Response $response, string $class, int $page, int $limit): Page
    {
        return new Page($this->models($response, $class), $response->getTotalCount(), $page, $limit);
    }

    /**
     * Walks pages until an empty or short one; info.totalCount is not trusted.
     *
     * @template T of Parameters
     * @param callable(int $page): Page<T> $fetch
     * @return \Generator<int, T>
     */
    protected function iterate(callable $fetch): \Generator
    {
        $seen = [];
        for ($pageNumber = 1; ; $pageNumber++) {
            $page = $fetch($pageNumber);
            if ($page->isEmpty()) {
                return;
            }

            // guards against an API that ignores Page and repeats already returned rows forever
            $new = false;
            foreach ($page->items as $item) {
                $key = $item['Ref'] ?? md5(serialize($item->getArrayCopy()));
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $new = true;
                }
            }
            if (!$new) {
                throw new InvalidResponseException(sprintf('Pagination is not advancing at page %d', $pageNumber));
            }

            foreach ($page->items as $item) {
                yield $item;
            }
            if (!$page->hasMore()) {
                return;
            }
        }
    }

    /**
     * Reject a non-positive page or limit.
     *
     * @param int $page
     * @param int $limit
     * @return void
     * @throws \InvalidArgumentException
     */
    protected static function assertPageArgs(int $page, int $limit): void
    {
        if ($page < 1 || $limit < 1) {
            throw new \InvalidArgumentException('Page and limit must be positive');
        }
    }
}
