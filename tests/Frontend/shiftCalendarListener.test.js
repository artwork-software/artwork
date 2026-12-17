import assert from 'node:assert/strict';
import { register } from 'node:module';
import test from 'node:test';

register('./support/viteAliasHooks.mjs', import.meta.url);

/**
 * Minimaler Echo-Ersatz: merkt sich Handler pro Kanal/Event und kann Broadcasts zustellen.
 */
function createFakeEcho() {
    const handlers = new Map();
    const channel = (name) => ({
        listen(event, handler) {
            const key = `${name}|${event}`;
            if (!handlers.has(key)) handlers.set(key, []);
            handlers.get(key).push(handler);
            return this;
        },
        stopListening(event, handler) {
            const key = `${name}|${event}`;
            handlers.set(key, (handlers.get(key) ?? []).filter((h) => h !== handler));
            return this;
        },
    });

    return {
        private: channel,
        emit(name, event, data) {
            for (const handler of handlers.get(`${name}|${event}`) ?? []) handler(data);
        },
        handlerCount() {
            let count = 0;
            for (const list of handlers.values()) count += list.length;
            return count;
        },
    };
}

function room(roomId, days, shifts = []) {
    const content = {};
    for (const day of days) content[day] = { eventIds: [], shiftIds: [] };
    const shiftsById = {};
    for (const shift of shifts) {
        shiftsById[shift.id] = shift;
        for (const day of days) {
            if (day === '08.06.2026') content[day].shiftIds.push(shift.id);
        }
    }
    return { roomId, roomName: `Raum ${roomId}`, content, shiftsById, eventsById: {} };
}

function shift(overrides = {}) {
    return {
        id: 7,
        startDate: '2026-06-08',
        endDate: '2026-06-08',
        start: '10:00',
        end: '14:00',
        break_minutes: 0,
        eventId: null,
        craftId: 1,
        roomId: 1,
        projectId: 3,
        workers: [],
        ...overrides,
    };
}

const days = ['08.06.2026', '09.06.2026'];

async function setup(options = {}) {
    globalThis.Echo = createFakeEcho();
    const { useShiftCalendarListener } = await import('../../resources/js/Composeables/Listener/useShiftCalendarListener.js');
    const data = { value: [room(1, days, [shift()]), room(2, days)] };
    const listener = useShiftCalendarListener(data, options);
    listener.init();
    return { data, listener, echo: globalThis.Echo };
}

test('room change moves the shift instead of leaving a ghost in the old room', async () => {
    const ctx = await setup();

    ctx.echo.emit('shift-plan.room.2', '.shift-created', { shift: shift({ roomId: 2 }), roomId: 2, previousRoomId: 1 });

    const [oldRoom, newRoom] = ctx.data.value;
    assert.equal(oldRoom.shiftsById[7], undefined);
    assert.deepEqual(oldRoom.content['08.06.2026'].shiftIds, []);
    assert.equal(newRoom.shiftsById[7].roomId, 2);
    assert.equal(newRoom.shiftsById[7].projectId, 3);
    assert.deepEqual(newRoom.content['08.06.2026'].shiftIds, [7]);
    assert.ok(oldRoom.__v > 0, 'old room cache key must be bumped');
});

test('broadcast on the old room channel clears the shift even if the new room is not loaded', async () => {
    const ctx = await setup();

    ctx.echo.emit('shift-plan.room.1', '.shift-created', { shift: shift({ roomId: 99 }), roomId: 99, previousRoomId: 1 });

    const [oldRoom] = ctx.data.value;
    assert.equal(oldRoom.shiftsById[7], undefined);
    assert.deepEqual(oldRoom.content['08.06.2026'].shiftIds, []);
});

test('date change within the same room removes the old day', async () => {
    const ctx = await setup();

    ctx.echo.emit('shift-plan.room.1', '.shift-created', {
        shift: shift({ startDate: '2026-06-09', endDate: '2026-06-09' }),
        roomId: 1,
    });

    const [sameRoom] = ctx.data.value;
    assert.deepEqual(sameRoom.content['08.06.2026'].shiftIds, []);
    assert.deepEqual(sameRoom.content['09.06.2026'].shiftIds, [7]);
});

test('project filter drops shifts that moved to another project', async () => {
    const ctx = await setup({ projectFilterId: () => 3 });

    ctx.echo.emit('shift-plan.room.1', '.shift-created', { shift: shift({ projectId: 4 }), roomId: 1 });

    const [sameRoom] = ctx.data.value;
    assert.equal(sameRoom.shiftsById[7], undefined);
    assert.deepEqual(sameRoom.content['08.06.2026'].shiftIds, []);
});

