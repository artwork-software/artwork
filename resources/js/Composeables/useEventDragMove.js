import { ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { usePermission } from '@/Composeables/Permission.js'
import { useTranslation } from '@/Composeables/Translation.js'
import { ticketingMoveHeaders } from '@/Composeables/useTicketingMove.js'
import { findRoom, isRoomAdminOf } from '@/Helper/roomAdminRights.js'
import {
    DRAG_THRESHOLD_PX,
    clockMinutes,
    dayOf,
    formatClock,
    formatStart,
    shiftDay,
    dayDistance,
} from '@/Helper/dailyViewDrag.js'

/* Termine per Drag & Drop verschieben: gemeinsame Rechteprüfung und Speicherweg für Tagesansicht und
   Kalender-Raster. Die Meldung und die Vorschau des Rasters liegen in Modul-Refs und werden einmal in
   EventDragOverlay gezeichnet, damit das Ziehen keine Kalenderzeile neu rendert. */

/** { text, error } oder null */
export const eventDragMessage = ref(null)
/** Vorschau beim Ziehen im Raster: { x, y, title, target: string|null } oder null */
export const gridDragGhost = ref(null)

let messageTimer = null
const showMessage = (text, error = false) => {
    clearTimeout(messageTimer)
    eventDragMessage.value = { text, error }
    messageTimer = setTimeout(() => { eventDragMessage.value = null }, error ? 6000 : 3500)
}

const DROP_TARGET_CLASS = 'event-drop-target'

/**
 * @param {() => (Array<object>|Record<string, object>)} rooms Räume der Seite (für Raumadmin-Prüfung und Namen)
 */
export function useEventDragMove(rooms) {
    const page = usePage()
    const { can, hasAdminRole } = usePermission(page.props)
    const $t = useTranslation()

    // Wer das Ziehen angeboten bekommt. Der Server prüft die Rechte abschließend.
    const mayMoveEvent = (event) => {
        if (!event || event.isShift) return false
        const userId = page.props.auth?.user?.id

        return hasAdminRole()
            || can('create events without request')
            || can('can edit name, type and time of events')
            || (event.isPlanning && can('can edit planning calendar'))
            || event.created_by?.id === userId
            || isRoomAdminOf(rooms(), event.roomId ?? event.room_id, userId)
            // Schreibrecht im Projekt des Termins: das Team kennt die Oberfläche, das Schreibrecht prüft der Server
            || (!!event.project && (can('write projects') || (event.project.userIds ?? []).includes(userId)))
    }

    /** Speichert die neue Lage. start: "Y-m-d H:i" */
    const moveEvent = async (event, { start, roomId }) => {
        const headers = await ticketingMoveHeaders([event.id])
        if (headers === null) return false

        try {
            const { data } = await axios.patch(route('events.daily-view.move', event.id), {
                start,
                room_id: roomId,
            }, { headers })
            if (data.became_room_request) {
                showMessage($t('The event was moved and is now a room request.'))
            }
            return true
        } catch (error) {
            const errors = error?.response?.data?.errors
            showMessage(
                error?.response?.status === 403
                    ? $t('You are not allowed to move this event there.')
                    : (errors
                        ? Object.values(errors).flat()[0]
                        : (error?.response?.data?.message ?? $t('The event could not be moved.'))),
                true
            )
            return false
        }
    }

    // ----- Kalender-Raster: Termin in eine andere Zelle (Tag × Raum) ziehen, die Uhrzeit bleibt -----
    let drag = null
    let highlighted = null

    const highlight = (cell) => {
        if (highlighted === cell) return
        highlighted?.classList.remove(DROP_TARGET_CLASS)
        highlighted = cell
        highlighted?.classList.add(DROP_TARGET_CLASS)
    }

    const cellAt = (x, y) => document.elementsFromPoint(x, y)
        .map((element) => element.closest?.('section[data-dnd-day][data-room-id]'))
        .find(Boolean) ?? null

    const targetOf = (cell) => {
        if (!cell) return null
        const roomId = Number(cell.dataset.roomId)
        // Mehrtägige Termine wandern um so viele Tage, wie die gegriffene Kachel verschoben wird
        const startDay = shiftDay(dayOf(drag.event.start), dayDistance(drag.cellDay, cell.dataset.dndDay))

        return { roomId, startDay, cellDay: cell.dataset.dndDay }
    }

    const targetLabel = (target) => {
        const [year, month, dayOfMonth] = target.cellDay.split('-')
        const roomName = findRoom(rooms(), target.roomId)?.name
        return [roomName, `${dayOfMonth}.${month}.${year}`].filter(Boolean).join(' · ')
    }

    const onMove = (pointerEvent) => {
        if (!drag) return
        if (!drag.active) {
            if (Math.hypot(pointerEvent.clientX - drag.startX, pointerEvent.clientY - drag.startY) < DRAG_THRESHOLD_PX) return
            drag.active = true
            document.body.style.userSelect = 'none'
            window.getSelection?.()?.removeAllRanges()
            document.body.style.cursor = 'grabbing'
        }
        pointerEvent.preventDefault()
        const cell = cellAt(pointerEvent.clientX, pointerEvent.clientY)
        highlight(cell)
        const target = targetOf(cell)
        gridDragGhost.value = {
            x: pointerEvent.clientX,
            y: pointerEvent.clientY,
            title: drag.title,
            target: target ? targetLabel(target) : null,
        }
        drag.target = target
    }

    const stop = () => {
        window.removeEventListener('pointermove', onMove)
        window.removeEventListener('pointerup', onEnd)
        window.removeEventListener('pointercancel', stop)
        window.removeEventListener('keydown', onKey)
        document.body.style.userSelect = ''
        document.body.style.cursor = ''
        highlight(null)
        gridDragGhost.value = null
        drag = null
    }

    const onKey = (keyEvent) => {
        if (keyEvent.key === 'Escape') stop()
    }

    const onEnd = async () => {
        const finished = drag
        stop()
        if (!finished?.active) return
        swallowNextClick()

        const { event, target } = finished
        if (!target) return
        const sameRoom = Number(event.roomId ?? event.room_id) === target.roomId
        if (sameRoom && target.startDay === dayOf(event.start)) return

        await moveEvent(event, {
            start: formatStart(target.startDay, clockMinutes(event.start)),
            roomId: target.roomId,
        })
    }

    /**
     * @param {object} event Termin
     * @param {string} cellDay Tag ("Y-m-d") der Zeile, in der die Kachel gegriffen wurde
     */
    const startGridDrag = (event, cellDay, pointerEvent) => {
        if (pointerEvent.button !== 0 || !mayMoveEvent(event)) return
        if (pointerEvent.target.closest?.(INTERACTIVE_SELECTOR)) return

        drag = {
            event,
            cellDay,
            title: [event.allDay ? null : formatClock(clockMinutes(event.start)), event.eventName ?? event.project?.name ?? event.eventType?.name]
                .filter(Boolean).join(' '),
            active: false,
            startX: pointerEvent.clientX,
            startY: pointerEvent.clientY,
            target: null,
        }
        window.addEventListener('pointermove', onMove, { passive: false })
        window.addEventListener('pointerup', onEnd)
        window.addEventListener('pointercancel', stop)
        window.addEventListener('keydown', onKey)
    }

    return { mayMoveEvent, moveEvent, startGridDrag, stopGridDrag: stop }
}

/** Bedienelemente in einer Kachel bleiben klickbar und starten kein Ziehen. */
export const INTERACTIVE_SELECTOR = 'button, a, input, textarea, select, [role="menu"], [role="menuitem"]'

/** Der Klick direkt nach dem Loslassen gehört zum Ziehen und öffnet nichts. */
export function swallowNextClick() {
    const swallow = (clickEvent) => {
        clickEvent.stopPropagation()
        clickEvent.preventDefault()
    }
    window.addEventListener('click', swallow, { capture: true, once: true })
    setTimeout(() => window.removeEventListener('click', swallow, { capture: true }), 0)
}
