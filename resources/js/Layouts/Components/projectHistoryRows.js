/**
 * Bereitet die Gruppen des Verlaufs-Endpunkts für die Anzeige auf: nach Tagen gegliedert, kurze Folgen
 * als einzelne Zeilen, lange Folgen derselben Person als aufklappbares Bündel.
 */
export const BUNDLE_MIN_ENTRIES = 3;

function dayKey(date) {
    return `${date.getFullYear()}-${date.getMonth() + 1}-${date.getDate()}`;
}

export function buildHistoryDays(groups, minEntries = BUNDLE_MIN_ENTRIES) {
    const days = [];

    for (const group of groups ?? []) {
        const entries = group.entries ?? [];
        if (entries.length === 0) {
            continue;
        }

        const rows = entries.length >= minEntries
            ? [{ type: 'bundle', id: `bundle-${group.id}`, changer: group.changer, at: group.at, entries }]
            : entries.map(entry => ({ type: 'entry', id: `entry-${entry.id}`, changer: group.changer, at: entry.at ?? null, entry }));

        // Einträge ohne exakten Zeitpunkt (ältere Benachrichtigungen) bilden einen Block ohne Tagesüberschrift
        const key = group.at ? dayKey(new Date(group.at)) : 'undated';
        if (days.length === 0 || days[days.length - 1].key !== key) {
            days.push({ key, at: group.at ?? null, rows: [] });
        }
        days[days.length - 1].rows.push(...rows);
    }

    return days;
}

/** Hängt eine weitere Seite an; setzt die Seitengrenze ein Bündel fort, wächst es zusammen. */
export function appendHistoryGroups(groups, nextGroups, gapMinutes = 10) {
    const merged = [...groups];

    for (const [index, group] of (nextGroups ?? []).entries()) {
        const last = merged[merged.length - 1];
        const lastEntry = last?.entries?.[last.entries.length - 1];
        const continues = index === 0
            && last
            && lastEntry
            && sameChanger(last.changer, group.changer)
            && dayKey(new Date(lastEntry.at)) === dayKey(new Date(group.at))
            && (new Date(lastEntry.at) - new Date(group.at)) <= gapMinutes * 60000;

        if (continues) {
            merged[merged.length - 1] = { ...last, entries: [...last.entries, ...group.entries] };
        } else {
            merged.push(group);
        }
    }

    return merged;
}

function sameChanger(a, b) {
    return (a?.id ?? null) === (b?.id ?? null) && (a?.type ?? null) === (b?.type ?? null);
}

/**
 * Verläufe, die als fertige Liste kommen (Termin, Raum, Finanzierungsquelle, Verfügbarkeit,
 * Benachrichtigungen): Einträge der Form {changes: [{translationKey, …}], change_by | changer, created_at, at}.
 * Ergibt dieselben Gruppen wie der Projektverlauf. Ohne exakten Zeitpunkt `at` wird nicht gebündelt,
 * der Eintrag behält dann seine fertig formatierte Zeitangabe.
 */
export function groupLegacyHistory(items, gapMinutes = 10) {
    const groups = [];

    // Paginierte Benachrichtigungs-Payloads liefern die Liste teils als Objekt mit Zahlenschlüsseln
    const list = Array.isArray(items) ? [...items] : Object.values(items ?? {});
    // Zusammengeführte Verläufe (Abwesenheiten und Verfügbarkeiten) kommen nicht durchgehend sortiert
    if (list.length > 0 && list.every(item => item?.at)) {
        list.sort((a, b) => new Date(b.at) - new Date(a.at));
    }

    for (const [index, item] of list.entries()) {
        const change = item?.changes?.[0];
        if (!change?.translationKey) {
            continue;
        }

        const changer = item.changer ?? item.change_by ?? change.changed_by ?? null;
        const at = item.at ?? null;
        const entry = {
            id: item.id ?? `i${index}`,
            key: change.translationKey,
            values: change.translationKeyPlaceholderValues ?? [],
            at,
            label: item.created_at ?? '',
            via: item.via ?? null,
            viaDetail: item.via_detail ?? null,
        };

        const last = groups[groups.length - 1];
        const lastEntry = last?.entries?.[last.entries.length - 1];
        const continues = at
            && lastEntry?.at
            && changer
            && sameChanger(last.changer, changer)
            && dayKey(new Date(lastEntry.at)) === dayKey(new Date(at))
            && Math.abs(new Date(lastEntry.at) - new Date(at)) <= gapMinutes * 60000;

        if (continues) {
            last.entries.push(entry);
        } else {
            groups.push({ id: entry.id, changer, at, entries: [entry] });
        }
    }

    return groups;
}
