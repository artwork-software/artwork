<template>
    <div class="w-max -ml-3">
        <div class="flex items-center sticky gap-0.5 h-16 bg-surface-inverse z-40 top-[71px] rounded-lg">
            <div :style="{minWidth: zoom_factor === 0.2 ? '50px' : zoom_factor * 90 + 'px'}"></div>
            <div v-for="room in calendarData" :key="room.roomId ?? room.id" :style="roomWidthStyle(room)" class="flex items-center h-full truncate">
                <SingleRoomInHeader :room="room" is-light />
            </div>
        </div>
        <div v-for="day in days">
            <div class="flex items-center sticky gap-0.5 h-16 bg-surface-sunken z-30 first-line:divide-none top-34 rounded-r-lg">
                <div class="flex text-xs/[15px] text-text items-center px-8 mt-1.5" :style="{marginLeft: zoom_factor === 0.2 ? '50px' : zoom_factor * 90 + 'px'}">
                    {{ daysWithoutEventsToDisplayHiddenHours.includes(day.fullDay)
                    ? $t('Hours between {start} - {end} are hidden', {
                        start: usePage().props.calendarHours[0],
                        end: usePage().props.calendarHours[usePage().props.calendarHours.length - 1]
                    })
                    : '' }}
                </div>
                <div class="flex items-center h-full truncate">
                    <div class="flex text-sm/5 font-semibold text-text items-center mt-1.5">
                        {{ day.dayString}}, {{ day.fullDay}}
                    </div>
                    <HolidayToolTip v-if="day?.holidays?.length > 0" class="mt-2">
                        <div class="space-y-1 divide-dashed divide-border-strong divide-y">
                            <div v-for="holiday in day.holidays" class="pt-1">
                                <div :style="{ color: holiday.color}">
                                    <div>{{ holiday.name }}</div>
                                    <div v-if="holiday.subdivisions.length > 0">
                                        {{ holiday.subdivisions.map((person) => person).join(', ') }}
                                    </div>
                                    <div v-else>
                                        {{ $t('Germany-wide') }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </HolidayToolTip>
                    <!-- Tagesbemerkung als Chip im Tageskopf (Tagesansicht hat keine eigene Spalte) -->
                    <div
                        v-if="dayRemarksColumnVisible && (remarkForDay(day)?.text || dayRemarksCanEdit)"
                        class="ml-4 flex items-center max-w-md mt-1.5"
                        :class="dayRemarksCanEdit ? 'cursor-pointer' : ''"
                        @click="dayRemarksCanEdit ? openDayRemarkModal(day) : null"
                        @mouseenter="dayRemarkTooltip = { day, anchor: $event.currentTarget }"
                        @mouseleave="dayRemarkTooltip = null"
                    >
                        <span
                            class="text-xs bg-warning-surface border border-warning-border text-text rounded-lg px-2 py-1 truncate"
                            :class="{ 'text-text-subtle italic': !remarkForDay(day)?.text }"
                        >
                            {{ remarkForDay(day)?.text || $t('Add remark') }}
                        </span>
                    </div>
                </div>
                <div class="ml-10 flex items-center h-full truncate">
                    <div class="flex items-center h-full gap-x-2" v-if="(usePage().props.daily_view_calendar_settings ?? usePage().props.auth.user.calendar_settings)?.display_project_groups" v-for="group in getAllProjectGroupsInAllRoomsAndEventsByDay(day)" :key="group.id">
                        <Link :disabled="checkIfUserIsAdminOrInGroup(group)" :href="route('projects.tab', { project: group.id, projectTab: firstProjectTabId })" class=" text-xs font-bold px-2 py-1 rounded-lg mb-0.5 flex items-center gap-x-1 border" :style="{ backgroundColor: group.color + '22' ?? '#ccc', color: group.color, borderColor: group.color }">
                            <component :is="group.icon" class="size-4" aria-hidden="true"/>
                            <span>{{ group.name }}</span>
                        </Link>
                    </div>
                </div>
            </div>
            <template v-for="(hour, hourIndex) in day.hoursOfDay" :key="hourIndex">
                <div v-if="shouldShowHour(hour, calendarData, day)" class="border-b border-border border-dashed" :style="{ position: 'relative', zIndex: 25 - hourIndex }">
                    <div class="w-fit events-by-days-container rounded-lg" ref="calendarToCalculate">
                        <div :key="day.fullDay"
                             :style="{ height: zoom_factor * 115 + 'px' }"
                             class="flex gap-0.5 day-container"
                             :data-day="day.fullDay"
                             :data-day-to-jump="day.withoutFormat">

                            <SingleDayInCalendar :hour="hour" />

                            <div v-for="room in calendarData" :key="room.id" class="">
                                <div :style="{
                                    ...roomWidthStyle(room),
                                    height: zoom_factor * 115 + 'px',
                                    minHeight: zoom_factor * 115 + 'px',
                                    overflow: 'visible',
                                    position: 'relative',
                                    }"
                                     class="group/container"
                                     :id="'scroll_container-' + day.withoutFormat">
                                    <!-- Container für die Events + eigenständigen Schichten -->
                                    <div>
                                        <div v-for="(event, index) in itemsForCell(room, day)" :key="event.id">
                                            <div v-if="event && event.isShift && shouldRenderEvent(event, day, hour)"
                                                 class="rounded-lg z-10"
                                                 :style="getEventStyle(event, day, hour, zoom_factor, itemsForCell(room, day))">
                                                <ShiftInCalendarCell
                                                    :shift="event.shift"
                                                    :day="day.fullDay"
                                                    :is-in-daily-view="true"
                                                    @shift-edited="(_shift, targetDate) => emits('shiftEdited', day, targetDate)"
                                                />
                                            </div>
                                            <div v-else-if="event && shouldRenderEvent(event, day, hour)"
                                                 class="rounded-lg z-10"
                                                 :id="'event_scroll-' + index + '-day-' + day.withoutFormat"
                                                 :style="getEventStyle(event, day, hour, zoom_factor, itemsForCell(room, day))"
                                                 @click="onEventClick(event, $event)">
                                                <SingleEventInCalendar
                                                    :event="event"
                                                    :project="project"
                                                    :rooms="rooms"
                                                    :first-project-shift-tab-id="firstProjectShiftTabId"
                                                    :first_project_tab_id="firstProjectTabId"
                                                    :multi-edit="multiEdit"
                                                    :width="roomWidthPx(room)"
                                                    :is-height-full="true"
                                                    :is-in-daily-view="true"
                                                    :cell-day="day.withoutFormat"
                                                    @edit-event="showEditEventModel"
                                                    @edit-sub-event="openAddSubEventModal"
                                                    @open-add-sub-event-modal="openAddSubEventModal"
                                                    @open-confirm-modal="openDeleteEventModal"
                                                    @show-decline-event-modal="openDeclineEventModal"
                                                    @changed-multi-edit-checkbox="handleMultiEditEventCheckboxChange"
                                                />
                                            </div>
                                        </div>
                                        <!-- Konfliktgruppen: gemeinsamer roter Rahmen über sich überschneidenden Terminen,
                                             gezeichnet in der Stundenzeile, in der die Gruppe beginnt -->
                                        <template v-if="highlightEventConflicts">
                                            <div v-for="frame in conflictFramesForCell(room, day).filter((f) => shouldRenderEvent(f.pseudoEvent, day, hour))"
                                                 :key="frame.key"
                                                 class="event-conflict-frame z-20"
                                                 :title="$t('Event conflict: {0} events overlap in this room', [frame.count])"
                                                 :style="conflictFrameStyle(frame, day, hour)"
                                            />
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <DayRemarkEditModal
            v-if="dayRemarkModalDay"
            :date="dayRemarkModalDay.withoutFormat"
            :display-date="dayRemarkModalDay.fullDay"
            :remark="remarkForDay(dayRemarkModalDay)"
            @close="dayRemarkModalDay = null"
        />

        <DayRemarkHoverTooltip
            v-if="dayRemarkTooltip && !dayRemarkModalDay && remarkForDay(dayRemarkTooltip.day)?.text"
            :key="dayRemarkTooltip.day.withoutFormat"
            :remark="remarkForDay(dayRemarkTooltip.day)"
            :anchor="dayRemarkTooltip.anchor"
        />
    </div>

