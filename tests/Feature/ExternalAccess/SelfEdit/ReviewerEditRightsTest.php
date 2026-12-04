<?php

namespace Tests\Feature\ExternalAccess\SelfEdit;

use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\ExternalAccess\Enums\ExternalSubmissionContext;
use Artwork\Modules\ExternalAccess\Enums\ExternalSubmissionStatus;
use Artwork\Modules\ExternalAccess\Enums\FieldApprovalStatus;
use Artwork\Modules\ExternalAccess\Exceptions\ReviewerMayNotApplyChangeException;
use Artwork\Modules\ExternalAccess\Models\ExternalAccess;
use Artwork\Modules\ExternalAccess\Models\ExternalPendingFieldChange;
use Artwork\Modules\ExternalAccess\Models\ExternalPendingSubmission;
use Artwork\Modules\ExternalAccess\Services\ExternalSubmissionApprovalService;
use Artwork\Modules\Freelancer\Models\Freelancer;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\Feature\ExternalAccess\ExternalAccessTestCase as TestCase;

/**
 * F68 (Sicherheits-Scan 12/2026): Die einladende Person darf nur Änderungen freigeben, die sie intern
 * selbst vornehmen dürfte. Sonst ließen sich über eine selbst kontrollierte Einladungsadresse fremde
 * Stammdaten umschreiben.
 */
final class ReviewerEditRightsTest extends TestCase
{
    private function service(): ExternalSubmissionApprovalService
    {
        return app(ExternalSubmissionApprovalService::class);
    }

