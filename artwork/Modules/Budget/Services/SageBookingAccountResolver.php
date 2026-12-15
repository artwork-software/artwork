<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Enums\SageBookingTypeEnum;
use Artwork\Modules\Budget\Models\BudgetManagementAccount;

/**
 * Erkennt an der Kontenpflege, ob eine Sage-Buchung eine Soll- oder eine Haben-Buchung ist.
 *
 * Jede Buchung kommt mit Soll- und Haben-Konto. Steht genau eines davon in der Kontenpflege, ist es das
 * Buchungskonto und bestimmt die Buchungsart. Steht keines oder stehen beide dort, bleibt es beim bisherigen
 * Verhalten: Soll-Buchung ohne erkanntes Buchungskonto. Führende Nullen zählen beim Vergleich nicht
 * (Sage liefert 3002, in der Kontenpflege steht 03002).
 */
class SageBookingAccountResolver
{
    /** @var array<string, true>|null */
    private ?array $knownAccounts = null;

    /**
     * @return array{booking_type: string, booking_account: string|null}
     */
    public function resolve(?string $ktoSoll, ?string $ktoHaben): array
    {
        $sollIsKnown = $this->isKnownAccount($ktoSoll);
        $habenIsKnown = $this->isKnownAccount($ktoHaben);

        if ($habenIsKnown && !$sollIsKnown) {
            return [
                'booking_type' => SageBookingTypeEnum::Credit->value,
                'booking_account' => trim((string) $ktoHaben),
            ];
        }

        return [
            'booking_type' => SageBookingTypeEnum::Debit->value,
            'booking_account' => $sollIsKnown && !$habenIsKnown ? trim((string) $ktoSoll) : null,
        ];
    }

    /**
     * Die Kontenpflege wird je Lauf einmal gelesen; vor einem neuen Import oder Bestandslauf zurücksetzen.
     */
    public function reset(): void
    {
        $this->knownAccounts = null;
    }

    public static function normalizeAccountNumber(?string $accountNumber): string
    {
        $trimmed = trim((string) $accountNumber);
        $withoutLeadingZeros = ltrim($trimmed, '0');

        // "0" und "000" bleiben ein Konto und werden nicht zur leeren Nummer
        return $withoutLeadingZeros === '' && $trimmed !== '' ? '0' : $withoutLeadingZeros;
    }

    private function isKnownAccount(?string $accountNumber): bool
    {
        $normalized = self::normalizeAccountNumber($accountNumber);
        if ($normalized === '') {
            return false;
        }

        $this->knownAccounts ??= BudgetManagementAccount::query()
            ->pluck('account_number')
            ->mapWithKeys(static fn (?string $number): array => [self::normalizeAccountNumber($number) => true])
            ->forget('')
            ->all();

        return isset($this->knownAccounts[$normalized]);
    }
}
