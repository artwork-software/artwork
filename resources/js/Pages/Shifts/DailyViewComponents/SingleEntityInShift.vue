<template>
    <Popover v-slot="{ open, close }" as="div" class="relative text-left artwork" v-if="isCurrentUserPlannerOfShiftCraft && !(shift.isCommitted ?? shift.is_committed) || hasAdminRole()">
        <Float auto-placement portal :offset="{ mainAxis: 5, crossAxis: 25}">
            <PopoverButton class="gap-x-2 font-lexend rounded-lg">
                <div
                    class="py-1.5 px-1 pr-2 cursor-pointer rounded-l-lg"
                    :style="{ backgroundColor: `${returnCraftColor}` }"
                    v-tooltip.bottom="{ value: $t('Adjust working time'), appendTo: 'body', class: 'aw-tooltip', position: 'bottom', useTranslation: false }"
                >
                    <p class="text-xs text-left font-lexend whitespace-nowrap"><span v-if="prependCraftAbbreviation && craft?.abbreviation" class="font-semibold mr-1">{{ craft.abbreviation }}</span>{{ normalizeTime(person.pivot?.start_time ?? shift.start) }} - {{ normalizeTime(person.pivot?.end_time ?? shift.end) }}</p>
                </div>
            </PopoverButton>
            <transition enter-active-class="transition ease-out duration-100"
                        enter-from-class="transform opacity-0 scale-95"
                        enter-to-class="transform opacity-100 scale-100"
                        leave-active-class="transition ease-in duration-75"
                        leave-from-class="transform opacity-100 scale-100"
                        leave-to-class="transform opacity-0 scale-95">
                <PopoverPanel static class="z-50 w-96  rounded-lg bg-surface border border-border-subtle shadow-raised">
                    <div class="px-4 py-2">
                        <div>
                            <p class="text-xs text-text-muted mb-2 font-lexend font-bold">
                                {{ $t('Adjust shift times for {name}', { name: person.name || person.full_name }) }}
                            </p>
                        </div>
                        <div class="flex items-center gap-x-2">
                            <BaseInput
                                id="start" type="time" class="max-w-28 text-xs"
                                :model-value="normalizeTime(person.pivot?.start_time ?? shift.start)"
                                @update:model-value="person.pivot.start_time = $event"
                            />

                            <BaseInput
                                id="end" type="time" class="max-w-28 text-xs"
                                :model-value="normalizeTime(person.pivot?.end_time ?? shift.end)"
                                @update:model-value="person.pivot.end_time = $event"
                            />
                            <BaseUIButton label="Save" use-translation :icon="IconDeviceFloppy" icon-size="size-4" @click.stop="saveIndividualShiftTime(close)"/>
                        </div>
                    </div>
                </PopoverPanel>
            </transition>
        </Float>
    </Popover>

    <div v-else class="gap-x-1 font-lexend rounded-lg" @click="showRequestWorkTimeChangeModal = true">
        <div
            class="py-1.5 px-1 rounded-l-lg"
            :style="{ backgroundColor: `${returnCraftColor}` }"
            v-tooltip.bottom="{ value: $t('Request work time change'), appendTo: 'body', class: 'aw-tooltip', position: 'bottom', useTranslation: false }"
        >
            <p class="text-xs text-left font-lexend whitespace-nowrap"><span v-if="prependCraftAbbreviation && craft?.abbreviation" class="font-semibold mr-1">{{ craft.abbreviation }}</span>{{ normalizeTime(person.pivot?.start_time ?? shift.start) }} - {{ normalizeTime(person.pivot?.end_time ?? shift.end) }}</p>
        </div>
    </div>
    <div ref="rowRef" class="flex w-full min-w-0 items-center gap-x-2 flex-nowrap" :class="availabilityRowClass || confirmationRowClass" v-tooltip.bottom="availabilityTooltip">
        <!-- LINKS: Name (darf schrumpfen, nimmt aber nicht allen Platz ein) -->
        <div class="flex min-w-0 items-center gap-x-2">
            <span v-if="person.pivot?.craft_abbreviation && person.pivot.craft_abbreviation !== craft?.abbreviation" class="shrink-0 text-[10px] text-text-subtle">
                [{{ person.pivot.craft_abbreviation }}]
            </span>

            <span
                ref="personNameSpan"
                class="min-w-0 truncate text-xs"
                @mouseenter="showPersonNameTooltipHandler"
                @mouseleave="hidePersonNameTooltip"
            >
                {{ person.name || person.full_name }}
            </span>
            <Teleport to="body">
                <div
                    v-if="isPersonNameTruncated && showPersonNameTooltipFlag"
                    class="fixed z-[9999] pointer-events-none"
                    :style="{ top: personNameTooltipPosition.top + 'px', left: personNameTooltipPosition.left + 'px' }"
                >
                    <div class="rounded-lg bg-surface-inverse px-4 py-0.5 text-[14px] text-white whitespace-nowrap">
                        {{ person.name || person.full_name }}
                    </div>
                </div>
            </Teleport>
        </div>

        <!-- RECHTS: Icons (dürfen NICHT rausgedrückt werden) — der Container selbst darf schrumpfen (min-w-0),
             damit die Notiz darin abgeschnitten wird statt über die Karte hinauszuragen; jedes Icon bleibt shrink-0 -->
        <div class="flex min-w-0 items-center gap-x-2">
            <!-- Zu-/Absage-Status: blau angefragt (festgeschrieben, keine Antwort), grün/rot beantwortet -->
            <component
                v-if="confirmationInfo"
                :is="confirmationInfo.requested ? IconClockQuestion : (confirmationInfo.accepted ? IconCircleCheck : IconCircleX)"
                class="size-4 shrink-0"
                :class="confirmationInfo.requested ? 'text-accent-600' : (confirmationInfo.accepted ? 'text-success' : 'text-danger')"
                v-tooltip.bottom="{ value: getConfirmationTooltip(person, $t, shift), appendTo: 'body', class: 'aw-tooltip', position: 'bottom', useTranslation: false }"
            />
            <!-- „Ersatz suchen" direkt neben dem Absage-Status (nur Planer*innen) -->
            <ToolTipComponent
                v-if="canSearchReplacement"
                icon="IconReplaceUser"
                icon-size="size-4"
                :stroke="1.75"
                black-icon
                classes-button="shrink-0"
                :tooltip-text="$t('Find replacement for {name}', { name: person.name || person.full_name || person.provider_name || '' })"
                direction="bottom"
                @click="showReplacementModal = true"
            />
            <ToolTipComponent
                :icon="findShiftQualification(person.pivot?.shift_qualification_id)?.icon"
                :tooltip-text="findShiftQualification(person.pivot?.shift_qualification_id)?.name || ''"
                icon-size="size-5"
                :stroke="1.75"
                black-icon
                classes-button="shrink-0"
            />

            <!-- GQ-Icons -->
            <div class="flex shrink-0 items-center gap-x-1">
                <template v-if="!collapseGQIcons">
                    <ToolTipComponent
                        v-for="gq in personGlobalQualificationsInDemand"
                        :key="'person-gq-' + gq.id"
                        :icon="gq.icon"
                        :tooltip-text="gq.name || ''"
                        icon-size="size-5"
                        :stroke="1.75"
                        black-icon
                        classes-button=""
                    />
                </template>

                <template v-else>
                    <div class="relative" @mouseenter="showGQTooltip = true" @mouseleave="showGQTooltip = false">
                        <component :is="IconChevronDown" class="size-4 text-text-muted hover:text-text" />
                        <div
                            v-show="showGQTooltip"
                            class="gq-tooltip absolute z-50 top-full mt-1 right-0 bg-white border border-border-subtle rounded-md shadow-lg p-2"
                        >
                            <div class="flex items-center gap-1">
                                <ToolTipComponent
                                    v-for="gq in personGlobalQualificationsInDemand"
                                    :key="'person-gq-tooltip-' + gq.id"
                                    :icon="gq.icon"
                                    :tooltip-text="gq.name || ''"
                                    icon-size="size-5"
                                    :stroke="1.75"
                                    black-icon
                                    classes-button=""
                                />
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Notes: begrenzen, damit sie nie den Rest killen (min-w-0 bis zum truncate-Span durchreichen,
                 sonst ragt eine lange Notiz über die Karte hinaus in die Nachbarkarte) -->
            <div v-if="forceShowNotes || ($page.props.shift_plan_daily_settings ?? $page.props.shift_plan_settings ?? $page.props.auth.user.calendar_settings).shift_notes" class="flex min-w-0 items-center max-w-56">
                <Popover as="div" v-slot="{ open, close }" class="relative text-left ring-0 min-w-0 w-full">
                    <Float as="div" class="min-w-0 w-full" auto-placement portal :offset="{ mainAxis: 5, crossAxis: 25}">
                        <PopoverButton class="flex items-center gap-x-1 min-w-0 w-full !ring-0 border-none">
                            <component
                                :is="IconNote"
                                class="size-4 min-h-4 min-w-4 shrink-0 transition-all duration-150 ease-in-out cursor-pointer"
                                :class="person.pivot?.short_description?.length > 0 ? 'text-black border-1 border-border-subtle w-5 h-5' : 'text-text-subtle hover:text-text-muted'"
                                v-tooltip.bottom="descriptionTooltip"
                            />
                            <span v-if="!hasCollision" class="truncate min-w-0 hidden xl:block text-sm/5 font-semibold text-text" v-tooltip.bottom="descriptionTooltip">
                                {{ person.pivot?.short_description }}
                            </span>
                        </PopoverButton>

                        <transition enter-active-class="transition ease-out duration-100"
                                    enter-from-class="transform opacity-0 scale-95"
                                    enter-to-class="transform opacity-100 scale-100"
                                    leave-active-class="transition ease-in duration-75"
                                    leave-from-class="transform opacity-100 scale-100"
                                    leave-to-class="transform opacity-0 scale-95">
                            <PopoverPanel class="z-50 w-96 rounded-lg bg-surface border border-border-subtle shadow-raised">
                                <div class="px-4 py-2">
                                    <div>
                                        <p class="text-xs text-text-muted mb-2 font-lexend font-bold">
                                            {{ $t('Adjust shift description for {name}', { name: person.name || person.full_name }) }}
                                        </p>
                                    </div>
                                    <div class="flex items-end gap-x-2">
                                        <BaseInput
                                            id="start" label="Short Description" type="text" class="max-w-56 text-xs"
                                            v-model="shortDescriptionDraft"
                                        />
                                        <BaseUIButton label="Save" use-translation :icon="IconDeviceFloppy" icon-size="size-4" @click.stop="saveShortDescription(close)"/>
                                    </div>
                                </div>
                            </PopoverPanel>
                        </transition>
                    </Float>
                </Popover>
            </div>

            <!-- Menü: NICHT absolut, sondern im Flow => immer rechts am Rand -->
            <div v-if="can('can plan shifts') || is('artwork admin')" class="shrink-0">
                <BaseMenu has-no-offset white-menu-background dots-size="size-4"
                          :dots-color="($page.props.shift_plan_daily_settings ?? $page.props.shift_plan_settings ?? $page.props.auth.user.calendar_settings).high_contrast ? 'text-white' : ''"
                          menu-width="w-fit">
                    <BaseMenuItem
                        white-menu-background
                        :icon="IconTrash"
                        title="Delete user from shift"
                        @click="deleteUserFromShift(person)"
                    />
                    <!-- Stellvertretende Erfassung der Zu-/Absage (z.B. telefonische Antwort);
                         nur für Personen mit dem Recht „Darf Schichten annehmen/ablehnen" -->
                    <template v-if="showProxyConfirmationActions">
                        <BaseMenuItem
                            white-menu-background
                            :icon="IconCircleCheck"
                            title="Record acceptance"
                            @click="proxyResponseMode = 'accept'"
                        />
                        <BaseMenuItem
                            white-menu-background
                            :icon="IconCircleX"
                            title="Record declination"
                            @click="proxyResponseMode = 'decline'"
                        />
                    </template>
                </BaseMenu>
            </div>
        </div>
    </div>


    <RequestWorkTimeChangeModal :user="person" :shift="shift" v-if="showRequestWorkTimeChangeModal" @close="showRequestWorkTimeChangeModal = false" />

    <ShiftConfirmationResponseModal
        v-if="proxyResponseMode"
        :mode="proxyResponseMode"
        :worker-name="person.name || person.full_name || person.provider_name"
        @close="proxyResponseMode = null"
        @submit="proxyRespond"
    />

    <ShiftReplacementModal
        v-if="showReplacementModal"
        :shift="shift"
        :worker="person"
        :shift-qualifications="shiftQualifications"
        @close="showReplacementModal = false"
        @replaced="onReplaced"
    />