</template>

<script setup>
import {computed, ref} from "vue";
import {Link, usePage} from "@inertiajs/vue3";
import SingleDayInCalendar from "@/Components/Calendar/Elements/SingleDayInCalendar.vue";
import SingleEventInCalendar from "@/Components/Calendar/Elements/SingleEventInCalendar.vue";
import ShiftInCalendarCell from "@/Components/Calendar/Elements/ShiftInCalendarCell.vue";
import SingleRoomInHeader from "@/Components/Calendar/Elements/SingleRoomInHeader.vue";
import HolidayToolTip from "@/Components/ToolTips/HolidayToolTip.vue";
import {usePermission} from "@/Composeables/Permission.js";
import { getEventDaysInRange, computeEventFormattedDates } from "@/Composeables/calendarDateUtils.js";
import { useCalendarZoom } from "@/Composeables/useCalendarZoom.js";
import { useDayRemarks } from "@/Composeables/useDayRemarks.js";
import { conflictGroups, eventIntervalOnDay } from "@/Components/Calendar/calendarConflicts.js";
import { useEventConflictHighlighting } from "@/Composeables/useEventConflictHighlighting.js";
import DayRemarkEditModal from "@/Components/Calendar/Elements/DayRemarkEditModal.vue";
import DayRemarkHoverTooltip from "@/Components/Calendar/Elements/DayRemarkHoverTooltip.vue";
const { can, canAny, hasAdminRole } = usePermission(usePage().props)


