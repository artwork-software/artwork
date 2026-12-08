<?php

namespace Artwork\Modules\Process\Triggers;

use Artwork\Modules\Process\Actions\OfferFollowUpEventAction;
use Artwork\Modules\Process\Conditions\EventTypeCondition;
use Artwork\Modules\Process\Conditions\RoomCondition;
use Artwork\Modules\Process\Contracts\ProcessTrigger;

class EventCreatedTrigger implements ProcessTrigger
{
    public const KEY = 'event.created';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'An event is created';
    }

    /**
     * @return array<int, string>
     */
    public function conditionKeys(): array
    {
        return [EventTypeCondition::KEY, RoomCondition::KEY];
    }

    /**
     * @return array<int, string>
     */
    public function actionKeys(): array
    {
        return [OfferFollowUpEventAction::KEY];
    }
}
