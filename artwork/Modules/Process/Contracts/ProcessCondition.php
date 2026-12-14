<?php

namespace Artwork\Modules\Process\Contracts;

interface ProcessCondition extends ProcessBuildingBlock
{
    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $context Daten des auslösenden Ereignisses
     */
    public function matches(array $params, array $context): bool;
}
