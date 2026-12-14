<?php

namespace Artwork\Modules\Event\Services;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventVerification;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Eingehende Anfragen einer Person: welche Raumbelegungsanfragen sie sieht und wie viele Anfragen
 * (Raumbelegung und Terminüberprüfung) offen sind.
 */
class IncomingRequestService
{
    public const string SOURCES_IN_USE_CACHE_KEY = 'event_verifications:sources_in_use';

    public function __construct(private readonly EventVerificationService $eventVerificationService)
    {
    }

    public function seesAllRoomRequests(User $user): bool
    {
        return $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)
            || $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);
    }

    /**
     * @return Collection<int, int> Räume, die die Person direkt oder über ein Team verwaltet
     */
    public function administeredRoomIds(User $user): Collection
    {
        return Room::query()->administeredBy($user->id)->pluck('id');
    }

    /**
     * Offene Raumbelegungsanfragen, die die Person sieht; null, wenn sie keine sehen darf.
     * Anfragen zu geplanten Terminen erreichen die Raumadmins erst, wenn der Termin ein
     * "richtiger" Termin geworden ist.
     *
     * @return Builder<Event>|null
     */
    public function openRoomRequestsQuery(User $user): ?Builder
    {
        $query = Event::query()
            ->where('occupancy_option', true)
            ->where('is_planning', false)
            ->whereNotNull('room_id');

        if ($this->seesAllRoomRequests($user)) {
            return $query;
        }

        $roomIds = $this->administeredRoomIds($user);

        return $roomIds->isEmpty() ? null : $query->whereIn('room_id', $roomIds);
    }

    /**
     * Zahl der offenen Anfragen für die Anzeige am Reiter und im Seitenmenü.
     */
    public function openCount(User $user): int
    {
        $roomRequests = $this->openRoomRequestsQuery($user)?->count() ?? 0;
        $verifications = $this->eventVerificationService
            ->openRequestsForInbox($user, $user->hasRole(RoleEnum::ARTWORK_ADMIN->value))
            ->count();

        return $roomRequests + $verifications;
    }

    /**
     * Welche Quellen der Seite "Terminüberprüfungen" das Haus überhaupt nutzt: Raumanfragen gibt es nur, wenn
     * mindestens ein Raum nicht von allen fest gebucht werden kann; Prüfungen nur, wenn mindestens eine Terminart
     * einen Überprüfungsmodus hat. Ändert sich selten, daher 5 Minuten gecacht; Raum und Terminart leeren den
     * Eintrag beim Speichern.
     *
     * @return array{room_requests: bool, verifications: bool}
     */
    public function sourcesInUse(): array
    {
        return Cache::remember(
            self::SOURCES_IN_USE_CACHE_KEY,
            now()->addMinutes(5),
            static fn (): array => [
                'room_requests' => Room::query()->where('everyone_can_book', false)->exists(),
                'verifications' => EventType::query()
                    ->whereNotNull('verification_mode')
                    ->where('verification_mode', '!=', 'none')
                    ->exists(),
            ]
        );
    }

    public static function forgetSourcesInUse(): void
    {
        Cache::forget(self::SOURCES_IN_USE_CACHE_KEY);
    }

    /**
     * Menüpunkt "Terminüberprüfungen": nur, wenn die Person dort etwas findet. Entweder liegen schon Vorgänge
     * vor (eingehend oder selbst gestellt), oder das Haus nutzt eine der beiden Quellen und die Person ist daran
     * beteiligt. Sind alle Räume frei buchbar und verlangt keine Terminart eine Prüfung, sieht niemand den
     * Menüpunkt. Der Schalter "Termine immer direkt buchbar" wird vom Aufrufer geprüft.
     */
    public function seesEventVerificationsMenu(User $user): bool
    {
        $facts = $this->menuFactsOf($user);
        if ($facts['open_items']) {
            return true;
        }

        $sources = $this->sourcesInUse();
        $isAdmin = $user->hasRole(RoleEnum::ARTWORK_ADMIN->value);
        // Wer geplante Termine anlegt, fragt daraus Räume und Prüfungen an
        $plansEvents = $user->can(PermissionEnum::CAN_EDIT_PLANNING_CALENDAR->value)
            || $user->can(PermissionEnum::CAN_PLAN_FIXED_IN_PLANNING_CALENDAR->value);

        if (
            $sources['room_requests'] && (
                $isAdmin
                || $plansEvents
                || $user->can(PermissionEnum::EVENT_REQUEST->value)
                || $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value)
                || $facts['room_requests']
            )
        ) {
            return true;
        }

        return $sources['verifications'] && ($isAdmin || $plansEvents || $facts['verifications']);
    }

    /**
     * Abfragen je Person für den Menüpunkt, 5 Minuten gecacht (User::forgetCachedShareDataForIds() leert).
     *
     * @return array{open_items: bool, room_requests: bool, verifications: bool}
     */
    private function menuFactsOf(User $user): array
    {
        return Cache::remember(
            "user:{$user->id}:event_verifications_menu",
            now()->addMinutes(5),
            fn (): array => [
                'open_items' => $this->hasOpenItems($user),
                // Raumadmin oder anfrageberechtigt in einem Raum, der Anfragen verlangt
                'room_requests' => Room::query()
                    ->where('everyone_can_book', false)
                    ->where(static function (Builder $query) use ($user): void {
                        $query->administeredBy($user->id)->orWhere(
                            static fn (Builder $requestable) => $requestable->requestableByUser($user->id)
                        );
                    })
                    ->exists(),
                // Prüfer*in einer Terminart mit Prüfung oder eigene geplante Termine, die noch zu prüfen sind
                'verifications' => EventType::query()
                    ->where(static function (Builder $query) use ($user): void {
                        $query->where(static fn (Builder $specific) => $specific
                            ->where('verification_mode', 'specific')
                            ->where('specific_verifier_id', $user->id))
                            ->orWhere(static fn (Builder $pivot) => $pivot
                                ->whereIn('verification_mode', ['any', 'all'])
                                ->whereHas('verifiers', static fn (Builder $verifiers) => $verifiers
                                    ->where('users.id', $user->id)));
                    })
                    ->exists()
                    || Event::query()->where('user_id', $user->id)->where('is_planning', true)->exists(),
            ]
        );
    }

    /**
     * Offene Vorgänge, die die Person auf der Seite sieht: eingehende Raumanfragen und Prüfungen, eigene
     * Raumanfragen, eigene Termine mit laufender Prüfung. Hält die Seite erreichbar, wenn Raum oder Terminart
     * später umgestellt werden.
     */
    private function hasOpenItems(User $user): bool
    {
        if ($this->openRoomRequestsQuery($user)?->exists()) {
            return true;
        }

        if (Event::query()->where('user_id', $user->id)->where('occupancy_option', true)->exists()) {
            return true;
        }

        $pendingVerifications = EventVerification::query()->where('status', 'pending')->whereHas('event');
        if ($user->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return $pendingVerifications->exists();
        }

        return $pendingVerifications
            ->where(static function (Builder $query) use ($user): void {
                $query->where(static fn (Builder $incoming) => $incoming
                    ->where('verifier_type', User::class)
                    ->where('verifier_id', $user->id))
                    ->orWhereHas('event', static fn (Builder $event) => $event->where('user_id', $user->id));
            })
            ->exists();
    }
}
