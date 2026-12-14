<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Models\CellCalculation;
use Artwork\Modules\Budget\Models\CellComment;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\RowComment;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageAssignedDataComment;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Change\Services\ChangeService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Schreibt für jede Budgetänderung einer angemeldeten Person einen Eintrag in den Projektverlauf.
 *
 * Die Einträge entstehen aus den Modell-Ereignissen, nicht in den rund 65 Budget-Aktionen einzeln.
 * Sie werden je Anfrage gesammelt und erst am Ende geschrieben: nur so lassen sich Folgeereignisse
 * einer Aktion zusammenfassen (Hauptposition löschen löscht Unterpositionen und Zeilen, eine Vorlage
 * anwenden baut die ganze Tabelle neu auf).
 *
 * Sage-Import, Hintergrund-Jobs und Reparaturen beim bloßen Öffnen des Budgets schreiben nichts.
 *
 * @phpstan-type Entry array{
 *     project: int, kind: string, key: string, values: list<string>, self: int|null, parent: int|null
 * }
 */
class BudgetHistoryRecorder
{
    private const EMPTY_VALUE = '–';

    /**
     * @var array<string, Entry>
     */
    private array $entries = [];

    public function __construct(
        private readonly BudgetModelProjectResolverService $projectResolverService,
        private readonly ChangeService $changeService,
    ) {
    }

    /**
     * @param 'created'|'updated'|'deleted'|'restored' $event
     */
    public function record(Model $model, string $event): void
    {
        if (!$this->isChangeByUser()) {
            return;
        }

        // Der Verlauf ist Beiwerk: ein Fehler beim Beschreiben darf das Speichern im Budget nie stören
        try {
            $description = $this->describe($model, $event);
            if ($description === null) {
                return;
            }

            [$kind, $key, $values, $anchor, $parentId] = $description;
            $projectId = $this->projectResolverService->resolveProjectId($anchor);
            if (!$projectId) {
                return;
            }

            // Kalkulationen zählen je Zelle, nicht je Posten: ihr Schlüssel steckt schon in der Art
            $selfId = $model instanceof CellCalculation ? null : $model->getKey();
            $this->add($projectId, $kind, $key, $values, $selfId, $parentId);
        } catch (Throwable $throwable) {
            report($throwable);
        }
    }

    /**
     * Eintrag für Aktionen ohne Modell-Ereignis (Sortierungen laufen als Massen-Update).
     *
     * @param list<string> $values
     */
    public function note(int $projectId, string $key, array $values = []): void
    {
        if ($this->isChangeByUser()) {
            $this->add($projectId, 'note', $key, $values, null, null);
        }
    }

    /**
     * Schreibt die gesammelten Einträge. Läuft am Ende jeder Anfrage; vorher nur dort, wo die Antwort
     * den frischen Stand schon braucht.
     */
    public function flush(): void
    {
        $entries = $this->entries;
        $this->entries = [];

        foreach ($this->withoutFollowUps(array_values($entries)) as $entry) {
            try {
                $this->changeService->saveFromBuilder(
                    $this->changeService
                        ->createBuilder()
                        ->setType('budget')
                        ->setModelClass(Project::class)
                        ->setModelId($entry['project'])
                        ->setTranslationKey($entry['key'])
                        ->setTranslationKeyPlaceholderValues($entry['values'])
                );
            } catch (Throwable $throwable) {
                report($throwable);
            }
        }
    }

    private function isChangeByUser(): bool
    {
        return Auth::user() instanceof User && !request()->isMethodSafe();
    }

    /**
     * @param list<string> $values
     */
    private function add(int $projectId, string $kind, string $key, array $values, mixed $selfId, ?int $parentId): void
    {
        $dedupeKey = $projectId . '|' . $kind . '|' . ($selfId ?? $key);

        // Mehrfach gespeicherte Zelle: erster alter und letzter neuer Wert
        if ($kind === 'cell.value' && isset($this->entries[$dedupeKey])) {
            $this->entries[$dedupeKey]['values'][3] = $values[3];

            return;
        }

        $this->entries[$dedupeKey] ??= [
            'project' => $projectId,
            'kind' => $kind,
            'key' => $key,
            'values' => $values,
            'self' => is_int($selfId) ? $selfId : null,
            'parent' => $parentId,
        ];
    }