test('applyShiftUpdate applies the save response and reloads affected worker rows', async () => {
    const reloaded = [];
    const ctx = await setup({ onWorkerNeedReload: (id, type) => reloaded.push(`${type}:${id}`) });
    ctx.data.value[0].shiftsById[7].workers = [{ id: 5, type: 'user' }];

    // Gewerkwechsel: Server entfernt alle Personen — die bisherige Person muss nachgeladen werden
    ctx.listener.applyShiftUpdate({ shift: shift({ roomId: 2, craftId: 2, workers: [] }), roomId: 2 });

    assert.equal(ctx.data.value[1].shiftsById[7].craftId, 2);
    assert.deepEqual(reloaded, ['user:5']);
});

test('dispose removes every handler registered by the instance', async () => {
    const ctx = await setup();
    assert.ok(ctx.echo.handlerCount() > 0);

    ctx.listener.dispose();

    assert.equal(ctx.echo.handlerCount(), 0);
});

// Der Kalender lädt Monate nach: Räume, die erst später dazukommen, brauchen ihre Kanäle, sonst bleiben
// verschobene Termine dort bis zum Neuladen am alten Platz stehen
test('init can run again and subscribes only rooms that were added since', async () => {
    const ctx = await setup();
    const before = ctx.echo.handlerCount();

    ctx.listener.init();
    assert.equal(ctx.echo.handlerCount(), before);

    ctx.data.value.push(room(3, days));
    ctx.listener.init();
    assert.ok(ctx.echo.handlerCount() > before);

    const moved = { id: 50, roomId: 3, start: '2026-06-08 10:00', end: '2026-06-08 12:00', daysOfEvent: ['08.06.2026'] };
    ctx.echo.emit('event.room.3', '.event.created', { event: moved });
    assert.deepEqual(ctx.data.value[2].content['08.06.2026'].eventIds, [50]);
});

// Planungskalender ohne „Feste Termine anzeigen“ bzw. Kalender ohne „Geplante Termine anzeigen“: ein live
// gesendeter Termin, der nicht in die Ansicht gehört, wird nicht eingefügt und eine vorhandene Kachel entfernt
test('acceptEvent keeps events out of views they do not belong to', async () => {
    const plannedOnly = (evt) => !!evt.isPlanning;
    const ctx = await setup({ acceptEvent: plannedOnly });
    const plannedEvent = { id: 21, roomId: 1, start: '2026-06-08 10:00', end: '2026-06-08 12:00', isPlanning: true };

    ctx.echo.emit('event.room.1', '.event.created', { event: plannedEvent });
    assert.deepEqual(ctx.data.value[0].content['08.06.2026'].eventIds, [21]);

    // Prüfung genehmigt → fester Termin: verschwindet aus dem Planungskalender
    ctx.echo.emit('event.room.1', '.event.updated', { event: { ...plannedEvent, isPlanning: false } });
    assert.deepEqual(ctx.data.value[0].content['08.06.2026'].eventIds, []);
    assert.equal(ctx.data.value[0].eventsById[21], undefined);

    ctx.echo.emit('event.room.1', '.event.created', { event: { ...plannedEvent, id: 22, isPlanning: false } });
    assert.deepEqual(ctx.data.value[0].content['08.06.2026'].eventIds, []);
});

// Geplante Termine: vollständig nur auf event.planning.room.*, auf event.room.* nur als Hinweis ohne Inhalt
test('redacted planned events are removed without planning channel and wait for it otherwise', async () => {
    const plannedEvent = { id: 31, roomId: 1, start: '2026-06-08 10:00', end: '2026-06-08 12:00', isPlanning: true };
    const redacted = { event: { id: 31, roomId: 1, isPlanning: true, redacted: true } };

    const withoutRight = await setup();
    withoutRight.echo.emit('event.room.1', '.event.created', { event: { ...plannedEvent, isPlanning: false } });
    withoutRight.echo.emit('event.room.1', '.event.updated', redacted);
    assert.deepEqual(withoutRight.data.value[0].content['08.06.2026'].eventIds, []);

    const withRight = await setup({ subscribePlanningChannels: true });
    withRight.echo.emit('event.room.1', '.event.updated', redacted);
    withRight.echo.emit('event.planning.room.1', '.event.updated', { event: plannedEvent });
    assert.deepEqual(withRight.data.value[0].content['08.06.2026'].eventIds, [31]);
    // Hinweis nach dem vollständigen Termin entfernt die Kachel nicht
    withRight.echo.emit('event.room.1', '.event.updated', redacted);
    assert.deepEqual(withRight.data.value[0].content['08.06.2026'].eventIds, [31]);
});
