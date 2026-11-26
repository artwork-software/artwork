<?php

namespace Artwork\Modules\ExternalIssue\Services;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\Inventory\Enums\InventoryPriceAdjustmentTypeEnum;
use Artwork\Modules\Inventory\Enums\InventoryPriceModeEnum;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;

/**
 * Verleihpreis einer externen Ausgabe: Einzelpreis x Menge (x Tage) je Position abzüglich
 * Positionsrabatt, danach der Rabatt auf die ganze Ausgabe.
 */
class ExternalIssuePriceCalculator
{
    public function __construct(private readonly InventoryLendingSettings $settings)
    {
    }

    /**
     * @return array{
     *     price_mode: string,
     *     days: int,
     *     positions: array<int, array{
     *         article_id: int, quantity: int, unit_price: float, suggested_unit_price: float|null,
     *         deviates: bool, gross: float, discount: float, discount_name: string|null, total: float
     *     }>,
     *     subtotal: float,
     *     discount: float,
     *     discount_name: string|null,
     *     charges: array<int, array{name: string, amount: float}>,
     *     charges_total: float,
     *     total: float
     * }|null null, wenn die Ausgabe keine Preise trägt
     */
    public function forIssue(ExternalIssue $issue): ?array
    {
        if (!$this->settings->pricing_enabled) {
            return null;
        }

        $issue->loadMissing('articles');
        $priced = $issue->articles->filter(
            fn ($article): bool => $article->getRelationValue('pivot')?->unit_price !== null
        );

        // freie Positionen (Reinigung, Verspätung …) kommen zum Leihpreis hinzu, ohne Rabatt
        $charges = $issue->loadMissing('charges')->charges->map(static fn ($charge): array => [
            'name' => (string) $charge->name,
            'amount' => (float) $charge->amount,
        ])->values()->all();
        $chargesTotal = round(array_sum(array_column($charges, 'amount')), 2);

        if ($priced->isEmpty() && $charges === []) {
            return null;
        }

        $priceMode = InventoryPriceModeEnum::tryFrom((string) $issue->price_mode) ?? $this->settings->priceMode();
        $days = $priceMode === InventoryPriceModeEnum::PerDay ? $this->days($issue) : 1;
        $positions = [];
        $subtotal = 0.0;

        foreach ($priced as $article) {
            $pivot = $article->getRelationValue('pivot');
            $unitPrice = (float) $pivot->unit_price;
            $gross = round($unitPrice * (int) $pivot->quantity * $days, 2);
            $discount = $this->discountAmount($gross, $pivot->discount_type, $pivot->discount_value);
            $suggested = $pivot->suggested_unit_price !== null ? (float) $pivot->suggested_unit_price : null;

            $positions[] = [
                'article_id' => $article->id,
                'quantity' => (int) $pivot->quantity,
                'unit_price' => $unitPrice,
                'suggested_unit_price' => $suggested,
                'deviates' => $suggested !== null && abs($suggested - $unitPrice) >= 0.005,
                'gross' => $gross,
                'discount' => $discount,
                'discount_name' => $discount > 0 ? $pivot->discount_name : null,
                'total' => round($gross - $discount, 2),
            ];
            $subtotal += $gross - $discount;
        }

        $subtotal = round($subtotal, 2);
        $issueDiscount = $this->discountAmount($subtotal, $issue->discount_type, $issue->discount_value);

        return [
            'price_mode' => $priceMode->value,
            'days' => $days,
            'positions' => $positions,
            'subtotal' => $subtotal,
            'discount' => $issueDiscount,
            'discount_name' => $issueDiscount > 0 ? $issue->discount_name : null,
            'charges' => $charges,
            'charges_total' => $chargesTotal,
            'total' => round($subtotal - $issueDiscount + $chargesTotal, 2),
        ];
    }

    /**
     * Ausleihtage einschließlich Abhol- und Rückgabetag.
     */
    public function days(ExternalIssue $issue): int
    {
        if (!$issue->issue_date || !$issue->return_date) {
            return 1;
        }

        return max(1, (int) $issue->issue_date->startOfDay()->diffInDays($issue->return_date->startOfDay()) + 1);
    }

    /**
     * Ein Rabatt kann eine Position oder Ausgabe höchstens auf null senken.
     */
    private function discountAmount(float $base, ?string $type, mixed $value): float
    {
        if ($type === null || $value === null || $base <= 0) {
            return 0.0;
        }

        $amount = $type === InventoryPriceAdjustmentTypeEnum::Percent->value
            ? $base * min(100.0, max(0.0, (float) $value)) / 100
            : max(0.0, (float) $value);

        return round(min($base, $amount), 2);
    }
}