    /**
     * Entfernt Einträge, die nur Folge eines anderen Eintrags derselben Anfrage sind.
     *
     * @param list<Entry> $entries
     * @return list<Entry>
     */
    private function withoutFollowUps(array $entries): array
    {
        $result = [];

        foreach (collect($entries)->groupBy('project') as $projectEntries) {
            $ofKind = fn (string ...$kinds) => $projectEntries->whereIn('kind', $kinds);
            $ids = fn (string $kind): array => $ofKind($kind)->pluck('self')->all();

            // Tabelle neu angelegt, gelöscht oder wiederhergestellt: alles andere ist deren Folge
            $tableEntries = $ofKind('table.created')->isNotEmpty()
                ? $ofKind('table.created')
                : $ofKind('table.deleted', 'table.restored');
            if ($tableEntries->isNotEmpty()) {
                array_push($result, ...$tableEntries->take(1)->values()->all());
                continue;
            }

            $followUpOf = [
                'sub.created' => $ids('main.created'),
                'sub.deleted' => $ids('main.deleted'),
                'row.created' => $ids('sub.created'),
                'row.deleted' => $ids('sub.deleted'),
            ];
            // Eine neue Spalte wird nach dem Anlegen noch eingestellt (z. B. relevant für Projektgruppen)
            $createdColumns = $ids('column.created');
            $sageAssigned = $ofKind('sage.assigned')->isNotEmpty();
            $sageRemoved = $ofKind('sage.removed')->isNotEmpty();

            foreach ($projectEntries as $entry) {
                $isFollowUp = in_array($entry['parent'], $followUpOf[$entry['kind']] ?? [], true)
                    || ($entry['kind'] !== 'column.created'
                        && str_starts_with($entry['kind'], 'column.')
                        && in_array($entry['self'], $createdColumns, true))
                    // Zuordnen nimmt die Buchung aus der Liste, Entfernen legt sie dorthin zurück
                    || ($entry['kind'] === 'sage.trashed' && $sageAssigned)
                    || ($entry['kind'] === 'sage.restored' && $sageRemoved);
                if (!$isFollowUp) {
                    $result[] = $entry;
                }
            }
        }

        return $result;
    }

    /**
     * @return array{0: string, 1: string, 2: list<string>, 3: Model, 4: int|null}|null
     *     Art, Übersetzungsschlüssel, Platzhalter, Modell zur Projektauflösung, Eltern-ID
     */
    private function describe(Model $model, string $event): ?array
    {
        return match (true) {
            $model instanceof ColumnCell => $this->describeCell($model, $event),
            $model instanceof CellCalculation => $this->describeCalculation($model),
            $model instanceof CellComment => $this->describeCellComment($model, $event),
            $model instanceof RowComment => $this->describeRowComment($model, $event),
            $model instanceof SubPositionRow => $this->describeRow($model, $event),
            $model instanceof SubPosition => $this->describePosition($model, $event, 'sub', 'Sub position'),
            $model instanceof MainPosition => $this->describePosition($model, $event, 'main', 'Main position'),
            $model instanceof Column => $this->describeColumn($model, $event),
            $model instanceof Table => $this->describeTable($model, $event),
            $model instanceof SageAssignedData => $this->describeSageAssigned($model, $event),
            $model instanceof SageNotAssignedData => $this->describeSageNotAssigned($model, $event),
            $model instanceof SageAssignedDataComment => $this->describeSageComment($model, $event),
            default => null,
        };
    }

    private function describeCell(ColumnCell $cell, string $event): ?array
    {
        // Angelegt und gelöscht werden Zellen nur mit ihrer Zeile oder Spalte
        if ($event !== 'updated') {
            return null;
        }

        $column = $cell->column;
        $place = [$this->text($column?->name), $this->rowLabel($cell->sub_position_row_id)];

        // Summen-, Differenz- und Sage-Spalten rechnen sich selbst: deren Werte sind Folge, nicht Eingabe
        if ($cell->wasChanged('value') && $column?->type === 'empty') {
            return ['cell.value', 'Budget cell {0} in row {1} changed from {2} to {3}', [
                ...$place,
                $this->text($cell->getOriginal('value')),
                $this->text($cell->value),
            ], $cell, null];
        }

        if ($cell->wasChanged('commented')) {
            return [
                'cell.commented',
                $cell->commented ? 'Budget cell {0} in row {1} excluded' : 'Budget cell {0} in row {1} included',
                $place,
                $cell,
                null,
            ];
        }

        if ($cell->wasChanged(['linked_money_source_id', 'linked_type'])) {
            return ['cell.link', 'Link of budget cell {0} in row {1} changed', $place, $cell, null];
        }

        return null;
    }

