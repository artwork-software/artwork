<?php

namespace Artwork\Modules\Process\Contracts;

interface ProcessTrigger
{
    public function key(): string;

    /** Englischer Übersetzungsschlüssel. */
    public function label(): string;

    /**
     * @return array<int, string> Schlüssel der Bedingungen, die zu diesem Auslöser passen
     */
    public function conditionKeys(): array;

    /**
     * @return array<int, string> Schlüssel der Aktionen, die zu diesem Auslöser passen
     */
    public function actionKeys(): array;
}
