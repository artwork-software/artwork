<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\PrintLayoutComponents;
use Artwork\Modules\Project\Models\ProjectPrintLayout;
use Artwork\Modules\Project\Repositories\ProjectPrintLayoutRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class ProjectPrintLayoutService
{
    public const CACHE_KEY_COMPONENTS_NOT_SPECIAL = 'print_layout_components_not_special_v2';

    public const CACHE_KEY_COMPONENTS_SPECIAL = 'print_layout_components_special_v2';

    public const CACHE_KEY_ALL_COMPONENTS = 'print_layout_all_components_v2';

    public function __construct(private ProjectPrintLayoutRepository $projectPrintLayoutRepository)
    {
    }

    public function getAll(): Collection
    {
        return $this->projectPrintLayoutRepository->getAll();
    }

    public function getProjectPrintLayouts(): Collection
    {
        return $this->projectPrintLayoutRepository->getProjectPrintLayouts();
    }

    public const SECTIONS = ['header', 'body', 'footer'];

    /**
     * Legt eine Komponente in eine Zelle. Mit $insertRow entsteht im Hauptteil eine neue Zeile an
     * dieser Stelle, alle folgenden Zeilen rutschen eine Zeile nach unten (wie im Tab-Builder).
     *
     * @throws ValidationException
     */
    public function addComponent(
        ProjectPrintLayout $layout,
        Component $component,
        string $section,
        int $row,
        int $position,
        bool $insertRow = false
    ): PrintLayoutComponents {
        $this->assertPlacementAllowed($layout, $component, $section, $row, $position);
        $insertRow = $insertRow && $section === 'body';

        return DB::transaction(function () use ($layout, $component, $section, $row, $position, $insertRow) {
            if ($insertRow) {
                $this->shiftBodyRowsDown($layout->id, $row);
            } elseif ($this->occupant($layout->id, $section, $row, $position) !== null) {
                throw ValidationException::withMessages([
                    'placement' => __('This cell is already occupied.'),
                ]);
            }

            $placed = $layout->components()->create([
                'component_id' => $component->id,
                'type' => $section,
                'position' => $position,
                'row' => $row,
            ]);
            $this->compactBodyRows($layout->id);

            return $placed;
        });
    }

    /**
     * Verschiebt eine platzierte Komponente. Ist die Zielzelle belegt, tauschen beide die Plätze.
     * Mit $insertRow wird im Hauptteil an der Zielstelle eine neue Zeile eingeschoben.
     *
     * @throws ValidationException
     */
    public function moveComponent(
        PrintLayoutComponents $placed,
        string $section,
        int $row,
        int $position,
        bool $insertRow = false
    ): void {
        $layout = $placed->projectPrintLayout;
        $this->assertPlacementAllowed($layout, $placed->component, $section, $row, $position);
        $insertRow = $insertRow && $section === 'body';

        DB::transaction(function () use ($placed, $layout, $section, $row, $position, $insertRow): void {
            if ($insertRow) {
                $this->shiftBodyRowsDown($layout->id, $row);
                $placed->refresh();
            } else {
                $occupant = $this->occupant($layout->id, $section, $row, $position, $placed->id);
                if ($occupant !== null) {
                    // Beim Tausch muss auch die verdrängte Komponente an der Ursprungszelle erlaubt sein
                    $this->assertPlacementAllowed(
                        $layout,
                        $occupant->component,
                        $placed->type,
                        (int) $placed->row,
                        (int) $placed->position
                    );
                    $occupant->update([
                        'type' => $placed->type,
                        'row' => $placed->row,
                        'position' => $placed->position,
                    ]);
                }
            }

            $placed->update(['type' => $section, 'row' => $row, 'position' => $position]);
            $this->compactBodyRows($layout->id);
        });
    }

    /**
     * Tauscht eine Zeile des Hauptteils mit der darüber oder darunter liegenden.
     */
    public function moveBodyRow(ProjectPrintLayout $layout, int $row, string $direction): void
    {
        $targetRow = $direction === 'up' ? $row - 1 : $row + 1;
        if ($targetRow < 1) {
            return;
        }

        DB::transaction(function () use ($layout, $row, $targetRow): void {
            $bodyQuery = fn () => PrintLayoutComponents::query()
                ->where('project_print_layout_id', $layout->id)
                ->where('type', 'body');
            $currentIds = $bodyQuery()->where('row', $row)->pluck('id');
            $targetIds = $bodyQuery()->where('row', $targetRow)->pluck('id');
            if ($currentIds->isEmpty()) {
                return;
            }

            PrintLayoutComponents::query()->whereIn('id', $currentIds)->update(['row' => $targetRow]);
            PrintLayoutComponents::query()->whereIn('id', $targetIds)->update(['row' => $row]);
            $this->compactBodyRows($layout->id);
        });
    }

    public function removeComponent(PrintLayoutComponents $placed): void
    {
        DB::transaction(function () use ($placed): void {
            $layoutId = (int) $placed->project_print_layout_id;
            $placed->delete();
            $this->compactBodyRows($layoutId);
        });
    }

    /**
     * Nummeriert die Zeilen des Hauptteils lückenlos ab 1 durch. Leere Zeilen entstehen beim Löschen
     * und Verschieben; im Editor wären sie nur Lücken zwischen den Einfügestellen.
     */
    public function compactBodyRows(int $layoutId): void
    {
        $rows = PrintLayoutComponents::query()
            ->where('project_print_layout_id', $layoutId)
            ->where('type', 'body')
            ->orderBy('row')
            ->get(['id', 'row'])
            ->groupBy('row');

        $expectedRow = 1;
        foreach ($rows as $row => $components) {
            if ((int) $row !== $expectedRow) {
                PrintLayoutComponents::query()
                    ->whereIn('id', $components->pluck('id'))
                    ->update(['row' => $expectedRow]);
            }
            $expectedRow++;
        }
    }

    /**
     * Gleiche Regeln wie im Editor: Kopf und Fuß nehmen nur seitenleistenfähige Komponenten,
     * Spezialkomponenten nur der einspaltige Hauptteil. Zelle muss im Raster liegen.
     *
     * @throws ValidationException
     */
    public function assertPlacementAllowed(
        ProjectPrintLayout $layout,
        Component $component,
        string $section,
        int $row,
        int $position
    ): void {
        $columns = (int) ($layout->{'columns_' . $section} ?? 1);
        if ($position < 1 || $position > max(1, $columns) || $row < 1 || ($section !== 'body' && $row !== 1)) {
            throw ValidationException::withMessages([
                'placement' => __('This cell does not exist in the print layout.'),
            ]);
        }

        if ($component->sidebar_enabled) {
            return;
        }

        if ($section === 'header' || $section === 'footer') {
            throw ValidationException::withMessages([
                'placement' => __('Special components are not allowed in the header or footer.'),
            ]);
        }

        if ($columns > 1) {
            throw ValidationException::withMessages([
                'placement' => __('Special components are not allowed in a body with more than one column.'),
            ]);
        }
    }

    private function shiftBodyRowsDown(int $layoutId, int $fromRow): void
    {
        PrintLayoutComponents::query()
            ->where('project_print_layout_id', $layoutId)
            ->where('type', 'body')
            ->where('row', '>=', $fromRow)
            ->increment('row');
    }

    private function occupant(
        int $layoutId,
        string $section,
        int $row,
        int $position,
        ?int $exceptId = null
    ): ?PrintLayoutComponents {
        return PrintLayoutComponents::query()
            ->where('project_print_layout_id', $layoutId)
            ->where('type', $section)
            ->where('row', $row)
            ->where('position', $position)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))
            ->first();
    }

    public function storeProjectPrintLayout(array $data): void
    {
        $data['order'] = $this->projectPrintLayoutRepository->getMaxOrder() + 1;
        $data['user_id'] = auth()->id();
        $this->projectPrintLayoutRepository->createProjectPrintLayout($data);
    }

    /**
     * Leert die Bausteinlisten der Drucklayout-Palette. Nach jedem Anlegen, Ändern oder Löschen eines
     * Bausteins aufrufen, sonst zeigt die Palette bis zum Ablauf des Caches den alten Stand.
     */
    public static function clearComponentCaches(): void
    {
        Cache::forget(self::CACHE_KEY_COMPONENTS_NOT_SPECIAL);
        Cache::forget(self::CACHE_KEY_COMPONENTS_SPECIAL);
        Cache::forget(self::CACHE_KEY_ALL_COMPONENTS);
    }
}