    private function describeCalculation(CellCalculation $calculation): ?array
    {
        $cell = $calculation->cell;
        if (!$cell instanceof ColumnCell) {
            return null;
        }

        // Je Zelle ein Eintrag, egal wie viele Posten die Anfrage speichert (Schlüssel = Zelle)
        return ['calculation:' . $cell->id, 'Calculation of budget cell {0} in row {1} edited', [
            $this->text($cell->column?->name),
            $this->rowLabel($cell->sub_position_row_id),
        ], $cell, null];
    }

    private function describeCellComment(CellComment $comment, string $event): ?array
    {
        $cell = $comment->cell;
        if (!$cell instanceof ColumnCell || !in_array($event, ['created', 'deleted'], true)) {
            return null;
        }

        return [
            'cell.comment.' . $event,
            $event === 'created'
                ? 'Comment added to budget cell {0} in row {1}'
                : 'Comment deleted from budget cell {0} in row {1}',
            [$this->text($cell->column?->name), $this->rowLabel($cell->sub_position_row_id)],
            $cell,
            null,
        ];
    }

    private function describeRowComment(RowComment $comment, string $event): ?array
    {
        $row = SubPositionRow::query()->find($comment->sub_position_row_id);
        if (!$row instanceof SubPositionRow || !in_array($event, ['created', 'deleted'], true)) {
            return null;
        }

        return [
            'row.comment.' . $event,
            $event === 'created' ? 'Comment added to budget row {0}' : 'Comment deleted from budget row {0}',
            [$this->rowLabel($row->id)],
            $row,
            null,
        ];
    }

    private function describeRow(SubPositionRow $row, string $event): ?array
    {
        $subPositionName = [$this->text($row->subPosition?->name)];

        return match (true) {
            $event === 'created' => [
                'row.created', 'Budget row added to sub position {0}', $subPositionName, $row, $row->sub_position_id,
            ],
            // Die Zellen sind beim Löschen schon weg: benennen lässt sich die Zeile nur über ihre Unterposition
            $event === 'deleted' => [
                'row.deleted',
                'Budget row deleted from sub position {0}',
                $subPositionName,
                $row,
                $row->sub_position_id,
            ],
            $event === 'updated' && $row->wasChanged('commented') => [
                'row.commented',
                $row->commented ? 'Budget row {0} excluded' : 'Budget row {0} included',
                [$this->rowLabel($row->id)],
                $row,
                null,
            ],
            default => null,
        };
    }

    /**
     * Haupt- und Unterpositionen. Verifizieren und Festschreiben protokollieren die Aktionen selbst.
     */
    private function describePosition(
        MainPosition|SubPosition $position,
        string $event,
        string $kind,
        string $label
    ): ?array {
        $parentId = $position instanceof SubPosition ? $position->main_position_id : null;

        return match (true) {
            $event === 'created' => [
                $kind . '.created', $label . ' {0} added', [$this->text($position->name)], $position, $parentId,
            ],
            $event === 'deleted' => [
                $kind . '.deleted', $label . ' {0} deleted', [$this->text($position->name)], $position, $parentId,
            ],
            $event === 'updated' && $position->wasChanged('name') => [
                $kind . '.renamed',
                $label . ' {0} renamed to {1}',
                [$this->text($position->getOriginal('name')), $this->text($position->name)],
                $position,
                null,
            ],
            default => null,
        };
    }

    private function describeColumn(Column $column, string $event): ?array
    {
        $name = [$this->text($column->name)];
        $entry = fn (string $kind, string $key, ?array $values = null): array => [
            'column.' . $kind, $key, $values ?? $name, $column, null,
        ];

        return match (true) {
            $event === 'created' => $entry('created', 'Budget column {0} added'),
            $event === 'deleted' => $entry('deleted', 'Budget column {0} deleted'),
            $event === 'restored' => $entry('restored', 'Budget column {0} restored'),
            $event !== 'updated' => null,
            $column->wasChanged('name') => $entry('renamed', 'Budget column {0} renamed to {1}', [
                $this->text($column->getOriginal('name')),
                $this->text($column->name),
            ]),
            $column->wasChanged('is_locked') => $entry(
                'locked',
                $column->is_locked ? 'Budget column {0} locked' : 'Budget column {0} unlocked'
            ),
            $column->wasChanged('commented') => $entry(
                'commented',
                $column->commented ? 'Budget column {0} excluded' : 'Budget column {0} included'
            ),
            $column->wasChanged('relevant_for_project_groups') => $entry(
                'relevant',
                $column->relevant_for_project_groups
                    ? 'Budget column {0} marked as relevant for project groups'
                    : 'Budget column {0} no longer relevant for project groups'
            ),
            default => null,
        };
    }

