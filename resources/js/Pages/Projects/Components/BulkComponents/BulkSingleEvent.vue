<template>
    <div
        ref="rowRootEl"
        class="print:w-full group w-full rounded-lg"
        :data-chain-id="event.process_chain_id || null"
        :data-bulk-row-key="eventKey"
        @mouseenter="highlightChain(true)"
        @mouseleave="highlightChain(false)"
        @focusin="onRowFocusIn"
        @focusout="onRowFocusOut"
    >
        <!-- Zeile ist nach einer Änderung an eine andere Stelle gerutscht: kurz kenntlich machen -->
        <div v-if="isMovedRow" class="relative h-0 print:hidden" aria-hidden="true">
            <span class="absolute -top-2 left-3 z-10 inline-flex items-center gap-1 rounded-full bg-warning px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-white shadow-sm">
                <IconArrowsSort class="size-3" stroke-width="2" />
                {{ $t('Re-sorted') }}
            </span>
        </div>
        <!-- Row-Wrapper mit modernem Card-Look + kontextabhängiger Markierung.
             Markierung liegt komplett INNERHALB der Karte (Tönung + Innenkontur via
             negativem outline-offset): die Kartenkanten aller Zeilen bleiben auf der
             gemeinsamen Ankerlinie, kein Rahmen ragt links über unmarkierte Zeilen hinaus. -->
        <div class="flex items-center gap-4 backdrop-blur transition px-3 py-2 rounded-lg"
            :class="[ rowMarkerClass,
                (event.isSelectedForMultiEdit && effectiveMultiEdit) ? 'ring-2 ring-success-border' : ''
              ]"
        >
            <div
                v-if="event.is_planning"
                class="absolute left-0 top-1 bottom-1 w-1.5 rounded-full bg-gradient-to-b from-accent-500 to-accent-600"
                aria-hidden="true"
            />
            <div
                v-if="event.isSelectedForMultiEdit && effectiveMultiEdit"
                class="absolute inset-0 bg-success/10 pointer-events-none"
                aria-hidden="true"
            />

            <!-- Checkbox bei Multi-Edit -->
            <div class="flex items-center justify-center pr-2 pl-1" v-if="effectiveMultiEdit">
                <div class="flex gap-3">
                    <div class="flex h-6 shrink-0 items-center">
                        <div class="group grid size-4 grid-cols-1" :class="event.isSelectedForMultiEdit ? '' : ''" >
                            <input v-model="event.isSelectedForMultiEdit"
                                   type="checkbox"
                                   :id="'bulk-select-' + eventKey"
                                   :aria-label="$t('Select event')"
                                   :disabled="!hasPermission"
                                   class="aw-checklist-input" />
                            <svg class="pointer-events-none col-start-1 row-start-1 size-3.5 self-center justify-self-center stroke-white group-has-disabled:stroke-text-subtle" viewBox="0 0 14 14" fill="none">
                                <path class="opacity-0 group-has-checked:opacity-100" d="M3 8L6 11L11 3.5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Terminkette: Symbol ganz vorne zeigt die Zugehörigkeit, Klick sortiert die Übersicht nach Ketten.
                 Die Breite bleibt in jeder Zeile frei (Spiegel: BulkHeader), damit die Spalten bündig bleiben. -->
            <div v-if="bulkEventChains?.showColumn.value" class="flex w-5 shrink-0 items-center justify-center print:hidden">
                <ToolTipComponent
                    v-if="event.process_chain_id && !event.copy"
                    :icon="IconRoute"
                    :tooltip-text="chainMemberText + ' ' + (bulkEventChains.isGrouped.value ? $t('Click: stop grouping event chains.') : $t('Click: group event chains.'))"
                    :icon-size="isChainInitialEvent ? 'size-3.5' : 'size-5'"
                    :stroke="isChainInitialEvent ? '2' : '1.5'"
                    :icon-color="isChainInitialEvent ? 'text-white' : 'text-info'"
                    @click="bulkEventChains.toggleGrouping()"
                    :classes-button="isChainInitialEvent
                        ? 'flex size-5 items-center justify-center rounded-full bg-info text-white hover:bg-info/80 cursor-pointer'
                        : 'text-info hover:text-info/70 cursor-pointer'"
                />
            </div>

            <!-- Status -->
            <div :style="getColumnSize(1)" v-if="usePage().props.event_status_module">
                <ArtworkBaseListbox
                    v-model="event.status"
                    :items="eventStatuses"
                    :search-keys="['name','id']"
                    :placeholder="$t('Please select a Room')"
                    :disabled="canEditComponent === false || !hasPermission"
                    @update:model-value="updateEventInDatabase"
                    :show-color-indicator="true"
                    color-property="color"
                />
            </div>

            <!-- Type -->
            <div :style="getColumnSize(2)">
                <!--<BaseCombobox
                    v-model="event.type"
                    :items="sortedEventTypes"
                    :return-object="true"
                    @update:model-value="updateEventInDatabase"
                    by="id"
                    option-label="name"
                    option-key="id"
                    :placeholder="$t('Please select a Event Type')"
                    :search-fields="['name']"
                    coerce="number"
                />-->

                <ArtworkBaseListbox
                    v-model="event.type"
                    :items="sortedEventTypes"
                    :search-keys="['name','id']"
                    :disabled="canEditComponent === false || !hasPermission"
                    @update:model-value="onTypeChange"
                    :show-color-indicator="true"
                    color-property="hex_code"
                />
            </div>

            <!-- Name -->
            <div :style="getColumnSize(3)">
                <BaseInput
                    v-model="event.name"
                    type="text"
                    :id="'name-' + index"
                    :class="event.type?.individual_name && !event.name ? 'border-danger' : ''"
                    @mousedown="storeFocus('name-' + index)"
                    @focusout="updateEventInDatabase"
                    :disabled="canEditComponent === false || !hasPermission"
                />
                <div v-if="event.nameError && !event.name" class="text-xs mt-1 text-danger">
                    {{ $t('Event name is mandatory') }}
                </div>
            </div>

            <!-- Room -->
            <div :style="getColumnSize(4)" class="relative">
                <!-- Raumanfrage: noch nicht fest gebucht. Absolut positioniert, die Zeilenhöhe bleibt gleich. -->
                <!-- Wer die Anfrage beantworten darf, öffnet per Klick den Dialog zum Zusagen/Absagen -->
                <button
                    v-if="canAnswerRoomRequest"
                    type="button"
                    v-tooltip.top="answerRoomRequestTooltipBinding"
                    class="absolute -top-1.5 -right-1.5 z-10 flex size-4 cursor-pointer items-center justify-center rounded-full bg-warning text-white ring-warning/40 transition hover:ring-4 focus-visible:ring-4 focus:outline-none print:hidden"
                    @click.stop="showAnswerRoomRequestModal = true"
                >
                    <IconHourglassEmpty class="size-3" stroke-width="2" aria-hidden="true"/>
                    <span class="sr-only">{{ $t('Answer room request') }}</span>
                </button>
                <span
                    v-else-if="event.occupancy_option && !event.is_planning"
                    v-tooltip.top="roomRequestTooltipBinding"
                    class="absolute -top-1.5 -right-1.5 z-10 flex size-4 items-center justify-center rounded-full bg-warning text-white"
                >
                    <IconHourglassEmpty class="size-3" stroke-width="2" aria-hidden="true"/>
                    <span class="sr-only">{{ $t('Room request') }}</span>
                </span>
                <ArtworkBaseListbox
                    v-model="event.room"
                    :items="sortedRooms"
                    :search-keys="['name','id']"
                    :placeholder="$t('Please select a Room')"
                    :disabled="canEditComponent === false || !hasPermission"
                    @update:model-value="onRoomChange"
                />
                <!--<BaseCombobox
                    v-model="event.room"
                    :items="sortedRooms"
                    :return-object="true"
                    @update:model-value="updateEventInDatabase"
                    by="id"
                    option-label="name"
                    option-key="id"
                    :placeholder="$t('Please select a Room')"
                    :search-fields="['name']"
                    coerce="number"
                />-->

            </div>

            <!-- Start Day -->
            <div class="print:col-span-2" :style="getColumnSize(5)">
                <div class="relative flex items-center gap-1">
                    <BaseInput
                        v-model="draftStartDate"
                        type="date"
                        :id="'day-' + index"
                        :disabled="canEditComponent === false || !hasPermission"
                        @mousedown="storeFocus('day-' + index)"
                        @focusout="onStartDateFocusOut"
                        class="min-w-0 flex-1"
                    />
                    <!-- Ausnahme-Anzeige bei ausgeblendeter Enddatum-Spalte: mehrtägige
                         Termine sind nie unsichtbar mehrtägig. Klick blendet die Spalte ein.
                         Amber-Puls, wenn eine Startdatum-Änderung das Ende still betroffen hat. -->
                    <button
                        v-if="!showEndDate && (isMultiDay || endDateHintPulse)"
                        type="button"
                        v-tooltip.bottom="endChipTooltipBinding"
                        class="shrink-0 inline-flex items-center rounded-full px-1.5 py-0.5 text-[11px] font-medium whitespace-nowrap cursor-pointer transition-colors"
                        :class="endDateHintPulse
                            ? 'bg-warning-surface text-warning ring-1 ring-warning-border animate-pulse'
                            : 'bg-surface-sunken text-text-muted ring-1 ring-border-subtle hover:text-accent-700'"
                        @click="revealEndDateColumn"
                    >→ {{ formatChipDate(event.end_day) }}</button>
                </div>
            </div>

            <!-- Start time -->
            <div class="col-span-1" :style="getColumnSize(6)">
                <div class="flex items-center gap-1" >
                    <ToolTipComponent
                        v-if="event.is_series || event.series_id"
                        :icon="IconRepeat"
                        icon-size="size-4"
                        :tooltip-text="$t('Recurring event')"
                        direction="bottom"
                        class="shrink-0"
                    />
                    <BaseInput
                        v-model="draftStartTime"
                        v-if="timeArray"
                        type="time"
                        :id="'start-time-' + index"
                        class="print:border-0 min-w-0 flex-1"
                        :disabled="canEditComponent === false || !hasPermission"
                        @mousedown="storeFocus('start-time-' + index)"
                        @focusout="onStartTimeFocusOut"
                    />
                </div>
            </div>

            <!-- End Day (optional) -->
            <div v-if="showEndDate" class="print:col-span-2" :style="getColumnSize(5)">
                <div class="relative">
                    <BaseInput
                        v-model="event.end_day"
                        type="date"
                        :id="'end-day-' + index"
                        :disabled="canEditComponent === false || !hasPermission"
                        @mousedown="storeFocus('end-day-' + index)"
                        @focusout="updateEventInDatabase"
                    />
                </div>
            </div>

            <!-- End time -->
            <div class="col-span-1" :style="getColumnSize(6)">
                <div class="flex items-center" v-if="timeArray">
                    <BaseInput
                        v-model="draftEndTime"
                        type="time"
                        :id="'end_time-' + index"
                        class="print:border-0"
                        :disabled="canEditComponent === false || !hasPermission"
                        @focusout="onEndTimeFocusOut"
                        @mousedown="storeFocus('end_time-' + index)"
                    />
                </div>
            </div>

            <!-- Einlass (nur wenn instanzweit aktiv) -->
            <div v-if="usePage().props.event_admission_module" class="col-span-1" :style="getColumnSize(6)">
                <div class="flex items-center" v-if="timeArray">
                    <BaseInput
                        v-model="draftAdmissionTime"
                        type="time"
                        :id="'admission-time-' + index"
                        class="print:border-0"
                        :disabled="canEditComponent === false || !hasPermission"
                        @focusout="onAdmissionTimeFocusOut"
                        @mousedown="storeFocus('admission-time-' + index)"
                    />
                </div>
            </div>

            <!-- Actions: feste Breite (Spiegel: Spacer in BulkHeader), damit der
                 flex-grow-Restplatz in Header und Zeilen identisch aufgeht. -->
            <div
                v-if="canEditComponent && hasPermission"
                class="flex items-center col-span-1 print:hidden shrink-0"
                :class="isInModal ? (eventChainsActive ? 'w-28' : 'w-16') : (eventChainsActive ? 'w-64' : 'w-56')"
            >
                <div class="flex items-center gap-x-3">
                    <ToolTipComponent
                        :icon="IconNote"
                        v-if="!isInModal"
                        :tooltip-text="$t('Edit the description')"
                        stroke="1.5"
                        @click="openNoteModal = true"
                        icon-size="size-5"
                        :classes-button="(event?.description && event.description.toString().trim().length > 0) ? 'ui-button !border-black border-2' : 'ui-button'"
                    />
                    <ToolTipComponent
                        v-if="event.start_time && event.end_time && !event.copy && !isInModal"
                        :tooltip-text="$t('Set the event to all-day')"
                        icon="IconClock24"
                        icon-size="size-5"
                        stroke="1.5"
                        @click="removeTime"
                        classes-button="ui-button"
                    />

                    <ToolTipComponent
                        v-if="rowChains.length && !event.copy"
                        :icon="IconRoute"
                        :tooltip-text="event.process_chain_id ? $t('Create missing follow-up events') : $t('Create event chain')"
                        icon-size="size-5"
                        stroke="1.5"
                        @click="bulkEventChains.open(event)"
                        classes-button="ui-button"
                    />

                    <!-- Copy Menu -->
                    <BaseMenu show-custom-icon dots-color="!text-text-muted" classes-button="ui-button" stroke-width="1.5" dots-size="size-5" classes="mr-3"
                              :icon="IconCopy" translation-key="Copy" menu-width="w-fit" white-menu-background>
                        <div class="flex items-center gap-x-2 p-3">
                            <IconCirclePlus class="w-6 h-6 min-w-6 min-h-6 text-text-muted" stroke-width="2" />
                            <BaseInput
                                type="number"
                                label="Count"
                                v-model="event.copyCount"
                                min="1"
                                minlength="1"
                                max="1000"
                                id="amount"
                            />
                            <Listbox as="div" class="relative" v-model="event.copyType" id="room">
                                <ListboxButton class="menu-button rounded-lg">
                                    <div class="flex-grow flex text-left text-sm/5 font-semibold text-text !w-12 truncate">
                                        {{ event.copyType?.name }}
                                    </div>
                                    <IconChevronDown stroke-width="1.5" class="h-5 w-5 text-text" aria-hidden="true" />
                                </ListboxButton>
                                <ListboxOptions
                                    class="w-44 rounded-xl border border-border-subtle/60 bg-white backdrop-blur max-h-32 overflow-y-auto text-sm absolute z-30 shadow-lg">
                                    <ListboxOption
                                        v-for="copyType in copyTypes"
                                        :key="copyType.name"
                                        :value="copyType"
                                        v-slot="{ selected }"
                                        class="hover:bg-accent-700/90 text-text-subtle cursor-pointer px-3 py-2 flex justify-between">
                                        <div :class="[selected ? 'text-accent-600' : 'text-text', 'flex']">
                                            {{ copyType.name }}
                                        </div>
                                        <IconCheck stroke-width="1.5" v-if="selected" class="h-5 w-5 text-success" aria-hidden="true" />
                                    </ListboxOption>
                                </ListboxOptions>
                            </Listbox>
                            <IconCircleCheckFilled
                                @click="createCopyByEventWithData(event)"
                                class="w-8 h-8 min-w-6 min-h-6 text-accent-600 cursor-pointer hover:brightness-110 transition"
                                stroke-width="2"
                            />
                        </div>
                    </BaseMenu>

                    <!-- Edit/Delete Menu -->
                    <BaseMenu has-no-offset white-menu-background menu-width="!w-fit" v-if="!isInModal">
                        <BaseMenuItem white-menu-background :icon="IconEdit" title="Edit" @click="$emit('editEvent', event)" />
                        <BaseMenuItem
                            v-if="(index > 0 && !event.copy) || !isInModal"
                            white-menu-background
                            :icon="IconTrash"
                            title="Put in the trash"
                            @click="openDeleteEventConfirmModal"
                        />
                        <BaseMenuItem
                            v-if="(event.is_series || event.series_id) && hasAdminRole()"
                            white-menu-background
                            :icon="IconTrash"
                            title="Delete all series events"
                            @click="showDeleteSeriesModal = true"
                        />
                        <BaseMenuItem
                            v-if="(event.is_series || event.series_id) && hasAdminRole()"
                            white-menu-background
                            :icon="IconEdit"
                            title="Edit all series events"
                            @click="showEditSeriesModal = true"
                        />
                        <BaseMenuItem
                            v-if="canAnswerRoomRequest"
                            white-menu-background
                            :icon="IconCheck"
                            title="Confirm event"
                            @click="answerRoomRequest({accepted: true})"
                        />
                        <BaseMenuItem
                            v-if="canAnswerRoomRequest"
                            white-menu-background
                            :icon="IconX"
                            title="Decline event"
                            @click="showAnswerRoomRequestModal = true"
                        />
                    </BaseMenu>
                </div>
            </div>
            <!-- Zeile ohne Bearbeitungsrecht: gleiche Breite frei halten, sonst verrutschen die Spalten -->
            <div
                v-else-if="reserveActionsSpace"
                class="col-span-1 print:hidden shrink-0"
                :class="isInModal ? (eventChainsActive ? 'w-28' : 'w-16') : (eventChainsActive ? 'w-64' : 'w-56')"
                aria-hidden="true"
            ></div>
        </div>

        <!-- Inline description row -->
        <div
            v-if="showDescriptionInBulk"
            class="border-t border-b border-dashed border-border border-l-2 border-l-zinc-300 ml-6 bg-surface-sunken/50 rounded-b-lg px-3 py-1.5"
        >
            <div v-if="!editingDescription" @click="startEditDescription"
                 class="min-h-[24px] flex items-center"
                 :class="canEditRow ? 'cursor-pointer' : 'cursor-default'">
                <template v-if="event.description && event.description.toString().trim().length > 0">
                    <span class="text-sm text-text-muted whitespace-pre-line break-words">{{ event.description }}</span>
                </template>
                <template v-else-if="canEditRow">
                    <IconNote class="size-4 text-text-subtle mr-1.5" stroke-width="1.5" />
                    <span class="text-sm text-text-subtle italic">{{ $t('Add description') }}</span>
                </template>
            </div>
            <div v-else>
                <textarea
                    ref="descriptionTextarea"
                    v-model="draftDescription"
                    @focus="onDescriptionFocus"
                    @focusout="onDescriptionFocusOut"
                    @keydown.enter.ctrl="saveDescription"
                    maxlength="250"
                    rows="2"
                    class="w-full border border-text-muted/30 rounded-lg text-sm px-2 py-1 resize-none focus:outline-none focus:ring-1 focus:ring-text-muted/50"
                />
            </div>
        </div>

        <!-- Delete confirmation -->
        <confirmation-component
            v-if="showDeleteEventConfirmModal"
            :confirm="$t('Delete')"
            :titel="$t('Delete event')"
            :description="$t('Are you sure you want to put the selected appointments in the recycle bin? All sub-events will also be deleted.')"
            @closed="onCloseDeleteEventConfirmModal"
        />

        <!-- Notes Modal -->
        <AddEditEventNoteModal :event="event" v-if="openNoteModal" @close="openNoteModal = false" />

        <!-- Delete Series Events Modal -->
        <ConfirmDeleteModal
            v-if="showDeleteSeriesModal"
            :title="$t('Delete all series events')"
            :description="$t('Do you really want to delete all events of this series?')"
            @closed="showDeleteSeriesModal = false"
            @delete="confirmDeleteSeriesEvents"
        />

        <!-- Edit Series Events Modal -->
        <EditSeriesEventsModal
            v-if="showEditSeriesModal"
            :event="event"
            :rooms="rooms"
            @close="showEditSeriesModal = false"
        />

        <BulkRoomRequestAnswerModal
            v-if="showAnswerRoomRequestModal"
            :event="event"
            :processing="isAnsweringRoomRequest"
            @answer="answerRoomRequest"
            @close="showAnswerRoomRequestModal = false"
        />
    </div>