</template>

<script setup>

import {
    Menu,
    MenuButton,
    MenuItem,
    MenuItems,
    Popover,
    PopoverButton,
    PopoverOverlay,
    PopoverPanel
} from "@headlessui/vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import {Float} from "@headlessui-float/vue";
import {usePage} from "@inertiajs/vue3";
import axios from "axios";
import RequestWorkTimeChangeModal from "@/Pages/Shifts/Components/RequestWorkTimeChangeModal.vue";
import {computed, inject, ref, watch, onMounted, onBeforeUnmount} from "vue";
import {IconDeviceFloppy, IconNote, IconChevronDown, IconTrash, IconCircleCheck, IconCircleX, IconClockQuestion} from "@tabler/icons-vue";
import {can, is} from "laravel-permission-to-vuejs";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import BaseMenu from "@/Components/Menu/BaseMenu.vue";
import BaseMenuItem from "@/Components/Menu/BaseMenuItem.vue";
import {useShiftPlanLookups} from "@/Composeables/useShiftPlanLookups.js";
import {useI18n} from "vue-i18n";
import ShiftConfirmationResponseModal from "@/Layouts/Components/ShiftPlanComponents/ShiftConfirmationResponseModal.vue";
import ShiftReplacementModal from "@/Pages/Shifts/Components/ShiftReplacementModal.vue";
import {useShiftWorkerConfirmation} from "@/Composeables/useShiftWorkerConfirmation.js";