    private function describeTable(Table $table, string $event): ?array
    {
        if ($table->is_template) {
            return null;
        }

        return match (true) {
            $event === 'created' => ['table.created', 'Budget table created', [], $table, null],
            $event === 'deleted' => ['table.deleted', 'Budget table deleted', [], $table, null],
            $event === 'restored' => ['table.restored', 'Budget table restored', [], $table, null],
            $event === 'updated' && $table->wasChanged('name') => ['table.renamed', 'Budget table renamed to {0}', [
                $this->text($table->name),
            ], $table, null],
            default => null,
        };
    }

    private function describeSageAssigned(SageAssignedData $booking, string $event): ?array
    {
        $cell = $booking->columnCell;
        if (!$cell instanceof ColumnCell || !in_array($event, ['created', 'deleted'], true)) {
            return null;
        }

        return [
            $event === 'created' ? 'sage.assigned' : 'sage.removed',
            $event === 'created'
                ? 'Sage booking {0} ({1}) assigned to budget row {2}'
                : 'Sage booking {0} ({1}) removed from budget row {2}',
            [...$this->bookingLabel($booking), $this->rowLabel($cell->sub_position_row_id)],
            $cell,
            null,
        ];
    }

    /**
     * Neue Buchungen legt der Import an; hier zählen nur Papierkorb und Wiederherstellen.
     */
    private function describeSageNotAssigned(SageNotAssignedData $booking, string $event): ?array
    {
        return match ($event) {
            'deleted' => ['sage.trashed', 'Sage booking {0} ({1}) removed from the list', [
                ...$this->bookingLabel($booking),
            ], $booking, null],
            'restored' => ['sage.restored', 'Sage booking {0} ({1}) restored', [
                ...$this->bookingLabel($booking),
            ], $booking, null],
            default => null,
        };
    }

    private function describeSageComment(SageAssignedDataComment $comment, string $event): ?array
    {
        $booking = $comment->sageAssignedData;
        $cell = $booking?->columnCell;
        if (!$cell instanceof ColumnCell || !in_array($event, ['created', 'deleted'], true)) {
            return null;
        }

        return [
            'sage.comment.' . $event,
            $event === 'created' ? 'Comment added to Sage booking {0}' : 'Comment deleted from Sage booking {0}',
            [$this->bookingLabel($booking)[0]],
            $cell,
            null,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function bookingLabel(SageAssignedData|SageNotAssignedData $booking): array
    {
        return [
            $this->text($booking->buchungstext),
            number_format((float) $booking->buchungsbetrag, 2, ',', '.') . ' €',
        ];
    }

    /**
     * Benennt eine Zeile so, wie man sie im Budget wiederfindet: über ihren Positionstext, sonst über
     * KTO und KST (die ersten drei Spalten sind KTO, KST und Position).
     */
    private function rowLabel(?int $rowId): string
    {
        if ($rowId === null) {
            return self::EMPTY_VALUE;
        }

        $values = ColumnCell::query()
            ->join('columns', 'columns.id', '=', 'column_sub_position_row.column_id')
            ->where('column_sub_position_row.sub_position_row_id', $rowId)
            ->orderBy('columns.position')
            ->limit(3)
            ->pluck('column_sub_position_row.value')
            ->map(fn ($value): string => trim((string) $value))
            ->all();

        $position = $values[2] ?? '';
        if ($position !== '' && $position !== '0') {
            return $position;
        }

        $account = implode(' / ', array_filter(array_slice($values, 0, 2), fn (string $value): bool => $value !== ''));

        return $account !== '' ? $account : self::EMPTY_VALUE;
    }

    private function text(mixed $value): string
    {
        $text = trim((string) $value);

        return $text === '' ? self::EMPTY_VALUE : $text;
    }
}
