<?php

namespace Artwork\Modules\Process\Contracts;

/**
 * Gemeinsame Basis von Bedingungen und Aktionen: Schlüssel, Beschriftung und Parameter-Beschreibung,
 * aus der die Einstellungsseite das Formular rendert und der Server die Eingaben prüft.
 */
interface ProcessBuildingBlock
{
    public function key(): string;

    /** Englischer Übersetzungsschlüssel. */
    public function label(): string;

    /**
     * @return array<int, array<string, mixed>> Felder, siehe ParameterSchema
     */
    public function parameterSchema(): array;

    /**
     * Verweise auf Einträge, die gelöscht werden können (Räume, Termintypen, Status).
     *
     * @param array<string, mixed> $params
     * @return array<string, array<int, int>> Entität (room|event_type|event_status) → IDs
     */
    public function referencedEntities(array $params): array;
}
