<?php

namespace Artwork\Modules\Crm\Services;

use Artwork\Modules\Crm\Enums\CrmContactChannelEnum;
use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Project\Services\ProjectArtistService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

readonly class CrmDuplicateService
{
    public function __construct(
        private CrmContactService $contactService,
    ) {
    }

    /**
     * Findet Duplikat-Cluster: Kontakte mit gleichem Namen oder gleicher E-Mail (Eigenschaft "Email"),
     * case-insensitiv. Mit $acrossTypes auch über Typgrenzen hinweg: dieselbe Person, einmal als
     * Künstler*in und einmal als Dozent*in angelegt, lässt sich so zu einem Kontakt mit beiden Typen
     * zusammenführen. Jeder Kontakt steht dabei nur in den Clustern seines Haupttyps bzw. im
     * typübergreifenden Cluster.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findDuplicateGroups(bool $acrossTypes = true): array
    {
        $types = CrmContactType::query()
            ->whereNotIn('slug', CrmSystemContactTypeEnum::mirroredSlugs())
            ->get()
            ->keyBy('id');

        if ($types->isEmpty()) {
            return [];
        }

        $emailPropertyIds = CrmProperty::query()->forChannel(CrmContactChannelEnum::EMAIL)->pluck('id')->all();

        $contacts = CrmContact::query()
            ->whereIn('crm_contact_type_id', $types->keys())
            ->with([
                'contactType',
                'propertyValues' => fn ($q) => $q->whereIn('crm_property_id', $emailPropertyIds ?: [0]),
            ])
            ->orderBy('id')
            ->get();

        $byName = [];
        $byEmail = [];

        foreach ($contacts as $contact) {
            $nameKey = mb_strtolower(trim((string) $contact->display_name));
            $typeKey = $acrossTypes ? '*' : $contact->crm_contact_type_id;
            if ($nameKey !== '') {
                $byName[$typeKey . '|' . $nameKey][] = $contact;
            }

            $email = trim((string) $contact->propertyValues->first()?->value);
            if ($email !== '') {
                $byEmail[$typeKey . '|' . mb_strtolower($email)][] = $contact;
            }
        }

        $clusters = [];
        $seenIdSets = [];

        $pushCluster = function (
            string $match,
            string $key,
            array $group
        ) use (
            &$clusters,
            &$seenIdSets,
            $types
): void {
            if (count($group) < 2) {
                return;
            }

            $idSet = collect($group)->pluck('id')->sort()->implode(',');
            if (isset($seenIdSets[$idSet])) {
                return;
            }
            $seenIdSets[$idSet] = true;

            [, $value] = explode('|', $key, 2);
            // Gemeinsamer Typ des Clusters; bei gemischten Typen null (die Typen stehen je Kontakt)
            $typeIds = collect($group)->pluck('crm_contact_type_id')->unique();
            $type = $typeIds->count() === 1 ? $types->get((int) $typeIds->first()) : null;

            $clusters[] = [
                'match' => $match,
                'value' => $value,
                'contact_type' => $type ? [
                    'id' => $type->id,
                    'name' => $type->name,
                    'slug' => $type->slug,
                    'icon' => $type->icon,
                    'color' => $type->color,
                ] : null,
                'contacts' => collect($group)->map(fn (CrmContact $contact) => [
                    'id' => $contact->id,
                    'display_name' => $contact->display_name,
                    'email' => $contact->propertyValues->first()?->value,
                    'contact_type' => $contact->contactType ? [
                        'id' => $contact->contactType->id,
                        'name' => $contact->contactType->name,
                        'color' => $contact->contactType->color,
                    ] : null,
                    // Systemtypen können nur Haupttyp sein: so ein Kontakt lässt sich nicht in einen
                    // Kontakt anderen Typs einschmelzen
                    'can_be_additional_type' => (bool) $contact->contactType?->canBeAdditionalType(),
                    'created_at' => $contact->created_at?->format('d.m.Y'),
                    'profile_photo_url' => $contact->profile_photo_url,
                    // Entity-gebundene Kontakte dürfen nur Hauptkontakt sein
                    'has_entity' => $contact->entity_type !== null,
                ])->values()->all(),
            ];
        };

        foreach ($byName as $key => $group) {
            $pushCluster('name', $key, $group);
        }
        foreach ($byEmail as $key => $group) {
            $pushCluster('email', $key, $group);
        }

        return $clusters;
    }

    /**
     * Wie viele Kontakte "Alle zusammenführen" einschmelzen würde (gleiche Auswahl wie mergeAll()).
     */
    public function mergeAllCount(): int
    {
        return collect($this->findDuplicateGroups(acrossTypes: false))->sum(function (array $cluster): int {
            $contacts = collect($cluster['contacts']);
            $primary = $contacts->firstWhere('has_entity', true) ?? $contacts->first();

            return $contacts->filter(fn (array $c) => $c['id'] !== $primary['id'] && !$c['has_entity'])->count();
        });
    }

    /**
     * Führt alle gefundenen Duplikat-Cluster auf einmal zusammen. Hauptkontakt je
     * Cluster ist der entity-gebundene Kontakt, sonst der älteste — dieselbe
     * Vorauswahl wie im Frontend. Entity-gebundene Kontakte werden nie eingeschmolzen.
     *
     * Cluster können sich überschneiden (Name- und E-Mail-Treffer) und ein Merge kann
     * neue Treffer erzeugen (E-Mail wird auf den Hauptkontakt übernommen) — daher
     * passweise, bis nichts mehr zusammengeführt werden kann.
     *
     * @return array{merged: int, groups: int}
     */
    public function mergeAll(): array
    {
        $mergedTotal = 0;
        $groupsTotal = 0;

        for ($pass = 0; $pass < 10; $pass++) {
            $consumed = [];
            $mergedThisPass = 0;

            // Automatisch nur innerhalb eines Typs: typübergreifende Treffer prüft ein Mensch
            foreach ($this->findDuplicateGroups(acrossTypes: false) as $cluster) {
                $ids = array_column($cluster['contacts'], 'id');

                // Kontakt in diesem Pass schon angefasst → Cluster im nächsten Pass erneut prüfen
                if (array_intersect($ids, $consumed) !== []) {
                    continue;
                }

                $contacts = collect($cluster['contacts']);
                $primaryData = $contacts->firstWhere('has_entity', true) ?? $contacts->first();
                $duplicateIds = $contacts
                    ->filter(fn (array $c) => $c['id'] !== $primaryData['id'] && !$c['has_entity'])
                    ->pluck('id');

                if ($duplicateIds->isEmpty()) {
                    continue;
                }

                $primary = CrmContact::find($primaryData['id']);
                $duplicates = CrmContact::whereIn('id', $duplicateIds)->get();

                if ($primary === null || $duplicates->isEmpty()) {
                    continue;
                }

                $this->merge($primary, $duplicates);

                $consumed = array_merge($consumed, $ids);
                $mergedThisPass += $duplicates->count();
                $groupsTotal++;
            }

            $mergedTotal += $mergedThisPass;

            if ($mergedThisPass === 0) {
                break;
            }
        }

        return ['merged' => $mergedTotal, 'groups' => $groupsTotal];
    }

    /**
     * Führt Duplikate in den Hauptkontakt zusammen:
     * - Eigenschaftswerte ergänzen den Hauptkontakt nur dort, wo er leer ist
     * - Projekt-/Team-/Aufenthalts-/Zugriffs-Verknüpfungen werden umgehängt
     * - Duplikate landen (soft-deleted) im Papierkorb
     *
     * @param Collection<int, CrmContact> $duplicates
     */
    public function merge(CrmContact $primary, Collection $duplicates): void
    {
        DB::transaction(function () use ($primary, $duplicates): void {
            $primaryValues = $primary->propertyValues()->get()->keyBy('crm_property_id');

            foreach ($duplicates as $duplicate) {
                foreach ($duplicate->propertyValues()->with('property')->get() as $value) {
                    $existing = $primaryValues->get($value->crm_property_id);
                    $hasValue = $existing !== null && trim((string) $existing->value) !== '';

                    if (!$hasValue && trim((string) $value->value) !== '') {
                        if ($value->property?->type === CrmPropertyTypeEnum::UPLOAD) {
                            $this->contactService->savePropertyFile(
                                $primary,
                                $value->crm_property_id,
                                $value->value,
                                $value->file_name
                            );
                            $primaryValues->put($value->crm_property_id, clone $value);
                            // Die Datei gehört jetzt dem Hauptkontakt: Bliebe der Pfad am Duplikat stehen,
                            // löschte das Leeren des Papierkorbs sie mit.
                            $value->update(['value' => null, 'file_name' => null]);

                            continue;
                        } else {
                            $this->contactService->savePropertyValue(
                                $primary,
                                $value->crm_property_id,
                                $value->value
                            );
                        }
                        $primaryValues->put($value->crm_property_id, $value);
                    }
                }

                if (!$primary->profile_image && $duplicate->profile_image) {
                    $primary->update(['profile_image' => $duplicate->profile_image]);
                    // Bild bleibt im Storage und gehört jetzt dem Hauptkontakt
                    $duplicate->profile_image = null;
                    $duplicate->saveQuietly();
                }

                $this->adoptTypes($primary, $duplicate);
                app(CrmContactLinkService::class)->reassign($primary, $duplicate);

                $this->reassignProjectPivot('crm_contact_project', $primary, $duplicate);
                $this->reassignProjectPivot('crm_contact_project_team', $primary, $duplicate, mergeRoles: true);
                $this->reassignComponentContacts($primary, $duplicate);

                DB::table('artist_residencies')
                    ->where('artist_crm_contact_id', $duplicate->id)
                    ->update(['artist_crm_contact_id' => $primary->id]);
                DB::table('artist_residencies')
                    ->where('accommodation_crm_contact_id', $duplicate->id)
                    ->update(['accommodation_crm_contact_id' => $primary->id]);

                DB::table('external_accesses')
                    ->where('crm_contact_id', $duplicate->id)
                    ->update(['crm_contact_id' => $primary->id]);

                DB::table('document_requests')
                    ->where('crm_contact_id', $duplicate->id)
                    ->update(['crm_contact_id' => $primary->id]);

                $duplicate->delete();
            }
        });

        // Projektkünstler*innen hängen jetzt am Hauptkontakt (Pivot und Kontaktlisten per Query umgehängt)
        app(ProjectArtistService::class)->refreshForContact((int) $primary->id);
    }

    /**
     * Haupttyp und weitere Typen des Duplikats werden weitere Typen des Hauptkontakts. So bleiben beim
     * Zusammenführen über Typgrenzen die Eigenschaften beider Typen am Kontakt sichtbar.
     */
    private function adoptTypes(CrmContact $primary, CrmContact $duplicate): void
    {
        $typeIds = $duplicate->additionalTypes()->pluck('crm_contact_types.id')
            ->push($duplicate->crm_contact_type_id)
            ->filter(fn ($typeId) => $typeId !== null && (int) $typeId !== (int) $primary->crm_contact_type_id)
            ->unique();

        foreach (CrmContactType::query()->whereIn('id', $typeIds)->get() as $type) {
            if ($type->canBeAdditionalType()) {
                $this->contactService->addAdditionalType($primary, $type);
            }
        }
    }

    /**
     * CRM-Kontaktlisten im Projekt (je Komponente): Zeilen des Duplikats auf den Hauptkontakt umhängen.
     * Steht der Hauptkontakt schon in derselben Liste, fällt die Duplikat-Zeile weg. Bestätigt wird durch
     * das Zusammenführen implizit — eine CRM-Verwaltung hat den Kontakt ja gerade geprüft.
     */
    private function reassignComponentContacts(CrmContact $primary, CrmContact $duplicate): void
    {
        $rows = DB::table('project_component_crm_contacts')->where('crm_contact_id', $duplicate->id)->get();

        foreach ($rows as $row) {
            $primaryRow = DB::table('project_component_crm_contacts')
                ->where('crm_contact_id', $primary->id)
                ->where('project_id', $row->project_id)
                ->where('component_id', $row->component_id)
                ->first();

            if ($primaryRow !== null) {
                // Rollen und Sonderrolle „Künstler*in“ der Duplikat-Zeile bleiben am Hauptkontakt erhalten
                $roles = array_values(array_unique(array_merge(
                    (array) json_decode((string) ($primaryRow->roles ?? '[]'), true),
                    (array) json_decode((string) ($row->roles ?? '[]'), true),
                )));
                DB::table('project_component_crm_contacts')->where('id', $primaryRow->id)->update([
                    'roles' => $roles === [] ? null : json_encode($roles, JSON_UNESCAPED_UNICODE),
                    'is_artist' => (bool) $primaryRow->is_artist || (bool) $row->is_artist,
                ]);
                DB::table('project_component_crm_contacts')->where('id', $row->id)->delete();
                continue;
            }

            // Die Zeile zeigt danach auf einen bestehenden Kontakt: externe Urheberschaft entfällt, sonst
            // dürfte die externe Person den bestehenden Kontakt bearbeiten oder löschen.
            DB::table('project_component_crm_contacts')->where('id', $row->id)->update([
                'crm_contact_id' => $primary->id,
                'created_by_external_access_id' => null,
                'reviewed_at' => $row->reviewed_at ?? now(),
                'reviewed_by_user_id' => $row->reviewed_by_user_id ?? auth()->id(),
            ]);
        }
    }

    /**
     * Hängt Projekt-Pivot-Zeilen des Duplikats auf den Hauptkontakt um. Ist das
     * Projekt am Hauptkontakt schon verknüpft, wird die Duplikat-Zeile verworfen
     * (bei $mergeRoles werden die Rollen-Arrays vorher vereinigt).
     */
    private function reassignProjectPivot(
        string $table,
        CrmContact $primary,
        CrmContact $duplicate,
        bool $mergeRoles = false
    ): void {
        $duplicateRows = DB::table($table)->where('crm_contact_id', $duplicate->id)->get();

        foreach ($duplicateRows as $row) {
            $primaryRow = DB::table($table)
                ->where('crm_contact_id', $primary->id)
                ->where('project_id', $row->project_id)
                ->first();

            if ($primaryRow === null) {
                DB::table($table)->where('id', $row->id)->update(['crm_contact_id' => $primary->id]);
                continue;
            }

            if ($mergeRoles) {
                $merged = collect(json_decode((string) $primaryRow->roles, true) ?: [])
                    ->merge(json_decode((string) $row->roles, true) ?: [])
                    ->unique()
                    ->values()
                    ->all();

                DB::table($table)->where('id', $primaryRow->id)->update(['roles' => json_encode($merged)]);
            }

            DB::table($table)->where('id', $row->id)->delete();
        }
    }
}
