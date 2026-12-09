// Terminkonflikte im Kalender (Kalender-Einstellung „Terminkonflikte im Kalender highlighten“):
// Termine einer Raum-Zelle, die sich mindestens eine Minute überschneiden, bilden eine
// Konfliktgruppe. Überschneidungen werden transitiv zusammengefasst (A↔B und B↔C ergibt
// eine Gruppe A, B, C), damit der Kalender jede Gruppe mit einem gemeinsamen Rahmen zeigt.
// Termine, die direkt aneinander anschließen (Ende 10:00, Start 10:00), sind kein Konflikt.

const MINUTES_PER_DAY = 1440;
const DATE_TIME_PATTERN = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/;

/**
 * Wanduhrzeit "Y-m-d H:i" (auch ISO) → Minuten seit 1970, ohne Zeitzonen-Umrechnung.
 * Beide Seiten eines Vergleichs kommen aus derselben Quelle, deshalb genügt die Wanduhrzeit.
 */
const wallClockMinutes = (value, dateOnly = false) => {
    const match = String(value ?? '').match(DATE_TIME_PATTERN);
    if (!match) {
        return null;
    }
    const [, year, month, day, hour = '0', minute = '0'] = match;
    const dayStart = Date.UTC(Number(year), Number(month) - 1, Number(day)) / 60000;
    return dateOnly ? dayStart : dayStart + Number(hour) * 60 + Number(minute);
};

/**
 * Belegtes Intervall eines Termins als [Start, Ende) in Minuten, null ohne Dauer.
 * Ganztägige Termine belegen ihre Tage vollständig.
 */
export const eventIntervalMinutes = (event) => {
    if (!event) {
        return null;
    }
    const allDay = !!event.allDay;
    const start = wallClockMinutes(event.start, allDay);
    let end = wallClockMinutes(event.end, allDay);
    if (start === null || end === null) {
        return null;
    }
    if (allDay) {
        end += MINUTES_PER_DAY;
    }
    return end > start ? [start, end] : null;
};

/**
 * Belegter Teil eines Termins an einem Tag ("Y-m-d") als [von, bis) in Minuten 0..1440,
 * null wenn der Termin an diesem Tag keine Zeit belegt.
 */
export const eventIntervalOnDay = (event, dayIso) => {
    const interval = eventIntervalMinutes(event);
    const dayStart = wallClockMinutes(dayIso, true);
    if (!interval || dayStart === null) {
        return null;
    }
    const from = Math.max(interval[0], dayStart) - dayStart;
    const to = Math.min(interval[1], dayStart + MINUTES_PER_DAY) - dayStart;
    return to > from ? [from, to] : null;
};

/**
 * Konfliktgruppen als Listen von Terminen (je mindestens zwei), in Reihenfolge der Eingabe.
 */
export const conflictGroups = (events) => {
    const groupIdByEventId = conflictGroupIdByEventId(events);
    const groups = new Map();
    for (const event of events ?? []) {
        const groupId = groupIdByEventId.get(event?.id);
        if (groupId === undefined) {
            continue;
        }
        if (!groups.has(groupId)) {
            groups.set(groupId, []);
        }
        groups.get(groupId).push(event);
    }
    return [...groups.values()];
};

/**
 * Konfliktgruppen einer Terminliste (alle aus demselben Raum).
 * Liefert Map<Termin-Id, Gruppennummer> nur für Termine, die in einem Konflikt stehen.
 */
export const conflictGroupIdByEventId = (events) => {
    const groupIdByEventId = new Map();
    if (!Array.isArray(events) || events.length < 2) {
        return groupIdByEventId;
    }

    const intervals = [];
    for (const event of events) {
        const interval = eventIntervalMinutes(event);
        if (interval) {
            intervals.push({ id: event.id, start: interval[0], end: interval[1] });
        }
    }
    intervals.sort((a, b) => a.start - b.start || a.end - b.end);

    // Sweep über die nach Start sortierten Intervalle: solange der nächste Termin vor dem
    // spätesten Ende der laufenden Gruppe beginnt, überschneidet er sich mit ihr.
    let group = [];
    let groupEnd = -Infinity;
    let groupId = 0;
    const closeGroup = () => {
        if (group.length > 1) {
            for (const id of group) {
                groupIdByEventId.set(id, groupId);
            }
            groupId++;
        }
    };
    for (const interval of intervals) {
        if (interval.start < groupEnd) {
            group.push(interval.id);
            groupEnd = Math.max(groupEnd, interval.end);
            continue;
        }
        closeGroup();
        group = [interval.id];
        groupEnd = interval.end;
    }
    closeGroup();

    return groupIdByEventId;
};

/**
 * Zell-Einträge ({ type: 'event' | 'shift', data }) in Abschnitte zerlegen: jede Konfliktgruppe
 * wird ein gemeinsamer Abschnitt an der Stelle ihres ersten Termins, alles Übrige bleibt ein
 * Abschnitt pro Eintrag in der bisherigen Reihenfolge.
 *
 * @returns {Array<{ key: string, conflict: boolean, items: Array<{ type: string, data: object }> }>}
 */
export const groupCellItemsByConflicts = (items, highlightConflicts = true) => {
    const single = (item) => ({ key: `${item.type}-${item.data.id}`, conflict: false, items: [item] });
    if (!highlightConflicts || !Array.isArray(items) || items.length < 2) {
        return (items ?? []).map(single);
    }

    const events = items.filter((item) => item.type === 'event').map((item) => item.data);
    const groupIdByEventId = conflictGroupIdByEventId(events);
    if (groupIdByEventId.size === 0) {
        return items.map(single);
    }

    const membersByGroupId = new Map();
    for (const item of items) {
        if (item.type !== 'event' || !groupIdByEventId.has(item.data.id)) {
            continue;
        }
        const groupId = groupIdByEventId.get(item.data.id);
        if (!membersByGroupId.has(groupId)) {
            membersByGroupId.set(groupId, []);
        }
        membersByGroupId.get(groupId).push(item);
    }

    const segments = [];
    const placedGroupIds = new Set();
    for (const item of items) {
        const groupId = item.type === 'event' ? groupIdByEventId.get(item.data.id) : undefined;
        if (groupId === undefined) {
            segments.push(single(item));
            continue;
        }
        if (placedGroupIds.has(groupId)) {
            continue;
        }
        placedGroupIds.add(groupId);
        const members = membersByGroupId.get(groupId);
        segments.push({
            key: `conflict-${members.map((member) => member.data.id).join('-')}`,
            conflict: true,
            items: members,
        });
    }
    return segments;
};
