<?php

namespace Artwork\Modules\Crm\Enums;

/**
 * How a contact is reached. CRM properties have no email or phone type: core knows these channels by the
 * names of the system properties the CRM migration created, mirrored back to users, freelancers and others.
 */
enum CrmContactChannelEnum: string
{
    case EMAIL = 'email';
    case PHONE = 'phone';

    public function propertyName(): string
    {
        return match ($this) {
            self::EMAIL => 'Email',
            self::PHONE => 'Telefon',
        };
    }

    public static function fromPropertyName(string $name): ?self
    {
        foreach (self::cases() as $channel) {
            if ($channel->propertyName() === $name) {
                return $channel;
            }
        }

        return null;
    }
}
