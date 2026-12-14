<?php

namespace Artwork\Modules\AppApi\Support;

use Illuminate\Support\Facades\URL;

/**
 * Absolute URL of a file on the public disk, built like the app's signed downloads: through the
 * URL generator, so it carries the host and scheme the app reached core on (production: APP_URL,
 * forced to https). The disk's own url() pastes the raw APP_URL in front, which breaks on devices
 * as soon as that is http or a host only the server knows. The web links these files relatively.
 */
final class PublicFileUrl
{
    public static function for(string $path): string
    {
        return URL::to('storage/' . ltrim($path, '/'));
    }
}
