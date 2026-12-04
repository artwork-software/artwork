<?php

use Artwork\Modules\Shift\Models\ShiftRule;
use Artwork\Modules\Shift\Support\LegalDefaultShiftRules;
use Artwork\Modules\Shift\Support\NvBuehneStageShiftRules;
use Artwork\Modules\Shift\Support\ShiftRuleConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bestehende Regeln aus dem Regelsatz „NV Bühne (Bühnentechnik)“ wurden angelegt, bevor die Vorlage
 * include_planned = true setzte (halber freier Tag mit Grenze 14 Uhr, halber freier Tag am Sonntagvormittag).
 * Ohne Angleichung hält der Regelsatz-Abgleich sie für andere Regeln: Beim erneuten Anwenden des Satzes,
 * etwa für eine weitere Vertragsvorlage, entstünde eine Dublette mit doppelten Verstößen und Benachrichtigungen.
 *
 * Angeglichen werden nur Regeln, deren Konfiguration den Schlüssel include_planned noch gar nicht enthält
 * und sonst der Vorlage entspricht. Eine Regel, bei der das Haus die Option bewusst gesetzt hat, bleibt
 * unberührt. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('shift_rules') || !Schema::hasColumn('shift_rules', 'config')) {
            return;
        }

        $definitions = array_filter(
            NvBuehneStageShiftRules::all(),
            static fn (array $definition): bool => ($definition['config']['include_planned'] ?? false) === true
        );

        foreach ($definitions as $definition) {
            $candidates = ShiftRule::query()
                ->where('trigger_type', $definition['trigger_type'])
                ->get();

            foreach ($candidates as $rule) {
                /** @var ShiftRule $rule */
                $config = is_array($rule->config) ? $rule->config : [];

                if (
                    array_key_exists('include_planned', $config)
                    || !LegalDefaultShiftRules::matches($rule, $definition, false)
                ) {
                    continue;
                }

                $upgraded = $config + ['include_planned' => true];

                if (
                    !ShiftRuleConfig::equalsIgnoringIdLists(
                        $definition['trigger_type'],
                        $upgraded,
                        $definition['config']
                    )
                ) {
                    continue;
                }

                // Ohne Model-Events: keine Neuprüfung je Regel während des Deploys, die nächste
                // geplante Prüfung berücksichtigt die geplanten halben freien Tage.
                DB::table('shift_rules')
                    ->where('id', $rule->id)
                    ->update(['config' => json_encode($upgraded)]);
            }
        }
    }

    /**
     * Kein Rückweg: welche Regeln vorher ohne Schlüssel waren, ist danach nicht mehr erkennbar.
     */
    public function down(): void
    {
    }
};
