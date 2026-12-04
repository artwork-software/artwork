import assert from 'node:assert/strict';
import test from 'node:test';
import { bulkBookingModeIn, creatableRoomIdsIn, findRoom, isRoomAdminOf, mayAnswerRoomRequestIn, mayCreateAnyEvent, mayCreateEventIn, mayUseCalendarMultiEdit, roomAdminIds } from '../../resources/js/Helper/roomAdminRights.js';

test('room admins count as id list and as user objects', () => {
    assert.deepEqual(roomAdminIds({ admins: [3, 5] }), [3, 5]);
    assert.deepEqual(roomAdminIds({ admins: [{ id: 3 }, { id: '5' }] }), [3, 5]);
    assert.deepEqual(roomAdminIds({ admins: null }), []);
    assert.deepEqual(roomAdminIds(null), []);
});

test('isRoomAdminOf finds the room in lists and keyed objects', () => {
    const rooms = [{ id: 1, admins: [7] }, { id: 2, admins: [{ id: 8 }] }];

    assert.equal(isRoomAdminOf(rooms, 1, 7), true);
    assert.equal(isRoomAdminOf(rooms, 2, 8), true);
    assert.equal(isRoomAdminOf(rooms, 1, 8), false);
    assert.equal(isRoomAdminOf({ 1: { id: 1, admins: [7] } }, 1, 7), true);
    assert.equal(isRoomAdminOf(rooms, 99, 7), false);
    assert.equal(isRoomAdminOf(rooms, 1, undefined), false);
    assert.equal(findRoom(rooms, undefined), null);
});

test('mayAnswerRoomRequestIn mirrors EventPolicy::answerRoomRequest', () => {
    const rooms = [{ id: 1, admins: [7] }, { id: 2, admins: [] }];
    const base = { rooms, userId: 8, isAdmin: false, canBookWithoutRequest: false };

    assert.equal(mayAnswerRoomRequestIn({ ...base, roomId: 1 }), false);
    assert.equal(mayAnswerRoomRequestIn({ ...base, roomId: 1, userId: 7 }), true);
    assert.equal(mayAnswerRoomRequestIn({ ...base, roomId: 1, canBookWithoutRequest: true }), true);
    assert.equal(mayAnswerRoomRequestIn({ ...base, roomId: 1, isAdmin: true }), true);
    assert.equal(mayAnswerRoomRequestIn({ ...base, roomId: 2 }), true);
});

test('bulkBookingModeIn mirrors the multi-edit booking check (direct, room request, none)', () => {
    const closedRoom = { id: 1, admins: [7], everyone_can_book: false, requestable_by: [9] };
    const base = {
        room: closedRoom,
        userId: 8,
        isAdmin: false,
        isPlanning: false,
        directBookingOnly: false,
        canBookWithoutRequest: false,
        canEditPlanning: false,
        canRequestRooms: false,
    };

    assert.equal(bulkBookingModeIn(base), 'none');
    assert.equal(bulkBookingModeIn({ ...base, canRequestRooms: true }), 'request');
    assert.equal(bulkBookingModeIn({ ...base, userId: 9 }), 'request');
    assert.equal(bulkBookingModeIn({ ...base, userId: 7 }), 'direct');
    assert.equal(bulkBookingModeIn({ ...base, canBookWithoutRequest: true }), 'direct');
    assert.equal(bulkBookingModeIn({ ...base, isAdmin: true }), 'direct');
    // "Kann von jedem fest gebucht werden" gibt kein Anlegerecht: ohne Recht keine Anlage, mit Anfragerecht fest
    assert.equal(bulkBookingModeIn({ ...base, room: { ...closedRoom, everyone_can_book: true } }), 'none');
    assert.equal(bulkBookingModeIn({ ...base, canRequestRooms: true, room: { ...closedRoom, everyone_can_book: true } }), 'direct');
    assert.equal(bulkBookingModeIn({ ...base, userId: 9, room: { ...closedRoom, everyone_can_book: true } }), 'direct');

    // "Termine immer direkt buchbar": Anfragerecht bucht direkt, sonst gibt es keine Anfrage
    assert.equal(bulkBookingModeIn({ ...base, directBookingOnly: true, canRequestRooms: true }), 'direct');
    assert.equal(bulkBookingModeIn({ ...base, directBookingOnly: true, userId: 9 }), 'none');

    // Geplante Termine kennen keine Raumanfrage
    assert.equal(bulkBookingModeIn({ ...base, isPlanning: true, canRequestRooms: true }), 'none');
    assert.equal(bulkBookingModeIn({ ...base, isPlanning: true, canEditPlanning: true }), 'direct');
});

