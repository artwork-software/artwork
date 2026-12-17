// Composable: useBulkEventsBroadcastUpdater.js
// Hört auf Broadcasts und aktualisiert die Events-Liste automatisch
import { onMounted, onUnmounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { can, is } from 'laravel-permission-to-vuejs';
import { canViewPlanning } from '@/Helper/planningRights.js';

// eventsRef: Vue ref auf die Events-Liste (eventsRef.value = array)
// projectId: ref oder getter für die Projekt-ID – nur Events dieses Projekts werden verarbeitet.
//            Wenn null/undefined, werden alle Broadcasts ignoriert (z.B. bei Neuerstellung).
// options: optionales Objekt { onEvent, onError, locallyDirtyKeys, onMerged }
//   locallyDirtyKeys(row) → Set der Felder mit ungespeicherten Eingaben; sie werden nicht überschrieben
//   onMerged(row, keptKeys) → nach dem Übernehmen einer Änderung in eine vorhandene Zeile
// payload: { event, action: 'created'|'updated'|'deleted' }
export function useBulkEventsBroadcastUpdater(eventsRef, projectId, options = {}) {
    let channel = null;
    let planningChannel = null;
    const echo = window.Echo;

    // Geplante Termine kommen vollständig nur auf bulk.events.planning (Planungskalender-Recht); auf bulk.events
    // steht für sie nur ein Hinweis ohne Inhalt ({id, project_id, redacted: true})
    function canSeePlannedEvents() {
        return canViewPlanning({ isAdmin: is('artwork admin'), can });
    }

    function getUserBulkSortId() {
        try {
            const page = usePage();
            return parseInt(page.props.auth?.user?.bulk_sort_id ?? 0, 10) || 0;
        } catch (e) {
            return 0;
        }
    }

    function compareByRoomName(a, b) {
        const an = (a.room?.name || a.roomName || '').toString();
        const bn = (b.room?.name || b.roomName || '').toString();
        return an.localeCompare(bn);
    }

    function compareByEventTypeName(a, b) {
        const an = (a.type?.name || a.eventTypeName || '').toString();
        const bn = (b.type?.name || b.eventTypeName || '').toString();
        return an.localeCompare(bn);
    }

    function compareByStartTime(a, b) {
        const dayA = a.day || a.date || '';
        const dayB = b.day || b.date || '';
        if (dayA === dayB) {
            const as = a.start_time || a.startTime || '';
            const bs = b.start_time || b.startTime || '';
            if (as === bs) {
                const ar = a.room?.position ?? a.roomPosition ?? 0;
                const br = b.room?.position ?? b.roomPosition ?? 0;
                return (ar || 0) - (br || 0);
            }
            return (as || '').localeCompare(bs || '');
        }
        return (dayA || '').localeCompare(dayB || '');
    }

    function sortEventsArray(arr) {
        const sortId = getUserBulkSortId();
        if (sortId === 1) {
            arr.sort((a, b) => compareByRoomName(a, b));
        } else if (sortId === 2) {
            arr.sort((a, b) => compareByEventTypeName(a, b));
        } else if (sortId === 3) {
            arr.sort((a, b) => compareByStartTime(a, b));
        }
        // for other sort modes, leave server order
    }

    function handleBroadcast(payload) {
        const { event, action } = payload || {};
        if (!event || !event.id || !action) return;

        // Resolve projectId (may be a ref, computed, or getter function)
        const currentProjectId = typeof projectId === 'function' ? projectId() : (projectId?.value ?? projectId);

        // Ignore broadcasts when no project ID is set (e.g. new project creation modal)
        // or when the event belongs to a different project
        if (!currentProjectId || event.project_id !== currentProjectId) return;

        const idx = eventsRef.value.findIndex(e => e.id === event.id);

        if (event.redacted) {
            // Mit Recht kommt der vollständige Termin über den Planungskanal; ohne verschwindet er aus der Liste
            if (!planningChannel && idx !== -1) {
                eventsRef.value.splice(idx, 1);
            }
            return;
        }

        if (action === 'created' || action === 'updated') {
            if (idx !== -1) {
                // merge existing with incoming fields but do NOT overwrite start/end with empty/undefined.
                // Die Zeile wird an Ort und Stelle aktualisiert (kein neues Objekt): laufende Speichervorgänge
                // und Eingabefelder halten eine Referenz auf sie und arbeiteten sonst auf einer toten Kopie.
                const existing = eventsRef.value[idx];
                // Ungespeicherte Eingaben in einer Zeile, in der gerade gearbeitet wird, bleiben stehen –
                // sonst setzt der (auch an die eigene Sitzung gesendete) Broadcast sie mitten im Tippen zurück.
                const keptKeys = options.locallyDirtyKeys ? options.locallyDirtyKeys(existing) : new Set();
                Object.keys(event).forEach((k) => {
                    if (keptKeys.has(k)) {
                        return;
                    }
                    // preserve existing times when incoming value is empty string or undefined
                    if ((k === 'start_time' || k === 'end_time') && (event[k] === '' || typeof event[k] === 'undefined')) {
                        return;
                    }
                    // also avoid overwriting room object completely if incoming room is null/undefined
                    // Ausnahme: abgesagte Raumanfrage – der Termin hat danach wirklich keinen Raum mehr
                    const requestWasDeclined = existing.occupancy_option && event.occupancy_option === false;
                    if (k === 'room' && typeof event[k] === 'undefined') {
                        return;
                    }
                    if (k === 'room' && event[k] === null && !requestWasDeclined) {
                        return;
                    }
                    existing[k] = event[k];
                });
                if (options.onMerged) options.onMerged(existing, keptKeys);
            } else {
                // push new event
                eventsRef.value.push(event);
            }
            // Nach Änderungen die Sortierung gemäß ProjectController (bulk_sort_id) wiederherstellen
            const copy = [...eventsRef.value];
            sortEventsArray(copy);
            eventsRef.value.splice(0, eventsRef.value.length, ...copy);
        } else if (action === 'deleted') {
            if (idx !== -1) {
                eventsRef.value.splice(idx, 1);
            }
        }

        if (options.onEvent) options.onEvent(event, action);
    }

    onMounted(() => {
        if (!echo) {
            if (options.onError) options.onError('Echo not found');
            return;
        }
        channel = echo.private('bulk.events')
            .listen('.bulk.event.changed', handleBroadcast);
        if (canSeePlannedEvents()) {
            planningChannel = echo.private('bulk.events.planning')
                .listen('.bulk.event.changed', handleBroadcast);
        }
    });

    // Nur den eigenen Handler abmelden – Echo.leave schloss den Kanal auch für andere Abonnenten
    onUnmounted(() => {
        channel?.stopListening('.bulk.event.changed', handleBroadcast);
        planningChannel?.stopListening('.bulk.event.changed', handleBroadcast);
    });
}
