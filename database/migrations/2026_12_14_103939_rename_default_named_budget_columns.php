<?php

use Artwork\Modules\Budget\Services\BudgetCacheService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Neue Budgetspalten bekamen bisher ihren technischen Typ als Namen ("empty", "difference", "sum").
     * Spalten, die noch genau so heißen, wurden nie umbenannt und bekommen den deutschen Standardnamen.
     * Von Hand vergebene Namen bleiben unberührt, ebenso der Typ.
     */
    private const DEFAULT_NAMES = [
        'empty' => 'Leer',
        'difference' => 'Differenz',
        'sum' => 'Summe',
    ];

    public function up(): void
    {
        $affectedTableIds = [];

        foreach (self::DEFAULT_NAMES as $type => $name) {
            $query = DB::table('columns')->where('type', $type)->where('name', $type);
            $affectedTableIds = [...$affectedTableIds, ...$query->clone()->distinct()->pluck('table_id')->all()];
            $query->update(['name' => $name]);
        }

        if ($affectedTableIds === []) {
            return;
        }

        // Ohne Modell-Ereignisse geändert: zwischengespeicherte Budgets und Vorlagen selbst verwerfen
        $budgetCacheService = app(BudgetCacheService::class);
        $budgetCacheService->forgetTemplates();
        DB::table('tables')
            ->whereIn('id', array_unique($affectedTableIds))
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->each(fn ($projectId) => $budgetCacheService->forgetBudgetPayload((int) $projectId));
    }

    public function down(): void
    {
        // Nicht umkehrbar: nach dem Umbenennen ist nicht mehr erkennbar, welche Spalten betroffen waren.
    }
};
