<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Support\ComponentSelection;
use Artwork\Modules\Project\Support\ComponentTextLimit;
use Illuminate\Validation\ValidationException;

/**
 * Einheitliche Prüfung der Projektwerte von Tab-Komponenten — intern (ProjectComponentValueController)
 * und extern (ExternalComponentValueService) gleich, damit beide Wege dieselbe Wertform speichern.
 * Gespeichert wird nur der zum Typ gehörende Schlüssel; fremde Schlüssel fallen weg.
 */
class ProjectComponentValueNormalizer
{
    /** Link-Ziele mit diesen Schemata würden beim Anklicken Code ausführen. */
    private const DANGEROUS_URL_SCHEME_PATTERN = '#^(javascript|data|vbscript):#i';

    private const DEFAULT_LINK_LIST_MAX_ITEMS = 20;

    private const MAX_TEXT_LENGTH = 65000;

    private const MAX_LINK_PART_LENGTH = 2048;

    private const DEFAULT_POSITION_TABLE_MAX_ITEMS = 50;

    private const MAX_POSITION_DESCRIPTION_LENGTH = 1000;

    private const MAX_POSITION_UNIT_LENGTH = 50;

    private const MAX_POSITION_NUMBER = 999999999;

    /**
     * @param array<string, mixed>|null $data
     * @param array<string, mixed>|null $previousData bisher gespeicherter Wert (für veraltete Auswahl-Einträge)
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function normalize(Component $component, ?array $data, ?array $previousData = null): array
    {
        $data ??= [];

        return match (ProjectTabComponentEnum::tryFrom((string) $component->type)) {
            ProjectTabComponentEnum::TEXT_FIELD,
            ProjectTabComponentEnum::TEXT_AREA => [
                'text' => $this->text($data, ComponentTextLimit::of($component->type, $component->data)),
            ],
            ProjectTabComponentEnum::LINK => ['text' => $this->linkTarget($this->text($data), 'data.text')],
            ProjectTabComponentEnum::CHECKBOX => ['checked' => $this->checked($data)],
            ProjectTabComponentEnum::DROPDOWN => [
                'selected' => ComponentSelection::allowsMultiple($component->type, $component->data)
                    ? $this->selectedList($component, $data, $previousData)
                    : $this->selected($component, $data),
            ],
            ProjectTabComponentEnum::CHECKBOX_LIST => [
                'selected' => $this->selectedList($component, $data, $previousData),
            ],
            ProjectTabComponentEnum::LINK_LIST => ['links' => $this->links($component, $data)],
            ProjectTabComponentEnum::POSITION_TABLE => ['positions' => $this->positions($component, $data)],
            default => throw ValidationException::withMessages([
                'data' => __('This component has no editable value.'),
            ]),
        };
    }

    /**
     * Zahlen aus Zahlenfeldern bleiben erlaubt (werden zu Text), Listen/Objekte nicht.
     *
     * @param array<string, mixed> $data
     * @param int|null $componentLimit an der Komponente eingestellte Zeichenbegrenzung
     */
    private function text(array $data, ?int $componentLimit = null): string
    {
        $text = $data['text'] ?? '';

        if (!is_scalar($text)) {
            throw ValidationException::withMessages(['data.text' => __('validation.string', ['attribute' => 'text'])]);
        }

        $text = (string) $text;
        if ($componentLimit !== null && ComponentTextLimit::length($text) > $componentLimit) {
            throw ValidationException::withMessages([
                'data.text' => __('The text may have at most :max characters.', ['max' => $componentLimit]),
            ]);
        }
        if (mb_strlen($text) > self::MAX_TEXT_LENGTH) {
            throw ValidationException::withMessages([
                'data.text' => __('validation.max.string', ['attribute' => 'text', 'max' => self::MAX_TEXT_LENGTH]),
            ]);
        }

        return $text;
    }

    /**
     * Steuer- und Leerzeichen werden vor der Schema-Prüfung entfernt ("java\tscript:" o. ä.).
     */
    public static function isDangerousLinkTarget(string $url): bool
    {
        $compact = preg_replace('/[\x00-\x20]+/', '', $url) ?? '';

        return preg_match(self::DANGEROUS_URL_SCHEME_PATTERN, $compact) === 1;
    }

