<?php

namespace Artwork\Modules\Crm\Services;

use Artwork\Modules\Crm\Exceptions\CrmSettingLockedException;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Repositories\CrmContactTypeRepository;
use Illuminate\Database\Eloquent\Collection;

readonly class CrmContactTypeService
{
    public function __construct(
        private CrmContactTypeRepository $repository,
    ) {
    }

    public function getAll(): Collection
    {
        return $this->repository->getAll();
    }

    public function getAllWithProperties(): Collection
    {
        return $this->repository->getAllWithProperties();
    }

    public function syncProperties(CrmContactType $type, array $properties): void
    {
        $syncData = [];
        foreach ($properties as $prop) {
            $syncData[$prop['id']] = [
                'is_required' => $prop['is_required'] ?? false,
                'show_in_list' => $prop['show_in_list'] ?? false,
                'is_filterable' => $prop['is_filterable'] ?? false,
                // Bestimmt die Gruppen-/Feld-Reihenfolge dieses Typs auf der Kontaktseite
                'sort_order' => $prop['sort_order'] ?? 0,
            ];
        }

        if ($type->is_system) {
            $systemProps = $type->properties()
                ->where('is_system', true)
                ->get();

            foreach ($systemProps as $sp) {
                if (!isset($syncData[$sp->id])) {
                    $syncData[$sp->id] = [
                        'is_required' => $sp->pivot->is_required,
                        'show_in_list' => $sp->pivot->show_in_list,
                        'is_filterable' => $sp->pivot->is_filterable,
                        'sort_order' => $sp->pivot->sort_order ?? 0,
                    ];
                }
            }
        }

        $type->properties()->sync($syncData);
    }

    public function reorder(array $types): void
    {
        foreach ($types as $item) {
            CrmContactType::where('id', $item['id'])->update(['sort_order' => $item['sort_order']]);
        }
    }

    public function getActive(): Collection
    {
        return $this->repository->getActive();
    }

    public function getBySlug(string $slug): ?CrmContactType
    {
        return $this->repository->getBySlug($slug);
    }

    public function store(array $data): CrmContactType
    {
        return $this->repository->create($data);
    }

    public function update(CrmContactType $type, array $data): bool
    {
        if ($type->is_system) {
            unset($data['slug']);
        }

        return $this->repository->update($type, $data);
    }

    /**
     * Die Kontakttypen der Einstellungsseite mit `contacts_count`, `trashed_contacts_count`, `can_delete`
     * und `delete_blocked_reason`.
     *
     * @return Collection<int, CrmContactType>
     */
    public function getAllForSettings(): Collection
    {
        $types = $this->repository->getAllWithPropertiesAndContactCounts();

        foreach ($types as $type) {
            $blockReason = $this->deleteBlockReason(
                $type,
                (int) $type->getAttribute('contacts_count') + (int) $type->getAttribute('trashed_contacts_count')
            );
            $type->setAttribute('can_delete', $blockReason === null);
            $type->setAttribute('delete_blocked_reason', $blockReason);
        }

        return $types;
    }

    /**
     * Grund, aus dem der Typ nicht gelöscht werden darf, oder null.
     *
     * @param int|null $contactCount bereits gezählte Kontakte samt Papierkorb; ohne Angabe wird nachgesehen
     */
    public function deleteBlockReason(CrmContactType $type, ?int $contactCount = null): ?string
    {
        if ($type->is_system) {
            return __('System contact types cannot be deleted.');
        }

        // Verhindert verwaiste/unsichtbare Kontakte: ein Typ mit zugeordneten Kontakten
        // darf nicht (soft-)gelöscht werden, sonst verschwinden die Kontakte aus der UI.
        // Auch Kontakte im Papierkorb zählen: nach dem Wiederherstellen hingen sie sonst an keinem Typ.
        $hasContacts = $contactCount !== null
            ? $contactCount > 0
            : $type->contacts()->withTrashed()->exists();
        // Auch Kontakte, die den Typ nur zusätzlich zu ihrem Haupttyp tragen
        $hasContacts = $hasContacts || $type->additionalContacts()->withTrashed()->exists();

        return $hasContacts ? __('Contact types with assigned contacts cannot be deleted.') : null;
    }

    public function destroy(CrmContactType $type): void
    {
        $blockReason = $this->deleteBlockReason($type);
        if ($blockReason !== null) {
            throw new CrmSettingLockedException($blockReason);
        }

        $this->repository->delete($type);
    }
}