const { resolveCraft } = useShiftPlanLookups();
const { t } = useI18n();
const {
    isEnabled: confirmationEnabled,
    isEligible,
    respond: respondToShift,
    getConfirmationInfo,
    getConfirmationTooltip,
} = useShiftWorkerConfirmation();

// Normalize time values that may arrive as "HH:MM", "HH:MM:SS" or ISO datetime
function normalizeTime(val) {
    if (!val || typeof val !== 'string') return val
    if (/^\d{2}:\d{2}$/.test(val)) return val
    // ISO datetime (e.g. "2026-05-18T08:30:00.000000Z") → convert to local time
    if (val.includes('T')) {
        const d = new Date(val)
        if (!isNaN(d.getTime())) {
            return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0')
        }
    }
    // Plain time with seconds "HH:MM:SS"
    const sp = val.match(/(\d{2}:\d{2})(:\d{2})?$/)
    if (sp) return sp[1]
    return val
}

const emit = defineEmits(['userRemoved'])

// Von der Tagesansicht bereitgestellt; in anderen Ansichten aktualisiert der Broadcast
const applySavedShift = inject('applySavedShift', null)

const props = defineProps({
    person: {
        type: Object,
        required: true
    },
    shift: {
        type: Object,
        required: true
    },
    // Kann als Array oder Objekt kommen – wir normalisieren unten zu Array
    shiftQualifications: {
        type: [Array, Object],
        required: true
    },
    // Wenn mind. 2 Termine nebeneinander (Kollision), Beschreibung ausblenden und Icon schwarz
    hasCollision: {
        type: Boolean,
        default: false
    },
    craftColor: {
        type: String,
        required: false,
        default: null
    },
    forceShowNotes: {
        type: Boolean,
        default: false
    },
    // When true, prepend the shift's craft abbreviation in front of the time pill
    // (used by ShiftPlanListView when "hide shift row" is active).
    prependCraftAbbreviation: {
        type: Boolean,
        default: false
    },
})