    private function linkTarget(string $url, string $errorKey): string
    {
        if (self::isDangerousLinkTarget($url)) {
            throw ValidationException::withMessages([$errorKey => __('validation.url', ['attribute' => 'url'])]);
        }

        return $url;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function checked(array $data): bool
    {
        $checked = filter_var($data['checked'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($checked === null) {
            throw ValidationException::withMessages([
                'data.checked' => __('validation.boolean', ['attribute' => 'checked']),
            ]);
        }

        return $checked;
    }

    /**
     * Leer = Auswahl aufgehoben. Sonst muss der Wert eine der in der Komponente hinterlegten Optionen sein.
     *
     * @param array<string, mixed> $data
     */
    private function selected(Component $component, array $data): ?string
    {
        $selected = $data['selected'] ?? null;

        // Älteres Frontend schickte die Option als Objekt
        if (is_array($selected) && array_key_exists('value', $selected)) {
            $selected = $selected['value'];
        }

        if ($selected === null || $selected === '') {
            return null;
        }

        if (!is_scalar($selected) || !in_array((string) $selected, $this->dropdownOptions($component), true)) {
            throw ValidationException::withMessages([
                'data.selected' => __('validation.in', ['attribute' => 'selected']),
            ]);
        }

        return (string) $selected;
    }

    /**
     * Mehrfachauswahl: Liste (leer = nichts gewählt); ein einzelner Wert älterer Clients zählt als Liste mit
     * einem Eintrag. Jeder Eintrag muss eine der hinterlegten Optionen sein, Reihenfolge wie die Optionen.
     *
     * Ausnahme: bereits gespeicherte Einträge, die keine Option mehr sind (Option umbenannt/entfernt), fallen
     * still weg. Die Auswahl schickt sie beim nächsten Klick mit – ein Fehler würde jedes Speichern blockieren.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $previousData
     * @return list<string>
     */
    private function selectedList(Component $component, array $data, ?array $previousData = null): array
    {
        $raw = $data['selected'] ?? [];
        if (!is_array($raw) && !is_scalar($raw) && $raw !== null) {
            throw ValidationException::withMessages([
                'data.selected' => __('validation.array', ['attribute' => 'selected']),
            ]);
        }

        $selected = ComponentSelection::values($raw);
        $options = $this->dropdownOptions($component);
        $previouslySelected = ComponentSelection::values($previousData['selected'] ?? []);

        foreach ($selected as $value) {
            if (!in_array($value, $options, true) && !in_array($value, $previouslySelected, true)) {
                throw ValidationException::withMessages([
                    'data.selected' => __('validation.in', ['attribute' => 'selected']),
                ]);
            }
        }

        return array_values(array_filter($options, static fn (string $option): bool => in_array(
            $option,
            $selected,
            true
        )));
    }

    /**
     * @return list<string>
     */
    private function dropdownOptions(Component $component): array
    {
        return ComponentSelection::options($component->data);
    }

    /**
     * @param array<string, mixed> $data
     * @return list<array{label: string, url: string}>
     */
    private function links(Component $component, array $data): array
    {
        $rows = $data['links'] ?? [];
        if (!is_array($rows)) {
            throw ValidationException::withMessages(['data.links' => __('validation.array', ['attribute' => 'links'])]);
        }

        $links = [];
        foreach (array_values($rows) as $index => $row) {
            $label = is_array($row) ? ($row['label'] ?? '') : null;
            $url = is_array($row) ? ($row['url'] ?? '') : null;

            if (!is_scalar($label) || !is_scalar($url)) {
                throw ValidationException::withMessages([
                    "data.links.$index" => __('validation.array', ['attribute' => 'link']),
                ]);
            }

            $label = trim((string) $label);
            $url = trim((string) $url);
            if ($label === '' && $url === '') {
                continue;
            }

            if (mb_strlen($label) > self::MAX_LINK_PART_LENGTH || mb_strlen($url) > self::MAX_LINK_PART_LENGTH) {
                throw ValidationException::withMessages([
                    "data.links.$index" => __('validation.max.string', [
                        'attribute' => 'link',
                        'max' => self::MAX_LINK_PART_LENGTH,
                    ]),
                ]);
            }

            $links[] = ['label' => $label, 'url' => $this->linkTarget($url, "data.links.$index.url")];
        }

        $maxItems = (int) ($component->data['max_items'] ?? self::DEFAULT_LINK_LIST_MAX_ITEMS);
        if ($maxItems > 0 && count($links) > $maxItems) {
            throw ValidationException::withMessages([
                'data.links' => __('validation.max.array', ['attribute' => 'links', 'max' => $maxItems]),
            ]);
        }

        return $links;
    }

    /**
     * Zeilen der Positionstabelle. Summen werden nie gespeichert, sondern aus Menge und Einzelpreis berechnet
     * (resources/js/Helper/positionTable.js). Zeilen ohne Bezeichnung und ohne Preis fallen weg.
     *
     * @param array<string, mixed> $data
     * @return list<array{description: string, quantity: float, unit: string, unit_price: float}>
     */
    private function positions(Component $component, array $data): array
    {
        $rows = $data['positions'] ?? [];
        if (!is_array($rows)) {
            throw ValidationException::withMessages([
                'data.positions' => __('validation.array', ['attribute' => 'positions']),
            ]);
        }

        $positions = [];
        foreach (array_values($rows) as $index => $row) {
            if (!is_array($row)) {
                throw ValidationException::withMessages([
                    "data.positions.$index" => __('validation.array', ['attribute' => 'position']),
                ]);
            }

            $description = $this->positionText(
                $row['description'] ?? '',
                self::MAX_POSITION_DESCRIPTION_LENGTH,
                $index
            );
            $unit = $this->positionText($row['unit'] ?? '', self::MAX_POSITION_UNIT_LENGTH, $index);
            $unitPrice = round($this->positionNumber($row['unit_price'] ?? 0, "data.positions.$index.unit_price"), 2);
            // Ohne Mengenangabe zählt die Zeile einmal (Pauschale)
            $quantity = ($row['quantity'] ?? '') === '' || ($row['quantity'] ?? null) === null
                ? 1.0
                : round($this->positionNumber($row['quantity'], "data.positions.$index.quantity"), 3);

            if ($description === '' && $unitPrice === 0.0) {
                continue;
            }

            $positions[] = [
                'description' => $description,
                'quantity' => $quantity,
                'unit' => $unit,
                'unit_price' => $unitPrice,
            ];
        }

        $maxItems = (int) ($component->data['max_items'] ?? self::DEFAULT_POSITION_TABLE_MAX_ITEMS);
        if ($maxItems > 0 && count($positions) > $maxItems) {
            throw ValidationException::withMessages([
                'data.positions' => __('validation.max.array', ['attribute' => 'positions', 'max' => $maxItems]),
            ]);
        }

        return $positions;
    }

    private function positionText(mixed $value, int $maxLength, int $index): string
    {
        if ($value !== null && !is_scalar($value)) {
            throw ValidationException::withMessages([
                "data.positions.$index" => __('validation.string', ['attribute' => 'position']),
            ]);
        }

        $text = trim((string) $value);
        if (mb_strlen($text) > $maxLength) {
            throw ValidationException::withMessages([
                "data.positions.$index" => __(
                    'validation.max.string',
                    ['attribute' => 'position', 'max' => $maxLength]
                ),
            ]);
        }

        return $text;
    }

    /**
     * Zahlen kommen vom Editor bereits als Zahl; Text wie "12,5" wird nicht geraten, sondern abgelehnt.
     */
    private function positionNumber(mixed $value, string $errorKey): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (!is_numeric($value) || abs((float) $value) > self::MAX_POSITION_NUMBER) {
            throw ValidationException::withMessages([$errorKey => __('validation.numeric', ['attribute' => 'number'])]);
        }

        return (float) $value;
    }
}
