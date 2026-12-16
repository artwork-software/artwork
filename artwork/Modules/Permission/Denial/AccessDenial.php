<?php

namespace Artwork\Modules\Permission\Denial;

/**
 * Erklärung einer abgelehnten Aktion für die Oberfläche: was nicht ging, welche Rechte fehlen
 * und an wen sich die Person wenden kann. Alle Texte sind bereits übersetzt.
 */
final readonly class AccessDenial
{
    public const REASON_PERMISSION = 'permission';
    public const REASON_MODULE = 'module';
    public const REASON_OBJECT = 'object';
    public const REASON_STATED = 'stated';
    public const REASON_UNKNOWN = 'unknown';

    /**
     * @param array<int, array{name: string, title: string, effect: string}> $permissions
     */
    public function __construct(
        public string $reason,
        public string $headline,
        public array $permissions = [],
        public ?string $detail = null,
        public ?string $contact = null,
    ) {
    }

    /** Ein Satz für Toasts und JSON-Antworten: Grund, Zusatz und Ansprechweg. */
    public function message(): string
    {
        return implode(' ', array_filter([$this->headline, $this->detail, $this->contact]));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'reason' => $this->reason,
            'headline' => $this->headline,
            'detail' => $this->detail,
            'contact' => $this->contact,
            'permissions' => $this->permissions,
            'message' => $this->message(),
        ];
    }
}
