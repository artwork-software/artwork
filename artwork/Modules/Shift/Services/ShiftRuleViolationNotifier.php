<?php

namespace Artwork\Modules\Shift\Services;

use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Shift\Models\ShiftRule;
use Artwork\Modules\Shift\Models\ShiftRuleViolation;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\Workflow\Notifications\ShiftRuleViolationNotification;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Benachrichtigt die an einer Regel hinterlegten Personen ("Bei Regelverstoß benachrichtigen") über
 * neu entstandene Verstöße. Gebündelt: je Regel und Empfänger*in eine Benachrichtigung pro Request,
 * Job oder Befehl, auch wenn die Regel für viele Personen gleichzeitig anschlägt. Ein Verstoß wird nur
 * beim Anlegen gemeldet; spätere Prüfläufe aktualisieren ihn und melden ihn nicht erneut.
 *
 * Gesendet wird nach der Antwort bzw. am Ende des Jobs oder Befehls (siehe EventServiceProvider).
 */
class ShiftRuleViolationNotifier
{
    /** @var array<int, array<int, int>> Verstoß-IDs je Regel-ID */
    private array $pendingByRule = [];

    private bool $flushRegistered = false;

    public function __construct(private readonly Application $app)
    {
    }

    public function record(ShiftRuleViolation $violation): void
    {
        if ($violation->shift_rule_id === null) {
            return;
        }

        $this->pendingByRule[(int) $violation->shift_rule_id][] = (int) $violation->id;

        if ($this->flushRegistered || ($this->app->runningInConsole() && !$this->app->runningUnitTests())) {
            return;
        }

        $this->flushRegistered = true;
        $this->app->terminating(function (): void {
            $this->flush();
        });
    }

    /**
     * Sendet die gesammelten Benachrichtigungen. Wirft nie: nach der Antwort darf nichts mehr scheitern.
     */
    public function flush(): void
    {
        $pendingByRule = $this->pendingByRule;
        $this->pendingByRule = [];
        $this->flushRegistered = false;

        if ($pendingByRule === []) {
            return;
        }

        try {
            $this->send($pendingByRule);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param array<int, array<int, int>> $pendingByRule
     */
    private function send(array $pendingByRule): void
    {
        $rules = ShiftRule::query()
            ->whereIn('id', array_keys($pendingByRule))
            ->where('is_active', true)
            ->whereHas('usersToNotify')
            ->with('usersToNotify')
            ->get();

        if ($rules->isEmpty()) {
            return;
        }

        $recipientService = $this->app->make(ShiftRuleNotificationRecipientService::class);
        $notificationService = $this->app->make(NotificationService::class);
        $previousLocale = $this->app->getLocale();

        try {
            foreach ($rules as $rule) {
                // Verstöße, die im selben Lauf schon wieder entfernt wurden, zählen nicht mehr
                $violations = ShiftRuleViolation::query()
                    ->whereIn('id', $pendingByRule[$rule->id])
                    ->where('status', 'active')
                    ->orderBy('violation_date')
                    ->orderBy('id')
                    ->get();
                if ($violations->isEmpty()) {
                    continue;
                }

                $recipients = $recipientService->filter($rule->usersToNotify->unique('id')->values());
                foreach ($recipients as $recipient) {
                    $this->notifyRecipient($recipient, $rule, $violations, $notificationService);
                }
            }
        } finally {
            $this->app->setLocale($previousLocale);
        }
    }

    /**
     * @param Collection<int, ShiftRuleViolation> $violations nach Datum aufsteigend
     */
    private function notifyRecipient(
        User $recipient,
        ShiftRule $rule,
        Collection $violations,
        NotificationService $notificationService
    ): void {
        $this->app->setLocale($recipient->language ?: config('app.locale'));

        /** @var ShiftRuleViolation $earliest */
        $earliest = $violations->first();
        $earliest->setRelation('shiftRule', $rule);
        $date = $earliest->violation_date instanceof \DateTimeInterface
            ? $earliest->violation_date->format('d.m.Y')
            : (string) $earliest->violation_date;

        $message = $violations->count() === 1
            ? __('Rule violation detected: :rule on :date.', ['rule' => $rule->name, 'date' => $date])
            : __(':count new violations of the rule :rule, the earliest on :date.', [
                'count' => $violations->count(),
                'rule' => $rule->name,
                'date' => $date,
            ]);

        $notification = new ShiftRuleViolationNotification($earliest, $message);
        $recipient->notify($notification);
        $notificationService->pushToUser(
            $recipient,
            NotificationEnum::NOTIFICATION_SHIFT_INFRINGEMENT,
            $notification->broadcastMessage()
        );
    }
}