// Lookup-Craft bevorzugen: shift.craft aus den Payloads ist schlank (ohne craft_shift_planer),
// nur der craftsById-Lookup enthält die Planer für isCurrentUserPlannerOfShiftCraft
const craft = computed(() => {
    const own = props.shift.craft;
    const resolved = resolveCraft(props.shift.craftId ?? own?.id);
    if (resolved && own) return { ...own, ...resolved };
    return resolved ?? own ?? {};
});

// Normalisierte Liste der Qualifikationen (Array)
const shiftQualificationsArray = computed(() =>
    Array.isArray(props.shiftQualifications)
        ? props.shiftQualifications
        : Object.values(props.shiftQualifications || {})
);

const findShiftQualification = (id) =>
    shiftQualificationsArray.value.find(q => q.id === id);

const showRequestWorkTimeChangeModal = ref(false);

// Person name tooltip (like project name in FullEventInCalendar)
const personNameSpan = ref(null);
const isPersonNameTruncated = ref(false);
const showPersonNameTooltipFlag = ref(false);
const personNameTooltipPosition = ref({ top: 0, left: 0 });

const checkPersonNameTruncation = () => {
    const el = personNameSpan.value;
    if (!el) { isPersonNameTruncated.value = false; return; }
    isPersonNameTruncated.value = el.scrollWidth > el.clientWidth;
};

