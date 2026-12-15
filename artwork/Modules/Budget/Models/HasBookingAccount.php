<?php

namespace Artwork\Modules\Budget\Models;

use Artwork\Modules\Budget\Enums\SageBookingTypeEnum;

/**
 * Buchungskonto und Buchungsart einer Sage-Buchung.
 *
 * @property string $booking_type
 * @property string|null $booking_account
 * @property-read string $kto
 * @property-read float $signed_amount
 */
trait HasBookingAccount
{
    public function initializeHasBookingAccount(): void
    {
        $this->append(['kto', 'signed_amount']);
    }

    /**
     * Das Konto, mit dem die Buchung im Budget geführt wird: das über die Kontenpflege erkannte
     * Buchungskonto, sonst wie bisher das Sachkonto und ohne Sachkonto das Soll-Konto.
     */
    public function getKtoAttribute(): string
    {
        $bookingAccount = trim((string) $this->booking_account);
        if ($bookingAccount !== '') {
            return $bookingAccount;
        }

        $saKto = trim((string) $this->sa_kto);

        return $saKto !== '' ? $saKto : trim((string) $this->kto_soll);
    }

    public function isCreditBooking(): bool
    {
        return $this->booking_type === SageBookingTypeEnum::Credit->value;
    }

    /**
     * Betrag mit Vorzeichen für Übersichten: Soll zählt positiv, Haben negativ.
     */
    public function getSignedAmountAttribute(): float
    {
        $amount = (float) $this->buchungsbetrag;

        return $this->isCreditBooking() ? -$amount : $amount;
    }
}
