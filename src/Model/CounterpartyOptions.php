<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Model;

use Yu\NovaPoshtaApi\Enum\MarkingType;

/**
 * CounterpartyGeneral.getCounterpartyOptions row: what the contract allows.
 *
 * @property bool|null   $CanAfterpaymentOnGoodsCost  payment control (business contracts only)
 * @property string|null $AfterpaymentType
 * @property bool|null   $CanNonCashPayment
 * @property bool|null   $CanPayTheThirdPerson
 * @property bool|null   $CanSentFromPostomat
 * @property array<string, bool>|null $PrintMarkingAllowedTypes  e.g. {"m100x100": true}
 */
class CounterpartyOptions extends Parameters
{
    /**
     * Label formats this counterparty may print; unknown formats are skipped.
     *
     * @return list<MarkingType>
     */
    public function getAllowedMarkingTypes(): array
    {
        $allowed = $this['PrintMarkingAllowedTypes'];
        if (!is_array($allowed)) {
            return [];
        }
        // list form ["m100x100"] is accepted too
        $names = array_is_list($allowed)
            ? $allowed
            : array_keys(array_filter($allowed, static fn (mixed $v): bool => $v === true || $v === 1 || $v === '1'));

        $types = [];
        foreach ($names as $name) {
            $type = is_string($name) ? MarkingType::tryFrom($name) : null;
            if ($type !== null) {
                $types[] = $type;
            }
        }

        return $types;
    }
}
