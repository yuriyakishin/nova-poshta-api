<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Model;

/**
 * InternetDocument.getDocumentPrice result.
 *
 * @property int|float|string|null $Cost                    delivery cost, UAH
 * @property int|float|string|null $AssessedCost
 * @property int|float|string|null $CostRedelivery
 * @property int|float|string|null $CostPack
 * @property array<mixed>|null     $TZoneInfo
 */
class DocumentPrice extends Parameters
{
}
