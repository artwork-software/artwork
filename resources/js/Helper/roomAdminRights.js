/**
 * Raumadmin-Prüfung im Frontend. Räume kommen je nach Seite mit `admins` als ID-Liste (RoomDTO) oder als
 * User-Objekte – beides zählt. Reines JS-Modul (tests/Frontend/roomAdminRights.test.js).
 */

/**
 * @param {{admins?: Array<number|{id?: number}|null>|null}|null|undefined} room
 * @returns {number[]}
 */
export function roomAdminIds(room) {
    return (room?.admins ?? [])
        .map((admin) => Number(admin?.id ?? admin))
        .filter((id) => Number.isFinite(id));
}

/**
 * @param {Array<object>|Record<string, object>|null|undefined} rooms Liste oder nach ID geschlüsseltes Objekt
 * @param {number|null|undefined} roomId
 * @returns {object|null}
 */
export function findRoom(rooms, roomId) {
    if (roomId === null || roomId === undefined) {
        return null;
    }
    const list = Array.isArray(rooms) ? rooms : Object.values(rooms ?? {});

    return list.find((candidate) => Number(candidate?.id) === Number(roomId)) ?? null;
}

/**
 * @param {Array<object>|Record<string, object>|null|undefined} rooms
 * @param {number|null|undefined} roomId
 * @param {number|null|undefined} userId
 * @returns {boolean}
 */
export function isRoomAdminOf(rooms, roomId, userId) {
    if (userId === null || userId === undefined) {
        return false;
    }

    return roomAdminIds(findRoom(rooms, roomId)).includes(Number(userId));
}

/**
 * Darf die Person Raumanfragen in diesem Raum zusagen/absagen? Spiegel von EventPolicy::answerRoomRequest:
 * Admins und "create events without request" überall, sonst Raumadmins (inkl. Team). Ohne Raumadmins
 * antwortet die Person, die den Raum angelegt hat (`user_id`); liefert die Seite sie nicht mit, entscheidet
 * der Server.
 *
 * @param {{rooms: Array<object>|Record<string, object>|null|undefined, roomId: number|null|undefined,
 *          userId: number|null|undefined, isAdmin: boolean, canBookWithoutRequest: boolean}} context
 * @returns {boolean}
 */
export function mayAnswerRoomRequestIn({rooms, roomId, userId, isAdmin, canBookWithoutRequest}) {
    if (isAdmin || canBookWithoutRequest) {
        return true;
    }

    const room = findRoom(rooms, roomId);
    if (roomAdminIds(room).length > 0) {
        return isRoomAdminOf(rooms, roomId, userId);
    }
    if (room && room.user_id !== undefined) {
        return userId !== null && userId !== undefined && Number(room.user_id) === Number(userId);
    }

    return true;
}

/**
 * Darf die Person überhaupt einen Termin anlegen? Spiegel von EventPolicy::create: eines der Kalenderrechte
 * oder eine Rolle im gewählten Raum (Raumadmin, anfrageberechtigt). "Kann von jedem fest gebucht werden" gibt
 * KEIN Anlegerecht, es entscheidet nur, ob wer anlegen darf, fest bucht statt anzufragen (EventPolicy::book).
 *
 * @param {{room: object|null|undefined, userId: number|null|undefined, isAdmin: boolean,
 *          canRequestRooms: boolean, canBookWithoutRequest: boolean, canEditPlanning: boolean,
 *          canPlanFixed: boolean}} context
 * @returns {boolean}
 */
export function mayCreateEventIn({
    room,
    userId,
    isAdmin,
    canRequestRooms,
    canBookWithoutRequest,
    canEditPlanning,
    canPlanFixed,
}) {
    if (isAdmin || canRequestRooms || canBookWithoutRequest || canEditPlanning || canPlanFixed) {
        return true;
    }
    if (!room || userId === null || userId === undefined) {
        return false;
    }

    return roomAdminIds(room).includes(Number(userId))
        || (room.requestable_by ?? []).map(Number).includes(Number(userId));
}

