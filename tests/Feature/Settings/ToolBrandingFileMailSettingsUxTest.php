<?php

namespace Tests\Feature\Settings;

use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\System\FileHandling\MimeTypeList;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

final class ToolBrandingFileMailSettingsUxTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * @param list<string> $fileTypes
     */
    private function setBrandingLimits(int $maxFileSizeMb, array $fileTypes): void
    {
        $settings = app(GeneralSettings::class);
        $settings->allowed_branding_file_size = $maxFileSizeMb;
        $settings->allowed_branding_file_mimetypes = $fileTypes;
        $settings->save();
    }

    private function settings(): GeneralSettings
    {
        return app(GeneralSettings::class)->refresh();
    }

    // ---------------------------------------------------------------- Branding

    #[Test]
    public function branding_page_shares_the_limits_from_the_file_settings(): void
    {
        $this->setBrandingLimits(7, ['png', 'webp', 'gif', 'pdf']);
        $this->actingAsAdmin();

        $this->get(route('tool.branding'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Branding/Index')
                ->where('brandingUpload.maxFileSizeMb', 7)
                ->where('brandingUpload.fileTypes', ['png', 'webp']));
    }

    #[Test]
    public function wildcard_in_the_file_settings_never_allows_more_than_the_branding_formats(): void
    {
        $this->assertSame(MimeTypeList::BRANDING_FILE_TYPES, MimeTypeList::brandingFileTypesAllowedBy(['*', 'svg']));
        $this->assertSame([], MimeTypeList::brandingFileTypesAllowedBy(['svg', 'gif', 'pdf']));
        $this->assertSame(['jpg'], MimeTypeList::brandingFileTypesAllowedBy(['jpg']));
    }

    #[Test]
    public function valid_branding_upload_is_stored_and_reported(): void
    {
        $this->setBrandingLimits(5, ['png', 'jpg', 'jpeg', 'webp']);
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->put(route('tool.branding.update'), [
            'bigLogo' => UploadedFile::fake()->image('logo.png', 40, 40),
        ])->assertSessionHasNoErrors()->assertRedirect()->assertSessionHas('success');

        $path = $this->settings()->big_logo_path;
        $this->assertNotSame('', $path);
        Storage::disk('public')->assertExists($path);
    }

    #[Test]
    public function branding_upload_larger_than_the_file_setting_is_rejected_at_the_field(): void
    {
        $this->setBrandingLimits(2, ['png', 'jpg', 'jpeg', 'webp']);
        $before = $this->settings()->small_logo_path;
        $this->actingAsAdmin();

        $this->put(route('tool.branding.update'), [
            'smallLogo' => UploadedFile::fake()->image('logo.png', 40, 40)->size(2 * 1024 + 1),
        ])->assertSessionHasErrors('smallLogo');

        $this->assertSame($before, $this->settings()->small_logo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[Test]
    public function raising_the_file_setting_allows_larger_branding_uploads(): void
    {
        $this->setBrandingLimits(20, ['png']);
        $this->actingAsAdmin();

        // 12 MB: die frühere feste Grenze von 10 MB hätte abgelehnt
        $this->put(route('tool.branding.update'), [
            'banner' => UploadedFile::fake()->image('banner.png', 40, 40)->size(12 * 1024),
        ])->assertSessionHasNoErrors();

        $this->assertNotSame('', $this->settings()->banner_path);
    }

    /**
     * @return array<string, array{0: list<string>, 1: string, 2: string}>
     */
    public static function rejectedBrandingFiles(): array
    {
        return [
            'gif is an image but no branding format' => [['*'], 'logo.gif', 'image'],
            'png while only webp is enabled' => [['webp'], 'logo.png', 'image'],
            'pdf' => [['*'], 'logo.pdf', 'pdf'],
            'no image format enabled at all' => [['pdf'], 'logo.png', 'image'],
        ];
    }

    /**
     * @param list<string> $fileTypes
     */
    #[Test]
    #[DataProvider('rejectedBrandingFiles')]
    public function branding_upload_with_a_wrong_file_type_is_rejected(
        array $fileTypes,
        string $fileName,
        string $kind
    ): void {
        $this->setBrandingLimits(10, $fileTypes);
        $this->actingAsAdmin();

        $file = $kind === 'image'
            ? UploadedFile::fake()->image($fileName, 40, 40)
            : UploadedFile::fake()->create($fileName, 20, 'application/pdf');

        $this->put(route('tool.branding.update'), ['bigLogo' => $file])
            ->assertSessionHasErrors('bigLogo');

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[Test]
    public function branding_image_can_be_removed_and_the_default_applies_again(): void
    {
        $this->setBrandingLimits(5, ['png']);
        $this->actingAsAdmin();
        $this->put(route('tool.branding.update'), ['smallLogo' => UploadedFile::fake()->image('logo.png', 40, 40)])
            ->assertSessionHasNoErrors();
        $this->assertNotSame('', $this->settings()->small_logo_path);

        $this->delete(route('tool.branding.destroy', ['image' => 'smallLogo']))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('', $this->settings()->small_logo_path);
        $this->get(route('tool.branding'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('small_logo', null));
    }

    #[Test]
    public function removing_one_branding_image_keeps_the_others(): void
    {
        $settings = app(GeneralSettings::class);
        $settings->big_logo_path = 'logo/big.png';
        $settings->banner_path = 'banner/banner.png';
        $settings->save();
        $this->actingAsAdmin();

        $this->delete(route('tool.branding.destroy', ['image' => 'banner']))->assertRedirect();

        $this->assertSame('', $this->settings()->banner_path);
        $this->assertSame('logo/big.png', $this->settings()->big_logo_path);
    }

    #[Test]
    public function unknown_branding_image_cannot_be_removed(): void
    {
        $this->actingAsAdmin();

        $this->delete('/tool/branding/favicon')->assertNotFound();
    }

    #[Test]
    public function branding_requires_the_tool_settings_permission(): void
    {
        $this->setBrandingLimits(10, ['png']);
        $settings = app(GeneralSettings::class);
        $settings->big_logo_path = 'logo/big.png';
        $settings->save();
        $this->actingAs(User::factory()->create());

        $this->get(route('tool.branding'))->assertForbidden();
        $this->put(route('tool.branding.update'), ['bigLogo' => UploadedFile::fake()->image('logo.png', 40, 40)])
            ->assertForbidden();
        $this->delete(route('tool.branding.destroy', ['image' => 'bigLogo']))->assertForbidden();

        $this->assertSame('logo/big.png', $this->settings()->big_logo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    // ---------------------------------------------------------------- Kommunikation & Rechtliches

    #[Test]
    public function multi_line_email_footer_is_saved_and_reaches_the_mail_with_line_breaks(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->patch(route('tool.communication-and-legal.update'), [
            'emailFooter' => "Kulturhaus <b>Beispiel</b> GmbH\r\nMusterstraße 1\r\n22087 Hamburg",
        ])->assertSessionHasNoErrors()->assertRedirect()->assertSessionHas('success');

        $this->assertSame(
            "Kulturhaus <b>Beispiel</b> GmbH\nMusterstraße 1\n22087 Hamburg",
            $this->settings()->email_footer
        );

        $mailData = (new MailMessage())->line('Hallo aus dem Test')->data();
        $html = (string) app(Markdown::class)->render('notifications::email', $mailData);
        $text = (string) app(Markdown::class)->renderText('notifications::email', $mailData);

        $this->assertMatchesRegularExpression(
            '#Kulturhaus &lt;b&gt;Beispiel&lt;/b&gt; GmbH<br\s*/?>\s*Musterstraße 1<br\s*/?>\s*22087 Hamburg#',
            $html
        );
        $this->assertStringNotContainsString('<b>Beispiel</b>', $html);
        $this->assertStringContainsString("GmbH\nMusterstraße 1\n22087 Hamburg", $text);
    }

    #[Test]
    public function communication_and_legal_accepts_a_request_without_any_field(): void
    {
        $this->actingAsAdmin();

        $this->patch(route('tool.communication-and-legal.update'), [])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('', $this->settings()->email_footer);
    }

    #[Test]
    public function playing_time_window_must_start_before_it_ends(): void
    {
        $this->actingAsAdmin();

        $this->patch(route('tool.communication-and-legal.update'), [
            'playingTimeWindowStart' => '2026-08-01',
            'playingTimeWindowEnd' => '2026-08-01',
        ])->assertSessionHasErrors('playingTimeWindowEnd');

        $this->patch(route('tool.communication-and-legal.update'), [
            'playingTimeWindowStart' => 'kein Datum',
        ])->assertSessionHasErrors('playingTimeWindowStart');

        $this->patch(route('tool.communication-and-legal.update'), [
            'playingTimeWindowStart' => '2026-08-01',
            'playingTimeWindowEnd' => '2027-07-31',
        ])->assertSessionHasNoErrors();

        $this->assertSame('2026-08-01', $this->settings()->playing_time_window_start);
        $this->assertSame('2027-07-31', $this->settings()->playing_time_window_end);

        // Nur ein Ende ohne Start bleibt möglich
        $this->patch(route('tool.communication-and-legal.update'), [
            'playingTimeWindowEnd' => '2027-07-31',
        ])->assertSessionHasNoErrors();
    }

    #[Test]
    public function too_long_email_footer_is_rejected_at_the_field(): void
    {
        $this->actingAsAdmin();

        $this->patch(route('tool.communication-and-legal.update'), [
            'emailFooter' => str_repeat('a', 5001),
        ])->assertSessionHasErrors('emailFooter');
    }

    #[Test]
    public function communication_and_legal_requires_the_tool_settings_permission(): void
    {
        $settings = app(GeneralSettings::class);
        $settings->email_footer = 'Alt';
        $settings->save();
        $this->actingAs(User::factory()->create());

        $this->get(route('tool.communication-and-legal'))->assertForbidden();
        $this->patch(route('tool.communication-and-legal.update'), ['emailFooter' => 'Neu'])->assertForbidden();

        $this->assertSame('Alt', $this->settings()->email_footer);
    }

    // ---------------------------------------------------------------- Datei-Einstellungen

    /**
     * @param list<string> $fileTypes
     * @return array{data: array<string, mixed>}
     */
    private function filePayload(mixed $fileSize, array $fileTypes = ['png'], string $name = 'branding'): array
    {
        return ['data' => [
            'name' => $name,
            'fileSize' => $fileSize,
            'fileTypes' => array_map(static fn (string $fileType): array => ['name' => $fileType], $fileTypes),
        ]];
    }

    #[Test]
    public function file_settings_for_branding_take_effect_on_the_branding_upload(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->put(route('tool.file-settings.store'), $this->filePayload(3, ['jpg']))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(3, $this->settings()->allowed_branding_file_size);
        $this->assertSame(['jpg'], $this->settings()->allowed_branding_file_mimetypes);

        $this->put(route('tool.branding.update'), ['bigLogo' => UploadedFile::fake()->image('logo.png', 40, 40)])
            ->assertSessionHasErrors('bigLogo');
        $this->put(route('tool.branding.update'), [
            'bigLogo' => UploadedFile::fake()->image('logo.jpg', 40, 40)->size(3 * 1024 + 1),
        ])->assertSessionHasErrors('bigLogo');
        $this->put(route('tool.branding.update'), ['bigLogo' => UploadedFile::fake()->image('logo.jpg', 40, 40)])
            ->assertSessionHasNoErrors();
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidFileSizes(): array
    {
        return [
            'zero' => [0],
            'negative' => [-5],
            'above the maximum' => [1025],
            'decimal' => [12.5],
            'text' => ['viel'],
            'missing' => [null],
        ];
    }

    #[Test]
    #[DataProvider('invalidFileSizes')]
    public function file_settings_reject_an_invalid_file_size_and_keep_the_saved_value(mixed $fileSize): void
    {
        $this->setBrandingLimits(15, ['png']);
        $this->actingAsAdmin();

        $this->put(route('tool.file-settings.store'), $this->filePayload($fileSize, ['webp']))
            ->assertSessionHasErrors('data.fileSize');

        $this->assertSame(15, $this->settings()->allowed_branding_file_size);
        $this->assertSame(['png'], $this->settings()->allowed_branding_file_mimetypes);
    }

    #[Test]
    public function file_settings_reject_unknown_file_types_and_incomplete_requests(): void
    {
        $this->setBrandingLimits(15, ['png']);
        $this->actingAsAdmin();

        $this->put(route('tool.file-settings.store'), $this->filePayload(20, ['php5-geheim']))
            ->assertSessionHasErrors('data.fileTypes.0.name');
        $this->put(route('tool.file-settings.store'), ['data' => ['name' => 'branding', 'fileSize' => 20]])
            ->assertSessionHasErrors('data.fileTypes');
        $this->put(route('tool.file-settings.store'), [])->assertSessionHasErrors('data');

        $this->assertSame(15, $this->settings()->allowed_branding_file_size);
    }

    #[Test]
    public function file_settings_do_not_cap_the_size_at_the_server_limit(): void
    {
        $this->actingAsAdmin();

        $this->put(route('tool.file-settings.store'), $this->filePayload(1024, ['pdf'], 'project'))
            ->assertSessionHasNoErrors();

        $this->assertSame(1024, $this->settings()->allowed_project_file_size);
    }

    #[Test]
    public function file_settings_require_the_tool_settings_permission(): void
    {
        $this->setBrandingLimits(15, ['png']);
        $this->actingAs(User::factory()->create());

        $this->get(route('tool.file-settings.index'))->assertForbidden();
        $this->put(route('tool.file-settings.store'), $this->filePayload(20))->assertForbidden();

        $this->assertSame(15, $this->settings()->allowed_branding_file_size);
    }

    // ---------------------------------------------------------------- Mail

    #[Test]
    public function mail_settings_never_return_the_stored_password(): void
    {
        $this->actingAsAdmin();

        $this->patch(route('tool.mail.update'), [
            'host' => 'smtp.example.test',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'postfach',
            'password' => 'streng-geheim',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->get(route('tool.mail'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('mailSettings.has_password', true)
                ->missing('mailSettings.password'))
            ->assertDontSee('streng-geheim');
    }
}
