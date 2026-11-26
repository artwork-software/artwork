<?php

namespace Artwork\Modules\ExternalIssue\Services;

use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Services\CrmContactService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;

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

        if (!$this->enabled()) {
            unset($data['crm_contact_id']);

            return $data;
        }

        if (empty($data['crm_contact_id']) && $create && trim((string) ($data['external_name'] ?? '')) !== '') {
            $data['crm_contact_id'] = $this->createCustomer(trim((string) $data['external_name']))->id;
        }

        return $data;
    }

    public function createCustomer(string $name): CrmContact
    {
        return $this->contactService->store([
            'crm_contact_type_id' => $this->customerType()->id,
            'display_name' => $name,
        ]);
    }
}
