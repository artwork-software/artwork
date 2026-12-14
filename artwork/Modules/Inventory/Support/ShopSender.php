<?php

namespace Artwork\Modules\Inventory\Support;

/**
 * Absender einer Anfrage an den öffentlichen Shop, wie ihn die Grenzen je Adresse zählen.
 */
class ShopSender
{
    /**
     * Ein IPv6-Anschluss verfügt über ein ganzes /64-Netz und könnte mit jeder Anfrage eine neue Adresse
     * zeigen: gezählt wird deshalb das Netz. IPv4-Adressen zählen einzeln.
     */
    public static function key(?string $ip): string
    {
        $ip = trim((string) $ip);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $ip;
        }

        $packed = (string) inet_pton($ip);

        return bin2hex(substr($packed, 0, 8)) . '::/64';
    }
}
