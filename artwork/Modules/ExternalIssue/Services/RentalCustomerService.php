<?php

namespace Artwork\Modules\ExternalIssue\Services;

use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyValue;
use Artwork\Modules\Crm\Services\CrmContactService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Illuminate\Support\Facades\Gate;

/**
 * Kund*innen des Verleihs im CRM: Ausleihen lassen sich mit einem CRM-Kontakt verknüpfen (jeder Kontakttyp,
 * etwa auch Künstler*innen), neue Kund*innen landen im Kontakttyp "Funduskunden".
 */
class RentalCustomerService
{
    public const CUSTOMER_TYPE_SLUG = 'fundus_customer';

    public function __construct(
        private readonly InventoryLendingSettings $lendingSettings,
        private readonly ModuleSettings $moduleSettings,
        private readonly CrmContactService $contactService,
    ) {
    }

    /**
     * Nur mit eingeschaltetem Verleih-Arbeitsplatz und aktivem CRM-Modul.
     */
    public function enabled(): bool
    {
        return $this->lendingSettings->rental_desk_enabled && $this->moduleSettings->crm;
    }

    /**
     * Darf die angemeldete Person CRM-Kontakte für Ausleihen nutzen? Der Verleih öffnet das CRM nicht:
     * es gilt dasselbe Recht wie für die Kontaktsuche (Gate crm.contacts.lookup).
     */
    public function usableByCurrentUser(): bool
    {
        return $this->enabled() && Gate::allows('crm.contacts.lookup');
    }

    /**
     * Kontakttyp für Kund*innen des Verleihs; entsteht beim ersten Gebrauch.
     */
    public function customerType(): CrmContactType
    {
        $type = CrmContactType::withTrashed()->firstOrCreate(
            ['slug' => self::CUSTOMER_TYPE_SLUG],
            [
                'name' => __('Fundus customers'),
                'icon' => 'IconHanger',
                'color' => '#276293',
                'is_system' => false,
                'is_active' => true,
                'sort_order' => (int) CrmContactType::query()->max('sort_order') + 1,
            ]
        );

        if ($type->trashed()) {
            $type->restore();
        }

        return $type;
    }

    /**
     * Kontakt einer Ausleihe aus den Formulardaten: ein gewählter Kontakt, ein neu angelegter oder keiner.
     * Gibt die Daten ohne die Hilfsfelder des Formulars zurück.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function withContact(array $data): array
    {
        $create = (bool) ($data['create_crm_contact'] ?? false);
        unset($data['create_crm_contact']);

        // ohne CRM-Recht bleibt die Verknüpfung, wie sie ist: weder setzen noch lösen noch neu anlegen
        if (!$this->usableByCurrentUser()) {
            unset($data['crm_contact_id']);

            return $data;
        }

        if (empty($data['crm_contact_id']) && $create && trim((string) ($data['external_name'] ?? '')) !== '') {
            $data['crm_contact_id'] = $this->createCustomer(
                trim((string) $data['external_name']),
                $data['external_email'] ?? null,
                $data['external_phone'] ?? null
            )->id;
        }

        return $data;
    }

    /**
     * Legt eine*n Funduskund*in an. E-Mail und Telefon wandern in die CRM-Felder, die in den
     * Inventar-Einstellungen dafür gewählt sind.
     */
    public function createCustomer(string $name, ?string $email = null, ?string $phone = null): CrmContact
    {
        $values = [];
        foreach ([[$this->emailPropertyId(), $email], [$this->phonePropertyId(), $phone]] as [$propertyId, $value]) {
            if ($propertyId !== null && trim((string) $value) !== '') {
                $values[$propertyId] = trim((string) $value);
            }
        }

        return $this->contactService->store([
            'crm_contact_type_id' => $this->customerType()->id,
            'display_name' => $name,
        ], $values);
    }

    /**
     * E-Mail und Telefon eines Kontakts aus den gewählten CRM-Feldern.
     *
     * @return array{email: string|null, phone: string|null}
     */
    public function contactData(CrmContact $contact): array
    {
        $ids = array_values(array_filter([$this->emailPropertyId(), $this->phonePropertyId()]));
        $values = $ids === [] ? collect() : CrmPropertyValue::query()
            ->where('crm_contact_id', $contact->id)
            ->whereIn('crm_property_id', $ids)
            ->pluck('value', 'crm_property_id');

        return [
            'email' => $this->emailPropertyId() ? ($values->get($this->emailPropertyId()) ?: null) : null,
            'phone' => $this->phonePropertyId() ? ($values->get($this->phonePropertyId()) ?: null) : null,
        ];
    }

    private function emailPropertyId(): ?int
    {
        return $this->existingPropertyId($this->lendingSettings->rental_crm_email_property_id);
    }

    private function phonePropertyId(): ?int
    {
        return $this->existingPropertyId($this->lendingSettings->rental_crm_phone_property_id);
    }

    /**
     * Ein inzwischen gelöschtes CRM-Feld gilt als nicht gewählt.
     */
    private function existingPropertyId(?int $propertyId): ?int
    {
        return $propertyId !== null && CrmProperty::query()->whereKey($propertyId)->exists() ? $propertyId : null;
    }
}
