<?php

namespace Artwork\Modules\Process\Conditions;

use Artwork\Modules\Process\Support\ParameterSchema;

class EventTypeCondition extends EntitySelectionCondition
{
    public const KEY = 'event.event_type';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Event type';
    }

    protected function entity(): string
    {
        return ParameterSchema::ENTITY_EVENT_TYPE;
    }

    protected function contextKey(): string
    {
        return 'event_type_id';
    }

    protected function allLabel(): string
    {
        return 'All event types';
    }

    protected function selectedLabel(): string
    {
        return 'Only certain event types';
    }
}
