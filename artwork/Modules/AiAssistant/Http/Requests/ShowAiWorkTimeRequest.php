<?php

namespace Artwork\Modules\AiAssistant\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/v1/ai/people/{type}/{id}/work-time?month=YYYY-MM (ai-scenarios-3 S7); ohne `month` der
 * laufende Monat. `with_days=1` liefert zusaetzlich die Tageswerte des Monats.
 */
class ShowAiWorkTimeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_merge(self::monthRules(), ['with_days' => ['sometimes', 'boolean']]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function monthRules(): array
    {
        return ['month' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']];
    }

    public function withDays(): bool
    {
        return $this->boolean('with_days');
    }

    public function monthStart(): CarbonImmutable
    {
        $month = $this->validated('month');

        return $month === null
            ? CarbonImmutable::today()->startOfMonth()
            : CarbonImmutable::parse((string) $month . '-01')->startOfDay();
    }
}
