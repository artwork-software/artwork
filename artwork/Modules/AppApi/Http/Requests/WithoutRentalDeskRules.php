<?php

namespace Artwork\Modules\AppApi\Http\Requests;

/**
 * Die App legt Materialausgaben eines Projekts an. Was zur Kasse des Verleihs gehört (Preise, Rabatte,
 * freie Positionen, Kundschaft, Shop-Anfragen, gescannte Einzelstücke), nimmt sie nicht entgegen:
 * solche Angaben fallen aus den geprüften Daten und verändern eine Ausgabe nicht.
 */
trait WithoutRentalDeskRules
{
    /** @var array<int, string> */
    private const RENTAL_DESK_FIELDS = [
        'is_rental',
        'price_mode',
        'discount',
        'charges',
        'charges_present',
        'crm_contact_id',
        'create_crm_contact',
        'shop_request_id',
        'notify_shop_requester',
        'articles.*.unit_price',
        'articles.*.discount',
        'articles.*.detailed_article_ids',
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_filter(
            parent::rules(),
            static function (string $field): bool {
                foreach (self::RENTAL_DESK_FIELDS as $rentalField) {
                    if ($field === $rentalField || str_starts_with($field, $rentalField . '.')) {
                        return false;
                    }
                }

                return true;
            },
            ARRAY_FILTER_USE_KEY
        );
    }
}