// Reaktiv aus dem zentralen Zoom-Store (Layout-Formeln der Tagesansicht unverändert)
const { zoomFactor: zoom_factor } = useCalendarZoom();

// Tagesbemerkungen im Tageskopf (gleiche Sichtbarkeitslogik wie die Spalte);
// Anzeige liest über remarkForDay() aus dem reaktiven Live-Store — der
// Broadcast-Listener läuft im umgebenden BaseCalendar
const { columnVisible: dayRemarksColumnVisible, canEdit: dayRemarksCanEdit, remarkForDay } = useDayRemarks();
const dayRemarkModalDay = ref(null);
// Hover-Tooltip mit dem vollen Text (Chip zeigt nur eine truncate-Zeile)
const dayRemarkTooltip = ref(null);
const openDayRemarkModal = (day) => {
    dayRemarkTooltip.value = null;
    dayRemarkModalDay.value = day;
};
const props = defineProps({
    rooms: {
        type: Object,
        required: true,
    },
    days: {
        type: Array,
        required: true,
    },
    calendarData: {
        type: Object,
        required: true,
    },
    project: {
        type: Object,
        default: null,
        required: false,
    },
    eventsWithoutRoom: {
        type: Object,
        required: false,
    },
    projectNameUsedForProjectTimePeriod: {
        type: String,
        required: false,
        default: ''
    },
    firstProjectShiftTabId: {
        type: [String, Number],
        required: false,
        default: null
    },
    eventStatuses: {
        type: Object,
        required: false,
        default: null
    },
    multiEdit: {
        type: Boolean,
        required: false,
        default: false
    },
    firstProjectTabId: {
        type: [String, Number],
        required: false,
        default: null
    },
});

const emits = defineEmits([
    'editEvent',
    'editSubEvent',
    'openAddSubEventModal',
    'openConfirmModal',
    'showDeclineEventModal',
    'changedMultiEditCheckbox',
    'shiftEdited'
]);

// Zeit "HH:MM" aus "HH:MM", "HH:MM:SS" oder ISO-Datetime extrahieren
const extractTime = (val) => {
    const str = String(val ?? '');
    const match = str.match(/(\d{2}:\d{2})/);
    return match ? match[1] : '00:00';
};

// Eigenständige Schicht → Pseudo-Event, damit Positionierung (shouldRenderEvent /
// getEventStyle / Spalten-Layout) gemeinsam mit den Terminen funktioniert.
const shiftToPseudoEvent = (shift) => {
    const startTime = extractTime(shift.start);
    const endTime = extractTime(shift.end);
    return {
        id: 'shift-' + shift.id,
        isShift: true,
        shift,
        allDay: false,
        start: `${shift.startDate} ${startTime}`,
        end: `${shift.endDate} ${endTime}`,
        startHour: parseInt(startTime.split(':')[0], 10) || 0,
        minutesFormStartHourToStart: parseInt(startTime.split(':')[1], 10) || 0,
        formattedDates: { startTime, endTime },
    };
};

// Termine + eigenständige Schichten einer Raum-Tag-Zelle
const itemsForCell = (room, day) => {
    const events = room.content[day.fullDay]?.events || [];
    const shifts = (room.content[day.fullDay]?.shifts || []).map(shiftToPseudoEvent);
    return shifts.length === 0 ? events : [...events, ...shifts];
};

// Mindestbreite pro Termin/Schicht in der Tagesansicht: bei vielen parallelen Einträgen
// wird die Raumspalte breiter statt die Karten schmaler — horizontal wird dann gescrollt.
const MIN_ITEM_WIDTH_FACTOR = 160;

const roomWidthById = computed(() => {
    const widths = {};
    const baseWidth = zoom_factor.value * 212;
    const minItemWidth = zoom_factor.value * MIN_ITEM_WIDTH_FACTOR;

    for (const room of props.calendarData) {
        let maxCols = 1;
        for (const day of props.days) {
            const items = itemsForCell(room, day);
            if (items.length < 2) continue;
            const layout = computeEventLayout(items, day);
            for (const entry of layout.values()) {
                if (entry.totalCols > maxCols) maxCols = entry.totalCols;
            }
        }
        widths[room.roomId ?? room.id] = Math.max(baseWidth, maxCols * minItemWidth);
    }

    return widths;
});

const roomWidthPx = (room) => roomWidthById.value[room.roomId ?? room.id] ?? zoom_factor.value * 212;
const roomWidthStyle = (room) => {
    const width = roomWidthPx(room) + 'px';
    return { minWidth: width, maxWidth: width, width };
};

const daysWithoutEventsToDisplayHiddenHours = ref([]);

const timeToMinutes = (t) => {
    if (typeof t === 'number') return t * 60;
    if (!t) return 0;
    const parts = String(t).split(':');
    const h = parseInt(parts[0], 10) || 0;
    const m = parseInt(parts[1], 10) || 0;
    return h * 60 + m;
};