</template>


<script setup>
import {
    IconCheck,
    IconChevronDown,
    IconCircleCheckFilled, IconCopy, IconEdit, IconNote,
    IconCirclePlus, IconHourglassEmpty, IconRepeat, IconRoute, IconTrash, IconX,
    IconArrowsSort,
} from "@tabler/icons-vue";
import {
    Listbox,
    ListboxButton,
    ListboxOption,
    ListboxOptions,
} from "@headlessui/vue";
import {router, usePage} from "@inertiajs/vue3";
import {mayAnswerRoomRequestIn} from "@/Helper/roomAdminRights.js";
import ToolTipDefault from "@/Components/ToolTips/ToolTipDefault.vue";
import ConfirmationComponent from "@/Layouts/Components/ConfirmationComponent.vue";
import {computed, defineAsyncComponent, inject, nextTick, onBeforeUnmount, onMounted, ref, watch} from "vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import AddEditEventNoteModal from "@/Pages/Projects/Components/BulkComponents/AddEditEventNoteModal.vue";
import {getBulkColumnSize as getColumnSize} from "@/Pages/Projects/Components/BulkComponents/bulkColumnSizing.js";
import BaseMenu from "@/Components/Menu/BaseMenu.vue";
import BaseMenuItem from "@/Components/Menu/BaseMenuItem.vue";
import {Float} from "@headlessui-float/vue";
import {hasUserInteractedSince} from "@/Helper/userInteraction.js";
import {focusedDescriptionKey, openDescriptionEdits} from "@/Pages/Projects/Components/BulkComponents/bulkDescriptionEdits.js";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseCombobox from "@/Artwork/Inputs/BaseCombobox.vue";
import axios from "axios";
import {ticketingMoveHeaders} from "@/Composeables/useTicketingMove.js";
import {comparableEvent, rememberRejectedSave, runRowSave, wasJustRejected} from "@/Pages/Projects/Components/BulkComponents/bulkRowSync.js";
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import EditSeriesEventsModal from "@/Components/Calendar/Elements/Events/EditSeriesEventsModal.vue";
import {usePermission} from "@/Composeables/Permission.js";
import {useTranslation} from "@/Composeables/Translation.js";

