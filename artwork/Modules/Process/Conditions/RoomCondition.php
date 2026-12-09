<?php

namespace Artwork\Modules\Process\Conditions;

use Artwork\Modules\Process\Support\ParameterSchema;

class RoomCondition extends EntitySelectionCondition
{
    public const KEY = 'event.room';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Room';
    }

    protected function entity(): string
    {
        return ParameterSchema::ENTITY_ROOM;
    }

    protected function contextKey(): string
    {
        return 'room_id';
    }

    protected function allLabel(): string
    {
        return 'All rooms';
    }

    protected function selectedLabel(): string
    {
        return 'Only certain rooms';
    }
}
