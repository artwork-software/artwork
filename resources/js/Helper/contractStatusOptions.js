/** Schlüssel des Eintrags „Kein Status“ in der Auswahl (der Status selbst wird als Text gespeichert). */
export const NO_CONTRACT_STATUS = '__none__';

/**
 * Einträge der Status-Auswahl für Verträge und Dokumentenanfragen: „Kein Status“, die gepflegten
 * Statuswerte und, falls der gespeicherte Wert ein älterer Freitext ist, dieser als zusätzlicher Eintrag,
 * damit er sichtbar bleibt, bis er geändert wird.
 *
 * @param {Array<{name: string}>} statuses
 * @param {string|null|undefined} currentValue
 * @param {string} noneLabel
 * @returns {Array<{value: string, label: string}>}
 */
export function contractStatusOptions(statuses, currentValue, noneLabel) {
    const options = [{value: NO_CONTRACT_STATUS, label: noneLabel}];
    const known = new Set();
    for (const status of statuses ?? []) {
        const name = String(status?.name ?? '').trim();
        if (name !== '' && !known.has(name)) {
            known.add(name);
            options.push({value: name, label: name});
        }
    }

    const current = String(currentValue ?? '').trim();
    if (current !== '' && !known.has(current)) {
        options.push({value: current, label: current});
    }

    return options;
}

/** Auswahlwert → gespeicherter Text ('' für „Kein Status“). */
export function contractStatusFromOption(value) {
    return value === NO_CONTRACT_STATUS || value === null || value === undefined ? '' : String(value);
}
