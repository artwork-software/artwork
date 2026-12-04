<?php

namespace Artwork\Modules\SageApiSettings\Http\Requests;

use Artwork\Modules\SageApiSettings\Models\SageApiSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateOrUpdateSageApiSettingsRequest extends FormRequest
{
    /**
     * Beginnt mit einem Schema ("https:", "http:", "file:" …).
     */
    public const ABSOLUTE_URL_PATTERN = '/^\s*[a-z][a-z0-9+.\-]*:/i';

    /**
     * Netzwerkpfad ("//host/…", auch mit Backslashes).
     */
    public const NETWORK_PATH_PATTERN = '#^\s*[/\\\\]{2}#';

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Nur https: Basic-Auth-Zugangsdaten gehen sonst im Klartext über die Leitung.
            'host' => ['required', 'string', 'max:2048', 'url:https'],
            // Nur ein Pfad relativ zum Host: eine volle URL (oder //host) schickte das gespeicherte
            // Passwort per Basic-Auth an einen beliebigen Server, ohne dass sich der Host ändert.
            'endpoint' => [
                'required',
                'string',
                'max:2048',
                'not_regex:' . self::ABSOLUTE_URL_PATTERN,
                'not_regex:' . self::NETWORK_PATH_PATTERN,
            ],
            'user' => ['required', 'string', 'max:255'],
            // Leer = gespeichertes Passwort behalten; beim ersten Anlegen und bei einem neuen Host Pflicht,
            // sonst ginge das gespeicherte Passwort beim Verbindungstest an einen beliebigen Server.
            'password' => [
                Rule::requiredIf(fn (): bool => $this->passwordMustBeEntered()),
                'nullable',
                'string',
                'max:1024',
            ],
            'bookingDate' => 'date|nullable',
            'fetchTime' => 'string|nullable',
            'enabled' => 'boolean',
            'verify_ssl' => 'boolean|nullable',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.required' => __('Enter the password again when changing the Sage host.'),
            'host.url' => __('The Sage host must be an https address.'),
            'endpoint.not_regex' => __('Enter the Sage endpoint as a path relative to the host, without protocol and host.'),
        ];
    }

    private function passwordMustBeEntered(): bool
    {
        $stored = SageApiSettings::query()->first();
        if ($stored === null) {
            return true;
        }

        $normalize = static fn (mixed $host): string => rtrim(strtolower(trim((string) $host)), '/');

        return $normalize($stored->host) !== $normalize($this->input('host'));
    }
}
