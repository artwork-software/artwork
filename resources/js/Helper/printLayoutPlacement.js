/**
 * Regeln und Suche für den Drucklayout-Editor. Die Platzierungsregeln spiegeln
 * ProjectPrintLayoutService::assertPlacementAllowed, damit der Editor nicht anbietet,
 * was der Server ablehnt.
 */

export const PLACEMENT_HEADER_FOOTER_SPECIAL = 'Special components are not allowed in the header or footer.';
export const PLACEMENT_BODY_COLUMNS_SPECIAL = 'Special components are not allowed in a body with more than one column.';

const isTruthyFlag = (value) => value === true || value === 1 || value === '1';

export function columnCount(layout, section) {
    return Math.max(1, Number(layout?.['columns_' + section]) || 1);
}

/**
 * Übersetzungsschlüssel, warum die Komponente hier nicht liegen darf, oder null.
 */
export function placementErrorKey(component, section, layout) {
    if (isTruthyFlag(component?.sidebar_enabled)) {
        return null;
    }
    if (section === 'header' || section === 'footer') {
        return PLACEMENT_HEADER_FOOTER_SPECIAL;
    }
    if (section === 'body' && columnCount(layout, 'body') > 1) {
        return PLACEMENT_BODY_COLUMNS_SPECIAL;
    }
    return null;
}

/**
 * Kleinbuchstaben ohne Akzente, damit "Ubersicht" auch "Übersicht" findet.
 */
export function normalizeSearch(value) {
    return String(value ?? '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .trim();
}

function searchableText(component, translate) {
    return normalizeSearch([
        translate(component.name),
        component.name,
        translate(component.type),
        component.type,
        component.data?.label,
    ].filter(Boolean).join(' '));
}

/**
 * Volltextsuche für die Komponentenauswahl: jedes Suchwort muss im übersetzten Namen,
 * im internen Namen, im Typ oder im Label vorkommen. Ergebnis gruppiert nach Typ,
 * Spezialkomponenten als eigene Gruppe am Ende.
 *
 * @returns {Array<{key: string, special: boolean, components: Array}>}
 */
export function groupPickerComponents(components, query, translate = (value) => value) {
    const words = normalizeSearch(query).split(/\s+/).filter(Boolean);
    const groups = new Map();

    for (const component of components ?? []) {
        if (words.length > 0) {
            const haystack = searchableText(component, translate);
            if (!words.every((word) => haystack.includes(word))) {
                continue;
            }
        }
        const special = isTruthyFlag(component.special);
        const key = special ? '__special' : component.type;
        if (!groups.has(key)) {
            groups.set(key, {key, special, components: []});
        }
        groups.get(key).components.push(component);
    }

    const sortByName = (a, b) => translate(a.name).localeCompare(translate(b.name));
    return [...groups.values()]
        .map((group) => ({...group, components: [...group.components].sort(sortByName)}))
        .sort((a, b) => {
            if (a.special !== b.special) {
                return a.special ? 1 : -1;
            }
            return translate(a.key).localeCompare(translate(b.key));
        });
}

/**
 * Zahl der belegten Zeilen im Hauptteil (Zeilen sind serverseitig lückenlos ab 1).
 */
export function bodyRowCount(layout) {
    const rows = (layout?.body_components ?? []).map((component) => Number(component.row) || 0);
    return rows.length > 0 ? Math.max(...rows) : 0;
}
