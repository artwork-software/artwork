<?php

namespace Artwork\Modules\ArtistResidency\Services;

use Artwork\Core\Enums\ExportType;
use Artwork\Core\FileHandling\Naming\DownloadFileName;
use Artwork\Core\FileHandling\Naming\StoredFileName;
use Artwork\Modules\ArtistResidency\Exports\ArtistResidencyExcelExport;
use Artwork\Modules\ArtistResidency\Models\Artist;
use Artwork\Modules\ArtistResidency\Models\ArtistResidency;
use Artwork\Modules\ArtistResidency\Repositories\ArtistRepository;
use Artwork\Modules\ArtistResidency\Repositories\ArtistResidencyRepository;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Services\CrmContactService;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\Crm\Support\CrmPropertyValueValidator;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Barryvdh\Snappy\PdfWrapper;
use Illuminate\Support\Facades\Storage;
use Illuminate\Auth\AuthManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Routing\ResponseFactory;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\ResponseFactory as InertiaResponseFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

readonly class ArtistResidencyService
{
    public function __construct(
        private ArtistResidencyRepository $artistResidencyRepository,
        private PdfWrapper $pdf,
        private FilesystemManager $filesystemManager,
        private InertiaResponseFactory $inertiaResponseFactory,
        private ResponseFactory $responseFactory,
        private AuthManager $authManager,
        protected ArtistResidencyRepository $residencies,
        protected ArtistRepository $artists,
        private CrmContactService $crmContactService,
        private CrmPropertyGroupService $crmPropertyGroupService,
        private CrmPropertyValueValidator $crmPropertyValueValidator,
        private ArtistResidencyContactTypeService $contactTypeService,
    ) {
    }

    /** Erstellen + sichere Artist-Verknuepfung/Neuanlage */
    public function create(array $payload): ArtistResidency
    {
        return DB::transaction(function () use ($payload) {
            [$artistInput, $resData] = $this->splitPayload($payload);

            // Kontakt aus einem anderen Adressbuch (z. B. Freelancer): nur verknüpfen. Seine Daten werden dort
            // gepflegt, es entsteht weder ein Künstler*innen-Datensatz noch wird etwas zurückgeschrieben.
            $displayOnlyContact = $this->displayOnlyContact($artistInput['artist_crm_contact_id'] ?? null);
            if ($displayOnlyContact !== null) {
                return $this->residencies->create(array_merge(
                    $resData,
                    $this->displayOnlyContactNames($displayOnlyContact, $artistInput),
                    ['artist_crm_contact_id' => $displayOnlyContact->id, 'artist_id' => null]
                ));
            }

            // Wenn Checkbox aktiv: Daten direkt auf Residency speichern, keinen Artist anlegen
            if (!empty($payload['do_not_save_artist'])) {
                $resData['name'] = $artistInput['name'] ?? null;
                $resData['first_name'] = $artistInput['first_name'] ?? null;
                $resData['last_name'] = $artistInput['last_name'] ?? null;
                $resData['phone_number'] = $artistInput['phone_number'] ?? null;
                $resData['position'] = $artistInput['position'] ?? null;
                $resData['do_not_save_artist'] = true;
                $resData['artist_id'] = null;

                if (!empty($artistInput['crm_property_values'])) {
                    $resData['crm_property_overrides'] = $artistInput['crm_property_values'];
                }

                return $this->residencies->create($resData);
            }

            // Store name/phone fields on the residency for display purposes
            $resData['name'] = $artistInput['name'] ?? null;
            $resData['first_name'] = $artistInput['first_name'] ?? null;
            $resData['last_name'] = $artistInput['last_name'] ?? null;
            $resData['phone_number'] = $artistInput['phone_number'] ?? null;
            $resData['position'] = $artistInput['position'] ?? null;

            $residency = $this->residencies->create($resData);

            // CRM contact: use existing or create new
            $crmContactId = $artistInput['artist_crm_contact_id'] ?? null;
            if (!$crmContactId && !empty($artistInput['crm_property_values'])) {
                $crmContact = $this->createCrmContactForArtist($artistInput);
                $crmContactId = $crmContact?->id;
            }

            if ($crmContactId) {
                $residency->update(['artist_crm_contact_id' => $crmContactId]);

                // Write property values back to CRM only when sync checkbox is checked
                if (!empty($artistInput['crm_property_values']) && !empty($artistInput['sync_crm_changes'])) {
                    $this->saveCrmPropertyValues($crmContactId, $artistInput['crm_property_values']);
                }
            }

            $artist = $this->resolveArtistStrict($artistInput);

            if ($artist instanceof Artist) {
                $this->residencies->associateArtist($residency, $artist);
            }

            return $residency->refresh();
        });
    }

    /** Update + sichere Artist-Verknuepfung/Neuanlage/Dissociate */
    public function update(ArtistResidency $residency, array $payload): ArtistResidency
    {
        return DB::transaction(function () use ($residency, $payload) {
            [$artistInput, $resData] = $this->splitPayload($payload);

            // Kontakt aus einem anderen Adressbuch: nur die Aufenthaltsdaten ändern (siehe create())
            $displayOnlyContact = $this->displayOnlyContact($residency->artist_crm_contact_id);
            if ($displayOnlyContact !== null) {
                $this->residencies->update($residency, array_merge(
                    $resData,
                    $this->displayOnlyContactNames($displayOnlyContact, $artistInput)
                ));

                return $residency->refresh();
            }

            // Wenn do_not_save_artist aktiv: Daten lokal auf Residency speichern
            if ($residency->do_not_save_artist) {
                $resData['name'] = $artistInput['name'] ?? $residency->name;
                $resData['first_name'] = $artistInput['first_name'] ?? $residency->first_name;
                $resData['last_name'] = $artistInput['last_name'] ?? $residency->last_name;
                $resData['phone_number'] = $artistInput['phone_number'] ?? $residency->phone_number;
                $resData['position'] = $artistInput['position'] ?? $residency->position;
                $resData['do_not_save_artist'] = true;
                $resData['artist_id'] = null;

                if (!empty($artistInput['crm_property_values'])) {
                    $resData['crm_property_overrides'] = $artistInput['crm_property_values'];
                }

                $this->residencies->update($residency, $resData);
                return $residency->refresh();
            }

            // Update name/phone fields on the residency for display purposes
            $resData['name'] = $artistInput['name'] ?? $residency->name;
            $resData['first_name'] = $artistInput['first_name'] ?? $residency->first_name;
            $resData['last_name'] = $artistInput['last_name'] ?? $residency->last_name;
            $resData['phone_number'] = $artistInput['phone_number'] ?? $residency->phone_number;
            $resData['position'] = $artistInput['position'] ?? $residency->position;

            $this->residencies->update($residency, $resData);

            // Write property values back to CRM only when sync checkbox is checked
            $crmContactId = $residency->artist_crm_contact_id;
            if (
                $crmContactId
                 && !empty($artistInput['crm_property_values'])
                 && !empty($artistInput['sync_crm_changes'])
            ) {
                $this->saveCrmPropertyValues($crmContactId, $artistInput['crm_property_values']);
            }

            if (!empty($artistInput) || $this->wantsDissociate($artistInput)) {
                $artist = $this->resolveArtistStrict($artistInput);

                if ($artist instanceof Artist) {
                    $this->residencies->associateArtist($residency, $artist);
                } elseif ($artist === null && $this->wantsDissociate($artistInput)) {
                    $this->residencies->dissociateArtist($residency);
                }
            }

            return $residency->refresh();
        });
    }

    // ---------- Hilfen ----------

    /**
     * Der verknüpfte Kontakt, wenn er aus einem anderen Adressbuch als Künstler*innen stammt.
     */
    private function displayOnlyContact(mixed $contactId): ?CrmContact
    {
        if (empty($contactId)) {
            return null;
        }

        $contact = $this->crmContactService->findById((int) $contactId);

        return $this->contactTypeService->isDisplayOnly($contact) ? $contact : null;
    }

    /**
     * Namensfelder des Aufenthalts für einen Kontakt aus einem anderen Adressbuch: Der Anzeigename kommt immer
     * aus dem Kontakt, Vorname, Nachname, Telefon und Position liefert das Fenster aus dessen Eigenschaften.
     *
     * @param array<string, mixed> $artistInput
     * @return array<string, mixed>
     */
    private function displayOnlyContactNames(CrmContact $contact, array $artistInput): array
    {
        return [
            'name' => $contact->display_name,
            'first_name' => $artistInput['first_name'] ?? null,
            'last_name' => $artistInput['last_name'] ?? null,
            'phone_number' => $artistInput['phone_number'] ?? null,
            'position' => $artistInput['position'] ?? null,
            'do_not_save_artist' => false,
        ];
    }

    /** Trennt Artist-Felder von Residency-Feldern */
    private function splitPayload(array $payload): array
    {
        $artistKeys = [
            'artist_id',
            'artist_crm_contact_id',
            'name',
            'first_name',
            'last_name',
            'phone_number',
            'position',
            'crm_property_values',
            'sync_crm_changes',
        ];
        $artistInput = Arr::only($payload, $artistKeys);
        $residencyData = Arr::except($payload, array_merge($artistKeys, ['do_not_save_artist']));

        return [$artistInput, $residencyData];
    }

    private function wantsDissociate(array $artistInput): bool
    {
        return array_key_exists('artist_id', $artistInput)
            && is_null($artistInput['artist_id'] ?? null)
            && empty(trim((string)($artistInput['name'] ?? '')));
    }

    /**
     * Speichert CRM-Property-Werte ueber den CrmContactService (schreibt ins Source-Model zurueck).
     *
     * Die Kontakt-ID kommt aus dem Request. Geschrieben wird deshalb nur in Kontakte vom Typ
     * Künstler*in: Bei gespiegelten Kontakten (Nutzer*innen, Freelancer, Dienstleister) würde der
     * Wert sonst in deren Stammdaten landen, etwa als neue E-Mail-Adresse eines fremden Kontos.
     * Es gelten dieselben Regeln wie im CRM: nur Eigenschaften, die die Person bearbeiten darf,
     * keine Datei-Eigenschaften, Werte passend zum Typ der Eigenschaft.
     */
    private function saveCrmPropertyValues(int $contactId, array $propertyValues): void
    {
        $contact = $this->crmContactService->findById($contactId);

        if (!$contact || $contact->contactType?->slug !== CrmSystemContactTypeEnum::ARTIST->value) {
            return;
        }

        $propertyValues = $this->onlyEditableCrmPropertyValues($propertyValues);

        // Das Fenster schickt alle Werte des Kontakts mit. Geprüft und gespeichert wird nur, was sich
        // geändert hat: ein unberührter Altwert (leeres Pflichtfeld, entfernte Auswahloption) darf das
        // Speichern des Aufenthalts nicht verhindern.
        $storedValues = $contact->propertyValues()->pluck('value', 'crm_property_id');
        $propertyValues = array_filter(
            $propertyValues,
            static function (mixed $value, int|string $propertyId) use ($storedValues): bool {
                if ($value !== null && !is_scalar($value)) {
                    return true;
                }

                return (string) ($value ?? '') !== (string) ($storedValues->get((int) $propertyId) ?? '');
            },
            ARRAY_FILTER_USE_BOTH
        );

        if ($propertyValues === []) {
            return;
        }

        $this->crmPropertyValueValidator->validate($contact->contactType, $propertyValues);

        foreach ($propertyValues as $propId => $value) {
            $this->crmContactService->savePropertyValue(
                $contact,
                (int) $propId,
                $value !== null && $value !== '' ? (string) $value : null
            );
        }
    }

    /**
     * Nur Eigenschaften, die die angemeldete Person im CRM bearbeiten darf, und keine
     * Datei-Eigenschaften (die laufen über den Upload-Endpunkt). Ohne Person: nichts.
     *
     * @param array<int|string, mixed> $propertyValues
     * @return array<int|string, mixed>
     */
    private function onlyEditableCrmPropertyValues(array $propertyValues): array
    {
        $user = $this->authManager->user();
        if (!$user instanceof User || $propertyValues === []) {
            return [];
        }

        $editableIds = $this->crmPropertyGroupService->editablePropertyIdsFor($user);
        $uploadIds = CrmProperty::query()
            ->whereKey(array_keys($propertyValues))
            ->where('type', CrmPropertyTypeEnum::UPLOAD)
            ->pluck('id')
            ->all();

        return array_filter(
            $propertyValues,
            static fn (int|string $propertyId): bool => in_array((int) $propertyId, $editableIds, true)
                && !in_array((int) $propertyId, $uploadIds, true),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Erstellt einen CRM-Kontakt + Artist-Model fuer einen neuen Kuenstler.
     *
     * Für die Werte gelten dieselben Regeln wie beim Anlegen im CRM und beim Zurückschreiben in
     * bestehende Kontakte: nur bearbeitbare Eigenschaften, Werte passend zum Typ der Eigenschaft.
     * Leere Werte werden beim neuen Kontakt gar nicht erst gespeichert.
     */
    private function createCrmContactForArtist(array $artistInput): ?\Artwork\Modules\Crm\Models\CrmContact
    {
        $artistType = CrmContactType::where('slug', CrmSystemContactTypeEnum::ARTIST->value)->first();

        if (!$artistType) {
            return null;
        }

        // Artist-Model anlegen/finden
        $artist = $this->resolveArtistStrict($artistInput);

        if (!$artist) {
            return null;
        }

        $displayName = $artist->getCrmDisplayName();

        if (empty($displayName)) {
            return null;
        }

        $propertyValues = array_filter(
            $this->onlyEditableCrmPropertyValues($artistInput['crm_property_values'] ?? []),
            static fn (mixed $value): bool => $value !== null && $value !== ''
        );
        $this->crmPropertyValueValidator->validate($artistType, $propertyValues);

        // CRM-Contact ueber Service erstellen
        $contact = $this->crmContactService->store([
            'crm_contact_type_id' => $artistType->id,
            'display_name' => $displayName,
            'is_active' => true,
        ], $propertyValues);

        // Polymorphe Rueckbeziehung setzen
        $contact->update([
            'entity_type' => $artist->getMorphClass(),
            'entity_id' => $artist->id,
        ]);

        // crm_contact_id auf dem Artist setzen
        $artist->update(['crm_contact_id' => $contact->id]);

        return $contact;
    }

    /**
     * Liefert:
     *  - Artist:   wenn verknuepft/gefunden/neu angelegt werden soll
     *  - null:     wenn explizit dissociate gewuenscht ist
     *  - wirft ValidationException bei Konflikten oder inkonsistenten Eingaben
     * @throws ValidationException
     */
    private function resolveArtistStrict(array $artistInput): ?Artist
    {
        $hasId   = array_key_exists('artist_id', $artistInput);
        $id      = $artistInput['artist_id'] ?? null;
        $nameRaw = (string)($artistInput['name'] ?? '');
        $name    = trim($nameRaw);

        $extraUpdates = collect($artistInput)
            ->only(['first_name', 'last_name', 'phone_number', 'position'])
            ->filter(fn($v) => !is_null($v) && $v !== '')
            ->all();

        // explizites Dissociate
        if ($this->wantsDissociate($artistInput)) {
            return null;
        }

        // Fall A: ID vorhanden (Name optional)
        if ($hasId && $id) {
            $artist = $this->artists->findById((int)$id, lockForUpdate: true);
            if (!$artist) {
                throw ValidationException::withMessages([
                    'artist_id' => __('Selected artist does not exist.'),
                ]);
            }

            // Konflikterkennung: Name mitgegeben aber passt nicht zum gefundenen Artist
            if ($name !== '') {
                $providedNorm = $this->artists->normalizeName($name);
                $existingNorm = $this->artists->normalizeName($artist->name);
                if ($providedNorm !== $existingNorm) {
                    throw ValidationException::withMessages([
                        'artist_id' => __('Artist conflict: provided name does not match the selected artist.'),
                        'name'      => __('Artist conflict: provided name does not match the selected artist.'),
                    ]);
                }
            }

            // vorsichtig aktualisieren (nur nicht-leere Felder)
            $this->artists->update($artist, $extraUpdates);
            return $artist->refresh();
        }

        // Fall B: keine ID, aber Name vorhanden → finden oder erstellen
        if ($name !== '') {
            return $this->artists->getOrCreateByNameForUpdate($name, $extraUpdates);
        }

        // Fall C: weder ID noch Name → nichts zu tun (Residency ohne Artist)
        return null;
    }

    /**
     * Exports artist residency data based on project and type.
     */
    public function exportService(Project $project, string $type, string $language): Response|BinaryFileResponse
    {
        $artistResidencies = $this->getArtistResidenciesByProjectId($project->id);

        return match ($type) {
            ExportType::PDF->value => $this->exportToPdf($project, $artistResidencies, $language),
            default => $this->exportToExcel($project, $artistResidencies, $language),
        };
    }

    /**
     * Retrieves artist residencies by project ID.
     */
    public function getArtistResidenciesByProjectId(int $projectId): Collection
    {
        return $this->artistResidencyRepository->getArtistResidencyByProjectId($projectId);
    }

    /**
     * Exports data to PDF format.
     */
    private function exportToPdf(Project $project, Collection $artistResidencies, string $language): Response
    {
        $pdfContent = $this->pdf->loadView(
            'pdf.artist-residency-per-diem',
            [
                'artistResidencies' => $artistResidencies,
                'project' => $project->load(['costCenter']),
                'user' => $this->authManager->user(),
                'language' => $language,
            ]
        )->setPaper('a4', 'landscape')
            ->setOptions([
                'dpi' => 72,
            ]);

        $filename = $this->createFilename();
        $downloadName = $this->createDownloadName(now(), $project->name, '72');
        $filePath = $this->createStoragePath($filename);

        // Ensure the full directory path exists, including any subdirectories from the filename
        $directory = dirname($filePath);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $pdfContent->save($filePath);

        return $this->inertiaResponseFactory->location(
            route(
                'artist-residency.export.pdf.download',
                ['filename' => $filename, 'name' => $downloadName]
            )
        );
    }

    /**
     * Exports data to Excel format.
     */
    private function exportToExcel(
        Project $project,
        Collection $artistResidencies,
        string $language
    ): BinaryFileResponse {
        $filename = sprintf(
            'per_diem_export_%s_stand_%s.xlsx',
            $project->name,
            now()->format('d-m-Y_H_i_s')
        );

        return (new ArtistResidencyExcelExport(
            $artistResidencies,
            $project->load(['costCenter']),
            $language
        ))
            ->download($filename)
            ->deleteFileAfterSend();
    }

    /**
     * Exports standalone Per Diem PDF.
     */
    public function exportPerDiemPdf(Project $project, string $language): Response
    {
        $artistResidencies = $this->getArtistResidenciesByProjectId($project->id);
        $generalSettings = app(GeneralSettings::class);

        $bigLogoBase64 = null;
        if ($generalSettings->big_logo_path && Storage::disk('public')->exists($generalSettings->big_logo_path)) {
            $logoPath = Storage::disk('public')->path($generalSettings->big_logo_path);
            $logoContent = file_get_contents($logoPath);
            if ($logoContent !== false) {
                $mimeType = mime_content_type($logoPath) ?: 'image/png';
                $bigLogoBase64 = 'data:' . $mimeType . ';base64,' . base64_encode($logoContent);
            }
        }

        $letterhead = [
            'name' => $generalSettings->letterhead_name ?? '',
            'street' => $generalSettings->letterhead_street ?? '',
            'zip_code' => $generalSettings->letterhead_zip_code ?? '',
            'city' => $generalSettings->letterhead_city ?? '',
            'email' => $generalSettings->letterhead_email ?? '',
        ];

        // Je Vertragspartner*in eine Seite mit eigener Per-Diem-Nummer
        $pages = $this->perDiemPages($project, $artistResidencies);
        foreach ($pages as $index => $page) {
            $generalSettings->per_diem_export_counter++;
            $pages[$index]['number'] = $generalSettings->per_diem_export_counter;
        }
        $generalSettings->save();

        $pdfContent = $this->pdf->loadView(
            'pdf.artist-residency-per-diem-standalone',
            [
                'pages' => $pages,
                'project' => $project->load(['costCenter']),
                'language' => $language,
                'bigLogoBase64' => $bigLogoBase64,
                'letterhead' => $letterhead,
            ]
        )->setPaper('a4', 'portrait')
            ->setOptions([
                'dpi' => 72,
            ]);

        $filename = $this->createFilename();
        $downloadName = $this->createDownloadName(now(), $project->name . '_per_diem', '72');
        $filePath = $this->createStoragePath($filename);

        $directory = dirname($filePath);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $pdfContent->save($filePath);

        return $this->inertiaResponseFactory->location(
            route(
                'artist-residency.export.pdf.download',
                ['filename' => $filename, 'name' => $downloadName]
            )
        );
    }

    /**
     * Seiten des Per-Diem-Exports: je Vertragspartner*in mit Aufenthalten eine Seite (Reihenfolge der
     * Tabellen im Reiter), danach die Aufenthalte ohne Vertragspartner*in. Ohne Aufenthalte bleibt es bei
     * einer leeren Seite, damit der Export wie bisher ein Dokument liefert.
     *
     * @param Collection<int, ArtistResidency> $artistResidencies
     * @return array<int, array{
     *     partner: array{name: string, street: ?string, zip_code: ?string, city: ?string, country: ?string,
     *         email: ?string, phone: ?string}|null,
     *     residencies: Collection<int, ArtistResidency>,
     *     number: int|null
     * }>
     */
    public function perDiemPages(Project $project, Collection $artistResidencies): array
    {
        $pages = [];
        // Nur Felder aus CRM-Gruppen, die die exportierende Person sehen darf (wie im Reiter)
        $visiblePropertyIds = $this->crmPropertyGroupService->visiblePropertyIdsFor($this->authManager->user());
        $partners = $project->artistResidencyContractPartners()
            ->with([
                'propertyValues' => static fn ($query) => $query->whereIn('crm_property_id', $visiblePropertyIds),
                'propertyValues.property',
            ])
            ->get();

        foreach ($partners as $partner) {
            $residencies = $artistResidencies
                ->where('contract_partner_crm_contact_id', $partner->id)
                ->values();
            if ($residencies->isEmpty()) {
                continue;
            }

            $visibleValue = static fn (string $propertyName): ?string => $partner->propertyValues
                ->first(static fn ($value): bool => $value->property?->name === $propertyName)
                ?->value;

            $pages[] = [
                'partner' => [
                    'name' => (string) $partner->display_name,
                    'street' => $visibleValue('Straße, Hausnummer'),
                    'zip_code' => $visibleValue('PLZ'),
                    'city' => $visibleValue('Stadt'),
                    'country' => $visibleValue('Land'),
                    'email' => $visibleValue('Email'),
                    'phone' => $visibleValue('Telefon'),
                ],
                'residencies' => $residencies,
                'number' => null,
            ];
        }

        $partnerIds = $partners->pluck('id')->all();
        $withoutPartner = $artistResidencies
            ->filter(static fn (ArtistResidency $residency): bool => !in_array(
                $residency->contract_partner_crm_contact_id,
                $partnerIds,
                false
            ))
            ->values();

        if ($withoutPartner->isNotEmpty() || $pages === []) {
            $pages[] = ['partner' => null, 'residencies' => $withoutPartner, 'number' => null];
        }

        return $pages;
    }

    /**
     * Creates a file path for storage.
     */
    private function createStoragePath(string $filename): string
    {
        return $this->filesystemManager->path('pdf/' . $filename);
    }

    /**
     * Handles PDF file download.
     */
    public function downloadPdf(string $filename, mixed $downloadName = null): BinaryFileResponse
    {
        return $this->responseFactory->download(
            $this->createStoragePath($filename),
            DownloadFileName::sanitize($downloadName)
        )->deleteFileAfterSend();
    }

    /**
     * The name the file is stored under. Carries no user input - the readable
     * name travels separately, see createDownloadName().
     */
    public function createFilename(): string
    {
        return StoredFileName::forGenerated('pdf');
    }

    /**
     * The name the browser saves the file as.
     */
    public function createDownloadName(Carbon $carbon, string $title, string $dpi): string
    {
        return sprintf(
            '%s_%s_dpi_%s.pdf',
            $carbon->format('d.m.Y-H-i-s'),
            str_replace(' ', '_', $title),
            $dpi
        );
    }
}