const BulkRoomRequestAnswerModal = defineAsyncComponent({
    loader: () => import('@/Pages/Projects/Components/BulkComponents/BulkRoomRequestAnswerModal.vue'),
});

const focusRegistry  = inject('focusRegistry');      // { id, type }
const storeFocus     = inject('storeFocusGlobal');
// B: Multi-Edit-Status zentral injizieren (siehe BulkBody provide('bulkMultiEdit', ...)).
// Fallback auf die Prop, falls die Komponente ohne Provider verwendet wird.
const injectedMultiEdit = inject('bulkMultiEdit', null);
// Terminketten: passende Regeln der Zeile kommen aus BulkBody (gesammelte Abfrage)
const bulkEventChains = inject('bulkEventChains', null);
const eventChainsActive = !!bulkEventChains && !!usePage().props.event_chains_active;
const rowChains = computed(() => bulkEventChains?.chainsForRow(props.event) ?? []);
// Ausgangstermin der Kette: gefülltes Symbol, denn nach ihm richtet sich der Platz der Kette in der Sortierung
const isChainInitialEvent = computed(() => !!props.event.process_chain_id && !(Number(props.event.process_chain_position) > 0));
const chainMemberText = computed(() => {
    const name = props.event.process_rule_name ?? '';
    return !isChainInitialEvent.value
        ? $t('Follow-up event {position} of event chain "{name}"', { position: props.event.process_chain_position, name }) + '.'
        : $t('Initial event of event chain "{name}"', { name }) + '.';
});
// Beim Überfahren heben sich alle Zeilen derselben Kette hervor (über das DOM, ohne Neuberechnung der Zeilen)
const highlightChain = (on) => {
    const chainId = props.event.process_chain_id;
    if (!chainId) return;
    document.querySelectorAll(`[data-chain-id="${chainId}"]`).forEach((element) => {
        element.classList.toggle('event-chain-highlight', on);
    });
};
const {hasAdminRole, can} = usePermission(usePage().props);
const $t = useTranslation();