/**
 * Wie legen Mehrfach-Aktionen des Kalenders (Anlegen in Zellen, Duplizieren) Termine in diesem Raum an?
 * Spiegel von EventController::authorizeBulkEventCreationOrRoomRequest: 'direct' = fest gebucht,
 * 'request' = als Raumanfrage (wie im Termin-Dialog), 'none' = nicht erlaubt (Server antwortet 403).
 *
 * "Kann von jedem fest gebucht werden" bucht nur fest, wer überhaupt anlegen darf (mayCreateEventIn).
 *
 * @param {{room: object|null|undefined, userId: number|null|undefined, isAdmin: boolean, isPlanning: boolean,
 *          directBookingOnly: boolean, canBookWithoutRequest: boolean, canEditPlanning: boolean,
 *          canRequestRooms: boolean, canPlanFixed?: boolean}} context
 * @returns {'direct'|'request'|'none'}
 */
export function bulkBookingModeIn({
    room,
    userId,
    isAdmin,
    isPlanning,
    directBookingOnly,
    canBookWithoutRequest,
    canEditPlanning,
    canRequestRooms,
    canPlanFixed = false,
}) {
    if (isAdmin) {
        return 'direct';
    }
    if (isPlanning) {
        return canEditPlanning ? 'direct' : 'none';
    }

    const isRoomAdmin = userId !== null && userId !== undefined && roomAdminIds(room).includes(Number(userId));
    const mayCreate = mayCreateEventIn({
        room, userId, isAdmin, canRequestRooms, canBookWithoutRequest, canEditPlanning, canPlanFixed,
    });
    if (!mayCreate) {
        return 'none';
    }
    if (canBookWithoutRequest || (directBookingOnly && canRequestRooms) || room?.everyone_can_book || isRoomAdmin) {
        return 'direct';
    }
    if (directBookingOnly) {
        return 'none';
    }

    const isRequestableByUser = (room?.requestable_by ?? []).map(Number).includes(Number(userId));

    return canRequestRooms || isRequestableByUser ? 'request' : 'none';
}

/**
 * In welchen Räumen darf die Person Termine anlegen (Plus-Knopf in der Zelle)? `null` heißt: in allen, weil ein
 * Kalenderrecht (mayCreateEventIn) raumunabhängig gilt. Sonst nur Räume mit eigener Rolle (Raumadmin,
 * anfrageberechtigt).
 *
 * @param {{rooms: Array<object>|Record<string, object>|null|undefined, userId: number|null|undefined,
 *          isAdmin: boolean, canRequestRooms: boolean, canBookWithoutRequest: boolean, canEditPlanning: boolean,
 *          canPlanFixed: boolean}} context
 * @returns {Set<number>|null}
 */
export function creatableRoomIdsIn({rooms, ...rights}) {
    if (mayCreateEventIn({room: null, ...rights})) {
        return null;
    }
    const list = Array.isArray(rooms) ? rooms : Object.values(rooms ?? {});

    return new Set(list
        .filter((room) => mayCreateEventIn({room, ...rights}))
        .map((room) => Number(room.id)));
}

/**
 * Darf die Person im Kalender überhaupt Termine anlegen (Knopf "Termin hinzufügen")?
 *
 * @param {Set<number>|null} creatableRoomIds Ergebnis von creatableRoomIdsIn
 * @returns {boolean}
 */
export function mayCreateAnyEvent(creatableRoomIds) {
    return creatableRoomIds === null || creatableRoomIds.size > 0;
}

/**
 * Lohnt der Multi-Edit? Er legt in Zellen an, dupliziert, verschiebt, bearbeitet und löscht Termine. Ohne
 * Anlegerecht bleibt nur das Bearbeiten über ein Projekt-Schreibrecht ("write projects"); wer beides nicht hat,
 * kann keine der Aktionen ausführen.
 *
 * @param {{creatableRoomIds: Set<number>|null, canWriteProjects: boolean}} context
 * @returns {boolean}
 */
export function mayUseCalendarMultiEdit({creatableRoomIds, canWriteProjects}) {
    return mayCreateAnyEvent(creatableRoomIds) || canWriteProjects;
}
