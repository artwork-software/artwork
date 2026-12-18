/**
 * Zustand einer Zeile der Massen-Termine, während jemand in ihr arbeitet:
 *  - Vergleichsstand (zuletzt gespeicherte Werte) und daraus die lokal geänderten Felder,
 *  - eingefrorene Sortierwerte, damit die Zeile beim Tippen nicht wegspringt,
 *  - Speichern je Termin nacheinander, ohne eine zweite Änderung zu verwerfen,
 *  - Erkennen und Beschreiben, wenn eine Zeile an eine andere Stelle gerutscht ist.
 */

/** Vergleichbarer Stand eines Termins; Grundlage für „hat sich seit dem Speichern etwas geändert?“. */
export const comparableEvent = (ev) => ({
    id: ev.id,
    name: ev.name ?? null,
    typeId: ev.type?.id ?? null,
    roomId: ev.room?.id ?? null,
    // Name mitführen: der 403-Reset braucht ihn für Räume, die nicht (mehr) in der Auswahl stehen
    roomName: ev.room?.name ?? null,
    day: ev.day ?? null,
    end_day: ev.end_day ?? null,
    start_time: ev.start_time ?? null,
    end_time: ev.end_time ?? null,
    admission_time: ev.admission_time ?? null,
    is_planning: ev.is_planning ?? false,
    statusId: ev.status?.id ?? null,
});

/** Feld der Zeile (wie es Server und Broadcast liefern) → Feld im Vergleichsstand. */
const COMPARABLE_FIELD_OF_ROW_KEY = {
    name: 'name',
    type: 'typeId',
    room: 'roomId',
    day: 'day',
    end_day: 'end_day',
    start_time: 'start_time',
    end_time: 'end_time',
    admission_time: 'admission_time',
    is_planning: 'is_planning',
    status: 'statusId',
};

/**
 * Felder der Zeile, die lokal vom zuletzt gespeicherten Stand abweichen (noch nicht gespeicherte
 * Eingaben). Ohne Vergleichsstand gilt nichts als geändert.
 *
 * @returns {Set<string>}
 */
export function locallyDirtyKeys(row, savedComparable) {
    const dirty = new Set();
    if (!row || !savedComparable) {
        return dirty;
    }
    const current = comparableEvent(row);
    for (const [rowKey, field] of Object.entries(COMPARABLE_FIELD_OF_ROW_KEY)) {
        if (current[field] !== savedComparable[field]) {
            dirty.add(rowKey);
        }
    }
    return dirty;
}

/**
 * Vergleichsstand nach einer fremden Änderung: übernommene Felder gelten als gespeichert,
 * lokal geänderte (nicht überschriebene) behalten ihren alten gespeicherten Wert.
 */
export function comparableAfterRemoteUpdate(row, savedComparable, keptKeys) {
    const next = comparableEvent(row);
    if (!savedComparable || !keptKeys || keptKeys.size === 0) {
        return next;
    }
    for (const rowKey of keptKeys) {
        const field = COMPARABLE_FIELD_OF_ROW_KEY[rowKey];
        if (field) {
            next[field] = savedComparable[field];
        }
    }
    if (keptKeys.has('room')) {
        next.roomName = savedComparable.roomName;
    }
    return next;
}

/** Werte, nach denen die Liste sortiert und gruppiert; eingefroren, solange in der Zeile gearbeitet wird. */
export const sortSnapshot = (row) => ({
    day: row.day,
    start_time: row.start_time,
    room: row.room,
    type: row.type,
});

/**
 * Hat die Zeile ihren Platz gegenüber den übrigen Zeilen gewechselt? Verglichen wird, welche der
 * in beiden Reihenfolgen vorhandenen Zeilen vor ihr stehen: hinzugekommene oder gelöschte
 * Nachbarn zählen nicht als Sprung.
 */
export function hasRowMoved(orderBefore, orderAfter, key) {
    const from = orderBefore.indexOf(key);
    const to = orderAfter.indexOf(key);
    if (from === -1 || to === -1) {
        return false;
    }
    const inAfter = new Set(orderAfter);
    const inBefore = new Set(orderBefore);
    const aheadBefore = orderBefore.slice(0, from).filter((other) => inAfter.has(other));
    const aheadAfter = new Set(orderAfter.slice(0, to).filter((other) => inBefore.has(other)));

    return aheadBefore.length !== aheadAfter.size || aheadBefore.some((other) => !aheadAfter.has(other));
}

/** "2027-01-12" → "Di., 12.01.2027" (ohne Zeitzonenverschiebung). */
export function formatMoveDay(day) {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(day ?? ''));
    if (!match) {
        return '';
    }
    const weekday = ['So.', 'Mo.', 'Di.', 'Mi.', 'Do.', 'Fr.', 'Sa.'][
        new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]))).getUTCDay()
    ];
    return `${weekday}, ${match[3]}.${match[2]}.${match[1]}`;
}

/**
 * Wo die Zeile jetzt steht, z. B. "Di., 12.01.2027, 09:00 · Kleiner Saal". Bei Sortierung nach Raum
 * oder Termintyp steht dieses Merkmal vorn, weil es die neue Gruppe bestimmt.
 */
export function describeRowPosition(row, sortId) {
    const moment = [formatMoveDay(row.day), row.start_time || null].filter(Boolean).join(', ');
    const room = row.room?.name || null;
    const type = row.type?.name || null;
    if (sortId === 1) {
        return [room, moment].filter(Boolean).join(' · ');
    }
    if (sortId === 2) {
        return [type, moment].filter(Boolean).join(' · ');
    }
    return [moment, room].filter(Boolean).join(' · ');
}

const runningSaves = new Map();

/**
 * Speichert je Termin nacheinander. Kommt während eines laufenden Speicherns eine weitere Änderung,
 * wird sie nicht verworfen, sondern direkt danach gespeichert (die jeweils letzte Aufgabe gewinnt).
 */
export async function runRowSave(key, task) {
    const running = runningSaves.get(key);
    if (running) {
        running.again = true;
        running.task = task;
        return;
    }
    const state = {again: false, task};
    runningSaves.set(key, state);
    try {
        do {
            state.again = false;
            await state.task();
        } while (state.again);
    } finally {
        runningSaves.delete(key);
    }
}

export const isRowSaving = (key) => runningSaves.has(key);

const rejectedSaves = new Map();
const REJECTED_SAVE_WINDOW_MS = 2000;

/** Merkt sich den Stand, den der Server eben abgelehnt hat. */
export function rememberRejectedSave(key, comparable, now = Date.now()) {
    rejectedSaves.set(key, {state: JSON.stringify(comparable), at: now});
}

/**
 * True, wenn genau dieser Stand gerade eben schon abgelehnt wurde. Feld und Zeile melden dasselbe
 * Verlassen; ohne diese Prüfung ginge die gescheiterte Anfrage zweimal hinaus.
 */
export function wasJustRejected(key, comparable, now = Date.now()) {
    const rejected = rejectedSaves.get(key);
    if (!rejected) {
        return false;
    }
    if (now - rejected.at > REJECTED_SAVE_WINDOW_MS) {
        rejectedSaves.delete(key);
        return false;
    }
    return rejected.state === JSON.stringify(comparable);
}