const showPersonNameTooltipHandler = (e) => {
    checkPersonNameTruncation();
    if (!isPersonNameTruncated.value) return;
    const rect = e.target.getBoundingClientRect();
    personNameTooltipPosition.value = { top: rect.bottom + 4, left: rect.left };
    showPersonNameTooltipFlag.value = true;
};

const hidePersonNameTooltip = () => {
    showPersonNameTooltipFlag.value = false;
};

// UI: Platzmangel-Erkennung für GQ-Icons → auf Chevron zusammenfalten
const rowRef = ref(null)
const collapseGQIcons = ref(false)
const showGQTooltip = ref(false)
let resizeObserver = null

const checkOverflow = () => {
    const el = rowRef.value
    if (!el) return
    // Nur umschalten, wenn überhaupt GQ-Icons existieren
    const hasGQ = personGlobalQualificationsInDemand.value?.length > 0
    if (!hasGQ) {
        collapseGQIcons.value = false
        return
    }
    // Wenn der Container horizontal überläuft → Icons einklappen
    collapseGQIcons.value = el.scrollWidth > el.clientWidth
}

onMounted(() => {
    checkOverflow()
    if ('ResizeObserver' in window) {
        // @ts-ignore
        resizeObserver = new ResizeObserver(() => checkOverflow())
        if (rowRef.value) resizeObserver.observe(rowRef.value)
    } else {
        window.addEventListener('resize', checkOverflow)
    }
})

onBeforeUnmount(() => {
    if (resizeObserver && rowRef.value) {
        resizeObserver.unobserve(rowRef.value)
    }
    if (resizeObserver) resizeObserver.disconnect?.()
    window.removeEventListener('resize', checkOverflow)
})

// Tooltip-Binding für die (ggf. gekürzte) Kurzbeschreibung
const descriptionTooltip = computed(() => ({
    value: props.person?.pivot?.short_description || '',
    disabled: !props.person?.pivot?.short_description,
    appendTo: 'body',
    class: 'aw-tooltip',
    position: 'bottom',
    useTranslation: false,
}));

