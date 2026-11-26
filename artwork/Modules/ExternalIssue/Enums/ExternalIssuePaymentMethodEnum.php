<?php

namespace Artwork\Modules\ExternalIssue\Enums;

/**
 * Wie eine Ausleihe bezahlt wurde. Die Zahlung selbst läuft außerhalb von artwork.
 */
enum ExternalIssuePaymentMethodEnum: string
{
    case Cash = 'cash';
    case Card = 'card';
    case Invoice = 'invoice';
    case Transfer = 'transfer';

    /**
     * Übersetzungsschlüssel der Zahlungsart, derselbe wie in der Oberfläche.
     */
    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Card => 'Card',
            self::Invoice => 'Invoice',
            self::Transfer => 'Bank transfer',
        };
    }
}
