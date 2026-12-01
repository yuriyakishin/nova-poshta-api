<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Api;

use Yu\NovaPoshtaApi\Exception\NovaPoshtaException;
use Yu\NovaPoshtaApi\Exception\PartialResultException;
use Yu\NovaPoshtaApi\Model\TrackingStatus;

/**
 * NP model TrackingDocument.
 */
interface TrackingDocumentApiInterface
{
    public const MAX_DOCUMENTS_PER_REQUEST = 100;

    /**
     * Statuses of many waybills; split into requests of 100 automatically.
     * The phone (sender's or recipient's) unlocks full details.
     *
     * @param array<string|int, string|null> $documents waybill number => phone (optional)
     * @return array<string|int, TrackingStatus> keyed by waybill number (PHP turns numeric keys into int)
     * @throws \InvalidArgumentException when given a plain list instead of a number => phone map
     * @throws PartialResultException when a later request fails; getResult() holds the statuses fetched before it
     * @throws NovaPoshtaException
     */
    public function getStatusDocuments(array $documents): array;
}
