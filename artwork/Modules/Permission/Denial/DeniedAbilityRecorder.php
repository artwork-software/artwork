<?php

namespace Artwork\Modules\Permission\Denial;

/**
 * Merkt sich je Anfrage, welche Gate-Prüfungen abgelehnt wurden (gefüllt über Gate::after im
 * AuthServiceProvider). Daraus leitet der AccessDenialExplainer ab, welches Recht bei einer
 * 403-Antwort gefehlt hat, ohne dass jede Policy und jeder Controller einen Grund mitgeben muss.
 */
final class DeniedAbilityRecorder
{
    private const MAX_ENTRIES = 50;

    /** @var array<int, array{ability: string, subject: class-string|null}> */
    private array $denied = [];

    /**
     * @param array<int, mixed> $arguments Argumente der Gate-Prüfung (Model oder Klassenname zuerst)
     */
    public function record(string $ability, array $arguments = []): void
    {
        $first = $arguments[0] ?? null;
        $subject = match (true) {
            is_object($first) => $first::class,
            is_string($first) && class_exists($first) => $first,
            default => null,
        };

        $this->denied[] = ['ability' => $ability, 'subject' => $subject];

        if (count($this->denied) > self::MAX_ENTRIES) {
            array_shift($this->denied);
        }
    }

    /** @return array{ability: string, subject: class-string|null}|null */
    public function last(): ?array
    {
        return $this->denied === [] ? null : $this->denied[array_key_last($this->denied)];
    }

    /** @return string[] abgelehnte Fähigkeiten in Prüfreihenfolge, ohne Doppelte */
    public function abilities(): array
    {
        return array_values(array_unique(array_column($this->denied, 'ability')));
    }

    public function reset(): void
    {
        $this->denied = [];
    }
}
