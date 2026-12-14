<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Modules\Inventory\Services\InventoryShopCatalogService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Anfrage aus dem öffentlichen Shop (ohne Anmeldung).
 */
class StoreInventoryShopRequestRequest extends FormRequest
{
    /** Verstecktes Feld: Menschen lassen es leer, einfache Bots füllen es aus. */
    public const HONEYPOT_FIELD = 'website';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // freiwillig: wer vor Ort an der Kasse steht, braucht keine Bestätigung per E-Mail
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'organization' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:5000'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            // wie der Kalender des Shops: weiter voraus lässt sich nichts anfragen
            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
                'before_or_equal:' . now()->addMonths(InventoryShopCatalogService::CALENDAR_MONTHS)->toDateString(),
            ],
            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            // im Shop gescannte Einzelstücke des Artikels
            'items.*.pieces' => ['nullable', 'array', 'max:50'],
            'items.*.pieces.*' => ['integer'],
            self::HONEYPOT_FIELD => ['nullable', 'string', 'max:255'],
        ];
    }

    public function isLikelyBot(): bool
    {
        return $this->filled(self::HONEYPOT_FIELD);
    }
}