// Parse "HH:mm" string to total minutes (0..1439)
const parseHHMM = (str) => {
    if (!str || typeof str !== 'string' || !str.includes(':')) return 0;
    const [hh, mm = '0'] = str.split(':');
    return (parseInt(hh, 10) || 0) * 60 + (parseInt(mm, 10) || 0);
};

const MIN_EVENT_HEIGHT_PX = 25;

const extractEndMinutes = (event, pos, startMin) => {
    // Priority 1: formattedDates.endTime (always correct local time from backend)
    const endTimeStr = event?.formattedDates?.endTime;
    if (endTimeStr && typeof endTimeStr === 'string' && endTimeStr.includes(':')) {
        return parseHHMM(endTimeStr);
    }

    // Priority 2: parse event.end
    const endStr = event?.end ? String(event.end) : null;
    if (!endStr) return null;
    const d = new Date(endStr);
    if (!isNaN(d.getTime())) {
        return d.getHours() * 60 + d.getMinutes();
    }
    const timePart = endStr.split(' ')[1] || endStr.split('T')[1];
    if (timePart && timePart.includes(':')) {
        const [eh, em] = timePart.split(':');
        return (parseInt(eh, 10) || 0) * 60 + (parseInt(em, 10) || 0);
    }

    // Priority 3: eventLengthInHours fallback (only for single-day)
    if (pos === 'single') {
        const durationMinutes = Math.max(0, Math.round((parseFloat(event?.eventLengthInHours) || 0) * 60));
        if (durationMinutes > 0 && Number.isFinite(startMin)) {
            return Math.min(24 * 60, startMin + durationMinutes);
        }
    }

    return null;
};

const clampMinute = (n) => Math.max(0, Math.min(1439, Number.isFinite(n) ? n : 0));

const eventStartMinutesLocal = (event) => {
    const h = parseInt(event?.startHour, 10) || 0;
    const m = parseInt(event?.minutesFormStartHourToStart, 10) || 0;
    return clampMinute(h * 60 + m);
};

const eventEndMinutesLocal = (event) => {
    // PRIORITY 1: formattedDates.endTime (always correct local time from backend)
    const endTimeStr = event?.formattedDates?.endTime;
    if (endTimeStr && typeof endTimeStr === 'string' && endTimeStr.includes(':')) {
        return clampMinute(parseHHMM(endTimeStr));
    }

    // PRIORITY 2: Explizite Felder
    if (event?.endHour != null) {
        const h = parseInt(event.endHour, 10) || 0;
        const m = parseInt(event?.minutesFormEndHourToEnd, 10) || 0;
        return clampMinute(h * 60 + m);
    }

    // PRIORITY 3: Endzeit aus event.end
    const endStr = event?.end ? String(event.end) : null;
    if (!endStr) return null;

    const d = new Date(endStr);
    if (!isNaN(d.getTime())) {
        return clampMinute(d.getHours() * 60 + d.getMinutes());
    }

    const timePart = endStr.split(' ')[1] || endStr.split('T')[1] || '';
    if (timePart && timePart.includes(':')) {
        const [eh, em = '0'] = timePart.split(':');
        const hh = parseInt(eh, 10); const mm = parseInt(em, 10) || 0;
        if (Number.isFinite(hh)) return clampMinute(hh * 60 + mm);
    }

    return null;
};


const getEventDays = (event) => {
    return Array.isArray(event?.daysOfEvent) && event.daysOfEvent.length > 0
        ? event.daysOfEvent
        : getEventDaysInRange(event?.start, event?.end);
};

const dayPosOf = (event, fullDay) => {
    const days = getEventDays(event);
    const idx = days.indexOf(fullDay);
    if (idx === -1) return 'none';
    if (days.length === 1) return 'single';
    if (idx === 0) return 'start';
    if (idx === days.length - 1) return 'end';
    return 'middle';
};

// Set aller versteckten Stunden-Nummern (0-23) aus calendarHours.
// Letztes Element ist die exklusive Grenze (NICHT versteckt), alle anderen sind versteckt.
// Funktioniert korrekt bei Wrap-Around (z.B. [21,22,23,0,1,...,14]).
const getHiddenHourNumbers = (calendarHours) => {
    if (!Array.isArray(calendarHours) || calendarHours.length <= 1) return new Set();
    const set = new Set();
    for (let i = 0; i < calendarHours.length - 1; i++) {
        const h = calendarHours[i];
        const hourNum = typeof h === 'number' ? h : (parseInt(String(h), 10) || 0);
        set.add(hourNum);
    }
    return set;
};

