<?php

declare(strict_types=1);

namespace Yu\NovaPoshtaApi\Model;

/**
 * Counterparty.save row for a recipient: the counterparty plus its contact person.
 *
 * @property string|null $Ref
 * @property string|null $Description
 * @property string|null $FirstName
 * @property string|null $MiddleName
 * @property string|null $LastName
 * @property string|null $CounterpartyType
 * @property array<string, mixed>|null $ContactPerson  {success, data: [{Ref, Description, …}]}
 */
class Recipient extends Parameters
{
    /**
     * Ref of the contact person created with the recipient; "ContactRecipient" of a waybill.
     *
     * @return string|null
     */
    public function getContactPersonRef(): ?string
    {
        $contactPerson = $this->ContactPerson;
        $ref = is_array($contactPerson) ? ($contactPerson['data'][0]['Ref'] ?? null) : null;

        return is_string($ref) && $ref !== '' ? $ref : null;
    }
}
