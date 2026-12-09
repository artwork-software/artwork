<?php

namespace Artwork\Modules\Process\Providers;

use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Process\Actions\OfferFollowUpEventAction;
use Artwork\Modules\Process\Conditions\EventTypeCondition;
use Artwork\Modules\Process\Conditions\RoomCondition;
use Artwork\Modules\Process\Services\ProcessRegistry;
use Artwork\Modules\Process\Services\ProcessRuleService;
use Artwork\Modules\Process\Triggers\EventCreatedTrigger;
use Artwork\Modules\Room\Models\Room;
use Illuminate\Support\ServiceProvider;

class ProcessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProcessRegistry::class, function (): ProcessRegistry {
            $registry = new ProcessRegistry();
            $registry->registerTrigger(new EventCreatedTrigger());
            $registry->registerCondition(new EventTypeCondition());
            $registry->registerCondition(new RoomCondition());
            $registry->registerAction(new OfferFollowUpEventAction());

            return $registry;
        });
    }

    /**
     * Wird ein Raum, Termintyp oder Status gelöscht oder wiederhergestellt, kann eine Regel unvollständig
     * werden bzw. wieder gelten: der Regel-Cache wird dann neu aufgebaut.
     */
    public function boot(): void
    {
        $flush = function (): void {
            $this->app->make(ProcessRuleService::class)->flushCache();
        };

        Room::deleted($flush);
        Room::restored($flush);
        EventType::deleted($flush);
        EventStatus::deleted($flush);
    }
}