const props = defineProps({
    event: { type: Object, required: true },
    timeArray: { type: Boolean, required: true },
    event_types: { type: Object, required: true },
    rooms: { type: Object, required: true },
    copyTypes: { type: Array, required: true },
    index: { type: Number, required: true },
    isInModal: { type: Boolean, required: false, default: false },
    canEditComponent: { type: Boolean, required: true },
    eventStatuses: { type: Object, required: true },
    multiEdit: { type: Boolean, required: false, default: false },
    hasPermission: { type: Boolean, required: false, default: true },
    // Platz der Aktionsspalte auch ohne Bearbeitungsrecht frei halten (Liste mit nur teilweise bearbeitbaren Zeilen)
    reserveActionsSpace: { type: Boolean, required: false, default: false },
    lastEditEventIds: { type: Array, required: false, default: () => [] },
    showEndDate: { type: Boolean, required: false, default: false },
});

const emit = defineEmits(['deleteCurrentEvent', 'createCopyByEventWithData', 'openEventComponent', 'editEvent']);
const openEventComponent = (payload) => emit('openEventComponent', payload);

// B: Bevorzugt den zentral bereitgestellten Multi-Edit-Status, sonst die Prop.
const effectiveMultiEdit = computed(() => injectedMultiEdit ? injectedMultiEdit.value : props.multiEdit);

// Sammel-Gate für alle Bearbeitungen einer Zeile: Tab-Schreibrecht UND Event-Berechtigung.
const canEditRow = computed(() => props.canEditComponent !== false && props.hasPermission);

// Genau EINE bg-Utility pro Zustand (statt bedingter Klassen zusätzlich zu bg-white/70,
// deren Gewinner von der CSS-Reihenfolge abhinge). "Neu" gewinnt vor "zuletzt bearbeitet".
const rowMarkerClass = computed(() => {
    if (isMovedRow.value) {
        // drei Pulse, danach bleibt die Markierung ruhig stehen, bis der Hinweis ausläuft
        return 'bg-warning-surface outline-2 -outline-offset-2 outline-warning-border animate-[pulse_0.9s_ease-in-out_3]';
    }
    if (props.event?.isNew) {
        return 'bg-special-pink-surface/60 outline-2 -outline-offset-2 outline-special-pink-border';
    }
    if (props.lastEditEventIds.includes(props.event?.id)) {
        return 'bg-accent-50/80 outline-2 -outline-offset-2 outline-accent-200';
    }
    return 'bg-white/70';
});

const showMenu = ref(false);
const dayString = ref(null);
const openNoteModal = ref(false);
const event_properties = inject('event_properties');
const showDeleteEventConfirmModal = ref(false);
const showDeleteSeriesModal = ref(false);
const showEditSeriesModal = ref(false);
const showAnswerRoomRequestModal = ref(false);
const isAnsweringRoomRequest = ref(false);

// Inline description
const showDescriptionInBulk = inject('showDescriptionInBulk', ref(false));

// Bearbeitungsverhalten beim Ändern des Startdatums: Zeitraum mitverschieben (true)
// oder Enddatum fixiert lassen (false, Standard). Kommt aus BulkBody (provide),
// Fallback auf das User-Setting, falls ohne Provider verwendet.
const shiftPeriodOnStartDateChange = inject('shiftPeriodOnStartDateChange', null);
const shouldShiftPeriod = () => shiftPeriodOnStartDateChange
    ? !!shiftPeriodOnStartDateChange.value
    : !!usePage().props.auth.user?.shift_period_on_start_date_change;

// --- Enddatum-Chip (Ausnahme-Anzeige bei ausgeblendeter Enddatum-Spalte) ---
const injectedShowEndDate = inject('bulkShowEndDate', null);
// "Zuletzt bearbeitet"-Markierung sofort aus der eigenen Save-Response setzen —
// ohne diesen Aufruf hinge die blaue Tönung am eigenen Broadcast-Roundtrip.
const markRowEdited = inject('bulkMarkRowEdited', () => {});
const isMultiDay = computed(() => !!props.event.end_day && props.event.end_day !== props.event.day);

// Kurzer Amber-Puls, wenn eine Startdatum-Änderung das (unsichtbare) Ende betroffen hat
const endDateHintPulse = ref(false);
let endDateHintTimer = null;
const triggerEndDateHint = () => {
    endDateHintPulse.value = true;
    if (endDateHintTimer) clearTimeout(endDateHintTimer);
    endDateHintTimer = setTimeout(() => {
        endDateHintPulse.value = false;
    }, 2500);
};

const revealEndDateColumn = () => {
    if (injectedShowEndDate) injectedShowEndDate.value = true;
};

// Kompaktformat für den Chip: DD.MM., Jahr nur wenn abweichend vom Startjahr
const formatChipDate = (iso) => {
    const d = parseISODateToUTCMidnight(iso);
    if (!d) return '';
    const start = parseISODateToUTCMidnight(props.event.day);
    const dd = String(d.getUTCDate()).padStart(2, '0');
    const mm = String(d.getUTCMonth() + 1).padStart(2, '0');
    const sameYear = start && start.getUTCFullYear() === d.getUTCFullYear();
    return sameYear ? `${dd}.${mm}.` : `${dd}.${mm}.${d.getUTCFullYear()}`;
};

const formatFullDate = (iso) => {
    const d = parseISODateToUTCMidnight(iso);
    if (!d) return '';
    return `${String(d.getUTCDate()).padStart(2, '0')}.${String(d.getUTCMonth() + 1).padStart(2, '0')}.${d.getUTCFullYear()}`;
};

const roomRequestTooltipBinding = computed(() => ({
    value: $t('Room request: this event is not firmly booked until the request has been accepted.'),
    appendTo: 'body',
    class: 'aw-tooltip'
}));

// Antwort des Speicherns übernehmen: Markierung "zuletzt bearbeitet" und Raumanfrage-Kennzeichen
// (ein Raumwechsel ohne Buchungsrecht macht den Termin zur Raumanfrage)
const applySavedEvent = (event, savedEvent) => {
    markRowEdited(event.id, savedEvent?.updated_at);
    if (savedEvent && 'occupancy_option' in savedEvent) {
        event.occupancy_option = !!savedEvent.occupancy_option;
    }
};

