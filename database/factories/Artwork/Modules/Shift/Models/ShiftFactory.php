<?php

namespace Database\Factories\Artwork\Modules\Shift\Models;

use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Shift\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Schichten sind eigenstaendig und haengen nicht an Terminen: der Standard ist eine Schicht in
 * einem Raum, ohne Termin und ohne Projekt. `shifts.event_id` ist Altbestand; Tests, die bewusst
 * solche Alt-Schichten brauchen, nutzen `forLegacyEvent()`.
 *
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    protected $model = Shift::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => null,
            'room_id' => Room::factory(),
            'start' => today(),
            'end' => today()->addDay(),
            'craft_id' => Craft::factory(),
        ];
    }

    /**
     * Altbestand: Schicht mit Terminbezug (`shifts.event_id`). Nur fuer Tests der Altpfade; neue
     * Funktionen bauen nicht darauf auf.
     */
    public function forLegacyEvent(?Event $event = null): static
    {
        return $this->state(fn (): array => [
            'event_id' => $event?->id ?? Event::factory(),
            'room_id' => null,
        ]);
    }
}
