<?php

namespace Tests\Feature\AppApi;

use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Crm\Services\CrmPropertyFileService;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The CRM in the app: the web's types, fields, group rights, contact list and contact edits. */
final class AppCrmTest extends TestCase
{
    private const MULTIPART = ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data'];

    private CrmContactType $press;

    private CrmPropertyGroup $confidential;

    /** @var array<string, CrmProperty> */
    private array $fields = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->press = CrmContactType::factory()->create(['name' => 'Presse', 'slug' => 'presse', 'is_active' => true]);
        $open = CrmPropertyGroup::factory()->create(['name' => 'Kontakt', 'is_confidential' => false]);
        $this->confidential = CrmPropertyGroup::factory()->create(['name' => 'Intern', 'is_confidential' => true]);
        $definitions = [
            'email' => ['Email', CrmPropertyTypeEnum::TEXT, $open, null],
            'phone' => ['Telefon', CrmPropertyTypeEnum::TEXT, $open, null],
            'desk' => ['Ressort', CrmPropertyTypeEnum::SELECT, $open, ['Kultur', 'Lokales']],
            'topics' => ['Themen', CrmPropertyTypeEnum::MULTISELECT, $open, ['Theater', 'Tanz', 'Oper']],
            'fee' => ['Honorar', CrmPropertyTypeEnum::NUMBER, $this->confidential, null],
        ];
        $order = 0;
        foreach ($definitions as $key => [$name, $type, $group, $options]) {
            $this->fields[$key] = CrmProperty::factory()->create([
                'crm_property_group_id' => $group->id,
                'name' => $name,
                'type' => $type->value,
                'select_values' => $options,
            ]);
            $this->press->properties()->attach($this->fields[$key]->id, [
                'sort_order' => $order++,
                'is_required' => $key === 'desk',
                'show_in_list' => in_array($key, ['email', 'desk'], true),
                'is_filterable' => $key === 'desk',
            ]);
        }
    }

    #[Test]
    public function theTypesCarryTheFieldsTheUserSees(): void
    {
        $this->actingAsApiUserWith(PermissionEnum::CRM_VIEW->value);
        CrmContactType::factory()->create(['slug' => 'archiv', 'is_active' => false]);
        CrmContactType::factory()->create(['slug' => CrmSystemContactTypeEnum::USER->value, 'is_active' => true]);

        $response = $this->getJson(route('app.v1.crm.types'))->assertOk()->assertJsonPath('can_manage', false);

        $types = collect($response->json('types'));
        $this->assertSame(['presse', 'user'], $types->pluck('slug')->sort()->values()->all());
        $this->assertTrue($types->firstWhere('slug', 'user')['is_mirrored']);
        $press = $types->firstWhere('slug', 'presse');
        $this->assertFalse($press['is_mirrored']);
        // The confidential group stays hidden without a grant
        $this->assertSame(['Kontakt'], array_column($press['groups'], 'name'));
        $fields = collect($press['groups'][0]['properties'])->keyBy('name');
        $this->assertSame(['Email', 'Telefon', 'Ressort', 'Themen'], $fields->keys()->all());
        $this->assertSame('email', $fields['Email']['channel']);
        $this->assertSame('phone', $fields['Telefon']['channel']);
        $this->assertNull($fields['Ressort']['channel']);
        $this->assertSame('select', $fields['Ressort']['type']);
        $this->assertSame(['Kultur', 'Lokales'], $fields['Ressort']['options']);
        $this->assertTrue($fields['Ressort']['is_required']);
        $this->assertTrue($fields['Ressort']['is_filterable']);
        $this->assertTrue($fields['Email']['show_in_list']);
        $this->assertSame('multiselect', $fields['Themen']['type']);
    }

    #[Test]
    public function aConfidentialGroupFollowsItsGrants(): void
    {
        $viewer = $this->actingAsApiUserWith(PermissionEnum::CRM_VIEW->value);
        $this->confidential->permissions()->create([
            'permissionable_type' => $viewer->getMorphClass(),
            'permissionable_id' => $viewer->id,
            'can_view' => true,
            'can_edit' => false,
        ]);
        $contact = $this->contact('Lena Brandt', ['fee' => '250']);

        $group = collect($this->getJson(route('app.v1.crm.types'))->json('types.0.groups'))
            ->firstWhere('name', 'Intern');
        $this->assertFalse($group['can_edit']);
        $this->getJson(route('app.v1.crm.contacts.show', $contact))
            ->assertJsonFragment(['property_id' => $this->fields['fee']->id, 'value' => '250', 'values' => []]);

        $this->patchJson(route('app.v1.crm.contacts.update', $contact), [
            'property_values' => [$this->fields['fee']->id => '300'],
        ])->assertForbidden();

        // A file link issued while the grant held is refused once it is gone
        Storage::fake('local');
        $contract = $this->uploadField('Vertrag', $this->confidential->id);
        $path = UploadedFile::fake()->create('vertrag.pdf', 10)->store(CrmPropertyFileService::DIRECTORY, 'local');
        $contact->propertyValues()->create(['crm_property_id' => $contract->id, 'value' => $path]);
        $url = collect($this->getJson(route('app.v1.crm.contacts.show', $contact))->json('contact.values'))
            ->firstWhere('property_id', $contract->id)['url'];
        $this->get($url)->assertOk();
        $this->confidential->permissions()->delete();
        $this->get($url)->assertForbidden();

        $this->actingAsApiUserWith([PermissionEnum::CRM_VIEW->value, PermissionEnum::CRM_MANAGER->value]);
        $this->patchJson(route('app.v1.crm.contacts.update', $contact), [
            'property_values' => [$this->fields['fee']->id => '300'],
        ])->assertOk();
    }

    #[Test]
    public function theListSearchesFiltersAndShowsTheListColumns(): void
    {
        $this->actingAsApiUserWith(PermissionEnum::CRM_VIEW->value);
        $this->contact('Lena Brandt', [
            'email' => 'lena@zeitung.example',
            'phone' => '+49 30 555',
            'desk' => 'Kultur',
            'topics' => '["Theater","Tanz"]',
            'fee' => '250',
        ]);
        $this->contact('Tom Weiss', ['desk' => 'Lokales'], isActive: false);
        $this->contact('Ada Kern', ['desk' => 'Kultur']);

        $all = $this->getJson(route('app.v1.crm.contacts', ['type_id' => $this->press->id]))
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
        // By name, inactive contacts included
        $names = array_column($all->json('contacts'), 'display_name');
        $this->assertSame(['Ada Kern', 'Lena Brandt', 'Tom Weiss'], $names);
        $lena = $all->json('contacts.1');
        $this->assertSame('lena@zeitung.example', $lena['email']);
        $this->assertSame('+49 30 555', $lena['phone']);
        // Only the list columns, and nothing of the hidden group
        $this->assertEqualsCanonicalizing(
            [$this->fields['email']->id, $this->fields['desk']->id],
            array_column($lena['values'], 'property_id'),
        );
        $this->assertFalse($all->json('contacts.2.is_active'));

        $this->getJson(route('app.v1.crm.contacts', ['type_id' => $this->press->id, 'q' => 'zeitung']))
            ->assertJsonPath('contacts.0.display_name', 'Lena Brandt')
            ->assertJsonPath('meta.total', 1);
        $this->getJson(route('app.v1.crm.contacts', [
            'type_id' => $this->press->id,
            'filters' => json_encode([$this->fields['desk']->id => 'Kultur']),
        ]))->assertJsonPath('meta.total', 2);
        // A filter on a field the user does not see is ignored, like in the web
        $this->getJson(route('app.v1.crm.contacts', [
            'type_id' => $this->press->id,
            'filters' => json_encode([$this->fields['fee']->id => '250']),
        ]))->assertJsonPath('meta.total', 3);

        // Verschachtelte Werte werden verworfen statt die Abfrage scheitern zu lassen
        $this->getJson(route('app.v1.crm.contacts', [
            'type_id' => $this->press->id,
            'filters' => json_encode([$this->fields['desk']->id => [[1]], $this->fields['email']->id => ['a' => ['b']]]),
        ]))->assertOk()->assertJsonPath('meta.total', 3);

        $this->getJson(route('app.v1.crm.contacts', ['type_id' => $this->press->id, 'filters' => 'kein json']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filters');
    }

    #[Test]
    public function theContactCarriesItsTypedValuesAndRights(): void
    {
        $this->actingAsApiUserWith(PermissionEnum::CRM_VIEW->value);
        $contact = $this->contact('Lena Brandt', [
            'email' => 'lena@zeitung.example',
            'desk' => 'Kultur',
            'topics' => '["Theater","Tanz"]',
            'fee' => '250',
        ]);
        $contact->update(['profile_image' => 'crm-profile-images/lena.jpg']);

        $response = $this->getJson('https://haus.example.org' . route('app.v1.crm.contacts.show', $contact, false))
            ->assertOk()
            ->assertJsonPath('contact.type.slug', 'presse')
            ->assertJsonPath('contact.photo_url', 'https://haus.example.org/storage/crm-profile-images/lena.jpg')
            ->assertJsonPath('contact.can_edit', true)
            ->assertJsonPath('contact.can_delete', false)
            ->assertJsonPath('contact.can_change_active', false);

        $values = collect($response->json('contact.values'))->keyBy('property_id');
        $this->assertSame(['value' => null, 'values' => ['Theater', 'Tanz']], [
            'value' => $values[$this->fields['topics']->id]['value'],
            'values' => $values[$this->fields['topics']->id]['values'],
        ]);
        $this->assertSame('Kultur', $values[$this->fields['desk']->id]['value']);
        $this->assertArrayNotHasKey($this->fields['fee']->id, $values->all());

        $contact->update(['profile_image' => 'https://ui-avatars.com/api/?name=L']);
        $this->getJson(route('app.v1.crm.contacts.show', $contact))->assertJsonPath('contact.photo_url', null);
    }

    #[Test]
    public function contactsAreCreatedAndChangedWithTheWebsChecks(): void
    {
        $this->actingAsApiUserWith(PermissionEnum::CRM_VIEW->value);
        $body = [
            'crm_contact_type_id' => $this->press->id,
            'display_name' => 'Lena Brandt',
            'property_values' => [
                $this->fields['desk']->id => 'Kultur',
                $this->fields['topics']->id => ['Tanz', 'Theater'],
            ],
        ];

        $id = $this->postJson(route('app.v1.crm.contacts.store'), $body)
            ->assertCreated()
            ->assertJsonPath('contact.display_name', 'Lena Brandt')
            ->assertJsonPath('contact.is_active', true)
            ->json('contact.id');
        $topics = collect($this->getJson(route('app.v1.crm.contacts.show', $id))->json('contact.values'))
            ->firstWhere('property_id', $this->fields['topics']->id);
        // Stored in the order of the options, like the web
        $this->assertSame(['Theater', 'Tanz'], $topics['values']);

        $this->postJson(route('app.v1.crm.contacts.store'), [...$body, 'property_values' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('property_values.' . $this->fields['desk']->id);
        $this->postJson(route('app.v1.crm.contacts.store'), [
            ...$body,
            'property_values' => [$this->fields['desk']->id => 'Sport'],
        ])->assertUnprocessable()->assertJsonValidationErrors('property_values.' . $this->fields['desk']->id);
        $this->postJson(route('app.v1.crm.contacts.store'), [...$body, 'property_values' => [
            $this->fields['desk']->id => 'Kultur',
            $this->fields['fee']->id => '100',
        ]])->assertForbidden();

        $mirrored = CrmContactType::factory()->create(['slug' => CrmSystemContactTypeEnum::FREELANCER->value]);
        $this->postJson(route('app.v1.crm.contacts.store'), [...$body, 'crm_contact_type_id' => $mirrored->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('crm_contact_type_id');

        $this->patchJson(route('app.v1.crm.contacts.update', $id), [
            'display_name' => 'Lena Brandt-Kern',
            'property_values' => [$this->fields['email']->id => 'lena@zeitung.example'],
        ])
            ->assertOk()
            ->assertJsonPath('contact.display_name', 'Lena Brandt-Kern')
            ->assertJsonPath('contact.email', 'lena@zeitung.example');
        $this->patchJson(route('app.v1.crm.contacts.update', $id), [
            'property_values' => [$this->fields['email']->id => null],
        ])->assertOk()->assertJsonPath('contact.email', null);

        // (De)activating is the CRM management's
        $this->patchJson(route('app.v1.crm.contacts.update', $id), ['is_active' => false])->assertForbidden();
        $this->actingAsApiUserWith([PermissionEnum::CRM_VIEW->value, PermissionEnum::CRM_MANAGER->value]);
        $this->patchJson(route('app.v1.crm.contacts.update', $id), ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('contact.is_active', false);
    }

    #[Test]
    public function mirroredContactsAreReadOnly(): void
    {
        $this->actingAsApiUserWith([PermissionEnum::CRM_VIEW->value, PermissionEnum::CRM_MANAGER->value]);
        $type = CrmContactType::factory()->create(['slug' => CrmSystemContactTypeEnum::USER->value]);
        $contact = CrmContact::factory()->create(['crm_contact_type_id' => $type->id]);

        $this->getJson(route('app.v1.crm.contacts.show', $contact))
            ->assertJsonPath('contact.is_mirrored', true)
            ->assertJsonPath('contact.can_edit', false)
            ->assertJsonPath('contact.can_delete', false);
        $this->patchJson(route('app.v1.crm.contacts.update', $contact), ['display_name' => 'X'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Gespiegelte Kontakte können nur über das jeweilige Profil geändert werden.');
        $this->deleteJson(route('app.v1.crm.contacts.destroy', $contact))->assertForbidden();
    }

    #[Test]
    public function thePhotoAndFilesChangeWithTheWebsChecks(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->actingAsApiUserWith(PermissionEnum::CRM_VIEW->value);
        $rider = $this->uploadField('Rider', $this->fields['email']->crm_property_group_id);
        $contract = $this->uploadField('Vertrag', $this->confidential->id);
        $contact = $this->contact('Lena Brandt', []);

        $photo = $this->post(route('app.v1.crm.contacts.profile-image.store', $contact), [
            'profile_image' => UploadedFile::fake()->image('lena.jpg'),
        ], self::MULTIPART)->assertOk()->json('contact.photo_url');
        $this->assertNotNull($photo);
        $this->assertCount(1, Storage::disk('public')->files('crm-profile-images'));

        $file = collect($this->post(route('app.v1.crm.contacts.files.store', $contact), [
            'property_id' => $rider->id,
            'file' => UploadedFile::fake()->create('rider.pdf', 10, 'application/pdf'),
        ], self::MULTIPART)->assertOk()->json('contact.values'))->firstWhere('property_id', $rider->id);
        $this->assertSame('rider.pdf', $file['value']);
        $this->assertCount(1, Storage::disk('local')->files(CrmPropertyFileService::DIRECTORY));
        // The signed link opens without the API token, and only for whom it was signed while they see the field
        $this->get($file['url'])->assertOk();
        $this->get(strtok($file['url'], '?'))->assertForbidden();
        $this->get(URL::temporarySignedRoute('app.v1.crm-files.download', now()->addMinute(), [
            'crmContact' => $contact->id,
            'crmProperty' => $rider->id,
            'user' => User::factory()->create()->id,
        ]))->assertForbidden();

        $this->post(route('app.v1.crm.contacts.files.store', $contact), [
            'property_id' => $this->fields['email']->id,
            'file' => UploadedFile::fake()->create('rider.pdf', 10, 'application/pdf'),
        ], self::MULTIPART)->assertUnprocessable()->assertJsonValidationErrors('property_id');
        $this->post(route('app.v1.crm.contacts.files.store', $contact), [
            'property_id' => $contract->id,
            'file' => UploadedFile::fake()->create('vertrag.pdf', 10, 'application/pdf'),
        ], self::MULTIPART)->assertForbidden();

        $values = $this->deleteJson(route('app.v1.crm.contacts.files.destroy', $contact), ['property_id' => $rider->id])
            ->assertOk()
            ->json('contact.values');
        $this->assertSame([], $values);
        $this->assertSame([], Storage::disk('local')->files(CrmPropertyFileService::DIRECTORY));

        $mirrored = CrmContact::factory()->create([
            'crm_contact_type_id' => CrmContactType::factory()->create([
                'slug' => CrmSystemContactTypeEnum::USER->value,
            ])->id,
        ]);
        $this->post(route('app.v1.crm.contacts.profile-image.store', $mirrored), [
            'profile_image' => UploadedFile::fake()->image('x.jpg'),
        ], self::MULTIPART)->assertForbidden();
    }

    #[Test]
    public function onlyTheCrmManagementDeletesAndThenIntoTheTrash(): void
    {
        $contact = $this->contact('Lena Brandt', []);

        $this->actingAsApiUserWith(PermissionEnum::CRM_VIEW->value);
        $this->deleteJson(route('app.v1.crm.contacts.destroy', $contact))->assertForbidden();

        $this->actingAsApiUserWith([PermissionEnum::CRM_VIEW->value, PermissionEnum::CRM_MANAGER->value]);
        $this->getJson(route('app.v1.crm.contacts.show', $contact))->assertJsonPath('contact.can_delete', true);
        $this->deleteJson(route('app.v1.crm.contacts.destroy', $contact))->assertNoContent();
        $this->assertSoftDeleted($contact);
    }

    #[Test]
    public function theCrmNeedsItsPermissionAndModule(): void
    {
        $this->actingAsApiUserWith();
        $this->getJson(route('app.v1.crm.types'))->assertForbidden();
        $this->getJson(route('app.v1.me'))->assertJsonPath('user.permissions.can_view_crm', false);

        $this->actingAsApiUserWith(PermissionEnum::CRM_VIEW->value);
        $this->getJson(route('app.v1.me'))->assertJsonPath('user.permissions.can_view_crm', true);

        $modules = app(ModuleSettings::class);
        $modules->crm = false;
        $modules->save();
        $this->getJson(route('app.v1.crm.types'))->assertForbidden();
        $this->getJson(route('app.v1.me'))->assertJsonPath('user.permissions.can_view_crm', false);
    }

    private function uploadField(string $name, int $groupId): CrmProperty
    {
        $property = CrmProperty::factory()->create([
            'crm_property_group_id' => $groupId,
            'name' => $name,
            'type' => CrmPropertyTypeEnum::UPLOAD->value,
        ]);
        $this->press->properties()->attach($property->id, ['sort_order' => 10]);

        return $property;
    }

    /**
     * @param array<string, string> $values
     */
    private function contact(string $name, array $values, bool $isActive = true): CrmContact
    {
        $contact = CrmContact::factory()->create([
            'crm_contact_type_id' => $this->press->id,
            'display_name' => $name,
            'is_active' => $isActive,
        ]);
        foreach ($values as $key => $value) {
            $contact->propertyValues()->create(['crm_property_id' => $this->fields[$key]->id, 'value' => $value]);
        }

        return $contact;
    }
}