const endChipTooltipBinding = computed(() => ({
    value: $t('Event ends on {0}. Click to show the end date column.', [formatFullDate(props.event.end_day)]),
    appendTo: 'body',
    class: 'aw-tooltip'
}));
// Beschreibung inline bearbeiten. Der Zustand (offen, Entwurf, Fokus) hängt am TERMIN, nicht an dieser
// Komponente: die virtuelle Liste recycelt Komponenten – nach dem Speichern einer anderen Zeile zeigte
// die Instanz, in der man gerade tippte, plötzlich einen anderen Termin; Feld und Fokus waren weg.
const eventKey = computed(() => props.event.id ?? props.event.localUid);
const descriptionEdit = computed(() => openDescriptionEdits.get(eventKey.value) ?? null);
const editingDescription = computed(() => descriptionEdit.value !== null);
const draftDescription = computed({
    get: () => descriptionEdit.value?.draft ?? '',
    set: (value) => {
        if (descriptionEdit.value) {
            descriptionEdit.value.draft = value;
        }
    },
});
const descriptionTextarea = ref(null);

// Zeigt diese Komponente (wieder) den Termin, dessen Feld den Fokus hatte: Fokus zurückholen
// – aber nur, wenn gerade nichts anderes den Fokus hat (sonst nähme es einem anderen Feld den Fokus weg)
watch(descriptionTextarea, (textarea) => {
    const focusIsFree = !document.activeElement || document.activeElement === document.body;
    if (textarea && focusedDescriptionKey.value === eventKey.value && focusIsFree) {
        textarea.focus({preventScroll: true});
    }
});

const startEditDescription = () => {
    if (!canEditRow.value) return;
    openDescriptionEdits.set(eventKey.value, {draft: props.event.description || ''});
    focusedDescriptionKey.value = eventKey.value;
    nextTick(() => {
        descriptionTextarea.value?.focus();
    });
};

/**
 * Fokusverlust nur dann als „fertig“ werten, wenn die Person ihn ausgelöst hat (Klick/Taste außerhalb
 * des Felds nach dem Fokussieren). Bei einem Fensterwechsel oder Neu-Rendern der Liste bleibt das Feld
 * offen und holt sich den Fokus zurück.
 */
let descriptionFocusedAt = 0;
const onDescriptionFocus = () => {
    descriptionFocusedAt = performance.now();
    focusedDescriptionKey.value = eventKey.value;
};
const onDescriptionFocusOut = (focusEvent) => {
    if (!document.hasFocus()) {
        return;
    }
    // Fokus ging an ein anderes Element (Tab/Shift+Tab, Klick in ein Feld): die Person ist fertig.
    // Der Tab-keydown hat die Textarea selbst als Ziel und zählt für die Interaktionsprüfung nicht.
    const nextFocus = focusEvent?.relatedTarget;
    if (nextFocus && !descriptionTextarea.value?.contains(nextFocus)) {
        saveDescription();
        return;
    }
    if (!hasUserInteractedSince(descriptionFocusedAt, descriptionTextarea.value)) {
        nextTick(() => descriptionTextarea.value?.focus({preventScroll: true}));
        return;
    }
    saveDescription();
};

const saveDescription = async () => {
    // Termin und Entwurf jetzt festhalten: nach dem await kann diese Komponente schon einen
    // anderen Termin zeigen
    const event = props.event;
    const key = eventKey.value;
    const draft = openDescriptionEdits.get(key)?.draft ?? event.description ?? '';
    openDescriptionEdits.delete(key);
    if (focusedDescriptionKey.value === key) {
        focusedDescriptionKey.value = null;
    }
    if (draft === (event.description || '')) {
        return;
    }
    // Sofort anzeigen statt bis zur Antwort den alten Text
    const previousDescription = event.description;
    event.description = draft;
    if (!event.id) {
        return;
    }
    try {
        const {data} = await axios.patch(route('event.update.description', event.id), {
            description: draft
        });
        applySavedEvent(event, data?.event);
    } catch {
        // Fehlermeldung zeigt der axios-Interceptor; Entwurf nicht verlieren, Feld wieder öffnen
        event.description = previousDescription;
        openDescriptionEdits.set(key, {draft});
    }
};

// Offene Raumanfrage, die die angemeldete Person beantworten darf (EventPolicy::answerRoomRequest).
// Unabhängig vom Bearbeitungsrecht der Zeile: Raumadmins ohne Buchungsrecht antworten über das Symbol.
const canAnswerRoomRequest = computed(() => !!props.event.id
    && !!props.event.occupancy_option
    && !props.event.is_planning
    && !!props.event.room?.id
    && !props.isInModal
    && mayAnswerRoomRequestIn({
        rooms: props.rooms,
        roomId: props.event.room.id,
        userId: usePage().props.auth.user?.id,
        isAdmin: hasAdminRole(),
        canBookWithoutRequest: can('create events without request'),
    }));

const answerRoomRequestTooltipBinding = computed(() => ({
    value: $t('Room request: click to confirm or decline.'),
    appendTo: 'body',
    class: 'aw-tooltip'
}));

// Zusagen: der Termin ist fest gebucht. Absagen: der Termin verliert den Raum (Änderungsanfragen springen
// auf die bestätigte Belegung zurück). Die Benachrichtigungen verschickt der Server.
const answerRoomRequest = async ({accepted, comment = ''}) => {
    // Termin festhalten: nach dem await kann diese (recycelte) Komponente einen anderen Termin zeigen
    const event = props.event;
    if (!event.id || isAnsweringRoomRequest.value) return;
    isAnsweringRoomRequest.value = true;

    try {
        const {data} = accepted
            ? await axios.put(route('events.accept', {event: event.id}), {adminComment: comment})
            : await axios.put(route('events.decline', {event: event.id}), {comment});
        applyAnsweredEvent(event, data?.event);
        showAnswerRoomRequestModal.value = false;
    } catch (error) {
        // Fehlermeldung zeigt der axios-Interceptor. 409 = inzwischen von jemand anderem beantwortet
        if (error?.response?.status === 409) {
            showAnswerRoomRequestModal.value = false;
        }
    } finally {
        isAnsweringRoomRequest.value = false;
    }
};

const applyAnsweredEvent = (event, answeredEvent) => {
    if (!answeredEvent) return;
    const roomList = Array.isArray(props.rooms) ? props.rooms : Object.values(props.rooms ?? {});
    event.occupancy_option = !!answeredEvent.occupancy_option;
    event.room = answeredEvent.room
        ? (roomList.find(room => room.id === answeredEvent.room.id) ?? answeredEvent.room)
        : null;
    event.day = answeredEvent.day;
    event.end_day = answeredEvent.end_day || answeredEvent.day;
    event.start_time = answeredEvent.start_time || '';
    event.end_time = answeredEvent.end_time || '';
    markRowEdited(event.id, answeredEvent.updated_at);

    // Gespeicherten Stand nachziehen, sonst hält die nächste Bearbeitung den Raum für geändert
    if (!window.__bulkEventSnapshots) window.__bulkEventSnapshots = {};
    window.__bulkEventSnapshots[`event-snapshot-${event.id}`] = getComparableEvent(event);
};

// Local draft state for start date to prevent immediate re-sorting while typing
const draftStartDate = ref(props.event.day);

// Local draft state for times to prevent immediate re-sorting while typing
const draftStartTime = ref(props.event.start_time || '');
const draftEndTime = ref(props.event.end_time || '');
const draftAdmissionTime = ref(props.event.admission_time?.slice(0, 5) || '');

// Wurzel-Element der Zeile, um beim focusout zu erkennen, ob der Fokus in ein
// anderes Feld derselben Event-Zeile wandert.
const rowRootEl = ref(null);

