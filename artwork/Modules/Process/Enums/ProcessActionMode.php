<?php

namespace Artwork\Modules\Process\Enums;

/**
 * Art einer Aktion: Vorschlag (läuft in der Oberfläche, die Person bestätigt) oder automatisch (Server).
 * Version 1.0 kennt nur Vorschläge.
 */
enum ProcessActionMode: string
{
    case Suggestion = 'suggestion';
    case Automatic = 'automatic';
}
