import { computed, unref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { can, is } from 'laravel-permission-to-vuejs';
import { creatableRoomIdsIn, mayCreateAnyEvent, mayUseCalendarMultiEdit } from '@/Helper/roomAdminRights.js';

/**
 * Anlegerechte im Kalender (Spiegel von EventPolicy::create): steuert den Knopf "Termin hinzufügen", das Plus in
 * den Zellen und den Multi-Edit. Wer weder anfragen noch buchen darf, sieht diese Bedienelemente nicht.
 *
 * @param {import('vue').Ref<Array<object>|Record<string, object>|null>|Array<object>|Record<string, object>|null} rooms
 */
export function useEventCreationRights(rooms) {
    const page = usePage();

    const creatableRoomIds = computed(() => creatableRoomIdsIn({
        rooms: unref(rooms),
        userId: page.props.auth?.user?.id,
        isAdmin: is('artwork admin'),
        canRequestRooms: can('request room occupancy'),
        canBookWithoutRequest: can('create events without request'),
        canEditPlanning: can('can edit planning calendar'),
        canPlanFixed: can('can plan fixed in planning calendar'),
    }));

    const canCreateEvents = computed(() => mayCreateAnyEvent(creatableRoomIds.value));

    const canUseMultiEdit = computed(() => mayUseCalendarMultiEdit({
        creatableRoomIds: creatableRoomIds.value,
        canWriteProjects: is('artwork admin') || can('write projects'),
    }));

    const canCreateEventInRoom = (roomId) => creatableRoomIds.value === null
        || creatableRoomIds.value.has(Number(roomId));

    return { creatableRoomIds, canCreateEvents, canUseMultiEdit, canCreateEventInRoom };
}