// True, wenn der Fokus beim focusout in ein anderes Eingabefeld derselben Zeile
// wandert (Feld-zu-Feld-Wechsel). Dann wird die Speicherung/das Autofill aufgeschoben,
// damit kein Patch/Re-Sort/Autofill den Cursor aus dem gerade angeklickten Feld reißt.
// Klicks auf Buttons/Menüs zählen NICHT – die sollen ganz normal speichern.
const focusStaysInRow = (e) => {
    const rt = e?.relatedTarget;
    if (!rt || !rowRootEl.value || !rowRootEl.value.contains(rt)) return false;
    return rt.tagName === 'INPUT' || rt.tagName === 'SELECT' || rt.tagName === 'TEXTAREA';
};

// Solange der Fokus in der Zeile liegt, behält sie ihren Platz in der Liste (BulkBody friert die
// Sortierwerte ein). Erst beim Verlassen wird neu einsortiert – und der Sprung sichtbar gemacht.
const rowEdit = inject('bulkRowEdit', null);
const movedRowKey = inject('bulkMovedRowKey', null);
const isMovedRow = computed(() => movedRowKey?.value != null && movedRowKey.value === eventKey.value);

const onRowFocusIn = () => {
    rowEdit?.begin(props.event);
};

// Auswahllisten (Status, Typ, Raum) hängen ihre Optionen an <body> und holen den Fokus dorthin. Für die
// Zeile ist das kein Verlassen: sie bleibt eingefroren, bis der Fokus wirklich woanders landet.
const isDetachedOverlay = (el) => !!el?.closest?.('#headlessui-portal-root, [role="listbox"], [role="menu"]');
let stopOverlayWatch = null;
const watchOverlayUntilRowIsLeft = (event) => {
    stopOverlayWatch?.();
    const onFocusIn = (focusEvent) => {
        const target = focusEvent.target;
        if (isDetachedOverlay(target)) return;
        stopOverlayWatch?.();
        if (rowRootEl.value?.contains(target) && props.event === event) return;
        leaveRow(event);
    };
    document.addEventListener('focusin', onFocusIn, true);
    stopOverlayWatch = () => {
        document.removeEventListener('focusin', onFocusIn, true);
        stopOverlayWatch = null;
    };
};

const leaveRow = (event) => {
    if (event.id && props.event === event) {
        updateEventInDatabase();
    }
    rowEdit?.end(event);
};

const onRowFocusOut = (e) => {
    const rt = e?.relatedTarget;
    if (rt && rowRootEl.value && rowRootEl.value.contains(rt)) return;
    const event = props.event;
    if (rt && isDetachedOverlay(rt)) {
        watchOverlayUntilRowIsLeft(event);
        return;
    }
    // Feld-zu-Feld-Wechsel haben das Speichern aufgeschoben (focusStaysInRow). Verlässt der Fokus die
    // Zeile über ein Feld ohne eigenes Speichern (z. B. eine Auswahlliste), ginge die Eingabe sonst verloren.
    if (event.id) {
        updateEventInDatabase();
    }
    rowEdit?.end(event);
};

// Recycelt die virtuelle Liste diese Komponente oder baut sie ab, während der Fokus noch in der Zeile
// lag, kommt kein focusout mehr: die alte Zeile trotzdem freigeben.
watch(() => props.event, (next, previous) => {
    // Derselbe Termin als neues Objekt (Neuladen der Liste) ist kein Wechsel
    if (!previous || (previous.id != null && previous.id === next?.id)) return;
    stopOverlayWatch?.();
    rowEdit?.end(previous);
}, {flush: 'sync'});
onBeforeUnmount(() => {
    stopOverlayWatch?.();
    rowEdit?.end(props.event);
});

const parseISODateToUTCMidnight = (iso) => {
    if (!iso) return null;
    const s = String(iso).slice(0, 10);
    const [y, m, d] = s.split('-').map(Number);
    if (!y || !m || !d) return null;
    return new Date(Date.UTC(y, m - 1, d));
};