const eventIntervalOnThisDay = (ev, day) => {
    // Liefert das belegte Intervall [fromMin, toMin) in Minuten (0..1440) für GENAU diesen Tag
    // oder null, wenn an diesem Tag kein Intervall dargestellt werden sollte.
    const pos = dayPosOf(ev, day.fullDay);

    // All-day events should NOT trigger unhiding of hidden hours
    if (ev?.allDay) return null;

    const startMin = eventStartMinutesLocal(ev); // 0..1439
    const endMin   = eventEndMinutesLocal(ev);   // 0..1439 oder null bei fehlendem End

    switch (pos) {
        case 'middle':
            return [0, 1440];

        case 'start': {
            // Start-Tag eines mehrtägigen Events: von Start bis 24:00
            return [startMin, 1440];
        }

        case 'end': {
            // End-Tag eines mehrtägigen Events: 00:00 bis Endzeit
            const to = Number.isFinite(endMin) ? Math.max(0, Math.min(1440, endMin)) : 0;
            return [0, to];
        }

        case 'single': {
            // Single-Day: [start, end); robust gegen fehlendes endMin
            if (Number.isFinite(endMin)) {
                if (endMin === startMin) return null;      // Null-Länge → ignorieren
                if (endMin > startMin)   return [startMin, endMin];
                // Falls doch „über Mitternacht“ geliefert wäre (sollte bei single nicht passieren),
                // nehmen wir konservativ nur den sichtbaren Teil am Tag: [startMin, 1440)
                return [startMin, 1440];
            }
            // Kein End → konservativ ab Start bis Tagesende
            return [startMin, 1440];
        }

        default:
            return null;
    }
};

// Prüft ob irgendein nicht-ganztägiges Event auf diesem Tag in eine versteckte Stunde fällt
const hasAnyOccupancyInHidden = (day, calendarData, hiddenHourSet) => {
    for (const room of calendarData) {
        const events = itemsForCell(room, day);
        for (const ev of events) {
            const interval = eventIntervalOnThisDay(ev, day);
            if (!interval) continue;
            const [from, to] = interval;
            for (const h of hiddenHourSet) {
                const hStart = h * 60;
                const hEnd = (h + 1) * 60;
                if (from < hEnd && hStart < to) return true;
            }
        }
    }
    return false;
};

// Sollen Hidden Hours an diesem Tag "aufgeklappt" werden?
const shouldUnhideHiddenHoursForDay = (day, calendarData, calendarHours) => {
    const hiddenSet = getHiddenHourNumbers(calendarHours);
    if (hiddenSet.size === 0) return false;
    return hasAnyOccupancyInHidden(day, calendarData, hiddenSet);
};




const shouldShowHour = (hour, calendarData, day) => {
    const calendarHours = usePage().props.calendarHours;

    // Keine Hidden-Konfig -> alles zeigen
    if (!Array.isArray(calendarHours) || calendarHours.length <= 1) return true;

    const hiddenSet = getHiddenHourNumbers(calendarHours);
    if (hiddenSet.size === 0) return true;

    const unhide = shouldUnhideHiddenHoursForDay(day, calendarData, calendarHours);

    // hour -> Stundennummer (0-23)
    const toHourNumber = (h) => {
        if (typeof h === 'number') return h;
        const s = String(h);
        const hh = s.includes(':') ? s.split(':')[0] : s;
        return parseInt(hh, 10) || 0;
    };
    const hourNum = toHourNumber(hour);

    if (unhide) {
        // Tag aus der "hidden"-Merkliste entfernen, alles zeigen
        const idx = daysWithoutEventsToDisplayHiddenHours.value.indexOf(day.fullDay);
        if (idx !== -1) daysWithoutEventsToDisplayHiddenHours.value.splice(idx, 1);
        return true;
    }

    // Hidden anwenden
    if (!daysWithoutEventsToDisplayHiddenHours.value.includes(day.fullDay)) {
        daysWithoutEventsToDisplayHiddenHours.value.push(day.fullDay);
    }
    return !hiddenSet.has(hourNum);
};



const getAllProjectGroupsInAllRoomsAndEventsByDay = (day) => {
    let projectGroups = new Map();

    for (const room of props.calendarData) {
        for (const event of room.content[day.fullDay]?.events || []) {
            if (event?.project?.isGroup) {
                if (!projectGroups.has(event.project.id)) {
                    projectGroups.set(event.project.id, event.project);
                }
            } else if (event?.project?.isInGroup && Array.isArray(event.project.group)) {
                // Falls das Projekt in einer Gruppe ist, die Gruppen speichern
                event.project.group.forEach(group => {
                    if (!projectGroups.has(group.id)) {
                        projectGroups.set(group.id, group);
                    }
                });
            }
        }
    }

    return Array.from(projectGroups.values());
};

const checkIfUserIsAdminOrInGroup = (group) => {
    if (hasAdminRole()) {
        return false;
    }

    return !group.userIds.includes(usePage().props.auth.user.id);
}



const hasOverlappingEvents = (events, day, hour) => {
    if (!events || events.length < 2) return false;

    const overlappingEvents = events.filter(event =>
        shouldRenderEvent(event, day, hour)
    );

    return overlappingEvents.length > 1;
};

