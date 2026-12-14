<?php

namespace Artwork\Modules\Process\Contracts;

use Artwork\Modules\Process\Enums\ProcessActionMode;

interface ProcessAction extends ProcessBuildingBlock
{
    public function mode(): ProcessActionMode;

    /**
     * Einstellungen, die für die ganze Regel gelten, sobald sie diese Aktion enthält.
     *
     * @return array<int, array<string, mixed>> Felder, siehe ParameterSchema
     */
    public function ruleOptionsSchema(): array;
}
