<?php

namespace Artwork\Modules\Inventory\Notifications;

use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\GeneralSettings\Services\InstanceFormatter;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Services\InventoryShopCatalogService;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Gemeinsames der Mails an Anfragende des Shops: Absender, Name des Shops und Zeitraum.
 */
trait BuildsShopRequestMail
{
    private function shopTitle(): string
    {
        return app(InventoryShopCatalogService::class)->shopTitle();
    }

    /**
     * Antworten gehen an die Adresse des Hauses, nicht an die technische Absenderadresse.
     */
    private function baseMessage(string $subject): MailMessage
    {
        $settings = app(GeneralSettings::class);
        $message = (new MailMessage())
            ->from(
                $settings->business_email !== '' ? $settings->business_email : (string) config('mail.system_mail'),
                $this->shopTitle(),
            )
            ->subject($subject);

        return $settings->business_email !== '' ? $message->replyTo($settings->business_email) : $message;
    }

    /**
     * Anrede der Mail. Der Name kommt ungeprüft aus dem öffentlichen Formular: enthält er eine Adresse,
     * entfällt er, damit über das Formular keine Links an fremde Postfächer gehen.
     */
    private function greeting(InventoryShopRequest $request): string
    {
        $name = trim($request->name);

        return $name === '' || preg_match('~https?:|www\.|//|[a-z0-9-]+\.[a-z]{2,}/~i', $name) === 1
            ? __('Hello,')
            : __('Hello :name,', ['name' => $name]);
    }

    /**
     * Link, unter dem die Person den Stand ihrer Anfrage sieht; ältere Anfragen ohne Link bekommen keinen.
     */
    private function statusUrl(InventoryShopRequest $request): ?string
    {
        return $request->public_token
            ? route('shop.requests.status', ['token' => $request->public_token])
            : null;
    }

    private function periodLabel(InventoryShopRequest $request): string
    {
        $formatter = app(InstanceFormatter::class);
        $start = $request->start_date ? $formatter->date($request->start_date) : '';
        $end = $request->end_date ? $formatter->date($request->end_date) : '';

        return $start === $end || $end === '' ? $start : $start . ' – ' . $end;
    }
}
