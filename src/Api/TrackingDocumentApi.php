<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Api;

use Yu\NovaPoshtaApi\Exception\NovaPoshtaException;
use Yu\NovaPoshtaApi\Exception\PartialResultException;
use Yu\NovaPoshtaApi\Model\TrackingStatus;

final class TrackingDocumentApi extends AbstractApi implements TrackingDocumentApiInterface
{
    public const MODEL = 'TrackingDocument';

    /**
     * @inheritdoc
     */
    public function getStatusDocuments(array $documents): array
    {
        // a plain list would send its indexes 0, 1, ... as waybill numbers
        if ($documents !== [] && array_is_list($documents)) {
            throw new \InvalidArgumentException('Documents must be a map of waybill number => phone or null');
        }

        $result = [];
        foreach (array_chunk($documents, self::MAX_DOCUMENTS_PER_REQUEST, true) as $chunk) {
            $list = [];
            foreach ($chunk as $number => $phone) {
                $item = ['DocumentNumber' => (string)$number];
                $phone = trim((string)$phone);
                if ($phone !== '') {
                    $item['Phone'] = $phone;
                }
                $list[] = $item;
            }

            try {
                $response = $this->client->call(self::MODEL, 'getStatusDocuments', ['Documents' => $list], true);
            } catch (NovaPoshtaException $e) {
                if ($result === []) {
                    throw $e;
                }
                throw new PartialResultException($result, $e);
            }
            foreach ($this->models($response, TrackingStatus::class) as $status) {
                if ($status['Number'] !== null) {
                    $result[(string)$status['Number']] = $status;
                }
            }
        }

        return $result;
    }
}
