<?php

use Artwork\Modules\Sage100\Providers\Sage100ClientServiceProvider;
use Artwork\Modules\Shift\Providers\ShiftChangeServiceProvider;
use Artwork\Modules\Ticketing\Providers\TicketingServiceProvider;
use Illuminate\Support\Facades\Facade;

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application. This value is used when the
    | framework needs to place the application's name in a notification or
    | any other location as required by the application or its packages.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),
    'use_chat_module' => env('USE_CHAT_MODULE', false),
    'notion_api_token' => env('NOTION_API_TOKEN', ''),
    // Installierte artwork-Version (Datei VERSION, beim Release hochzählen); passt zum Changelog.
    // Geht als Shared-Prop `artworkVersion` an Angemeldete; der KI-Assistent schickt sie als Turn-Kontext mit.
    'version' => \Artwork\Core\Version\InstalledVersion::fromFile(base_path('VERSION')),
    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | your application so that it is used when running Artisan tasks.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    'asset_url' => env('ASSET_URL'),

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Consumed by Artwork\Core\Http\Middleware\TrustProxies. Customer setups
    | terminate TLS in front of the application, so the X-Forwarded-* headers
    | have to be honoured or Laravel generates http:// URLs behind an https
    | proxy. The default trusts loopback and the private ranges (RFC 1918 /
    | Docker networks), which covers the usual reverse proxy inside the Docker
    | stack or the intranet while public clients cannot forge X-Forwarded-For
    | (and with it the IP based rate limits). Set TRUSTED_PROXIES to the
    | concrete proxy IPs/CIDRs (comma separated) when the proxy sits on a
    | public address; "*" trusts every client and must only be used when the
    | container is reachable exclusively through the proxy.
    |
    */

    // filled(): eine leere Zeile TRUSTED_PROXIES= in der .env darf den Default nicht aushebeln.
    'trusted_proxies' => filled(env('TRUSTED_PROXIES'))
        ? env('TRUSTED_PROXIES')
        : '127.0.0.1/8,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,::1',

    /*
    |--------------------------------------------------------------------------
    | Force HTTPS
    |--------------------------------------------------------------------------
    |
    | Whether generated URLs are forced to https. Defaults to the previous
    | behaviour (on in production) but stays overridable for installations that
    | run plain http internally.
    |
    */

    'force_https' => (bool) env('APP_FORCE_HTTPS', env('APP_ENV', 'production') === 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. We have gone
    | ahead and set this to a sensible default for you out of the box.
    |
    */

    // Eigene Variablennamen: neuere Laravel-.env-Vorlagen setzen APP_TIMEZONE=UTC/APP_LOCALE=en,
    // die bisher ignoriert wurden und beim Deploy nicht still greifen sollen.
    'timezone' => env('ARTWORK_TIMEZONE', 'Europe/Berlin'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by the translation service provider. You are free to set this value
    | to any of the locales which will be supported by the application.
    |
    */

    'locale' => env('ARTWORK_LOCALE', 'de'),

    // Sprache der Instanz – anders als 'locale' nicht von der Localization-Middleware pro
    // Request auf die Sprache der Person umgestellt (für einmal gespeicherte Inhalte)
    'instance_locale' => env('ARTWORK_LOCALE', 'de'),

    /*
    |--------------------------------------------------------------------------
    | Application Fallback Locale
    |--------------------------------------------------------------------------
    |
    | The fallback locale determines the locale to use when the current one
    | is not available. You may change the value to correspond to any of
    | the language folders that are provided through your application.
    |
    */

    'fallback_locale' => 'en',

    /*
    | Sprachen der Oberfläche, Mails und Exporte: Code => Eigenname der Sprache.
    | Eine neue Sprache braucht hier einen Eintrag sowie lang/<code>.json (Schlüssel = englischer
    | Ausgangstext) und lang/<code>/*.php. Fehlende Übersetzungen fallen auf Englisch zurück.
    */
    'supported_locales' => [
        'de' => 'Deutsch',
        'en' => 'English',
        'nl' => 'Nederlands',
    ],

    /*
    |--------------------------------------------------------------------------
    | Faker Locale
    |--------------------------------------------------------------------------
    |
    | This locale will be used by the Faker PHP library when generating fake
    | data for your database seeds. For example, this will be used to get
    | localized telephone numbers, street address information and more.
    |
    */

    'faker_locale' => 'de_DE',

    /*
    | Land der Instanz (ISO 3166-1 alpha-2): Rückfall für Feiertage ohne Region und für
    | länderabhängige Formate.
    */

    'country' => env('ARTWORK_COUNTRY', 'DE'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is used by the Illuminate encrypter service and should be set
    | to a random, 32 character string, otherwise these encrypted strings
    | will not be safe. Please do this before deploying an application!
    |
    */

    'key' => env('APP_KEY'),

    'cipher' => 'AES-256-CBC',

    /*
    |--------------------------------------------------------------------------
    | Autoloaded Service Providers
    |--------------------------------------------------------------------------
    |
    | The service providers listed here will be automatically loaded on the
    | request to your application. Feel free to add your own services to
    | this array to grant expanded functionality to your applications.
    |
    */

    'providers' => [

        /*
         * Laravel Framework Service Providers...
         */
        Illuminate\Auth\AuthServiceProvider::class,
        Illuminate\Broadcasting\BroadcastServiceProvider::class,
        Illuminate\Bus\BusServiceProvider::class,
        Illuminate\Cache\CacheServiceProvider::class,
        Illuminate\Foundation\Providers\ConsoleSupportServiceProvider::class,
        Illuminate\Cookie\CookieServiceProvider::class,
        Illuminate\Database\DatabaseServiceProvider::class,
        Illuminate\Encryption\EncryptionServiceProvider::class,
        Illuminate\Filesystem\FilesystemServiceProvider::class,
        Illuminate\Foundation\Providers\FoundationServiceProvider::class,
        Illuminate\Hashing\HashServiceProvider::class,
        Illuminate\Mail\MailServiceProvider::class,
        Illuminate\Notifications\NotificationServiceProvider::class,
        Illuminate\Pagination\PaginationServiceProvider::class,
        Illuminate\Pipeline\PipelineServiceProvider::class,
        Illuminate\Queue\QueueServiceProvider::class,
        Illuminate\Redis\RedisServiceProvider::class,
        Illuminate\Auth\Passwords\PasswordResetServiceProvider::class,
        Illuminate\Session\SessionServiceProvider::class,
        Illuminate\Translation\TranslationServiceProvider::class,
        Illuminate\Validation\ValidationServiceProvider::class,
        Illuminate\View\ViewServiceProvider::class,

        /*
         * Package Service Providers...
         */

        /*
         * Application Service Providers...
         */
        App\Providers\AuthServiceProvider::class,
        App\Providers\BroadcastServiceProvider::class,
        App\Providers\EventServiceProvider::class,
        App\Providers\RouteServiceProvider::class,
        App\Providers\FortifyServiceProvider::class,
        App\Providers\JetstreamServiceProvider::class,
        Artwork\Modules\AiAssistant\Providers\AiAssistantServiceProvider::class,
        Artwork\Modules\ExternalAccess\Providers\ExternalAccessServiceProvider::class,
        Artwork\Modules\Mail\Providers\MailSettingsServiceProvider::class,
        Intervention\Image\ImageServiceProvider::class,
        Artwork\Modules\Setup\SetupServiceProvider::class,
        Artwork\Modules\Holidays\HolidayServiceProvider::class,
        Artwork\Modules\Process\Providers\ProcessServiceProvider::class,
        Artwork\Modules\Sage100\Providers\Sage100ClientServiceProvider::class,
        Artwork\Modules\Webhook\Providers\WebhookServiceProvider::class,

        ShiftChangeServiceProvider::class,
        TicketingServiceProvider::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Class Aliases
    |--------------------------------------------------------------------------
    |
    | This array of class aliases will be registered when this application
    | is started. However, feel free to register as many as you wish as
    | the aliases are "lazy" loaded so they don't hinder performance.
    |
    */

    'aliases' => Facade::defaultAliases()->merge([
        'Image' => Intervention\Image\Facades\Image::class,
    ])->toArray(),

];
