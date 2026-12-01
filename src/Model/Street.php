<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Model;

/**
 * AddressGeneral.getStreet row. Ukrainian only, there are no Ru fields.
 *
 * @property string|null $Ref
 * @property string|null $Description     e.g. "Хрещатик"
 * @property string|null $StreetsTypeRef  e.g. "Street", "Lane", "Line"
 * @property string|null $StreetsType     e.g. "вул.", "пров."
 */
class Street extends Parameters
{
}
