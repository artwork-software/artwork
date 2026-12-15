<?php

namespace Artwork\Modules\Budget\Enums;

/**
 * Buchungsart einer Sage-Buchung aus Sicht des Hauses: Soll (Ausgabe) oder Haben (Einnahme, Erstattung,
 * Gutschrift). Erkannt wird sie daran, welches der beiden Konten in der Kontenpflege angelegt ist.
 */
enum SageBookingTypeEnum: string
{
    case Debit = 'debit';
    case Credit = 'credit';
}