    private function userWith(PermissionEnum ...$permissions): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission->value, 'web');
            $user->givePermissionTo($permission->value);
        }

        return $user;
    }

    /**
     * @return array{0:ExternalPendingSubmission,1:Freelancer,2:ExternalAccess}
     */
    private function freelancerSubmission(User $inviter): array
    {
        CrmContactType::query()->firstOrCreate(['slug' => 'freelancer'], ['name' => 'Freelancer']);
        $freelancer = Freelancer::factory()->create(['first_name' => 'Ada', 'zip_code' => null]);
        $freelancer->createCrmContact();
        $external = ExternalAccess::factory()->create([
            'crm_contact_id' => $freelancer->crmContact()->firstOrFail()->id,
            'invited_by_user_id' => $inviter->id,
        ]);
        $submission = $this->submissionFor($external);
        $this->change($submission, $freelancer, 'zip_code', null, '10117');

        return [$submission, $freelancer, $external];
    }

    private function submissionFor(ExternalAccess $external): ExternalPendingSubmission
    {
        return ExternalPendingSubmission::create([
            'external_access_id' => $external->id,
            'context' => ExternalSubmissionContext::CRM_SELF,
            'status' => ExternalSubmissionStatus::PENDING,
            'submitted_at' => now(),
        ]);
    }

    private function change(
        ExternalPendingSubmission $submission,
        Model $target,
        string $fieldKey,
        mixed $old,
        mixed $new,
    ): ExternalPendingFieldChange {
        return ExternalPendingFieldChange::create([
            'submission_id' => $submission->id,
            'target_type' => $target->getMorphClass(),
            'target_id' => $target->getKey(),
            'field_key' => $fieldKey,
            'old_value' => $old,
            'new_value' => $new,
            'approval_status' => FieldApprovalStatus::PENDING,
        ]);
    }

    #[Test]
    public function inviter_without_edit_rights_cannot_approve_all(): void
    {
        $inviter = User::factory()->create();
        [$submission, $freelancer] = $this->freelancerSubmission($inviter);

        try {
            $this->service()->approveAll($submission, $inviter);
            $this->fail('Freigabe ohne Bearbeitungsrecht wurde nicht abgelehnt.');
        } catch (ReviewerMayNotApplyChangeException) {
        }

        $this->assertNull($freelancer->fresh()->zip_code);
        $this->assertSame(ExternalSubmissionStatus::PENDING, $submission->fresh()->status);
    }

    #[Test]
    public function inviter_without_edit_rights_cannot_approve_single_fields(): void
    {
        $inviter = User::factory()->create();
        [$submission, $freelancer] = $this->freelancerSubmission($inviter);
        $changeId = $submission->fieldChanges()->firstOrFail()->id;

        $this->expectException(ReviewerMayNotApplyChangeException::class);
        $this->service()->applyPartialDecisions(
            $submission,
            $inviter,
            [$changeId => FieldApprovalStatus::APPROVED],
        );
    }

    #[Test]
    public function inviter_without_edit_rights_may_still_reject(): void
    {
        $inviter = User::factory()->create();
        [$submission, $freelancer] = $this->freelancerSubmission($inviter);

        $this->service()->rejectAll($submission, $inviter, null);

        $this->assertSame(ExternalSubmissionStatus::REJECTED, $submission->fresh()->status);
        $this->assertNull($freelancer->fresh()->zip_code);
    }

    #[Test]
    public function review_page_shows_hint_instead_of_applying_for_inviter_without_rights(): void
    {
        $inviter = User::factory()->create();
        [$submission, $freelancer, $external] = $this->freelancerSubmission($inviter);
        $this->actingAs($inviter);

        $this->post(route('crm.contacts.external-submissions.approve-all', [$external->crm_contact_id, $submission->id]))
            ->assertRedirect(route('crm.contacts.external-submissions.show', [$external->crm_contact_id, $submission->id]))
            ->assertSessionHas('error');

        // Freigeben können außer der einladenden Person nur Admins, also verweist der Hinweis auf sie
        $this->assertSame(
            __('You are not allowed to change these contact details yourself. '
                . 'Please ask an administrator to approve the changes.'),
            session('error')
        );

        $this->assertNull($freelancer->fresh()->zip_code);
        $this->assertSame(ExternalSubmissionStatus::PENDING, $submission->fresh()->status);
    }

    #[Test]
    public function inviter_who_may_edit_freelancers_can_approve(): void
    {
        $inviter = $this->userWith(PermissionEnum::EXTERNAL_MANAGER);
        [$submission, $freelancer] = $this->freelancerSubmission($inviter);

        $this->service()->approveAll($submission, $inviter);

        $this->assertSame('10117', $freelancer->fresh()->zip_code);
        $this->assertSame(ExternalSubmissionStatus::APPROVED, $submission->fresh()->status);
    }

    #[Test]
    public function admin_can_approve_without_further_permissions(): void
    {
        $admin = $this->adminUser();
        [$submission, $freelancer] = $this->freelancerSubmission($admin);

        $this->service()->approveAll($submission, $admin);

        $this->assertSame('10117', $freelancer->fresh()->zip_code);
    }

    #[Test]
    public function crm_property_change_needs_crm_access(): void
    {
        $type = CrmContactType::query()->create(['name' => 'Agentur', 'slug' => 'agency-f68']);
        $group = CrmPropertyGroup::query()->create(['name' => 'Kontakt', 'is_confidential' => false]);
        $property = CrmProperty::query()->create([
            'crm_property_group_id' => $group->id,
            'name' => 'Telefon',
            'type' => CrmPropertyTypeEnum::TEXT->value,
        ]);
        $property->contactTypes()->attach($type->id, ['is_required' => false]);
        $contact = CrmContact::query()->create([
            'crm_contact_type_id' => $type->id,
            'display_name' => 'Agentur X',
            'is_active' => true,
        ]);

        $inviter = User::factory()->create();
        $external = ExternalAccess::factory()->create([
            'crm_contact_id' => $contact->id,
            'invited_by_user_id' => $inviter->id,
        ]);
        $submission = $this->submissionFor($external);
        $this->change($submission, $contact, 'crm_property:' . $property->id, null, '+49 30 123');

        try {
            $this->service()->approveAll($submission, $inviter);
            $this->fail('CRM-Eigenschaft ohne CRM-Recht wurde übernommen.');
        } catch (ReviewerMayNotApplyChangeException) {
        }
        $this->assertDatabaseMissing('crm_property_values', [
            'crm_contact_id' => $contact->id,
            'crm_property_id' => $property->id,
        ]);

        Permission::findOrCreate(PermissionEnum::CRM_VIEW->value, 'web');
        $inviter->givePermissionTo(PermissionEnum::CRM_VIEW->value);

        $this->service()->approveAll($submission->fresh(), $inviter->fresh());

        $this->assertDatabaseHas('crm_property_values', [
            'crm_contact_id' => $contact->id,
            'crm_property_id' => $property->id,
            'value' => '+49 30 123',
        ]);
    }
}
