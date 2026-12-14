<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\Inventory\Enums\InventoryPriceAdjustmentTypeEnum;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;

/**
 * Verleihpreis eines Artikels aus seinen Eigenschaften: feste Beträge werden summiert,
 * Prozentwerte rechnen auf diese Summe und nicht aufeinander.
 */
class InventoryPriceCalculator
{
    private const PRICED_TYPES = ['selection', 'select', 'checkbox'];

    /**
     * @return array{
     *     calculated: float,
     *     override: float|null,
     *     effective: float,
     *     deviates: bool,
     *     has_price: bool,
     *     lines: array<int, array{
     *         property_id: int, property: string, value: string, type: string, amount: float, result: float
     *     }>
     * }
     */
    public function forArticle(InventoryArticle $article): array
    {
        $article->loadMissing('properties');

        $lines = [];
        $amountSum = 0.0;
        $hasAmountRule = false;

        foreach ($article->properties as $property) {
            $rule = $this->matchingRule($property, $property->getRelationValue('pivot')?->value);

            if ($rule === null) {
                continue;
            }

            $lines[] = [
                'property_id' => $property->id,
                'property' => (string) $property->name,
                'value' => (string) $rule['value'],
                'type' => $rule['type'],
                'amount' => (float) $rule['amount'],
                'result' => 0.0,
            ];

            if ($rule['type'] === InventoryPriceAdjustmentTypeEnum::Amount->value) {
                $amountSum += (float) $rule['amount'];
                $hasAmountRule = true;
            }
        }

        $calculated = $amountSum;

        foreach ($lines as &$line) {
            $line['result'] = $line['type'] === InventoryPriceAdjustmentTypeEnum::Percent->value
                ? round($amountSum * $line['amount'] / 100, 2)
                : round($line['amount'], 2);

            if ($line['type'] === InventoryPriceAdjustmentTypeEnum::Percent->value) {
                $calculated += $line['result'];
            }
        }
        unset($line);

        $calculated = round(max(0.0, $calculated), 2);
        $override = $article->price_override !== null ? round((float) $article->price_override, 2) : null;

        return [
            'calculated' => $calculated,
            'override' => $override,
            'effective' => $override ?? $calculated,
            'deviates' => $override !== null && abs($override - $calculated) >= 0.005,
            // Nur Prozentwerte ergeben keinen Preis (sie rechnen auf eine Summe von 0): der Artikel gilt dann
            // als unbepreist statt als kostenlos
            'has_price' => $hasAmountRule || $override !== null,
            'lines' => $lines,
        ];
    }

    public function supportsPrices(?string $propertyType): bool
    {
        return in_array($propertyType, self::PRICED_TYPES, true);
    }

    /**
     * @return array{value: string, type: string, amount: float|int|string}|null
     */
    private function matchingRule(InventoryArticleProperties $property, mixed $value): ?array
    {
        $rules = $property->value_prices;

        if (!$this->supportsPrices($property->type) || !is_array($rules) || $rules === []) {
            return null;
        }

        if ($property->type === 'checkbox') {
            return $this->isChecked($value) ? ($rules[0] ?? null) : null;
        }

        foreach ($rules as $rule) {
            if ((string) ($rule['value'] ?? '') === (string) $value && (string) $value !== '') {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Checkbox-Werte liegen als Text in der Datenbank ("1", "true", "0" …), siehe Helper/CheckboxValue.js.
     */
    private function isChecked(mixed $value): bool
    {
        if (is_string($value)) {
            return !in_array(strtolower(trim($value)), ['', '0', 'false', 'off'], true);
        }

        return (bool) $value;
    }
}
