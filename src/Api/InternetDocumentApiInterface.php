<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Api;

use Yu\NovaPoshtaApi\Enum\MarkingType;
use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Exception\NovaPoshtaException;
use Yu\NovaPoshtaApi\Model\DeliveryDate;
use Yu\NovaPoshtaApi\Model\DocumentPrice;
use Yu\NovaPoshtaApi\Model\InternetDocument;
use Yu\NovaPoshtaApi\Model\Parameters;

/**
 * NP model InternetDocument (waybills, ТТН).
 */
interface InternetDocumentApiInterface
{
    public const PRINT_FORMAT_PDF = 'pdf';
    public const PRINT_FORMAT_HTML = 'html';

    /**
     * Delivery cost of a parcel.
     *
     * @param Parameters $properties
     * @return DocumentPrice
     * @throws InvalidResponseException success without a price (never treated as 0)
     * @throws NovaPoshtaException
     */
    public function getDocumentPrice(Parameters $properties): DocumentPrice;

    /**
     * Estimated delivery date of a parcel.
     *
     * @param Parameters $properties
     * @return DeliveryDate
     * @throws NovaPoshtaException
     */
    public function getDocumentDeliveryDate(Parameters $properties): DeliveryDate;

    /**
     * Creates a waybill. Never retried: a retry after a timeout could create a duplicate.
     *
     * @param InternetDocument $document
     * @return InternetDocument result: Ref, IntDocNumber, CostOnSite, EstimatedDeliveryDate
     * @throws NovaPoshtaException
     */
    public function save(InternetDocument $document): InternetDocument;

    /**
     * Delete waybills. Never retried.
     *
     * @param list<string> $refs waybill Refs
     * @return list<string> Refs the API confirmed as deleted
     * @throws NovaPoshtaException
     */
    public function delete(array $refs): array;

    /**
     * Downloads waybill print forms (one file for all refs).
     * The print URL contains the API key: hand out the bytes, never the URL.
     *
     * @param list<string> $refs waybill Refs or numbers
     * @param string $format
     * @return string file bytes
     * @throws NovaPoshtaException
     */
    public function printDocuments(array $refs, string $format = self::PRINT_FORMAT_PDF): string;

    /**
     * Downloads labels (one PDF for all refs).
     *
     * @param list<string> $refs waybill Refs or numbers
     * @param MarkingType $type
     * @return string PDF bytes
     * @throws NovaPoshtaException
     */
    public function printMarkings(array $refs, MarkingType $type = MarkingType::M100x100): string;
}
