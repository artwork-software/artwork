<?php

namespace Artwork\Modules\AiAssistant\Http\Requests;

use Artwork\Modules\AiAssistant\Services\AiPeopleService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/ai/shift-plan/staff (ai-scenarios-3 S3). Schreibt nichts.
 *
 * Besetzungsvorschlag fuer die offenen Plaetze eines Gewerks in einem Ausschnitt des Dienstplans:
 * Zeitraum (`from`/`to`, ganze Tage) und mindestens Raum oder Projekt. Schichten haengen nicht an
 * Terminen; fuer eine Vorstellung also deren Raum und Tag (oder das Projekt) angeben.
 */
class StaffAiShiftsRequest extends FormRequest
{
    public const MAX_RANGE_DAYS = 31;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'room_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'integer'],
            'craft_id' => ['required', 'integer'],
            'qualification_id' => ['nullable', 'integer'],
            'people' => ['nullable', 'array', 'max:50'],
            'people.*.type' => ['required', Rule::in(AiPeopleService::TYPES)],
            'people.*.id' => ['required', 'integer'],
            'max_minutes_per_person_week' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->input('room_id') === null && $this->input('project_id') === null) {
                $validator->errors()->add('room_id', 'Mindestens room_id oder project_id angeben.');
            }

            if ($this->from()->diffInDays($this->to()) > self::MAX_RANGE_DAYS) {
                $validator->errors()->add(
                    'to',
                    'Der Zeitraum darf hoechstens ' . self::MAX_RANGE_DAYS . ' Tage umfassen.'
                );
            }
        });
    }

    public function from(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->input('from'))->startOfDay();
    }

    public function to(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->input('to'))->endOfDay();
    }

    /**
     * @return list<array{type: string, id: int}>|null
     */
    public function people(): ?array
    {
        $people = $this->validated('people');

        return $people === null ? null : array_values(array_map(static fn (array $person): array => [
            'type' => (string) $person['type'],
            'id' => (int) $person['id'],
        ], (array) $people));
    }

    public function intOrNull(string $key): ?int
    {
        return $this->validated($key) === null ? null : (int) $this->validated($key);
    }
}
