<?php

namespace Artwork\Modules\User\Repositories;

use Artwork\Modules\User\Models\UserWorkTimePattern;

class UserWorkTimePatternRepository
{
    public function create(array $data): UserWorkTimePattern
    {
        return UserWorkTimePattern::create($data);
    }

    /**
     * Muster ändern und die Tagessollzeiten auf alle Arbeitszeit-Sätze übertragen, die das Muster verwenden.
     * Übertragen wird der gespeicherte Stand des Musters: Ein nicht gesendeter Wochentag behält seinen
     * Wert und setzt die Sätze der Personen nicht auf 0 zurück.
     */
    public function update(UserWorkTimePattern $userWorkTimePattern, array $data): UserWorkTimePattern
    {
        $userWorkTimePattern->update($data);

        $dailyTargets = [];
        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $day) {
            $dailyTargets[$day] = $userWorkTimePattern->{$day}?->format('H:i:s') ?? '00:00:00';
        }
        $userWorkTimePattern->userWorkTime()->update($dailyTargets);

        return $userWorkTimePattern;
    }

    /**
     * Muster löschen. Die Arbeitszeit-Sätze der Personen bleiben mit ihren Tagessollzeiten bestehen und
     * verlieren nur den Verweis auf das Muster.
     */
    public function delete(UserWorkTimePattern $userWorkTimePattern): void
    {
        $userWorkTimePattern->userWorkTime()->update(['work_time_pattern_id' => null]);
        $userWorkTimePattern->delete();
    }
}