// ----- Globale Qualifikationen: Ermittlung der in der Schicht geforderten und der von der Person besessenen -----
const globalQualificationsMeta = computed(() => {
    const list = usePage()?.props?.globalQualifications ?? [];
    return Array.isArray(list) ? list : Object.values(list || {});
});

const demandedGlobalQualificationIds = computed(() => {
    const arr = Array.isArray(props.shift?.globalQualifications)
        ? props.shift.globalQualifications
        : Object.values(props.shift?.globalQualifications || {});
    return arr
        .filter(gq => (gq?.pivot?.quantity ?? gq?.quantity ?? 0) > 0)
        .map(gq => gq.id);
});

// IDs der globalen Qualifikationen der Person ermitteln – verschiedene Datenformen unterstützen
const personGlobalQualificationIds = computed(() => {
    // Unterstütze mehrere mögliche Property-Namen (camelCase, snake_case, bereits-normalisierte ID-Listen)
    const raw =
        props.person?.globalQualifications ??
        props.person?.global_qualifications ??
        props.person?.globalQualificationIds ??
        props.person?.global_qualification_ids ??
        [];

    const arr = Array.isArray(raw) ? raw : Object.values(raw || {});
    return arr
        .map((x) => {
            if (typeof x === 'number') return x;
            // Häufige Shapes abdecken
            return x?.id ?? x?.global_qualification_id ?? null;
        })
        .filter((v) => typeof v === 'number' && Number.isFinite(v));
});

const personGlobalQualificationsInDemand = computed(() => {
    const demanded = new Set(demandedGlobalQualificationIds.value);
    const personIds = personGlobalQualificationIds.value;
    // Schnittmenge bilden und auf Meta (Name/Icon) mappen
    return personIds
        .filter(id => demanded.has(id))
        .map(id => globalQualificationsMeta.value.find(m => m.id === id))
        .filter(Boolean);
});


const saveIndividualShiftTime = async (closePopover) => {
    try {
        await axios.post(route('shifts.updateIndividualShiftTime'), {
            entity: props.person,
            shiftPivotId: props.person.pivot.id,
            start_time: normalizeTime(props.person.pivot.start_time),
            end_time: normalizeTime(props.person.pivot.end_time),
        });
        if (typeof closePopover === 'function') closePopover();
    } catch (error) {
        console.error('Error saving shift time:', error);
    }
}

// Eigener Entwurf statt v-model auf person.pivot: die Schichtdaten der Ansichten sind nicht tief reaktiv
// (shallowRef), ein programmatisches Leeren über das X im Feld käme sonst nie im Eingabefeld an.
const shortDescriptionDraft = ref(props.person?.pivot?.short_description ?? '');
watch(() => props.person?.pivot?.short_description, (value) => {
    shortDescriptionDraft.value = value ?? '';
});

const saveShortDescription = async (closePopover) => {
    try {
        const shortDescription = shortDescriptionDraft.value ?? '';
        await axios.post(route('shifts.updateShortDescription'), {
            entity: props.person,
            shiftPivotId: props.person.pivot.id,
            short_description: shortDescription,
        });
        props.person.pivot.short_description = shortDescription;
        if (typeof closePopover === 'function') closePopover();
    } catch (error) {
        console.error('Error saving short description:', error);
    }
}

const isCurrentUserPlannerOfShiftCraft = computed(() => {
    const planners = craft.value?.craft_shift_planer;
    if (!Array.isArray(planners)) return false;
    return planners.some(planner => planner.id === usePage().props.auth.user.id);
});

const returnCraftColor = computed(() => {
    const color = props.craftColor?.toLowerCase();
    if (!color || color === '#ffffff') {
        return '#9e9e9e60'; // Standardgrau mit Transparenz
    }
    return `${color}60`; // Farbe mit Transparenz
});

