<?php

namespace Artwork\Modules\Inventory\Settings;

use Artwork\Modules\Inventory\Enums\InventoryIdentifierContentModeEnum;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum;
use Artwork\Modules\Inventory\Enums\InventoryPriceModeEnum;
use Spatie\LaravelSettings\Settings;

/**
 * Einstellungen für den Verleih aus dem Inventar: Kennungen, Etiketten, Preise und Shop.
 */
class InventoryLendingSettings extends Settings
{
    public array $identifier_types_enabled = [];

    public string $identifier_default_content_mode = 'url';

    /** Neue Artikel und Einzelstücke bekommen beim Anlegen automatisch einen Code. */
    public bool $identifier_auto_generate = false;

    public array $label_layout = [];

    public bool $pricing_enabled = false;

    public string $price_mode = 'flat';

    public array $discount_templates = [];

    public string $statement_note = '';

    /** Verleih-Arbeitsplatz für die Kasse (eigene Seite, Verleih-Marke, Bezahlt-Vermerk). */
    public bool $rental_desk_enabled = false;

    /** Erinnerungsmails an Ausleihende (Vortag der Rückgabe und einmal bei Überfälligkeit). */
    public bool $rental_customer_reminders = true;

    /** Nicht abgeholte Reservierungen nach so vielen Tagen automatisch absagen (0 = nie). */
    public int $rental_auto_cancel_days = 0;

    /** CRM-Felder, in denen E-Mail, Telefon und Adresse von Funduskund*innen stehen (IDs von CRM-Eigenschaften). */
    public ?int $rental_crm_email_property_id = null;

    public ?int $rental_crm_phone_property_id = null;

    public ?int $rental_crm_address_property_id = null;

    public bool $shop_enabled = false;

    /** Startadresse der Instanz führt Besucher*innen ohne Anmeldung in den Shop. */
    public bool $shop_as_start_page = false;

    public string $shop_primary_color = '#222831';

    public string $shop_secondary_color = '#276293';

    public string $shop_font = 'default';

    public string $shop_title = '';

    public string $shop_intro_text = '';

    public int $shop_request_retention_days = 365;

    public string $shop_request_note = '';

    /** Schriften des Shops: Schlüssel => CSS-Schriftfamilie (ohne Nachladen fremder Schriftdateien). */
    public const SHOP_FONTS = [
        'default' => '',
        'sans' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
        'serif' => 'Georgia, "Times New Roman", Times, serif',
        'rounded' => 'ui-rounded, "Hiragino Maru Gothic ProN", Quicksand, Comfortaa, Manjari, "Arial Rounded MT", sans-serif',
        'mono' => 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
    ];

    public static function group(): string
    {
        return 'inventory_lending';
    }

    /**
     * Standardwerte: A4-Bogen mit 3 x 8 Etiketten zu 63,5 x 33,9 mm.
     *
     * @return array{
     *     mode: string, label_width_mm: float, label_height_mm: float, columns: int, rows: int,
     *     page_margin_top_mm: float, page_margin_left_mm: float, gap_x_mm: float, gap_y_mm: float,
     *     show_name: bool, show_inventory_number: bool
     * }
     */
    public static function defaultLabelLayout(): array
    {
        return [
            'mode' => 'sheet',
            'label_width_mm' => 63.5,
            'label_height_mm' => 33.9,
            'columns' => 3,
            'rows' => 8,
            'page_margin_top_mm' => 13.0,
            'page_margin_left_mm' => 7.2,
            'gap_x_mm' => 2.5,
            'gap_y_mm' => 0.0,
            'show_name' => true,
            'show_inventory_number' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function labelLayout(): array
    {
        $defaults = self::defaultLabelLayout();
        $layout = array_merge($defaults, array_intersect_key($this->label_layout, $defaults));

        // JSON speichert 40.0 als 40: Typen der Standardwerte wiederherstellen
        foreach ($defaults as $key => $default) {
            settype($layout[$key], gettype($default));
        }

        return $layout;
    }

    public function isIdentifierTypeEnabled(InventoryIdentifierTypeEnum $type): bool
    {
        return $type->isImplemented() && in_array($type->value, $this->identifier_types_enabled, true);
    }

    /**
     * @return array<int, InventoryIdentifierTypeEnum>
     */
    public function enabledIdentifierTypes(): array
    {
        return array_values(array_filter(
            InventoryIdentifierTypeEnum::cases(),
            fn (InventoryIdentifierTypeEnum $type): bool => $this->isIdentifierTypeEnabled($type)
        ));
    }

    public function shopFontFamily(): string
    {
        return self::SHOP_FONTS[$this->shop_font] ?? '';
    }

    public function priceMode(): InventoryPriceModeEnum
    {
        return InventoryPriceModeEnum::tryFrom($this->price_mode) ?? InventoryPriceModeEnum::Flat;
    }

    /**
     * @return array<int, array{id: string, name: string, type: string, value: float}>
     */
    public function discountTemplates(): array
    {
        return array_values(array_map(static fn (array $template): array => [
            'id' => (string) ($template['id'] ?? ''),
            'name' => (string) ($template['name'] ?? ''),
            'type' => (string) ($template['type'] ?? 'percent'),
            'value' => (float) ($template['value'] ?? 0),
        ], $this->discount_templates));
    }

    public function defaultContentMode(): InventoryIdentifierContentModeEnum
    {
        return InventoryIdentifierContentModeEnum::tryFrom($this->identifier_default_content_mode)
            ?? InventoryIdentifierContentModeEnum::Url;
    }
}