const formatUTCDateToISO = (date) => {
    const y = date.getUTCFullYear();
    const m = String(date.getUTCMonth() + 1).padStart(2, '0');
    const d = String(date.getUTCDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
};

const addDaysISO = (iso, days) => {
    const base = parseISODateToUTCMidnight(iso);
    if (!base) return iso;
    base.setUTCDate(base.getUTCDate() + Number(days || 0));
    return formatUTCDateToISO(base);
};

const diffDaysISO = (fromISO, toISO) => {
    const from = parseISODateToUTCMidnight(fromISO);
    const to = parseISODateToUTCMidnight(toISO);
    if (!from || !to) return 0;
    const ms = to.getTime() - from.getTime();
    return Math.round(ms / (1000 * 60 * 60 * 24));
};

// Spalten-Maße kommen aus bulkColumnSizing.js (geteilt mit BulkHeader —
// Header und Zeilen sind getrennte Flex-Container und müssen identisch rechnen).

const createCopyByEventWithData = (event) => emit('createCopyByEventWithData', event);
const openDeleteEventConfirmModal = () => showDeleteEventConfirmModal.value = true;
const onCloseDeleteEventConfirmModal = (closedOnPurpose) => { if (closedOnPurpose) emit('deleteCurrentEvent', props.event); showDeleteEventConfirmModal.value = false; };

const confirmDeleteSeriesEvents = () => {
    // JSON-Endpunkt (kein Inertia-Response)
    axios.delete(route('events.series.delete', props.event.id), { data: { scope: 'all' } })
        .finally(() => {
            showDeleteSeriesModal.value = false;
            window.location.reload();
        });
};

// helpers for snapshot comparison (Vergleichsstand: bulkRowSync.js, geteilt mit der Live-Aktualisierung)
const getComparableEvent = comparableEvent;
const isEqual = (a, b) => JSON.stringify(a) === JSON.stringify(b);

// Felder, deren Änderung einen Termin im Verkauf verschiebt
const MOVE_FIELDS = ['roomId', 'day', 'end_day', 'start_time', 'end_time', 'admission_time'];
const movesTheDate = (current, last) => !last || MOVE_FIELDS.some((field) => current[field] !== last[field]);

/** Zeiten der Zeile zurück auf den gespeicherten Stand, wenn das Verschieben abgebrochen wurde. */
const restoreTimes = (snapshot) => {
    props.event.start_time = snapshot.start_time;
    props.event.end_time = snapshot.end_time;
    props.event.admission_time = snapshot.admission_time;
    draftStartTime.value = snapshot.start_time || '';
    draftEndTime.value = snapshot.end_time || '';
    draftAdmissionTime.value = snapshot.admission_time?.slice(0, 5) || '';
};


// Raum der Zeile auf den zuletzt gespeicherten Stand zurücksetzen – aus dem AKTUELLEN Snapshot (ein parallel
// erfolgreicher Wechsel kann ihn inzwischen aktualisiert haben) und nur, wenn er vom angezeigten Raum abweicht.
const resetRoomToSavedSnapshot = (event, snapshotKey) => {
    const savedComparable = window.__bulkEventSnapshots?.[snapshotKey] ?? null;
    if (!savedComparable || savedComparable.roomId === (event.room?.id ?? null)) {
        return;
    }
    const roomList = Array.isArray(props.rooms) ? props.rooms : Object.values(props.rooms ?? {});
    // Raum nicht (mehr) in der Auswahl (z. B. Papierkorb): Platzhalter mit ID und Name statt null –
    // sonst fehlte der Raum bei der nächsten Bearbeitung ganz
    event.room = savedComparable.roomId === null
        ? null
        : (roomList.find(room => room.id === savedComparable.roomId)
            ?? { id: savedComparable.roomId, name: savedComparable.roomName ?? '' });
};

const updateEventInDatabase = async () => {
    // Termin festhalten: nach den awaits kann diese (recycelte) Komponente einen anderen Termin zeigen
    const event = props.event;
    await nextTick(); // v-model Werte sicherstellen

    // Autofill direkt auf den Termin anwenden
    if (event.start_time && !event.end_time) {
        const s = new Date(`01/01/2000 ${event.start_time}`);
        s.setMinutes(s.getMinutes() + 30);
        event.end_time = s.toTimeString().slice(0,5);
    }
    if (!event.start_time && event.end_time) {
        const e = new Date(`01/01/2000 ${event.end_time}`);
        e.setMinutes(e.getMinutes() - 30);
        event.start_time = e.toTimeString().slice(0,5);
    }

    // Validierung
    if (event.type?.individual_name && !event.name) {
        event.nameError = true;
        return;
    }
    event.nameError = false;

    if (!event.id) return;
    // Je Termin nacheinander speichern: eine Änderung während eines laufenden Speicherns wird direkt
    // danach gespeichert. Vorher wurde sie stillschweigend verworfen (auch die eines ANDEREN Termins,
    // wenn die recycelte Komponente gerade für diesen speicherte).
    await runRowSave(event.id, () => patchEventIfChanged(event));
};

const patchEventIfChanged = async (event) => {
    // Snapshot-Vergleich auf Basis des aktuellen Stands
    if (!window.__bulkEventSnapshots) window.__bulkEventSnapshots = {};
    const snapshotKey = `event-snapshot-${event.id}`;
    const currentComparable = getComparableEvent(event);
    const lastComparable = window.__bulkEventSnapshots[snapshotKey] ?? null;

    // Wenn nichts geändert wurde, abbrechen
    if (lastComparable && isEqual(currentComparable, lastComparable)) {
        return;
    }
    // Feld und Zeile melden dasselbe Verlassen: einen eben gescheiterten Stand nicht gleich noch einmal
    // senden (sonst erscheint die Fehlermeldung doppelt). Eine spätere Eingabe speichert wieder normal.
    if (wasJustRejected(event.id, currentComparable)) {
        return;
    }

    try {
        const headers = movesTheDate(currentComparable, lastComparable)
            ? await ticketingMoveHeaders([event.id])
            : {};
        if (!headers) {
            if (lastComparable) restoreTimes(lastComparable);
            return;
        }

        // Payload normalisieren
        const payload = JSON.parse(JSON.stringify(event));
        if (payload.room && typeof payload.room === 'object' && payload.room.id) payload.room = { id: payload.room.id };
        if (payload.type && typeof payload.type === 'object' && payload.type.id) payload.type = { id: payload.type.id };
        if (payload.status && typeof payload.status === 'object' && payload.status.id) payload.status = { id: payload.status.id };

        const {data} = await axios.patch(route('event.update.single.bulk', { event: event.id }), { data: payload }, { headers });
        applySavedEvent(event, data?.event);

        // Snapshot nach erfolgreichem Patch aktualisieren
        window.__bulkEventSnapshots[snapshotKey] = getComparableEvent(event);
    } catch (err) {
        console.error('bulk:patch-failed', event.id, err);
        rememberRejectedSave(event.id, currentComparable);
        // 403 beim Raumwechsel (kein Buchungsrecht im Zielraum): Zeile auf den zuletzt gespeicherten Raum
        // zurücksetzen – sonst zeigt sie den neuen Raum und jede weitere Änderung scheitert erneut daran.
        // Nur wenn der fehlgeschlagene Request den Raum wechseln sollte (403 = kein Buchungsrecht im Zielraum)
        const requestChangedRoom = lastComparable && lastComparable.roomId !== currentComparable.roomId;
        if (err?.response?.status === 403 && requestChangedRoom) {
            resetRoomToSavedSnapshot(event, snapshotKey);
        }
        await nextTick();
        setTimeout(() => {
            const { id, type } = focusRegistry || {};
            if (id) {
                const field = document.getElementById(id);
                if (field) type === 'listbox' ? field.click() : field.focus();
            }
        }, 300);
    }
};


const removeTime = () => {
    props.event.start_time = null;
    props.event.end_time = null;
    draftStartTime.value = '';
    draftEndTime.value = '';
    updateEventInDatabase();
};

const onStartDateFocusOut = async () => {
    // Termin jetzt festhalten: nach dem Umsetzen von day sortiert die Liste um und der
    // DynamicScroller recycelt diese Komponente evtl. für einen anderen Termin.
    const event = props.event;
    // Commit draft to actual event object only on focusout
    const oldStart = event.day;
    const newStart = draftStartDate.value;

    // Leeres oder ungültiges Datum nie übernehmen: Feld auf den alten Wert zurücksetzen
    // statt zu patchen — sonst macht der Backend-Fallback aus dem Termin "heute".
    if (!newStart || !/^\d{4}-\d{2}-\d{2}$/.test(String(newStart))) {
        draftStartDate.value = oldStart;
        return;
    }
    // Unverändert → kein Patch (vermeidet unnötige updated_at-/Broadcast-Änderungen)
    if (newStart === oldStart) return;

    // If end_day is missing, treat it as equal to the old start day.
    const oldEnd = event.end_day || oldStart;

    let newEndDay;
    if (shouldShiftPeriod()) {
        // Zeitraum mitverschieben: Dauer beibehalten, Ende um dieselbe Differenz verschieben.
        newEndDay = addDaysISO(oldEnd, diffDaysISO(oldStart, newStart));
    } else {
        // Standard: Enddatum bleibt stehen. Läge es vor dem neuen Start, auf den Start clampen.
        newEndDay = diffDaysISO(newStart, oldEnd) < 0 ? newStart : oldEnd;
    }

    // Enddatum-Spalte ausgeblendet und das (unsichtbare) Ende ist bemerkenswert betroffen?
    // → Chip kurz amber pulsen lassen, damit die stille Änderung im Moment der Aktion
    // sichtbar ist. NICHT pulsen beim Normalfall "eintägig bleibt eintägig" (Ende folgt Start).
    const staysSingleDay = oldEnd === oldStart && newEndDay === newStart;
    if (!props.showEndDate && !staysSingleDay) {
        triggerEndDateHint();
    }

    // Prepare payload BEFORE reactive changes to avoid component unmount issues during sorting
    if (event.id) {
        const headers = await ticketingMoveHeaders([event.id]);
        if (!headers) {
            draftStartDate.value = oldStart;
            return;
        }

        const payload = JSON.parse(JSON.stringify(event));
        payload.day = newStart;
        payload.end_day = newEndDay;
        if (payload.room && typeof payload.room === 'object' && payload.room.id) payload.room = { id: payload.room.id };
        if (payload.type && typeof payload.type === 'object' && payload.type.id) payload.type = { id: payload.type.id };
        if (payload.status && typeof payload.status === 'object' && payload.status.id) payload.status = { id: payload.status.id };

        // Send API request before reactive update
        const previousEndDay = event.end_day;
        runRowSave(event.id, () => axios.patch(route('event.update.single.bulk', { event: event.id }), { data: payload }, { headers })
            .then(({data}) => {
                applySavedEvent(event, data?.event);
                // Update snapshot after successful patch
                if (!window.__bulkEventSnapshots) window.__bulkEventSnapshots = {};
                const snapshotKey = `event-snapshot-${event.id}`;
                window.__bulkEventSnapshots[snapshotKey] = getComparableEvent({ ...event, day: newStart, end_day: newEndDay });
            })
            .catch(err => {
                // Nicht gespeichert: Zeile wieder auf den gespeicherten Stand (Meldung kommt global)
                console.error('bulk:patch-failed', event.id, err);
                event.day = oldStart;
                event.end_day = previousEndDay;
                // Entwurf nur zurücksetzen, wenn diese Komponente noch denselben Termin zeigt
                if (props.event === event) {
                    draftStartDate.value = oldStart;
                }
            }));
    }

    // Now apply reactive changes (may trigger re-sort and component re-render)
    rowEdit?.touch(event);
    event.day = newStart;
    event.end_day = newEndDay;
    dayString.value = getDayOfWeek(newStart).replace('.', '');
};

const onStartTimeFocusOut = (e) => {
    // Draft immer lokal übernehmen, damit der Wert nicht verloren geht ...
    props.event.start_time = draftStartTime.value;
    // ... aber Speicherung/Autofill aufschieben, wenn der Fokus in ein anderes Feld
    // derselben Zeile geht (z.B. Endzeit). Sonst füllt das Autofill die Endzeit vor
    // und der Cursor springt aus dem gerade angeklickten Feld.
    if (focusStaysInRow(e)) return;
    updateEventInDatabase();
};

const onEndTimeFocusOut = (e) => {
    // Commit draft end time to actual event object only on focusout
    props.event.end_time = draftEndTime.value;
    if (focusStaysInRow(e)) return;
    updateEventInDatabase();
};

const onAdmissionTimeFocusOut = (e) => {
    // Commit draft admission time to actual event object only on focusout
    props.event.admission_time = draftAdmissionTime.value || null;
    if (focusStaysInRow(e)) return;
    updateEventInDatabase();
};

// v-model setzt Raum/Typ, bevor @update:model-value läuft; die synchronen Watcher merken sich
// den vorherigen Wert, damit ein fehlgeschlagenes Speichern die Zeile zurücksetzen kann.
let roomBeforeChange = props.event.room;
let typeBeforeChange = props.event.type;
watch(() => props.event.room, (_newRoom, oldRoom) => { roomBeforeChange = oldRoom; }, {flush: 'sync'});
watch(() => props.event.type, (_newType, oldType) => { typeBeforeChange = oldType; }, {flush: 'sync'});

const onRoomChange = async (newRoom) => {
    const previousRoom = roomBeforeChange;
    // Termin festhalten: Umsortieren kann diese Komponente für einen anderen Termin recyceln
    const event = props.event;
    rowEdit?.touch(event);
    // Send API request BEFORE reactive change to avoid component unmount during sort by room
    if (event.id) {
        const headers = await ticketingMoveHeaders([event.id]);
        if (!headers) {
            event.room = previousRoom;
            return;
        }

        const payload = JSON.parse(JSON.stringify(event));
        payload.room = newRoom ? { id: newRoom.id } : null;
        if (payload.type && typeof payload.type === 'object' && payload.type.id) payload.type = { id: payload.type.id };
        if (payload.status && typeof payload.status === 'object' && payload.status.id) payload.status = { id: payload.status.id };

        runRowSave(event.id, () => axios.patch(route('event.update.single.bulk', { event: event.id }), { data: payload }, { headers })
            .then(({data}) => {
                applySavedEvent(event, data?.event);
                if (!window.__bulkEventSnapshots) window.__bulkEventSnapshots = {};
                const snapshotKey = `event-snapshot-${event.id}`;
                window.__bulkEventSnapshots[snapshotKey] = getComparableEvent({ ...event, room: newRoom });
            })
            .catch(err => {
                console.error('bulk:patch-failed', event.id, err);
                // Nur zurücksetzen, wenn der gespeicherte Stand vom angezeigten Raum abweicht – ein späterer,
                // bereits gespeicherter Wechsel darf nicht überschrieben werden
                if (window.__bulkEventSnapshots?.[`event-snapshot-${event.id}`]) {
                    resetRoomToSavedSnapshot(event, `event-snapshot-${event.id}`);
                } else if (event.room?.id === newRoom?.id) {
                    event.room = previousRoom;
                }
            }));
    }
    // Reactive change already applied by v-model
};

const onTypeChange = (newType) => {
    const previousType = typeBeforeChange;
    // Termin festhalten: Umsortieren kann diese Komponente für einen anderen Termin recyceln
    const event = props.event;
    rowEdit?.touch(event);
    // Send API request BEFORE reactive change to avoid component unmount during sort by type
    if (event.id) {
        const payload = JSON.parse(JSON.stringify(event));
        payload.type = newType ? { id: newType.id } : null;
        if (payload.room && typeof payload.room === 'object' && payload.room.id) payload.room = { id: payload.room.id };
        if (payload.status && typeof payload.status === 'object' && payload.status.id) payload.status = { id: payload.status.id };

        runRowSave(event.id, () => axios.patch(route('event.update.single.bulk', { event: event.id }), { data: payload })
            .then(({data}) => {
                applySavedEvent(event, data?.event);
                if (!window.__bulkEventSnapshots) window.__bulkEventSnapshots = {};
                const snapshotKey = `event-snapshot-${event.id}`;
                window.__bulkEventSnapshots[snapshotKey] = getComparableEvent({ ...event, type: newType });
            })
            .catch(err => {
                console.error('bulk:patch-failed', event.id, err);
                event.type = previousType;
            }));
    }
    // Reactive change already applied by v-model
};

// Keep draft in sync when event is updated externally (e.g. broadcast refresh)
watch(() => props.event.day, (v) => {
    if (v && v !== draftStartDate.value) {
        draftStartDate.value = v;
    }
    // Wochentags-Label mitziehen, wenn sich das Datum extern ändert.
    dayString.value = getDayOfWeek(v).replace('.', '');
});

watch(() => props.event.start_time, (v) => {
    const newVal = v || '';
    if (newVal !== draftStartTime.value) {
        draftStartTime.value = newVal;
    }
});

watch(() => props.event.end_time, (v) => {
    const newVal = v || '';
    if (newVal !== draftEndTime.value) {
        draftEndTime.value = newVal;
    }
});

watch(() => props.event.admission_time, (v) => {
    const newVal = v?.slice(0, 5) || '';
    if (newVal !== draftAdmissionTime.value) {
        draftAdmissionTime.value = newVal;
    }
});

const sortedRooms = computed(() => props.rooms.sort((a,b) => a.name.localeCompare(b.name)));
const sortedEventTypes = computed(() => props.event_types.sort((a,b) => a.name.localeCompare(b.name)));


const getDayOfWeek = (date) => {
    const days = ['So.', 'Mo.', 'Di.', 'Mi.', 'Do.', 'Fr.', 'Sa.'];
    // Datum in UTC parsen und mit getUTCDay auslesen, damit der Wochentag zum
    // angezeigten Kalenderdatum passt – unabhängig von der Zeitzone des Nutzers.
    // (new Date('2026-04-09') wird als UTC-Mitternacht geparst, .getDay() liest
    //  aber lokal → je nach Offset Off-by-one, z.B. "Fr" statt "Do".)
    const d = parseISODateToUTCMidnight(date);
    if (!d) return '';
    return days[d.getUTCDay()];
};

onMounted(() => {
    dayString.value = getDayOfWeek(props.event.day).replace('.', '');
});

// Snapshot je angezeigtem Termin anlegen – auch wenn der DynamicScroller diese Komponente für einen anderen
// Termin recycelt (onMounted läuft dann nicht erneut, ohne Snapshot griffen Änderungserkennung und 403-Reset nicht)
watch(() => props.event.id, () => {
    const event = props.event;
    // ensure end_day initialized
    if (!event.end_day) event.end_day = event.day;
    if (!window.__bulkEventSnapshots) window.__bulkEventSnapshots = {};
    window.__bulkEventSnapshots[`event-snapshot-${event.id}`] = getComparableEvent(event);
}, {immediate: true});
</script>