// Compute column layout for overlapping events in a room+day.
// Returns Map<eventId, { col, totalCols }> for horizontal positioning.
const computeEventLayout = (events, day) => {
    const layout = new Map();
    if (!events || events.length === 0) return layout;

    if (events.length === 1) {
        layout.set(events[0].id, { col: 0, totalCols: 1 });
        return layout;
    }

    // Compute time intervals for each event on this day
    const items = [];
    for (const event of events) {
        const pos = dayPosOf(event, day.fullDay);
        if (pos === 'none') continue;

        let startMin, endMin;

        if (event.allDay) {
            startMin = 0;
            endMin = 1440;
        } else {
            startMin = eventStartMinutesLocal(event);
            const rawEnd = eventEndMinutesLocal(event);

            switch (pos) {
                case 'start':
                    endMin = 1440;
                    break;
                case 'middle':
                    startMin = 0;
                    endMin = 1440;
                    break;
                case 'end':
                    startMin = 0;
                    // +1 so events starting exactly when this ends are treated as overlapping
                    // (prevents z-index stacking issues with multi-day events extending via CSS height)
                    endMin = (rawEnd != null && rawEnd > 0) ? rawEnd + 1 : 60;
                    break;
                default: // 'single'
                    if (rawEnd != null && rawEnd > startMin) {
                        endMin = rawEnd;
                    } else if (rawEnd != null && rawEnd === 0) {
                        endMin = 1440; // midnight = end of day
                    } else {
                        const lenH = parseFloat(event?.eventLengthInHours);
                        endMin = (!isNaN(lenH) && lenH > 0)
                            ? Math.min(1440, startMin + Math.round(lenH * 60))
                            : startMin + 60;
                    }
            }
        }

        items.push({ event, startMin, endMin: Math.max(startMin + 1, endMin) });
    }

    // Sort by start time, then by longest duration first
    items.sort((a, b) => {
        if (a.startMin !== b.startMin) return a.startMin - b.startMin;
        return (b.endMin - b.startMin) - (a.endMin - a.startMin);
    });

    // Greedy lane assignment
    const laneEnds = [];
    for (const item of items) {
        let placed = false;
        for (let i = 0; i < laneEnds.length; i++) {
            if (item.startMin >= laneEnds[i]) {
                layout.set(item.event.id, { col: i, totalCols: 1 });
                laneEnds[i] = item.endMin;
                placed = true;
                break;
            }
        }
        if (!placed) {
            layout.set(item.event.id, { col: laneEnds.length, totalCols: 1 });
            laneEnds.push(item.endMin);
        }
    }

    // Compute totalCols: for each event, find all overlapping events and take max col + 1
    for (const item of items) {
        const overlapping = items.filter(other =>
            other.startMin < item.endMin && other.endMin > item.startMin
        );
        const maxCol = Math.max(...overlapping.map(o => layout.get(o.event.id).col));
        const totalCols = maxCol + 1;
        for (const o of overlapping) {
            const entry = layout.get(o.event.id);
            entry.totalCols = Math.max(entry.totalCols, totalCols);
        }
    }

    return layout;
};

// Find the first visible hour for a given day (respects hidden hours)
const getFirstVisibleHour = (day) => {
    const calendarHours = usePage().props.calendarHours;
    if (!Array.isArray(calendarHours) || calendarHours.length <= 1) return 0;

    // If hidden hours are unhidden for this day, first visible is 0
    if (!daysWithoutEventsToDisplayHiddenHours.value.includes(day.fullDay)) return 0;

    const hiddenSet = getHiddenHourNumbers(calendarHours);
    for (let h = 0; h < 24; h++) {
        if (!hiddenSet.has(h)) return h;
    }
    return 0;
};

// Count visible hours for a given day
const getVisibleHourCount = (day) => {
    const calendarHours = usePage().props.calendarHours;
    if (!Array.isArray(calendarHours) || calendarHours.length <= 1) return 24;

    // If hidden hours are unhidden for this day, all 24 visible
    if (!daysWithoutEventsToDisplayHiddenHours.value.includes(day.fullDay)) return 24;

    const hiddenSet = getHiddenHourNumbers(calendarHours);
    return Math.max(1, 24 - hiddenSet.size);
};

const shouldRenderEvent = (event, day, hour) => {
    const days = getEventDays(event);
    const isStartDay = day.fullDay === days[0];
    const isEndDay = day.fullDay === days[days.length - 1];
    const isMiddleDay =
        day.fullDay !== days[0] &&
        day.fullDay !== days[days.length - 1];

    // Normalize hour values to numeric hours (0-23) for robust comparison
    const toHourNumber = (h) => {
        if (typeof h === 'number') return h;
        const s = String(h);
        const hh = s.includes(':') ? s.split(':')[0] : s;
        return parseInt(hh, 10) || 0;
    };

    const hourNum = toHourNumber(hour);
    const eventStartHourNum = parseInt(event.startHour, 10) || 0;

    if (event.allDay) {
        // Render at the first visible hour (respects hidden hours)
        return hourNum === getFirstVisibleHour(day);
    }
    if (isStartDay) {
        return hourNum === eventStartHourNum;
    }
    if (isMiddleDay) {
        return hourNum === 0;
    }
    if (isEndDay) {
        return hourNum === 0;
    }

    return false;
};

