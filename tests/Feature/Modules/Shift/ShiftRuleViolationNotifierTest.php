<?php

namespace Tests\Feature\Modules\Shift;

use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Shift\Models\ShiftRule;
use Artwork\Modules\Shift\Models\ShiftRuleViolation;
use Artwork\Modules\Shift\Services\ShiftRuleViolationNotifier;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\Workflow\Notifications\ShiftRuleViolationNotification;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * "Bei Regelverstoß benachrichtigen": neue Verstöße gehen gebündelt an die an der Regel hinterlegten
 * Personen, je Regel und Empfänger*in eine Benachrichtigung pro Lauf.
 */
final class ShiftRuleViolationNotifierTest extends FeatureTestCase
{
    private function notifier(): ShiftRuleViolationNotifier
    {
        return app(ShiftRuleViolationNotifier::class);
    }

    private function ruleNotifying(User ...$users): ShiftRule
    {
        $rule = ShiftRule::factory()->create(['is_active' => true, 'name' => 'Ruhezeit']);
        $rule->usersToNotify()->attach(collect($users)->pluck('id')->all());

        return $rule;
    }

    /**
     * @return array<int, ShiftRuleViolation>
     */
    private function violationsFor(ShiftRule $rule, string ...$dates): array
    {
        return array_map(
            static fn (string $date): ShiftRuleViolation => ShiftRuleViolation::factory()->create([
                'shift_rule_id' => $rule->id,
                'violation_date' => $date,
                'status' => 'active',
            ]),
            $dates
        );
    }

    #[Test]
    public function several_new_violations_of_one_rule_reach_each_recipient_as_one_notification(): void
    {
        $planner = $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $viewer = $this->actingAsUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        $withoutRights = User::factory()->create();
        $rule = $this->ruleNotifying($planner, $viewer, $withoutRights);

        Notification::fake();
        $this->violationsFor($rule, '2027-02-03', '2027-02-01', '2027-02-02');
        $this->notifier()->flush();

        foreach ([$planner, $viewer] as $recipient) {
            Notification::assertSentToTimes($recipient, ShiftRuleViolationNotification::class, 1);
            Notification::assertSentTo(
                $recipient,
                ShiftRuleViolationNotification::class,
                static function (ShiftRuleViolationNotification $notification): bool {
                    $data = $notification->toArray();

                    return str_contains($data->message, '3')
                        && str_contains($data->message, 'Ruhezeit')
                        && str_contains($data->message, '01.02.2027')
                        && $data->violation_date === '2027-02-01';
                }
            );
        }
        Notification::assertNotSentTo($withoutRights, ShiftRuleViolationNotification::class);
    }

    #[Test]
    public function a_single_new_violation_is_reported_with_its_date(): void
    {
        $planner = $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $rule = $this->ruleNotifying($planner);

        Notification::fake();
        $this->violationsFor($rule, '2027-02-05');
        $this->notifier()->flush();

        Notification::assertSentTo(
            $planner,
            ShiftRuleViolationNotification::class,
            static fn (ShiftRuleViolationNotification $notification): bool =>
                str_contains($notification->toArray()->message, '05.02.2027')
        );
    }

    #[Test]
    public function each_rule_sends_its_own_notification(): void
    {
        $planner = $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $first = $this->ruleNotifying($planner);
        $second = $this->ruleNotifying($planner);

        Notification::fake();
        $this->violationsFor($first, '2027-02-01', '2027-02-02');
        $this->violationsFor($second, '2027-02-01');
        $this->notifier()->flush();

        Notification::assertSentToTimes($planner, ShiftRuleViolationNotification::class, 2);
    }

    #[Test]
    public function a_violation_is_only_reported_when_it_is_new(): void
    {
        $planner = $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $rule = $this->ruleNotifying($planner);

        Notification::fake();
        [$violation] = $this->violationsFor($rule, '2027-02-05');
        $this->notifier()->flush();
        // Späterer Prüflauf: der Verstoß besteht weiter und wird nur aktualisiert
        $violation->update(['violation_data' => ['hours' => 9]]);
        $this->notifier()->flush();

        Notification::assertSentToTimes($planner, ShiftRuleViolationNotification::class, 1);
    }

    #[Test]
    public function violations_removed_in_the_same_run_are_not_reported(): void
    {
        $planner = $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $rule = $this->ruleNotifying($planner);

        Notification::fake();
        [$violation] = $this->violationsFor($rule, '2027-02-05');
        $violation->delete();
        $this->notifier()->flush();

        Notification::assertNothingSent();
    }

    #[Test]
    public function rules_without_recipients_and_inactive_rules_send_nothing(): void
    {
        $planner = $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $withoutRecipients = ShiftRule::factory()->create(['is_active' => true]);
        $inactive = $this->ruleNotifying($planner);
        $inactive->update(['is_active' => false]);

        Notification::fake();
        $this->violationsFor($withoutRecipients, '2027-02-05');
        $this->violationsFor($inactive, '2027-02-05');
        $this->notifier()->flush();

        Notification::assertNothingSent();
    }

    #[Test]
    public function jobs_that_run_immediately_do_not_split_the_bundle(): void
    {
        $planner = $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $rule = $this->ruleNotifying($planner);

        Notification::fake();
        $this->violationsFor($rule, '2027-02-01');
        // Ein sofort ausgeführter Job zwischen zwei Verstößen, etwa ein Listener bei Warteschlange "sync"
        dispatch(static function (): void {
        })->onConnection('sync');
        $this->violationsFor($rule, '2027-02-02');
        $this->app->terminate();

        Notification::assertSentToTimes($planner, ShiftRuleViolationNotification::class, 1);
    }

    #[Test]
    public function the_notification_goes_out_after_a_request_that_created_a_violation(): void
    {
        $planner = $this->actingAsUserWith(PermissionEnum::SHIFT_PLANNER->value);
        $rule = $this->ruleNotifying($planner);

        Notification::fake();
        $this->violationsFor($rule, '2027-02-05');
        // Das Request-Ende löst den Versand aus, ohne dass jemand flush() aufruft
        $this->app->terminate();

        Notification::assertSentToTimes($planner, ShiftRuleViolationNotification::class, 1);
    }
}