test('mayCreateEventIn mirrors EventPolicy::create: "bookable by anyone" alone is no right to create', () => {
    const openRoom = { id: 1, admins: [7], everyone_can_book: true, requestable_by: [9] };
    const base = {
        room: openRoom,
        userId: 8,
        isAdmin: false,
        canRequestRooms: false,
        canBookWithoutRequest: false,
        canEditPlanning: false,
        canPlanFixed: false,
    };

    assert.equal(mayCreateEventIn(base), false);
    assert.equal(mayCreateEventIn({ ...base, room: null }), false);
    assert.equal(mayCreateEventIn({ ...base, userId: 7 }), true);
    assert.equal(mayCreateEventIn({ ...base, userId: 9 }), true);
    assert.equal(mayCreateEventIn({ ...base, isAdmin: true }), true);
    assert.equal(mayCreateEventIn({ ...base, canRequestRooms: true }), true);
    assert.equal(mayCreateEventIn({ ...base, canBookWithoutRequest: true }), true);
    assert.equal(mayCreateEventIn({ ...base, canEditPlanning: true }), true);
    assert.equal(mayCreateEventIn({ ...base, canPlanFixed: true, room: null }), true);
});

test('mayAnswerRoomRequestIn: without room admins the room creator answers when the page ships user_id', () => {
    const rooms = [{ id: 3, admins: [], user_id: 8 }];
    const base = { rooms, roomId: 3, isAdmin: false, canBookWithoutRequest: false };

    assert.equal(mayAnswerRoomRequestIn({ ...base, userId: 8 }), true);
    assert.equal(mayAnswerRoomRequestIn({ ...base, userId: 9 }), false);
    assert.equal(mayAnswerRoomRequestIn({ ...base, userId: 9, canBookWithoutRequest: true }), true);
});

const noCalendarRights = {
    isAdmin: false,
    canRequestRooms: false,
    canBookWithoutRequest: false,
    canEditPlanning: false,
    canPlanFixed: false,
};

test('read-only accounts may create events nowhere and get no multi-edit', () => {
    const rooms = [{ id: 1, admins: [2], requestable_by: [3] }];
    const creatable = creatableRoomIdsIn({ rooms, userId: 9, ...noCalendarRights });

    assert.deepEqual([...creatable], []);
    assert.equal(mayCreateAnyEvent(creatable), false);
    assert.equal(mayUseCalendarMultiEdit({ creatableRoomIds: creatable, canWriteProjects: false }), false);
});

test('calendar rights allow creating in every room', () => {
    for (const right of ['isAdmin', 'canRequestRooms', 'canBookWithoutRequest', 'canEditPlanning', 'canPlanFixed']) {
        const creatable = creatableRoomIdsIn({ rooms: [{ id: 1 }], userId: 9, ...noCalendarRights, [right]: true });

        assert.equal(creatable, null, right);
        assert.equal(mayCreateAnyEvent(creatable), true, right);
    }
});

test('room roles allow creating only in those rooms', () => {
    const rooms = { 1: { id: 1, admins: [{ id: 9 }] }, 2: { id: 2, requestable_by: ['9'] }, 3: { id: 3, admins: [4] } };
    const creatable = creatableRoomIdsIn({ rooms, userId: 9, ...noCalendarRights });

    assert.deepEqual([...creatable].sort(), [1, 2]);
    assert.equal(mayCreateAnyEvent(creatable), true);
    assert.equal(mayUseCalendarMultiEdit({ creatableRoomIds: creatable, canWriteProjects: false }), true);
});

test('project write rights keep the multi-edit for editing without create rights', () => {
    assert.equal(mayUseCalendarMultiEdit({ creatableRoomIds: new Set(), canWriteProjects: true }), true);
});