// Helfer: Uhrzeit (HH oder HH:MM) zu Minuten
const toClockMinutes = (h, m = null) => {
    if (h == null) return 0;
    if (typeof h === 'number' && m === null) return h * 60;
    if (typeof h === 'number' && m !== null) return h * 60 + (parseInt(m, 10) || 0);

    const s = String(h);
    if (s.includes(':')) {
        const [hh, mm='0'] = s.split(':');
        return (parseInt(hh, 10) || 0) * 60 + (parseInt(mm, 10) || 0);
    }
    return (parseInt(s, 10) || 0) * 60;
};

// Helfer: extrahiert lokale Uhrzeit-Minuten aus ISO/Datum-String
const minutesFromDateString = (dateStr) => {
    if (!dateStr) return 0;
    const d = new Date(String(dateStr));
    if (!isNaN(d.getTime())) return d.getHours() * 60 + d.getMinutes();

    // Fallback auf "THH:MM" / " HH:MM"
    const timePart = String(dateStr).split(' ')[1] || String(dateStr).split('T')[1];
    if (timePart && timePart.includes(':')) {
        const [hh, mm='0'] = timePart.split(':');
        return (parseInt(hh, 10) || 0) * 60 + (parseInt(mm, 10) || 0);
    }
    return 0;
};

const getEventStyle = (event, day, hour, zoom_factor, roomEvents) => {
    const perHourPx = zoom_factor * 115;
    const perMinutePx = perHourPx / 60;
    const BORDER_PX = 1; // matches border-b on each hour row div

    // Parse start/end clock minutes from event start/end datetime
    const resolvedDates = event?.formattedDates ?? computeEventFormattedDates(event?.start, event?.end);
    const startTimeStr = resolvedDates?.startTime; // "HH:mm"
    const endTimeStr = resolvedDates?.endTime;     // "HH:mm"

    const startClockMin = startTimeStr ? parseHHMM(startTimeStr)
        : (toClockMinutes(event?.startHour) + (parseInt(event?.minutesFormStartHourToStart, 10) || 0));
    const endClockMin = endTimeStr ? parseHHMM(endTimeStr)
        : minutesFromDateString(event?.end);

    const pos = dayPosOf(event, day.fullDay);
    const eventDays = getEventDays(event);
    const isMultiDay = eventDays.length > 1;

    // Compute column layout for overlapping events
    const layout = computeEventLayout(roomEvents || [], day);
    const eventLayout = layout.get(event.id) || { col: 0, totalCols: 1 };
    const widthPct = 100 / eventLayout.totalCols;
    const leftPct = widthPct * eventLayout.col;

    // All-Day: span visible hours including inter-hour borders
    if (event.allDay) {
        const visibleHours = getVisibleHourCount(day);
        const heightPx = visibleHours * (perHourPx + BORDER_PX);
        return { position: 'absolute', top: '0', left: `${leftPct}%`, width: `${widthPct}%`, height: `${heightPx}px`, minHeight: `${heightPx}px`, marginTop: '0px', opacity: 1 };
    }

    let heightMinutes = 0;
    let marginTopPx = 0;
    let opacity = isMultiDay ? 0.6 : 1;
    let dayStartMin = 0;
    let dayEndMin = 0;

    if (isMultiDay) {
        switch (pos) {
            case 'start':
                heightMinutes = Math.max(0, 1440 - startClockMin);
                marginTopPx = (parseInt(event?.minutesFormStartHourToStart, 10) || 0) * perMinutePx;
                dayStartMin = startClockMin;
                dayEndMin = 1440;
                break;
            case 'middle':
                heightMinutes = 1440;
                dayStartMin = 0;
                dayEndMin = 1440;
                break;
            case 'end':
                heightMinutes = Math.max(0, endClockMin);
                dayStartMin = 0;
                dayEndMin = endClockMin;
                break;
            default:
                heightMinutes = 0;
        }
    } else {
        // Single-day: compute from clock times
        if (endClockMin >= startClockMin) {
            heightMinutes = endClockMin - startClockMin;
        } else {
            // Midnight wrap (shouldn't happen for single-day, but be safe)
            heightMinutes = 1440 - (startClockMin - endClockMin);
        }

        // Fallback to eventLengthInHours if clock times yielded 0
        if (heightMinutes <= 0) {
            const lenHours = parseFloat(event?.eventLengthInHours);
            if (!isNaN(lenHours) && lenHours > 0) {
                heightMinutes = Math.round(lenHours * 60);
            }
        }

        marginTopPx = (parseInt(event?.minutesFormStartHourToStart, 10) || 0) * perMinutePx;
        dayStartMin = startClockMin;
        dayEndMin = endClockMin >= startClockMin ? endClockMin : startClockMin + heightMinutes;
    }

    // Add border pixels: each hour-row border (1px) the event crosses
    const bordersCrossed = Math.max(0, Math.floor(dayEndMin / 60) - Math.floor(dayStartMin / 60));
    const borderPx = bordersCrossed * BORDER_PX;

    const maxHeightPx = 24 * (perHourPx + BORDER_PX);
    const heightPx = Math.max(MIN_EVENT_HEIGHT_PX, Math.min(heightMinutes * perMinutePx + borderPx, maxHeightPx));

    return {
        position: 'absolute',
        top: '0',
        left: `${leftPct}%`,
        width: `${widthPct}%`,
        height: `${heightPx}px`,
        minHeight: `${heightPx}px`,
        marginTop: `${marginTopPx}px`,
        opacity,
    };
};

