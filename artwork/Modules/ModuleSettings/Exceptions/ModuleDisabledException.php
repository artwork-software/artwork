<?php

namespace Artwork\Modules\ModuleSettings\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Die Seite gehört zu einem Modul, das für dieses Haus abgeschaltet ist. Bewusst 403 statt 401:
 * ein 401 behandelt die Oberfläche als abgelaufene Sitzung und lädt die Seite neu.
 */
class ModuleDisabledException extends HttpException
{
    public function __construct(public readonly string $moduleSetting)
    {
        parent::__construct(403, 'Module disabled.');
    }
}
