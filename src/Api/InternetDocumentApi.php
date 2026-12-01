<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Api;

use Yu\NovaPoshtaApi\ClientInterface;
use Yu\NovaPoshtaApi\Enum\MarkingType;
use Yu\NovaPoshtaApi\Exception\InvalidResponseException;
use Yu\NovaPoshtaApi\Model\DeliveryDate;
use Yu\NovaPoshtaApi\Model\DocumentPrice;
use Yu\NovaPoshtaApi\Model\InternetDocument;
use Yu\NovaPoshtaApi\Model\Parameters;
use Yu\NovaPoshtaApi\Transport\TransportInterface;

final class InternetDocumentApi extends AbstractApi implements InternetDocumentApiInterface
{
    public const MODEL = 'InternetDocument';
    public const DEFAULT_PRINT_URL = 'https://my.novaposhta.ua';

    public function __construct(
        ClientInterface $client,
        private readonly TransportInterface $transport,
        #[\SensitiveParameter] private readonly string $apiKey,
        private readonly string $printUrl = self::DEFAULT_PRINT_URL,
    ) {
        parent::__construct($client);
    }

    /**
     * @inheritdoc
     */
    public function getDocumentPrice(Parameters $properties): DocumentPrice
    {
        $row = $this->client->call(self::MODEL, 'getDocumentPrice', $properties->getArrayCopy(), true)->getFirstRow();
        if ($row === null || !isset($row['Cost'])) {
            throw new InvalidResponseException('getDocumentPrice returned no price');
        }

        return new DocumentPrice($row);
    }

    /**
     * @inheritdoc
     */
    public function getDocumentDeliveryDate(Parameters $properties): DeliveryDate
    {
        $row = $this->client->call(self::MODEL, 'getDocumentDeliveryDate', $properties->getArrayCopy(), true)->getFirstRow();
        if ($row === null || !isset($row['DeliveryDate'])) {
            throw new InvalidResponseException('getDocumentDeliveryDate returned no date');
        }

        return new DeliveryDate($row);
    }

    /**
     * @inheritdoc
     */
    public function save(InternetDocument $document): InternetDocument
    {
        $row = $this->client->call(self::MODEL, 'save', $document->getArrayCopy(), false)->getFirstRow();
        if ($row === null || !isset($row['Ref'])) {
            throw new InvalidResponseException('InternetDocument.save returned no Ref');
        }

        return new InternetDocument($row);
    }

    /**
     * @inheritdoc
     */
    public function delete(array $refs): array
    {
        $refs = self::refs($refs);
        if ($refs === []) {
            return [];
        }
        $response = $this->client->call(self::MODEL, 'delete', ['DocumentRefs' => $refs], false);

        $deleted = [];
        foreach ($response->getRows() as $row) {
            if (isset($row['Ref']) && is_string($row['Ref'])) {
                $deleted[] = $row['Ref'];
            }
        }

        return $deleted;
    }

    /**
     * @inheritdoc
     */
    public function printDocuments(array $refs, string $format = self::PRINT_FORMAT_PDF): string
    {
        if (!in_array($format, [self::PRINT_FORMAT_PDF, self::PRINT_FORMAT_HTML], true)) {
            throw new \InvalidArgumentException(sprintf('Unsupported print format "%s"', $format));
        }

        return $this->download('printDocument', $refs, $format, $format === self::PRINT_FORMAT_PDF);
    }

    /**
     * @inheritdoc
     */
    public function printMarkings(array $refs, MarkingType $type = MarkingType::M100x100): string
    {
        [$method, $printType] = match ($type) {
            MarkingType::M85x85A4 => ['printMarking85x85', 'pdf8'],
            MarkingType::M100x100 => ['printMarking100x100', 'pdf'],
            MarkingType::M70x100 => ['printMarking70x100', 'pdf'],
            MarkingType::M70x100A4 => ['printMarking70x100', 'pdf8'],
            MarkingType::M100x130 => ['printMarking100x130', 'pdf'],
        };

        return $this->download($method, $refs, $printType, true);
    }

    /**
     * Download a print form; the URL with the API key never leaves this method.
     *
     * @param string $method
     * @param list<string> $refs
     * @param string $type
     * @param bool $expectPdf
     * @return string
     * @throws \InvalidArgumentException
     * @throws \Yu\NovaPoshtaApi\Exception\NovaPoshtaException
     */
    private function download(string $method, array $refs, string $type, bool $expectPdf): string
    {
        $refs = self::refs($refs);
        if ($refs === []) {
            throw new \InvalidArgumentException('At least one waybill is required');
        }
        $url = sprintf(
            '%s/orders/%s/orders/%s/type/%s/apiKey/%s',
            rtrim($this->printUrl, '/'),
            $method,
            implode(',', array_map('rawurlencode', $refs)),
            $type,
            rawurlencode($this->apiKey),
        );

        $bytes = $this->transport->get($url);
        if ($bytes === '') {
            throw new InvalidResponseException('Print form is empty');
        }
        // on errors the print endpoint answers 200 with an HTML or JSON page
        if ($expectPdf && !str_starts_with($bytes, '%PDF')) {
            throw new InvalidResponseException('Print form is not a PDF');
        }

        return $bytes;
    }

    /**
     * Non-empty unique Refs.
     *
     * @param array<mixed> $refs
     * @return list<string>
     */
    private static function refs(array $refs): array
    {
        $result = [];
        foreach ($refs as $ref) {
            $ref = trim((string)$ref);
            if ($ref !== '') {
                $result[] = $ref;
            }
        }

        return array_values(array_unique($result));
    }
}
