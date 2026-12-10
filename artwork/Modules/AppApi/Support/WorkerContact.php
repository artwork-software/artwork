<?php

namespace Artwork\Modules\AppApi\Support;

use Artwork\Modules\Freelancer\Models\Freelancer;
use Artwork\Modules\ServiceProvider\Models\ServiceProvider;
use Artwork\Modules\User\Models\User;

/**
 * Email and phone of a person as the viewer may see them: users only, behind their privacy
 * settings like in the web; freelancers and service providers carry none in the app.
 */
final class WorkerContact
{
    /**
     * @return array{email: string|null, phone: string|null}
     */
    public static function for(User|Freelancer|ServiceProvider|null $person, User $viewer): array
    {
        if (!$person instanceof User) {
            return ['email' => null, 'phone' => null];
        }

        return [
            'email' => $person->visibleEmailFor($viewer) ?: null,
            'phone' => $person->visiblePhoneNumberFor($viewer) ?: null,
        ];
    }
}