// ----- Terminkonflikte (Kalender-Einstellung „Terminkonflikte im Kalender highlighten“) -----
const highlightEventConflicts = useEventConflictHighlighting();

const minutesToClock = (minutes) =>
    `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

// Pro Raum-Tag-Zelle: je Konfliktgruppe ein Pseudo-Termin über die gemeinsame Zeitspanne,
// damit shouldRenderEvent/getEventStyle den Rahmen wie eine Kachel positionieren.
// Kurze Termine wachsen in der Darstellung auf MIN_EVENT_HEIGHT_PX, der Rahmen wächst mit.
const conflictFramesForCell = (room, day) => {
    const events = room.content[day.fullDay]?.events || [];
    if (events.length < 2) return [];
    const groups = conflictGroups(events);
    if (groups.length === 0) return [];

    const perMinutePx = (zoom_factor.value * 115) / 60;
    const minVisibleMinutes = Math.ceil(MIN_EVENT_HEIGHT_PX / perMinutePx);
    const layout = computeEventLayout(itemsForCell(room, day), day);

    return groups.map((members) => {
        let from = 1440;
        let to = 0;
        let allDay = false;
        let leftPct = 100;
        let rightPct = 0;
        for (const event of members) {
            if (event.allDay) allDay = true;
            const interval = eventIntervalOnDay(event, day.withoutFormat);
            if (interval) {
                from = Math.min(from, interval[0]);
                to = Math.max(to, Math.min(1440, Math.max(interval[1], interval[0] + minVisibleMinutes)));
            }
            const lane = layout.get(event.id) || { col: 0, totalCols: 1 };
            leftPct = Math.min(leftPct, (100 / lane.totalCols) * lane.col);
            rightPct = Math.max(rightPct, (100 / lane.totalCols) * (lane.col + 1));
        }
        if (to <= from) {
            from = 0;
            to = 1440;
        }
        const pseudoEvent = allDay
            ? { id: 'conflict', allDay: true, daysOfEvent: [day.fullDay] }
            : {
                id: 'conflict',
                allDay: false,
                daysOfEvent: [day.fullDay],
                startHour: Math.floor(from / 60),
                minutesFormStartHourToStart: from % 60,
                formattedDates: { startTime: minutesToClock(from), endTime: minutesToClock(to) },
            };
        return {
            key: 'conflict-' + members.map((event) => event.id).join('-'),
            count: members.length,
            pseudoEvent,
            leftPct,
            widthPct: rightPct - leftPct,
        };
    });
};

const conflictFrameStyle = (frame, day, hour) => ({
    ...getEventStyle(frame.pseudoEvent, day, hour, zoom_factor.value, []),
    left: `${frame.leftPct}%`,
    width: `${frame.widthPct}%`,
    opacity: 1,
});

const showEditEventModel = (event) => {
    emits('editEvent', event)
};

const openAddSubEventModal = (desiredEvent, mode, mainEvent) => {
    emits('openAddSubEventModal', desiredEvent, mode, mainEvent)
};

const openDeleteEventModal = (event, type) => {
    emits('openConfirmModal', event, type)
};

const openDeclineEventModal = (event) => {
    emits('showDeclineEventModal', event)
};

const handleMultiEditEventCheckboxChange = (eventId, considerOnMultiEdit, eventRoomId, eventStart, eventEnd) => {
    emits('changedMultiEditCheckbox', eventId, considerOnMultiEdit, eventRoomId, eventStart, eventEnd)
};

const onEventClick = (evt, e) => {
    if (!props.multiEdit) return;
    if (e && typeof e.stopPropagation === 'function') e.stopPropagation();
    const nextState = !(evt?.considerOnMultiEdit === true);
    handleMultiEditEventCheckboxChange(evt.id, nextState, (evt?.room_id ?? evt?.roomId ?? null), evt?.start, evt?.end);
};
</script>
