<?php

namespace Artwork\Modules\Project\Support;

use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Closure;

/**
 * Zeichenbegrenzung von Text-Komponenten (Textfeld, Textbereich), einstellbar je Komponente in
 * `components.data.max_length`. Ohne Wert gilt nur die technische Obergrenze des Normalizers.
 *
 * Gezählt werden Zeichen, ein Zeilenumbruch zählt als ein Zeichen (wie `maxlength` im Browser).
 */
final class ComponentTextLimit
{
    public const SETTING_KEY = 'max_length';

    public const HIGHEST_LIMIT = 65000;

    public static function appliesTo(?string $type): bool
    {
        return in_array(
            ProjectTabComponentEnum::tryFrom((string) $type),
            [ProjectTabComponentEnum::TEXT_FIELD, ProjectTabComponentEnum::TEXT_AREA],
            true
        );
    }

    /**
     * @param array<string, mixed>|null $componentData `components.data`
     */
    public static function of(?string $type, ?array $componentData): ?int
    {
        if (!self::appliesTo($type)) {
            return null;
        }

        $limit = filter_var($componentData[self::SETTING_KEY] ?? null, FILTER_VALIDATE_INT);

        return ($limit !== false && $limit > 0) ? min($limit, self::HIGHEST_LIMIT) : null;
    }

    public static function length(string $text): int
    {
        return mb_strlen(str_replace("\r\n", "\n", $text));
    }

    /**
     * Regeln für die Einstellungen einer Komponente: Grenze als ganze Zahl, und der vorausgefüllte
     * Standardtext darf sie nicht selbst überschreiten.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function settingRules(): array
    {
        return [
            'data.' . self::SETTING_KEY => ['nullable', 'integer', 'min:1', 'max:' . self::HIGHEST_LIMIT],
            'data.text' => [
                'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $limit = filter_var(request()->input('data.' . self::SETTING_KEY), FILTER_VALIDATE_INT);
                    if ($limit === false || $limit < 1 || !is_string($value)) {
                        return;
                    }
                    if (self::length($value) > $limit) {
                        $fail(__('The pre-filled text is longer than the character limit of :max.', ['max' => $limit]));
                    }
                },
            ],
        ];
    }
}
