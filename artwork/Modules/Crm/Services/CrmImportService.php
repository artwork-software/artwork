<?php

namespace Artwork\Modules\Crm\Services;

use Artwork\Core\FileHandling\Naming\StoredFileName;
use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Project\Services\ProjectComponentValueNormalizer;
use Artwork\Modules\Crm\Support\CrmImportDateParser;
use Artwork\Modules\Crm\Support\CrmPropertyValueFormat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

readonly class CrmImportService
{
    public function __construct(
        private CrmContactService $contactService,
        private CrmContactTypeService $contactTypeService,
        private CrmContactLinkService $contactLinkService,
    ) {
    }

    public function getImportableContactTypes(): \Illuminate\Support\Collection
    {
        return $this->contactTypeService->getActive()
            ->reject(fn ($type) => CrmSystemContactTypeEnum::isMirrored($type->slug))
            ->values();
    }

    public function storeAndParseUpload(UploadedFile $file): ?array
    {
        // Maatwebsite picks its reader from the extension, so it has to survive.
        $path = $file->storeAs('crm-imports', StoredFileName::forUpload($file), 'local');
        $fullPath = Storage::disk('local')->path($path);

        $parsed = $this->parseFile($fullPath);

        if (empty($parsed['headers'])) {
            Storage::disk('local')->delete($path);
            return null;
        }

        return ['path' => $path, 'parsed' => $parsed];
    }

    public function loadContactTypeForMapping(int $contactTypeId): CrmContactType
    {
        $contactType = CrmContactType::with('properties')->findOrFail($contactTypeId);

        $contactType->setRelation(
            'properties',
            $contactType->properties->reject(
                fn ($p) => $p->type === CrmPropertyTypeEnum::UPLOAD
            )->values()
        );

        return $contactType;
    }

    public function storeSession(string $path, int $contactTypeId): void
    {
        // Reste eines zuvor abgebrochenen Typ-Spalten-Imports entfernen, sonst liefert
        // getSession() das Multi-Typ-Format ohne typeId und der Import crasht
        session()->forget([
            'crm_import_multi_type',
            'crm_import_type_column_index',
            'crm_import_type_value_mapping',
        ]);
        session([
            'crm_import_path' => $path,
            'crm_import_type_id' => $contactTypeId,
        ]);
    }

    public function storeSessionMultiType(string $path): void
    {
        session()->forget('crm_import_type_id');
        session([
            'crm_import_path' => $path,
            'crm_import_multi_type' => true,
        ]);
    }

    public function getSession(): ?array
    {
        $path = session('crm_import_path');

        if (!$path || !Storage::disk('local')->exists($path)) {
            return null;
        }

        $multiType = session('crm_import_multi_type', false);

        if ($multiType) {
            return [
                'path' => $path,
                'multiType' => true,
                'typeColumnIndex' => session('crm_import_type_column_index'),
                'typeValueMapping' => session('crm_import_type_value_mapping', []),
                'fullPath' => Storage::disk('local')->path($path),
            ];
        }

        $typeId = session('crm_import_type_id');
        if (!$typeId) {
            return null;
        }

        return [
            'path' => $path,
            'typeId' => $typeId,
            'fullPath' => Storage::disk('local')->path($path),
        ];
    }

    public function runImport(array $mapping, array $duplicates = [], array $relations = []): array
    {
        $sessionData = $this->getSession();
        if (!$sessionData || !isset($sessionData['typeId'])) {
            return ['created' => 0, 'updated' => 0, 'duplicates' => 0, 'skipped' => []];
        }

        $contactType = CrmContactType::with('properties')->findOrFail($sessionData['typeId']);

        $result = $this->executeImport(
            $sessionData['fullPath'],
            $sessionData['typeId'],
            $mapping,
            $contactType->properties,
            $duplicates,
            $relations,
        );

        $this->cleanup();

        return $result;
    }

    /**
     * Baut das Duplikat-Lookup für einen Kontakttyp: normalisierter Schlüsselwert → Kontakt-ID.
     * Schlüssel ist entweder der Anzeigename ('display_name') oder eine Eigenschaft ('prop_<id>').
     */
    private function buildDuplicateLookup(int $contactTypeId, string $matchBy): array
    {
        $lookup = [];

        if (str_starts_with($matchBy, 'prop_')) {
            $propertyId = (int) substr($matchBy, 5);

            \Artwork\Modules\Crm\Models\CrmPropertyValue::query()
                ->where('crm_property_id', $propertyId)
                ->whereHas('contact', fn ($q) => $q->where('crm_contact_type_id', $contactTypeId))
                ->orderBy('id')
                ->get(['crm_contact_id', 'value'])
                ->each(function ($value) use (&$lookup): void {
                    $key = mb_strtolower(trim((string) $value->value));
                    if ($key !== '' && !isset($lookup[$key])) {
                        $lookup[$key] = $value->crm_contact_id;
                    }
                });

            return $lookup;
        }

        \Artwork\Modules\Crm\Models\CrmContact::query()
            ->where('crm_contact_type_id', $contactTypeId)
            ->orderBy('id')
            ->get(['id', 'display_name'])
            ->each(function ($contact) use (&$lookup): void {
                $key = mb_strtolower(trim((string) $contact->display_name));
                if ($key !== '' && !isset($lookup[$key])) {
                    $lookup[$key] = $contact->id;
                }
            });

        return $lookup;
    }

    /**
     * Ermittelt den Duplikat-Schlüssel der aktuellen Zeile passend zu match_by.
     */
    private function resolveDuplicateKey(string $matchBy, string $displayName, array $propertyValues): string
    {
        if (str_starts_with($matchBy, 'prop_')) {
            $propertyId = (int) substr($matchBy, 5);

            return mb_strtolower(trim((string) ($propertyValues[$propertyId] ?? '')));
        }

        return mb_strtolower(trim($displayName));
    }

    public function extractUniqueColumnValuesFromFile(string $path, int $columnIndex): array
    {
        $fullPath = Storage::disk('local')->path($path);
        $sheets = Excel::toArray(new class {
        }, $fullPath);
        $rows = $sheets[0] ?? [];

        if (count($rows) <= 1) {
            return [];
        }

        $dataRows = array_slice($rows, 1);
        $values = [];
        $counts = [];

        foreach ($dataRows as $row) {
            $val = trim((string) ($row[$columnIndex] ?? ''));
            if ($val !== '') {
                if (!isset($counts[$val])) {
                    $values[] = $val;
                    $counts[$val] = 0;
                }
                $counts[$val]++;
            }
        }

        sort($values);

        return array_map(fn (string $v) => ['value' => $v, 'count' => $counts[$v]], $values);
    }

    public function storeTypeValueMapping(array $mapping, int $typeColumnIndex): void
    {
        session([
            'crm_import_type_column_index' => $typeColumnIndex,
            'crm_import_type_value_mapping' => $mapping,
        ]);
    }

    public function loadContactTypesForMultiMapping(array $typeIds): \Illuminate\Support\Collection
    {
        return CrmContactType::with('properties')
            ->whereIn('id', $typeIds)
            ->get()
            ->map(function (CrmContactType $type) {
                $type->setRelation(
                    'properties',
                    $type->properties->reject(
                        fn ($p) => $p->type === CrmPropertyTypeEnum::UPLOAD
                    )->values()
                );

                return $type;
            });
    }

    public function runMultiTypeImport(
        array $typeMappings,
        array $duplicates = [],
        array $relations = []
    ): array {
        $sessionData = $this->getSession();
        if (!$sessionData || !($sessionData['multiType'] ?? false)) {
            return ['created' => 0, 'updated' => 0, 'duplicates' => 0, 'skipped' => []];
        }

        // Beim Multi-Typ-Import wird immer über den Anzeigenamen abgeglichen
        $duplicatesEnabled = (bool) ($duplicates['enabled'] ?? false);
        $duplicateAction = ($duplicates['action'] ?? 'skip') === 'update' ? 'update' : 'skip';
        $duplicateLookups = [];

        $typeColumnIndex = $sessionData['typeColumnIndex'];
        $typeValueMapping = collect($sessionData['typeValueMapping']);

        // Build lookup: typeValue → contactTypeId
        $valueToTypeId = [];
        foreach ($typeValueMapping as $entry) {
            if (!empty($entry['crm_contact_type_id'])) {
                $valueToTypeId[$entry['type_value']] = (int) $entry['crm_contact_type_id'];
            }
        }

        // Build lookup: contactTypeId → mapping
        $typeIdToMapping = [];
        foreach ($typeMappings as $tm) {
            $typeIdToMapping[(int) $tm['crm_contact_type_id']] = [
                // Ohne Namensspalte greift wie beim Einzeltyp-Import Vorname + Nachname
                'display_name' => isset($tm['display_name']) ? (int) $tm['display_name'] : null,
                'properties' => $tm['properties'] ?? [],
            ];
        }

        // Load all needed contact types with properties
        $contactTypeIds = array_unique(array_values($valueToTypeId));
        $contactTypes = CrmContactType::with('properties')
            ->whereIn('id', $contactTypeIds)
            ->get()
            ->keyBy('id');

        $sheets = Excel::toArray(new class {
        }, $sessionData['fullPath']);
        $rows = $sheets[0] ?? [];

        if (count($rows) <= 1) {
            $this->cleanup();
            return ['created' => 0, 'updated' => 0, 'duplicates' => 0, 'skipped' => []];
        }

        $dataRows = array_slice($rows, 1);
        $created = 0;
        $updated = 0;
        $duplicateCount = 0;
        $skipped = [];
        $notes = [];

        foreach ($dataRows as $rowIndex => $row) {
            $rowNumber = $rowIndex + 2;

            if (!collect($row)->contains(fn ($cell) => $cell !== null && trim((string) $cell) !== '')) {
                continue;
            }

            $typeValue = trim((string) ($row[$typeColumnIndex] ?? ''));
            $contactTypeId = $valueToTypeId[$typeValue] ?? null;

            if ($contactTypeId === null) {
                $skipped[] = [
                    'row' => $rowNumber,
                    'reason' => __('Unknown or unmapped type value') . ': "' . mb_substr($typeValue, 0, 50) . '"',
                ];
                continue;
            }

            $mapping = $typeIdToMapping[$contactTypeId] ?? null;
            if ($mapping === null) {
                $skipped[] = [
                    'row' => $rowNumber,
                    'reason' => __('No mapping for contact type ID') . ' ' . $contactTypeId,
                ];
                continue;
            }

            $contactType = $contactTypes->get($contactTypeId);
            if (!$contactType) {
                continue;
            }

            $propertiesById = $contactType->properties->keyBy('id');
            $displayNameIndex = $mapping['display_name'] ?? null;
            $nameColumnIndices = $this->resolveNameFallbackColumns($mapping['properties'] ?? [], $propertiesById);

            $displayName = $this->resolveDisplayName($row, $displayNameIndex, $nameColumnIndices);
            if ($displayName === '') {
                $skipped[] = ['row' => $rowNumber, 'reason' => __('Empty name')];
                continue;
            }
            $propertyValues = [];
            $rowSkipped = false;

            foreach ($mapping['properties'] as $propertyId => $columnIndex) {
                $property = $propertiesById->get((int) $propertyId);
                if (!$property) {
                    continue;
                }

                $rawValue = trim((string) ($row[$columnIndex] ?? ''));
                if ($rawValue === '') {
                    continue;
                }

                $castResult = $this->castValue($rawValue, $property);
                if ($castResult === false) {
                    $skipped[] = [
                        'row' => $rowNumber,
                        'reason' => __('Invalid value ":value" for property ":property" (:type)', [
                            'value' => mb_substr($rawValue, 0, 50),
                            'property' => $property->name,
                            'type' => $property->type->value,
                        ]),
                    ];
                    $rowSkipped = true;
                    break;
                }

                $propertyValues[$propertyId] = $castResult;
            }

            if ($rowSkipped) {
                continue;
            }

            try {
                $duplicateKey = $duplicatesEnabled ? mb_strtolower(trim($displayName)) : '';

                if ($duplicatesEnabled && $duplicateKey !== '') {
                    $duplicateLookups[$contactTypeId] ??= $this->buildDuplicateLookup($contactTypeId, 'display_name');

                    if (isset($duplicateLookups[$contactTypeId][$duplicateKey])) {
                        if ($duplicateAction === 'update') {
                            $existing = \Artwork\Modules\Crm\Models\CrmContact::find(
                                $duplicateLookups[$contactTypeId][$duplicateKey]
                            );
                            if ($existing) {
                                $this->contactService->update(
                                    $existing,
                                    ['display_name' => $displayName],
                                    $propertyValues,
                                );
                                $this->applyRelations($existing, $row, $relations, $rowNumber, $notes);
                                $updated++;
                                continue;
                            }
                        } else {
                            $duplicateCount++;
                            continue;
                        }
                    }
                }

                $contact = $this->contactService->store(
                    [
                        'crm_contact_type_id' => $contactTypeId,
                        'display_name' => $displayName,
                    ],
                    $propertyValues,
                );
                $created++;
                $this->applyRelations($contact, $row, $relations, $rowNumber, $notes);

                if ($duplicatesEnabled && $duplicateKey !== '') {
                    $duplicateLookups[$contactTypeId][$duplicateKey] ??= $contact->id;
                }
            } catch (\Throwable $e) {
                Log::warning('CRM Import: Failed to create contact', [
                    'row' => $rowNumber,
                    'error' => $e->getMessage(),
                ]);
                $skipped[] = ['row' => $rowNumber, 'reason' => __('Creation failed') . ': ' . $e->getMessage()];
            }
        }

        $this->cleanup();

        return [
            'created' => $created,
            'updated' => $updated,
            'duplicates' => $duplicateCount,
            'skipped' => $skipped,
            'notes' => $notes,
        ];
    }

    public function cleanup(): void
    {
        $path = session('crm_import_path');
        if ($path) {
            Storage::disk('local')->delete($path);
        }
        session()->forget([
            'crm_import_path',
            'crm_import_type_id',
            'crm_import_multi_type',
            'crm_import_type_column_index',
            'crm_import_type_value_mapping',
        ]);
    }

    public function getSessionContactTypeSlug(): ?string
    {
        $typeId = session('crm_import_type_id');
        if (!$typeId) {
            return null;
        }

        return CrmContactType::find($typeId)?->slug;
    }

    private function parseFile(string $filePath): array
    {
        $sheets = Excel::toArray(new class {
        }, $filePath);
        $rows = $sheets[0] ?? [];

        if (count($rows) === 0) {
            return ['headers' => [], 'preview' => [], 'totalRows' => 0];
        }

        $headers = array_map(fn ($h) => trim((string) $h), $rows[0]);
        $dataRows = array_slice($rows, 1);

        // Filter out completely empty rows
        $dataRows = array_values(array_filter($dataRows, function (array $row): bool {
            return collect($row)->contains(fn ($cell) => $cell !== null && trim((string) $cell) !== '');
        }));

        $preview = array_slice($dataRows, 0, 5);

        return [
            'headers' => $headers,
            'preview' => $preview,
            'totalRows' => count($dataRows),
        ];
    }

    private function executeImport(
        string $filePath,
        int $contactTypeId,
        array $mapping,
        Collection $properties,
        array $duplicates = [],
        array $relations = [],
    ): array {
        $sheets = Excel::toArray(new class {
        }, $filePath);
        $rows = $sheets[0] ?? [];

        if (count($rows) <= 1) {
            return ['created' => 0, 'updated' => 0, 'duplicates' => 0, 'skipped' => []];
        }

        $dataRows = array_slice($rows, 1);
        $displayNameIndex = $mapping['display_name'] ?? null;
        $propertyMapping = $mapping['properties'] ?? [];

        $created = 0;
        $updated = 0;
        $duplicateCount = 0;
        $skipped = [];
        $notes = [];

        $duplicatesEnabled = (bool) ($duplicates['enabled'] ?? false);
        $matchBy = (string) ($duplicates['match_by'] ?? 'display_name');
        $duplicateAction = ($duplicates['action'] ?? 'skip') === 'update' ? 'update' : 'skip';
        $duplicateLookup = $duplicatesEnabled
            ? $this->buildDuplicateLookup($contactTypeId, $matchBy)
            : [];

        $propertiesById = $properties->keyBy('id');
        $nameColumnIndices = $this->resolveNameFallbackColumns($propertyMapping, $propertiesById);

        foreach ($dataRows as $rowIndex => $row) {
            $rowNumber = $rowIndex + 2; // +2 because row 1 is header, array is 0-indexed

            if (!collect($row)->contains(fn ($cell) => $cell !== null && trim((string) $cell) !== '')) {
                continue;
            }

            $displayName = $this->resolveDisplayName($row, $displayNameIndex, $nameColumnIndices);
            if ($displayName === '') {
                $skipped[] = ['row' => $rowNumber, 'reason' => __('Empty name')];
                continue;
            }

            $propertyValues = [];
            $rowSkipped = false;

            foreach ($propertyMapping as $propertyId => $columnIndex) {
                $property = $propertiesById->get((int) $propertyId);
                if (!$property) {
                    continue;
                }

                $rawValue = trim((string) ($row[$columnIndex] ?? ''));
                if ($rawValue === '') {
                    continue;
                }

                $castResult = $this->castValue($rawValue, $property);
                if ($castResult === false) {
                    $skipped[] = [
                        'row' => $rowNumber,
                        'reason' => __('Invalid value ":value" for property ":property" (:type)', [
                            'value' => mb_substr($rawValue, 0, 50),
                            'property' => $property->name,
                            'type' => $property->type->value,
                        ]),
                    ];
                    $rowSkipped = true;
                    break;
                }

                $propertyValues[$propertyId] = $castResult;
            }

            if ($rowSkipped) {
                continue;
            }

            try {
                $duplicateKey = $duplicatesEnabled
                    ? $this->resolveDuplicateKey($matchBy, $displayName, $propertyValues)
                    : '';

                if ($duplicatesEnabled && $duplicateKey !== '' && isset($duplicateLookup[$duplicateKey])) {
                    if ($duplicateAction === 'update') {
                        $existing = \Artwork\Modules\Crm\Models\CrmContact::find($duplicateLookup[$duplicateKey]);
                        if ($existing) {
                            $this->contactService->update(
                                $existing,
                                ['display_name' => $displayName],
                                $propertyValues,
                            );
                            $this->applyRelations($existing, $row, $relations, $rowNumber, $notes);
                            $updated++;
                            continue;
                        }
                    } else {
                        $duplicateCount++;
                        continue;
                    }
                }

                $contact = $this->contactService->store(
                    [
                        'crm_contact_type_id' => $contactTypeId,
                        'display_name' => $displayName,
                    ],
                    $propertyValues,
                );
                $created++;
                $this->applyRelations($contact, $row, $relations, $rowNumber, $notes);

                // Zeilen mit gleichem Schlüssel innerhalb derselben Datei greifen ab jetzt
                if ($duplicatesEnabled && $duplicateKey !== '') {
                    $duplicateLookup[$duplicateKey] ??= $contact->id;
                }
            } catch (\Throwable $e) {
                Log::warning('CRM Import: Failed to create contact', [
                    'row' => $rowNumber,
                    'error' => $e->getMessage(),
                ]);
                $skipped[] = ['row' => $rowNumber, 'reason' => __('Creation failed') . ': ' . $e->getMessage()];
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'duplicates' => $duplicateCount,
            'skipped' => $skipped,
            'notes' => $notes,
        ];
    }

    /**
     * Verknüpft den importierten Kontakt mit Organisationen und gibt ihm weitere Kontakttypen, wenn die Datei
     * dafür Spalten hat. Mehrere Einträge je Zelle sind mit Semikolon getrennt; die Bezeichnungen gehören der
     * Reihe nach zu den Organisationen. Was sich nicht zuordnen lässt, landet als Hinweis im Ergebnis: der
     * Kontakt selbst ist dann trotzdem importiert.
     *
     * @param array<int, mixed> $row
     * @param array{organization?: int|null, organization_label?: int|null, additional_types?: int|null} $relations
     * @param array<int, array{row: int, reason: string}> $notes
     */
    private function applyRelations(
        CrmContact $contact,
        array $row,
        array $relations,
        int $rowNumber,
        array &$notes
    ): void {
        $cell = static fn (string $key): array => isset($relations[$key])
            ? array_map('trim', explode(';', (string) ($row[(int) $relations[$key]] ?? '')))
            : [];

        $labels = $cell('organization_label');
        foreach ($cell('organization') as $position => $name) {
            if ($name === '') {
                continue;
            }

            $organizations = $this->organizationsByName()[mb_strtolower($name)] ?? [];
            if (count($organizations) !== 1) {
                $notes[] = [
                    'row' => $rowNumber,
                    'reason' => $organizations === []
                        ? __('Organization ":name" not found, contact imported without this link.', ['name' => $name])
                        : __('Several organizations are named ":name", contact imported without this link.', [
                            'name' => $name,
                        ]),
                ];
                continue;
            }

            try {
                $this->contactLinkService->link(
                    $contact,
                    CrmContact::query()->findOrFail($organizations[0]),
                    $labels[$position] ?? null
                );
            } catch (ValidationException) {
                // Verknüpfung besteht schon (erneuter Import derselben Datei) oder zeigt auf den Kontakt selbst
            }
        }

        foreach ($cell('additional_types') as $name) {
            if ($name === '') {
                continue;
            }

            $type = $this->additionalTypesByName()[mb_strtolower($name)] ?? null;
            if ($type === null) {
                $notes[] = [
                    'row' => $rowNumber,
                    'reason' => __('Contact type ":name" is unknown or cannot be a further type.', ['name' => $name]),
                ];
                continue;
            }

            $this->contactService->addAdditionalType($contact, $type);
        }
    }

    /**
     * Je Import einmal geladen (die Organisationen ändern sich während des Laufs nicht).
     *
     * @return array<string, list<int>> kleingeschriebener Name → IDs der Organisationen mit diesem Namen
     */
    private function organizationsByName(): array
    {
        return once(static function (): array {
            $byName = [];
            foreach (CrmContact::query()->organizations()->get(['id', 'display_name']) as $organization) {
                $byName[mb_strtolower(trim((string) $organization->display_name))][] = $organization->id;
            }

            return $byName;
        });
    }

    /**
     * @return array<string, CrmContactType> kleingeschriebener Name → Typ, der weiterer Typ sein kann
     */
    private function additionalTypesByName(): array
    {
        return once(static fn (): array => CrmContactType::query()->get()
            ->filter(fn (CrmContactType $type): bool => $type->canBeAdditionalType())
            ->keyBy(fn (CrmContactType $type): string => mb_strtolower(trim((string) $type->name)))
            ->all());
    }

    private const NAME_FALLBACK_ALIASES = [
        'first_name' => ['vorname', 'first name', 'first_name', 'firstname'],
        'last_name' => ['nachname', 'last name', 'last_name', 'lastname', 'familienname', 'surname'],
    ];

    /**
     * Find column indices for first_name/last_name properties from the property mapping.
     *
     * @return array{first_name: int|null, last_name: int|null}
     */
    private function resolveNameFallbackColumns(array $propertyMapping, Collection $propertiesById): array
    {
        $result = ['first_name' => null, 'last_name' => null];

        foreach ($propertyMapping as $propertyId => $columnIndex) {
            $property = $propertiesById->get((int) $propertyId);
            if (!$property) {
                continue;
            }

            $normalized = mb_strtolower(trim($property->name));

            if (in_array($normalized, self::NAME_FALLBACK_ALIASES['first_name'], true)) {
                $result['first_name'] = (int) $columnIndex;
            } elseif (in_array($normalized, self::NAME_FALLBACK_ALIASES['last_name'], true)) {
                $result['last_name'] = (int) $columnIndex;
            }
        }

        return $result;
    }

    /**
     * Resolve display_name from the row: use mapped column, or fall back to first+last name.
     */
    private function resolveDisplayName(array $row, ?int $displayNameIndex, array $nameColumnIndices): string
    {
        if ($displayNameIndex !== null) {
            $name = trim((string) ($row[$displayNameIndex] ?? ''));
            if ($name !== '') {
                return $name;
            }
        }

        // Fallback: build from first_name + last_name
        $parts = [];
        if ($nameColumnIndices['first_name'] !== null) {
            $parts[] = trim((string) ($row[$nameColumnIndices['first_name']] ?? ''));
        }
        if ($nameColumnIndices['last_name'] !== null) {
            $parts[] = trim((string) ($row[$nameColumnIndices['last_name']] ?? ''));
        }

        return trim(implode(' ', array_filter($parts)));
    }

    private function castValue(string $value, mixed $property): string|false
    {
        return match ($property->type) {
            CrmPropertyTypeEnum::TEXT,
            CrmPropertyTypeEnum::TEXTAREA => $value,

            // ausführbare Schemata (javascript: …) wie beim Speichern im Formular abweisen
            CrmPropertyTypeEnum::LINK => ProjectComponentValueNormalizer::isDangerousLinkTarget($value)
                ? false
                : $value,

            CrmPropertyTypeEnum::NUMBER => $this->castNumber($value),

            CrmPropertyTypeEnum::DATE => CrmImportDateParser::parse($value),

            CrmPropertyTypeEnum::CHECKBOX => $this->castCheckbox($value),

            CrmPropertyTypeEnum::SELECT => in_array($value, CrmPropertyValueFormat::options($property), true)
                ? $value
                : false,

            // mehrere Optionen getrennt durch ";"
            CrmPropertyTypeEnum::MULTISELECT => CrmPropertyValueFormat::fromImport($property, $value),

            CrmPropertyTypeEnum::UPLOAD => false,
        };
    }

    /**
     * Zahlen auch in deutscher Schreibweise: "12,5" und "1.234,56".
     */
    private function castNumber(string $value): string|false
    {
        $value = trim($value);

        if (preg_match('/^-?\d{1,3}(\.\d{3})+,\d+$/', $value) === 1) {
            $value = str_replace('.', '', $value);
        }
        if (preg_match('/^-?\d+,\d+$/', $value) === 1) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? $value : false;
    }

    /**
     * Nur eindeutige Ja-/Nein-Angaben; alles andere (Tippfehler) wird wie bei den übrigen Typen abgewiesen
     * statt still als "Nein" gespeichert.
     */
    private function castCheckbox(string $value): string|false
    {
        $value = mb_strtolower(trim($value));

        if (in_array($value, ['1', 'true', 'yes', 'ja', 'x', 'wahr', 'y', 'j'], true)) {
            return '1';
        }

        return in_array($value, ['0', 'false', 'no', 'nein', 'falsch', 'n', '-'], true) ? '0' : false;
    }
}