const deleteUserFromShift = (user, removeFromSingleShift = true, preserveState = true) => {

    const userType = user.type === 'user' ? 0 : user.type === 'freelancer' ? 1 : 2;
    const usersPivotId = user.pivot?.id;
    if (!usersPivotId) {
        console.error('deleteUserFromShift: pivot id missing on worker payload', user);
        return;
    }
    // axios statt router.delete: der Redirect baute die ganze Tagesansicht neu auf. Die Antwort trägt die
    // geänderte Schicht (wie der Broadcast) und wird sofort übernommen.
    axios.delete(
        route('shift.removeUserByType', { usersPivotId: usersPivotId, userType: userType }),
        { data: { removeFromSingleShift: removeFromSingleShift, withShiftUpdate: true } }
    ).then(({ data }) => {
        if (data?.shift) applySavedShift?.(data);
        emit('userRemoved', { person: user });
    });
}

const hasAdminRole = () => is('artwork admin')

// ----- Zu-/Absage der Zuweisung -----
// 'accept' | 'decline' | null — Antwort-Modal für Proxy-Erfassung (Kommentar optional)
const proxyResponseMode = ref(null);

const confirmationInfo = computed(() => getConfirmationInfo(props.person, props.shift));

// ----- Tagesstatus der Person weicht von "Verfügbar" ab (z.B. krank gemeldet) -----
// Umrandung in der Farbe des Status (gleiche Farblogik wie die Status-Punkte im
// Tagesstatus-Modal) + Erklärung on hover. Gewinnt gegen den Zu-/Absage-Ring,
// da der Verfügbarkeitskonflikt der akutere Hinweis ist.
const unavailableStatus = computed(() => props.person?.unavailable_status ?? null);

const availabilityRowClass = computed(() => {
    switch (unavailableStatus.value) {
        case 'NOT_AVAILABLE': return 'ring-2 ring-danger rounded-md';
        case 'OFF_WORK': return 'ring-2 ring-warning rounded-md';
        case null: return '';
        default: return 'ring-2 ring-border rounded-md';
    }
});

const availabilityTooltip = computed(() => {
    if (!unavailableStatus.value) {
        return { value: '', disabled: true };
    }
    const committed = props.shift.isCommitted ?? props.shift.is_committed;
    const hint = t(committed ? 'Assigned but not available (committed shift)' : 'Assigned but not available');
    return {
        value: `${t('Day status')}: ${t(unavailableStatus.value)} – ${hint}`,
        appendTo: 'body',
        class: 'aw-tooltip',
        position: 'bottom',
        useTranslation: false,
    };
});

const confirmationRowClass = computed(() => {
    if (!confirmationInfo.value) return '';
    if (confirmationInfo.value.requested) return 'ring-1 ring-accent-500 rounded-md';
    return confirmationInfo.value.accepted
        ? 'ring-1 ring-success rounded-md'
        : 'ring-1 ring-danger rounded-md';
});

// Planer:innen erfassen Zu-/Absagen stellvertretend (z.B. telefonische Antwort) —
// nur für Personen, die am Flow teilnehmen (Recht „Darf Schichten annehmen/ablehnen",
// Flag confirmation_eligible aus dem Backend; das Backend prüft dasselbe).
const showProxyConfirmationActions = computed(() =>
    confirmationEnabled()
    && isEligible(props.person)
    && !!props.person.pivot?.id
);

const proxyRespond = (comment) => {
    const status = proxyResponseMode.value === 'accept' ? 'accepted' : 'declined';
    proxyResponseMode.value = null;
    respondToShift(props.person.pivot.id, status, comment);
};

// ----- „Ersatz suchen" nach Absage -----
const showReplacementModal = ref(false);

const canSearchReplacement = computed(() =>
    !!confirmationInfo.value
    && confirmationInfo.value.declined
    && !!props.person?.pivot?.id
    && (can('can plan shifts') || is('artwork admin'))
);

// Tausch ist serverseitig erledigt: geänderte Schicht aus der Antwort sofort übernehmen (andere Ansichten
// per Broadcast) — der frühere router.reload baute dafür die komplette Seite neu auf
const onReplaced = (payload) => {
    showReplacementModal.value = false;
    if (payload?.shiftUpdate) applySavedShift?.(payload.shiftUpdate);
};
</script>

<style scoped>

</style>
