<template>
    <div
        :class="!isInModal ? 'mb-10' : ''"
        :style="{ '--bulk-function-bar-height': `${bulkFunctionBarHeight}px` }"
    >
        <!-- Loading -->
        <div class="absolute w-full h-full bg-text-muted/50 top-0 z-50" v-if="isLoading">
            <div class="h-full flex items-center justify-center text-white">
                {{ $t('Data is currently loaded. Please wait') }}
            </div>
        </div>

        <!-- Permission warning -->
        <div v-if="!hasCreateEventsPermission" class="mb-4 w-full">
            <AlertComponent
                :text="$t('You do not have the permission to plan events without a request')"
                type="warning"
                show-icon icon-size="h-5 w-5"
                classes="!items-center"
            />
        </div>
        <!-- Nur Anfragerecht: Anlegen geht, die Termine entstehen als Raumanfragen -->
        <div v-else-if="canOnlyRequestRooms && canEditComponent" class="mb-4 w-full">
            <AlertComponent
                :text="$t('Events you create here are submitted as room requests and are not firmly booked until they have been accepted. You can edit your own events in this list.')"
                type="info"
                show-icon icon-size="h-5 w-5"
                classes="!items-center"
            />
        </div>
        <!-- Function Bar: der Sticky-Wrapper muss vollbreit und opak sein — die Pille selbst
             ist schmaler als der darunter klebende Spaltenkopf, sonst scrollen die Zeilen
             links/rechts neben ihr sichtbar durch. -->
        <div
            v-if="!isInModal"
            ref="bulkFunctionBarEl"
            class="sticky top-(--project-header-height) z-30 print:hidden w-full bg-surface"
        >
            <div class="glassy rounded-2xl bg-white/95 backdrop-blur-xl shadow-raised border-b border-border-subtle/80 w-fit mx-auto">
            <div class="flex items-center justify-start gap-x-4 py-2 px-3">
                <MultiEditSwitch
                    :multi-edit="multiEdit"
                    :room-mode="false"
                    @update:multi-edit="UpdateMultiEditEmits"
                    v-if="hasCreateEventsPermission && canEditComponent"
                />

                <SwitchIconTooltip
                    v-model="showDescriptionInBulk"
                    :tooltip-text="$t('Show event descriptions directly in the list')"
                    :icon="IconNote"
                    size="md"
                    @change="onToggleShowDescriptionInBulk"
                />

                <SwitchIconTooltip
                    v-if="hasCreateEventsPermission && canEditComponent"
                    v-model="shiftPeriodOnStartDateChange"
                    :tooltip-text="$t('Move the end date along when the start date is changed')"
                    :icon="IconArrowsMoveHorizontal"
                    size="md"
                    @change="onToggleShiftPeriodOnStartDateChange"
                />

                <!-- Terminketten als Block zusammenhalten; die gewählte Sortierung bleibt bestehen -->
                <SwitchIconTooltip
                    v-if="hasEventChains"
                    v-model="groupEventChains"
                    :tooltip-text="$t('Group event chains: the events of a chain stay together. The selected sorting remains; a chain is placed where its initial event belongs.')"
                    :icon="IconRoute"
                    size="md"
                    @change="onToggleGroupEventChains"
                />

                <div class="flex items-center gap-x-2">
                    <PlanningSwitch
                        :planning="isPlanningEvent"
                        @update:planning="isPlanningEvent = $event"
                        :disabled="!hasCreateEventsPermission"
                        v-if="hasCreateEventsPermission && canEditComponent && !canOnlyRequestRooms"
                    />
                </div>

                <FunctionBarFilter
                    :user_filters="usePage().props.user_filters"
                    :personal-filters="usePage().props.personalFilters"
                    :filter-options="usePage().props.filterOptions"
                    :filter-type="'project_event_list_filter'"
                />

                <ToolTipComponent
                    :icon="IconCircuitCapacitorPolarized"
                    icon-size="size-5"
                    :tooltip-text="$t('Customize column size')"
                    direction="bottom"
                    @click="hasCreateEventsPermission ? showIndividualColumnSizeConfigModal = true : null"
                    :class="!hasCreateEventsPermission ? 'text-text-subtle cursor-not-allowed' : 'cursor-pointer'"
                    classes-button="ui-button"
                />
                <ToolTipComponent
                    :icon="IconFileExport"
                    icon-size="size-5"
                    :tooltip-text="$t('Export project list')"
                    direction="bottom"
                    @click="showExportModal = true"
                    classes-button="ui-button"
                />
                <ToolTipComponent
                    :icon="IconCalendarMonth"
                    icon-size="size-5"
                    :tooltip-text="$t('Show project period in calendar')"
                    direction="bottom"
                    @click="useProjectTimePeriodAndRedirect()"
                    classes-button="ui-button"
                />

                <!-- classes-button="flex …": der Tooltip-Wrapper in ToolTipComponent ist sonst ein
                     Block-div mit Inline-Baseline-Layout → ~5px Leerraum unterm Icon, Icon sitzt
                     im ui-button-Rahmen zu hoch. -->
                <BaseMenu show-sort-icon dots-size="size-5" menu-width="w-72" class="!w-fit ui-button" classes-button="flex items-center">
                    <MenuItem v-slot="{ active }">
                        <div @click="updateUserSortId(1)"
                             :class="[active ? 'bg-text-inverse/10 text-accent-700' : 'text-text-subtle', 'group flex items-center justify-between px-4 py-2 text-sm subpixel-antialiased cursor-pointer']">
                            {{ $t('Sort by room') }}
                            <IconCheck class="w-5 h-5" v-if="usePage().props.auth.user.bulk_sort_id === 1"/>
                        </div>
                    </MenuItem>
                    <MenuItem v-slot="{ active }">
                        <div @click="updateUserSortId(2)"
                             :class="[active ? 'bg-text-inverse/10 text-accent-700' : 'text-text-subtle', 'group flex items-center justify-between px-4 py-2 text-sm subpixel-antialiased cursor-pointer']">
                            {{ $t('Sort by appointment type') }}
                            <IconCheck class="w-5 h-5" v-if="usePage().props.auth.user.bulk_sort_id === 2"/>
                        </div>
                    </MenuItem>
                    <MenuItem v-slot="{ active }">
                        <div @click="updateUserSortId(3)"
                             :class="[active ? 'bg-text-inverse/10 text-accent-700' : 'text-text-subtle', 'group flex items-center justify-between px-4 py-2 text-sm subpixel-antialiased cursor-pointer']">
                            {{ $t('Sort by day') }}
                            <IconCheck class="w-5 h-5" v-if="usePage().props.auth.user.bulk_sort_id === 3"/>
                        </div>
                    </MenuItem>
                    <MenuItem v-slot="{ active }">
                        <div @click="updateUserSortId(0)"
                             :class="[active ? 'bg-text-inverse/10 text-accent-700' : 'text-text-subtle', 'group flex items-center justify-between px-4 py-2 text-sm subpixel-antialiased cursor-pointer']">
                            {{ $t('Reset sorting') }}
                        </div>
                    </MenuItem>
                </BaseMenu>
            </div>
            </div>
        </div>
        <!-- Header + Events (horizontal scroll container)
             Nicht-Modal: feste Maximalhöhe → dieser Container wird zum echten vertikalen
             Scroll-Parent. Das ist nötig, weil der DynamicScroller (page-mode) seinen
             Scroll-Listener an den ersten scrollbaren Vorfahren hängt; ohne eigene Scrollhöhe
             würde er an diesen overflow-x-Container binden, der vertikal aber nie scrollt
             (das Dokument scrollt) → virtualisierte Zeilen würden beim Scrollen nicht
             nachgeladen. Header und Zeilen bleiben so im selben Container horizontal synchron. -->
        <div ref="bulkScrollContainer"
             class="overflow-x-auto w-full"
             :class="isInModal ? '' : 'overflow-y-auto'"
             :style="isInModal ? '' : 'max-height: calc(100vh - var(--project-header-height, 130px) - var(--bulk-function-bar-height, 60px) - 32px)'"
             @scroll="onMainScroll">
            <!-- w-full + min-w-max: füllt den Viewport, wenn Platz da ist (Spalten wachsen
                 per flex-grow mit), fällt bei Platzmangel auf Inhaltsbreite + horizontalen
                 Scroll zurück. -->
            <div class="w-full min-w-max">
                <!-- Spaltenkopf: sticky nur innerhalb dieses Containers. Scrollt zusätzlich das
                     Dokument (Function-Bar klebt dann unterm ProjectHeader), wandert die
                     Container-Oberkante hinter die Function-Bar — der top-Offset schiebt den
                     Kopf um genau diesen Betrag nach unten, damit er sichtbar bleibt. -->
                <BulkHeader v-model="timeArray" v-model:showEndDate="showEndDate" :is-in-modal="isInModal"
                            :multi-edit="multiEdit"
                            :show-chain-column="hasEventChains"
                            :style="!isInModal ? { top: 'var(--bulk-header-sticky-top, 0px)' } : undefined"
                            :show-actions-spacer="canEditComponent && hasCreateEventsPermission"/>
                <!-- Legend row-->
                <div
                    v-if="!isInModal"
                    class="px-3 py-3 border-b border-border-subtle/70 bg-white"
                >
                    <div
                        class="flex items-center gap-5 sm:gap-6 text-[11px] sm:text-xs text-text-muted"
                        role="list"
                    >
                        <!-- Last edited -->
                        <div class="flex items-center gap-2" role="listitem">
                            <span
                                aria-hidden="true"
                                class="h-4 w-10 rounded-full border border-accent-200 bg-accent-50"
                            ></span>
                            <span class="uppercase tracking-wide font-medium">
                                {{ $t('Last edited events') }}
                            </span>
                        </div>

                        <!-- Most recently created -->
                        <div class="flex items-center gap-2" role="listitem">
                            <span
                                aria-hidden="true"
                                class="h-4 w-10 rounded-full border border-special-pink-border bg-special-pink-surface"
                            ></span>
                            <span class="uppercase tracking-wide font-medium">
                                {{ $t('Most recently created events') }}
                            </span>
                        </div>

                        <!-- Planned Event -->
                        <div class="flex items-center gap-2" role="listitem">
                            <span
                                aria-hidden="true"
                                class="block h-4 w-1.5 rounded-full bg-gradient-to-b from-accent-500 to-accent-700"
                            ></span>
                            <span class="uppercase tracking-wide font-medium">
                                {{ $t('Planned Event') }}
                            </span>
                        </div>

                        <!-- Room request -->
                        <div v-if="showRoomRequestLegend" class="flex items-center gap-2" role="listitem">
                            <span
                                aria-hidden="true"
                                class="flex size-4 items-center justify-center rounded-full bg-warning text-white"
                            >
                                <IconHourglassEmpty class="size-3" stroke-width="2"/>
                            </span>
                            <span class="uppercase tracking-wide font-medium">
                                {{ $t('Room request') }}
                            </span>
                        </div>
                    </div>
                </div>
                <!-- Modal: kein w-max — die virtualisierten Zeilen sind absolut positioniert und
                     geben keine intrinsische Breite; w-max ließe den Scroller auf 0px kollabieren.
                     Die Breite kommt vom w-fit-Elternelement (BulkHeader). -->
                <div :class="isInModal ? 'min-h-96' : ''">
                    <!--
                        A: Virtualisierte Event-Liste. Statt aller (sehr schweren) BulkSingleEvent-
                        Komponenten wird nur die sichtbare Teilmenge gerendert. Gruppen-Divider,
                        Events und "Hinzufügen"-Buttons sind zu einer flachen Zeilenliste (flatRows)
                        zusammengeführt, damit der DynamicScroller sie einheitlich virtualisieren kann.
                    -->
                    <DynamicScroller
                        ref="bulkScroller"
                        v-if="flatRows.length > 0 && showEvents"
                        :items="flatRows"
                        :min-item-size="64"
                        key-field="id"
                        :page-mode="!isInModal"
                        :style="isInModal ? 'height: 384px' : ''"
                        :class="isInModal ? 'overflow-y-auto' : ''"
                        v-slot="{ item, index, active }"
                    >
                        <!-- BulkScrollerItem statt DynamicScrollerItem: misst recycelte Zeilen bei
                             ID-Wechsel neu (Cache-Falle der Bibliothek, siehe Komponente). -->
                        <BulkScrollerItem
                            :item="item"
                            :active="active"
                            :data-index="index"
                            :size-dependencies="[
                                item.kind,
                                item.chainFrame,
                                multiEdit,
                                timeArray,
                                showEndDate,
                                showDescriptionInBulk,
                                item.event ? item.event.description : null,
                                item.event ? item.event.name : null,
                            ]"
                        >
                            <!-- Group Divider
                                 Abstände in allen Zeilentypen als Padding statt Margin: der
                                 DynamicScrollerItem misst offsetHeight, Kind-Margins zählen da
                                 nicht mit — mit Margins überlappen sich die virtuellen Zeilen. -->
                            <!-- Kopf eines Kettenblocks: oberes Stück des gemeinsamen Rahmens um die Kette -->
                            <div v-if="item.kind === 'divider' && item.chainFrame" class="mx-1">
                                <div :class="chainFrameClass(item.chainFrame)">
                                    <DividerChip class="pb-2" variant="brand" :label="item.group.label" align="start">
                                        <!-- linksbündig mit Kettensymbol, damit die Überschrift auch in der
                                             breiten, seitlich scrollenden Liste sofort zu sehen ist -->
                                        <span class="inline-flex items-center gap-1.5">
                                            <IconRoute class="size-3.5 shrink-0" stroke-width="2" />
                                            {{ item.group.label }}
                                        </span>
                                    </DividerChip>
                                </div>
                            </div>

                            <DividerChip
                                v-else-if="item.kind === 'divider'"
                                class="pb-6"
                                :class="usePage().props.auth.user.bulk_sort_id === 3 ? 'cursor-pointer' : ''"
                                variant="brand"
                                :label="item.group.label"
                                @click="usePage().props.auth.user.bulk_sort_id === 3 ? navigateToCalendarForDay(item.group.key, $event) : null"
                            />

                            <!-- Single Event -->
                            <!-- Termine eines Kettenblocks tragen die Seiten des Rahmens, der letzte schließt ihn;
                                 der Abstand zur nächsten Zeile liegt dann außerhalb des Rahmens -->
                            <div
                                v-else-if="item.kind === 'event'"
                                :id="item.eventIndex"
                                class="mx-1"
                                :class="item.chainFrame === 'bottom' ? 'pb-4' : (item.chainFrame ? '' : 'pb-2')"
                            >
                              <div :class="chainFrameClass(item.chainFrame)">
                                <BulkSingleEvent
                                    :can-edit-component="canEditComponent && canEditEventRow(item.event)"
                                    :reserve-actions-space="canEditComponent && hasCreateEventsPermission"
                                    :rooms="rooms"
                                    :event_types="eventTypes"
                                    :time-array="timeArray"
                                    :event="item.event"
                                    :copy-types="copyTypes"
                                    :index="item.eventIndex"
                                    :is-in-modal="isInModal"
                                    @open-event-component="onOpenEventComponent"
                                    @edit-event="onOpenEventComponent"
                                    @delete-current-event="deleteCurrentEvent"
                                    @create-copy-by-event-with-data="createCopyByEventWithData"
                                    :event-statuses="eventStatuses"
                                    :multi-edit="multiEdit"
                                    :has-permission="canEditEventRow(item.event)"
                                    :last-edit-event-ids="lastEditEventIds"
                                    :show-end-date="showEndDate"
                                />
                              </div>
                            </div>

                            <!-- Add Event Button for this group -->
                            <div v-else-if="item.kind === 'add'"
                                 class="flex justify-center pt-4 pb-6">
                                <IconLoader2
                                    v-if="isCreatingEvent"
                                    class="w-8 h-8 text-accent-600 animate-spin"
                                    stroke-width="2"
                                    :aria-label="$t('Data is currently loaded. Please wait')"
                                />
                                <IconCirclePlus
                                    v-else
                                    @click="addEmptyEventForGroup(item.group)"
                                    class="w-8 h-8 text-text-muted cursor-pointer hover:text-accent-700 transition-all duration-150 ease-in-out"
                                    stroke-width="2"
                                />
                            </div>
                        </BulkScrollerItem>
                    </DynamicScroller>

                    <div v-else class="flex items-center h-24 print:hidden">
                        <AlertComponent
                            :text="$t('No events found. Click on the plus (+) icon to create an event')"
                            type="info"
                            show-icon icon-size="h-5 w-5"
                            classes="!items-center"
                        />
                        <!-- Add Event Button when no events exist -->
                        <div v-if="canEditComponent && hasCreateEventsPermission && !multiEdit"
                             class="flex justify-center mt-4">
                            <IconLoader2
                                v-if="isCreatingEvent"
                                class="w-8 h-8 text-accent-600 animate-spin"
                                stroke-width="2"
                                :aria-label="$t('Data is currently loaded. Please wait')"
                            />
                            <IconCirclePlus
                                v-else
                                @click="addEmptyEvent"
                                class="w-8 h-8 text-text-muted cursor-pointer hover:text-accent-700 transition-all duration-150 ease-in-out"
                                stroke-width="2"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Termin ist nach einer Änderung an eine andere Stelle gerutscht: sagen, wohin, und hinführen -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="translate-y-2 opacity-0"
        >
            <div
                v-if="movedRowNotice"
                class="fixed left-1/2 z-50 -translate-x-1/2 print:hidden"
                :class="multiEdit ? 'bottom-28' : 'bottom-6'"
                role="status"
                aria-live="polite"
                data-testid="bulk-moved-row-notice"
            >
                <div class="flex max-w-[min(90vw,44rem)] items-center gap-3 rounded-xl border border-warning-border bg-white px-4 py-3 text-sm text-text shadow-raised">
                    <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-warning text-white">
                        <IconArrowsSort class="size-4" stroke-width="2" />
                    </span>
                    <span class="min-w-0">
                        <span class="block font-semibold">
                            {{ movedRowNotice.remote
                                ? $t('"{name}" was changed by someone else and re-sorted.', {name: movedRowNotice.name})
                                : $t('"{name}" was re-sorted.', {name: movedRowNotice.name}) }}
                        </span>
                        <span v-if="movedRowNotice.position" class="block truncate text-text-muted">
                            {{ $t('Now at: {position}', {position: movedRowNotice.position}) }}
                        </span>
                    </span>
                    <button
                        type="button"
                        class="shrink-0 rounded-md border border-border px-2.5 py-1.5 text-xs font-medium text-text hover:bg-surface-sunken"
                        @click="scrollToMovedRow"
                    >{{ $t('Go to event') }}</button>
                    <button
                        type="button"
                        class="shrink-0 rounded p-1 text-text-muted hover:bg-surface-sunken"
                        :aria-label="$t('Close')"
                        @click="dismissMovedRowNotice"
                    ><IconX class="size-4" /></button>
                </div>
            </div>
        </Transition>

        <!-- Sticky horizontal scrollbar proxy -->
        <div
            v-if="!isInModal && showStickyScrollbar"
            ref="stickyScrollbarEl"
            class="sticky bottom-0 z-20 overflow-x-auto overflow-y-hidden print:hidden"
            style="height: 14px; background: rgba(255,255,255,0.85); backdrop-filter: blur(4px); border-top: 1px solid rgba(0,0,0,0.06);"
            @scroll="onStickyScroll"
        >
            <div :style="{ width: scrollContentWidth + 'px', height: '1px' }"></div>
        </div>

        <!-- Bottom actions -->
        <div class="flex items-center justify-end print:hidden" v-if="!multiEdit">
            <div class="flex items-center gap-x-4">
                <div v-if="invalidEvents.length > 0" class="text-danger text-xs">
                    {{ $t('The name is not given for {0} event(s)', [invalidEvents.length]) }}
                </div>
                <BaseUIButton
                    v-if="isInModal"
                    @click="submit"
                    :disabled="!hasCreateEventsPermission"
                    :label="$t('Create')"
                    is-add-button
                />
            </div>
        </div>

        <!-- Multi-Edit Action Bar -->
        <div v-else class="fixed inset-x-0 left-10 bottom-3 z-40 print:hidden">
            <div class="mx-auto max-w-screen-2xl px-4 sm:px-6 lg:px-8">
                <div class="relative">
                    <!-- top fade -->

                    <div
                        class="flex items-center justify-between gap-4
               rounded-2xl border border-border-subtle
               bg-white/80 backdrop-blur-xl
               shadow-raised
               px-4 sm:px-6 py-3 sm:py-4">
                        <!-- left: label + selected count -->
                        <div class="flex items-center gap-3 min-w-0">
                          <span
                              class="inline-flex items-center rounded-full bg-surface-sunken px-2.5 py-1 text-xs font-medium text-text-muted ring-1 ring-inset ring-border-subtle">
                            {{ $t('Multi-Edit') }}
                          </span>
                            <span class="text-sm text-text-muted truncate">
                                {{ selectedMultiEditIds.length }} {{ $t('selected') }}
                            </span>
                        </div>

                        <!-- right: actions -->
                        <div class="flex items-center gap-2 sm:gap-3">
                            <BaseUIButton :label="$t('Edit')" is-add-button
                                          @click="hasCreateEventsPermission ? openMultiEditModal() : null"
                                          :disabled="selectedMultiEditIds.length === 0 || !hasCreateEventsPermission"
                            />
                            <!-- Feste Termine der Auswahl in geplante umwandeln (wie das Kachel-Menü im Kalender) -->
                            <BaseUIButton v-if="canConvertToPlanning" :label="$t('Convert to planned events')"
                                          @click="showConvertToPlanningModal = true"
                                          :disabled="selectedFixedEventIds.length === 0 || isLoading"
                            />
                            <BaseUIButton :label="$t('Delete')" is-delete-button
                                          @click="hasCreateEventsPermission ? (showConfirmDeleteModal = true) : null"
                                          :disabled="selectedMultiEditIds.length === 0 || !hasCreateEventsPermission"
                            />
                        </div>
                    </div>
                </div>
            </div>
            <!-- iOS safe area -->
            <div class="pb-[env(safe-area-inset-bottom)]"></div>
        </div>

    </div>

    <!-- Modals -->
    <ConvertToPlanningModal
        v-if="showConvertToPlanningModal"
        :count="selectedFixedEventIds.length"
        @close="showConvertToPlanningModal = false"
        @convert="convertSelectedToPlanning"
    />
    <event-component
        v-if="eventComponentIsVisible && eventToEdit"
        :showHints="$page.props?.can?.show_hints"
        :eventTypes="eventTypes"
        :rooms="rooms"
        :project="project"
        :event="eventToEdit"
        :wantedRoomId="null"
        :isAdmin="hasAdminRole()"
        :roomCollisions="roomCollisions"
        :first_project_calendar_tab_id="first_project_calendar_tab_id"
        :used-in-bulk-component="true"
        @closed="onEventComponentClosed"
        :event-statuses="eventStatuses"
    />
    <export-modal v-if="showExportModal"
                  @close="showExportModal = false"
                  :enums="[
                      exportTabEnums.EXCEL_EVENT_LIST_EXPORT,
                      exportTabEnums.EXCEL_CALENDAR_EXPORT,
                      ...(can('can manage global project budgets') || hasAdminRole()
                          ? [exportTabEnums.EXCEL_BUDGET_BY_BUDGET_DEADLINE_EXPORT]
                          : [])
                  ]"
                  :configuration="getExportModalConfiguration()"/>

    <BulkEventChainModal
            v-if="chainRow"
            :row="chainRow"
            :chains="chainsForRow(chainRow)"
            :rooms="rooms"
            :project="project"
            :rows="events"
            @close="chainRow = null"
            @confirm="onEventChainConfirmed"
        />
        <BulkMultiEditModal
        v-if="showMultiEditModal"
        :event-statuses="eventStatuses"
        :event-types="eventTypes"
        :rooms="rooms"
        :event-ids="eventIdsForMultiEdit"
        @close="closeMultiEditModal"
    />

    <ConfirmDeleteModal
        v-if="showConfirmDeleteModal"
        @close="showConfirmDeleteModal = false"
        @delete="deleteSelectedEvents"
        :title="$t('Do you really want to delete the selected events?')"
        :description="$t('The events are moved to the trash and can be restored from there within 30 days.')"
        @closed="showConfirmDeleteModal = false"
    />
    <IndividualColumnSizeConfigModal
        v-if="showIndividualColumnSizeConfigModal"
        @close="showIndividualColumnSizeConfigModal = false"
    />
</template>

<script setup>
import { safeGetItem, safeSetItem } from "@/Helper/safeStorage.js";
import BulkSingleEvent from "@/Pages/Projects/Components/BulkComponents/BulkSingleEvent.vue";
import { parseYmd, toYmd } from "@/Helper/IsoWeek.js";
import BaseButton from "@/Layouts/Components/General/Buttons/BaseButton.vue";
import {
    IconArrowsMoveHorizontal,
    IconCalendarMonth,
    IconCheck,
    IconCirclePlus,
    IconLoader2,
    IconCircuitCapacitorPolarized,
    IconFileExport,
    IconHourglassEmpty,
    IconNote,
    IconRoute,
    IconArrowsSort,
    IconX
} from "@tabler/icons-vue";
import BulkHeader from "@/Pages/Projects/Components/BulkComponents/BulkHeader.vue";
import {onBeforeUnmount, onMounted, ref, watch, provide, computed, reactive, nextTick} from "vue";
import {router, usePage} from "@inertiajs/vue3";
import BaseMenu from "@/Components/Menu/BaseMenu.vue";
import {MenuItem} from "@headlessui/vue";
import PlanningSwitch from "@/Components/Calendar/Elements/PlanningSwitch.vue";
import AlertComponent from "@/Components/Alerts/AlertComponent.vue";
import {useTranslation} from "@/Composeables/Translation.js";
import EventComponent from "@/Layouts/Components/EventComponent.vue";
import {usePermission} from "@/Composeables/Permission.js";
import ConvertToPlanningModal from "@/Components/Modals/ConvertToPlanningModal.vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import ExportModal from "@/Layouts/Components/Export/Modals/ExportModal.vue";
import {useExportTabEnums} from "@/Layouts/Components/Export/Enums/ExportTabEnum.js";
import MultiEditSwitch from "@/Components/Calendar/Elements/MultiEditSwitch.vue";
import BulkMultiEditModal from "@/Pages/Projects/Components/BulkComponents/BulkMultiEditModal.vue";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import IndividualColumnSizeConfigModal
    from "@/Pages/Projects/Components/BulkComponents/IndividualColumnSizeConfigModal.vue";
import DividerChip from "@/Artwork/Divider/DividerChip.vue";
import {useBulkEventsBroadcastUpdater} from '@/Composeables/Listener/useBulkEventsBroadcastUpdater.js';
import FunctionBarFilter from "@/Artwork/Filter/FunctionBarFilter.vue";
import SwitchIconTooltip from "@/Artwork/Toggles/SwitchIconTooltip.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import VueVirtualScroller, {DynamicScroller} from 'vue-virtual-scroller';
import BulkScrollerItem from '@/Pages/Projects/Components/BulkComponents/BulkScrollerItem.vue';
import BulkEventChainModal from '@/Pages/Projects/Components/BulkComponents/BulkEventChainModal.vue';
import {matchEventChains, newChainId, startEventChain} from '@/Composeables/useEventChain.js';
import {chainFrameClass, chainSortAnchors, compareKeepingChainsTogether, markChainFrames} from '@/Helper/processChain.js';
import 'vue-virtual-scroller/dist/vue-virtual-scroller.css';
import axios from 'axios';
import {rekeyDescriptionEdit, resetDescriptionEdits} from '@/Pages/Projects/Components/BulkComponents/bulkDescriptionEdits.js';
import {
    comparableAfterRemoteUpdate,
    describeRowPosition,
    hasRowMoved,
    isRowSaving,
    locallyDirtyKeys,
    sortSnapshot,
} from '@/Pages/Projects/Components/BulkComponents/bulkRowSync.js';

// Bibliotheks-Bug (vue-virtual-scroller 2.0.1): DynamicScroller betreibt intern eine
// zweite Scroller-Engine, reicht `page-mode` aber nur an die sichtbare weiter. Die interne
// hält darum die komplette Liste für sichtbar und wirft ab 1000 Zeilen "Rendered items
// limit reached" — das bricht jedes weitere Update ab: gemessene Zeilenhöhen kommen nie
// an, Zeilen überlappen (Beschreibungszeile unter dem nächsten Termin, nicht klickbar).
// Die interne Engine rendert kein DOM, das Limit ist für sie bedeutungslos.
VueVirtualScroller.install(null, {installComponents: false, itemsLimit: Number.POSITIVE_INFINITY});

const exportTabEnums = useExportTabEnums();
const {hasAdminRole, can} = usePermission(usePage().props);
const $t = useTranslation();

const props = defineProps({
    project: {type: Object, required: true},
    eventTypes: {type: Array, required: true},
    rooms: {type: Array, required: true},
    isInModal: {type: Boolean, default: false},
    eventsInProject: {type: Array, default: () => []},
    canEditComponent: {type: Boolean, required: true},
    first_project_calendar_tab_id: {type: Number, required: false},
    eventStatuses: {type: Array, default: () => []},
    event_properties: {type: Array, default: () => []},
});

const emits = defineEmits(['closed']);

let showEvents = ref(true);
// "Termine immer direkt buchbar": "Raumbelegungen anfragen" schließt dann Bulk-Anlage ein (Backend: authorizeBulkEventCreation)
const canCreateEventsDirectly = can('create events without request') || can('can edit planning calendar') || hasAdminRole() || (!!usePage().props.event_direct_booking_only && can('request room occupancy'));
// Nur "Raumbelegungen anfragen": Anlegen erzeugt Raumanfragen, bearbeitbar sind die eigenen Termine
// (Backend: authorizeBulkEventCreationOrRoomRequest, EventPolicy::update)
const canOnlyRequestRooms = !canCreateEventsDirectly && can('request room occupancy');
const hasCreateEventsPermission = ref(canCreateEventsDirectly || canOnlyRequestRooms);
const canEditEventRow = (event) => canCreateEventsDirectly
    || (canOnlyRequestRooms && (!event?.id || event.created_by_id === usePage().props.auth.user.id));
const roomCollisions = ref([]);
const timeArray = ref(true);

// Persisted user preference for showing End date column in Bulk
const showEndDateStorageKey = computed(() => `bulk_show_end_date_user_${usePage().props.auth.user.id}`);
const showEndDate = ref(safeGetItem(showEndDateStorageKey.value) === 'true');

const isPlanningEvent = ref((() => {
    // Geplante Termine kennen keine Raumanfrage
    if (canOnlyRequestRooms) return false;
    const storedValue = safeGetItem(`isPlanningEvent_${props.project.id}`);
    return storedValue !== null ? storedValue === 'true' : (props.project?.state?.is_planning || false);
})());

const invalidEvents = ref([]);
const showRoomRequestLegend = computed(() => canOnlyRequestRooms || events.value.some(e => e.occupancy_option));
const multiEdit = ref(false);
const eventIdsForMultiEdit = ref([]);
const showMultiEditModal = ref(false);
const showConfirmDeleteModal = ref(false);
const showIndividualColumnSizeConfigModal = ref(false);
const lastUsedCopyCount = ref(1);
const isLoading = ref(true);
const eventComponentIsVisible = ref(false);
const eventToEdit = ref(null);
const showExportModal = ref(false);
const lastEditEventIds = ref(usePage()?.props?.headerObject?.project.lastEditEventIds || []);
const isLoadingBulkData = ref(false);
const loadBulkDataError = ref('');

const bulkFunctionBarEl = ref(null);
const bulkScrollContainer = ref(null);
const stickyScrollbarEl = ref(null);
const showStickyScrollbar = ref(false);
const scrollContentWidth = ref(0);
let isSyncingScroll = false;
const bulkFunctionBarHeight = ref(0);
let bulkFunctionBarResizeObserver = null;

const updateBulkFunctionBarHeight = () => {
    try {
        const el = bulkFunctionBarEl.value;
        if (!el) return;
        bulkFunctionBarHeight.value = el.getBoundingClientRect().height || 0;
    } catch {
        // ignore
    }
    updateBulkHeaderStickyTop();
};

// Sticky-Offset des Spaltenkopfs: wie weit liegt die Container-Oberkante über der
// Unterkante der Function-Bar (nur bei gescrolltem Dokument > 0)?
// Bewusst als CSS-Variable direkt am Container statt als reaktiver Ref: der Wert
// ändert sich pro Scroll-Frame, und ein Ref im Template würde bei jedem Frame die
// komplette BulkBody (gesamte Termin-Tabelle) re-rendern.
const updateBulkHeaderStickyTop = () => {
    const container = bulkScrollContainer.value;
    if (!container) return;
    if (props.isInModal) {
        container.style.setProperty('--bulk-header-sticky-top', '0px');
        return;
    }
    const bar = bulkFunctionBarEl.value;
    if (!bar) return;
    const offset = Math.round(bar.getBoundingClientRect().bottom - container.getBoundingClientRect().top);
    container.style.setProperty('--bulk-header-sticky-top', Math.max(0, offset) + 'px');
};

const copyTypes = ref([
    {id: 1, name: $t('Daily'), type: 'daily'},
    {id: 2, name: $t('Weekly'), type: 'weekly'},
    {id: 3, name: $t('Monthly'), type: 'monthly'},
    {id: 4, name: $t('on the same day'), type: 'same_day'},
]);

// BESSER: ref statt reactive([]) für zuverlässiges Re-Rendering bei Reassign/Filter
const events = ref([]);

// Noch nicht persistierte Zeilen (Modal, Kopien) haben keine event.id — der DynamicScroller
// braucht aber pro Zeile einen eindeutigen Key, sonst kollabieren mehrere neue Zeilen
// zu einer einzigen (key-field-Kollision auf "event-undefined").
let localRowUid = 0;
const nextLocalRowUid = () => `local-${++localRowUid}`;

// --- "Zuletzt bearbeitet"-Markierung (blau)
// Ein Speichervorgang = ein Satz blauer Zeilen. Gefüttert wird die Markierung aus
// ZWEI Quellen mit demselben Server-updated_at: der eigenen Save-Response (sofort,
// kein Warten auf den eigenen Broadcast-Roundtrip) und den Broadcasts anderer
// Sessions. Ein deutlich neuerer Zeitstempel ersetzt den Satz, Zeitstempel innerhalb
// des Toleranzfensters gehören zum selben Vorgang (Multi-Edit-Broadcasts driften um
// Sekunden auseinander) und ergänzen ihn, ältere Nachzügler werden ignoriert —
// vorher wurde der Satz bei jedem Broadcast geleert und per striktem
// updated_at-Stringvergleich neu aufgebaut (initial geladene Zeilen haben gar kein
// updated_at → Marker sprangen verspätet und unvollständig um).
const EDIT_BATCH_TOLERANCE_MS = 3000;
let lastEditStampMs = 0;
const markRowEdited = (eventId, updatedAt) => {
    if (!eventId) return;
    const ts = Date.parse(updatedAt ?? '') || Date.now();
    if (ts > lastEditStampMs + EDIT_BATCH_TOLERANCE_MS) {
        // Neuer Speichervorgang → Markierung komplett ersetzen
        lastEditEventIds.value = [eventId];
        lastEditStampMs = ts;
        return;
    }
    if (ts >= lastEditStampMs - EDIT_BATCH_TOLERANCE_MS) {
        // Gleicher Speichervorgang (z.B. Multi-Edit) → Zeile ergänzen
        if (!lastEditEventIds.value.includes(eventId)) {
            lastEditEventIds.value.push(eventId);
        }
        lastEditStampMs = Math.max(lastEditStampMs, ts);
    }
    // Älter als das Fenster → veralteter Nachzügler, Markierung unverändert lassen
};
provide('bulkMarkRowEdited', markRowEdited);

// Gleiches Batch-Prinzip für die pinke "Neu"-Markierung: ein Erstellvorgang
// (Einzel-Create oder Kopien-Serie) = ein Satz pinker Zeilen. Die eigenen
// Response-Pfade räumen alte isNew-Flags bereits selbst und melden hier nur den
// Server-created_at ihres Batches an — Broadcasts fremder Creates räumen dann
// alte pinke Zeilen, statt sie endlos zu akkumulieren, und Broadcasts des
// EIGENEN Batches (gleiches Zeitfenster) lassen die frisch gesetzten stehen.
let lastCreateStampMs = 0;
const bumpCreateStamp = (createdAt) => {
    const ts = Date.parse(createdAt ?? '') || Date.now();
    lastCreateStampMs = Math.max(lastCreateStampMs, ts);
};
const onBroadcastRowCreated = (event) => {
    const ts = Date.parse(event?.created_at ?? '') || Date.now();
    if (ts > lastCreateStampMs + EDIT_BATCH_TOLERANCE_MS) {
        // Neuer Erstellvorgang → alte "Neu"-Markierungen räumen
        events.value.forEach(e => {
            if (e.isNew && e.id !== event.id) e.isNew = false;
        });
    }
    lastCreateStampMs = Math.max(lastCreateStampMs, ts);
};

// --- Zeile in Bearbeitung: Platz halten, Sprung sichtbar machen
// Solange der Fokus in einer Zeile liegt, sortiert und gruppiert die Liste sie nach den Werten, die sie
// beim Betreten hatte. Vorher sprang die Zeile schon beim Wechsel von der Start- zur Endzeit an ihren
// neuen Platz; lag der außerhalb des gerenderten Bereichs, baute die virtuelle Liste das Feld ab –
// Cursor und weitere Eingaben waren weg.
const rowKeyOf = (event) => event?.id ?? event?.localUid ?? null;
const frozenSortViews = reactive(new Map());
const frozenViewOf = (event) => (event?.id != null && frozenSortViews.get(event.id))
    || (event?.localUid != null && frozenSortViews.get(event.localUid))
    || null;
const sortViewOf = (event) => frozenViewOf(event) ?? event;

// Zuletzt geänderte Zeile: rutscht sie kurz darauf an eine andere Stelle, wird das angezeigt
const MOVE_WATCH_MS = 5000;
const MOVE_NOTICE_MS = 10000;
let lastTouched = {key: null, at: 0, remote: false};
const touchRow = (event, remote = false) => {
    const key = rowKeyOf(event);
    if (key != null) lastTouched = {key, at: Date.now(), remote};
};
const beginRowEdit = (event) => {
    const key = rowKeyOf(event);
    if (key == null || frozenViewOf(event)) return;
    frozenSortViews.set(key, sortSnapshot(event));
};
const endRowEdit = (event) => {
    if (!frozenViewOf(event)) return;
    touchRow(event);
    if (event.id != null) frozenSortViews.delete(event.id);
    if (event.localUid != null) frozenSortViews.delete(event.localUid);
};
provide('bulkRowEdit', {begin: beginRowEdit, end: endRowEdit, touch: touchRow});

const movedRowKey = ref(null);
const movedRowNotice = ref(null);
provide('bulkMovedRowKey', movedRowKey);
let movedRowTimer = null;
const dismissMovedRowNotice = () => {
    if (movedRowTimer) clearTimeout(movedRowTimer);
    movedRowTimer = null;
    movedRowNotice.value = null;
    movedRowKey.value = null;
};
const announceMovedRow = (key, remote) => {
    const event = events.value.find((e) => rowKeyOf(e) === key);
    if (!event) return;
    if (movedRowTimer) clearTimeout(movedRowTimer);
    movedRowKey.value = key;
    movedRowNotice.value = {
        key,
        remote,
        name: event.name || event.type?.name || $t('Event'),
        position: describeRowPosition(event, usePage().props.auth.user?.bulk_sort_id),
    };
    movedRowTimer = setTimeout(dismissMovedRowNotice, MOVE_NOTICE_MS);
};

const bulkScroller = ref(null);
const BULK_ROW_HEIGHT_ESTIMATE = 64;
const nextFrames = () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
// Die Liste ist virtualisiert: eine weit entfernte Zeile existiert im DOM noch nicht. Deshalb schrittweise
// in ihre Richtung scrollen (Abstand aus den gerade gerenderten Zeilen geschätzt), bis sie gerendert ist,
// und dann genau ausrichten. Abgelegte (recycelte) Zeilen der Bibliothek liegen weit außerhalb und zählen nicht.
const scrollToMovedRow = async () => {
    const key = movedRowNotice.value?.key;
    if (key == null) return;
    const scrollEl = props.isInModal ? bulkScroller.value?.$el : bulkScrollContainer.value;
    if (!scrollEl) return;
    const liveRows = () => [...scrollEl.querySelectorAll('[data-bulk-row-key]')]
        .filter((el) => el.getBoundingClientRect().top > -5000);
    const findRow = () => liveRows().find((el) => el.dataset.bulkRowKey === String(key)) ?? null;

    for (let attempt = 0; attempt < 12 && !findRow(); attempt++) {
        const order = eventRowOrder.value.map(String);
        const target = order.indexOf(String(key));
        if (target === -1) return;
        const renderedIndexes = liveRows().map((el) => order.indexOf(el.dataset.bulkRowKey)).filter((i) => i !== -1);
        if (renderedIndexes.length === 0) {
            scrollEl.scrollTop = (target / Math.max(order.length, 1)) * scrollEl.scrollHeight;
        } else {
            const first = Math.min(...renderedIndexes);
            const last = Math.max(...renderedIndexes);
            const rowsAway = target < first ? target - first : target - last;
            scrollEl.scrollTop += rowsAway * BULK_ROW_HEIGHT_ESTIMATE;
        }
        await nextTick();
        await nextFrames();
    }
    findRow()?.scrollIntoView({block: 'center', behavior: 'smooth'});
};

// Vergleichsstände der Zeilen (zuletzt gespeicherte Werte), geteilt mit BulkSingleEvent
const savedComparableOf = (row) => window.__bulkEventSnapshots?.[`event-snapshot-${row.id}`] ?? null;

// --- BulkEventsBroadcastUpdater Integration
useBulkEventsBroadcastUpdater(events, computed(() => props.project?.id), {
    // Zeile in Bearbeitung oder mit laufendem Speichern: ungespeicherte Eingaben nicht überschreiben
    locallyDirtyKeys: (row) => (frozenViewOf(row) || isRowSaving(row.id)
        ? locallyDirtyKeys(row, savedComparableOf(row))
        : new Set()),
    onMerged: (row, keptKeys) => {
        if (!window.__bulkEventSnapshots) window.__bulkEventSnapshots = {};
        window.__bulkEventSnapshots[`event-snapshot-${row.id}`] =
            comparableAfterRemoteUpdate(row, savedComparableOf(row), keptKeys);
    },
    onEvent: (event, action) => {
        if (action === 'updated') {
            // Eigene Änderungen kündigt die Zeile selbst an; hier nur fremde, die die Zeile verschieben
            if (lastTouched.key !== event.id || Date.now() - lastTouched.at > MOVE_WATCH_MS) {
                touchRow(event, true);
            }
            markRowEdited(event.id, event.updated_at);
        } else if (action === 'created') {
            onBroadcastRowCreated(event);
        }
    }
});

// globally provided
const focusRegistry = ref({id: null, type: null});
const storeFocus = (id, type = null) => {
    focusRegistry.value.id = id;
    focusRegistry.value.type = type;
};
provide('focusRegistry', focusRegistry);
provide('storeFocusGlobal', storeFocus);
provide('event_properties', props.event_properties);
// B: Multi-Edit-Status zentral bereitstellen, statt ihn als Prop durch jede (virtualisierte)
// Event-Zeile zu reichen. Reduziert Prop-Drilling und Re-Render-Aufwand beim Umschalten.
provide('bulkMultiEdit', multiEdit);

// Show description inline toggle
const showDescriptionInBulk = ref(usePage().props.auth.user.show_description_in_bulk ?? false);
provide('showDescriptionInBulk', showDescriptionInBulk);

const onToggleShowDescriptionInBulk = () => {
    router.patch(
        route('user.update.show_description_in_bulk', {user: usePage().props.auth.user.id}),
        {show_description_in_bulk: showDescriptionInBulk.value},
        {preserveScroll: true, preserveState: true}
    );
};

// Bearbeitungsverhalten (kein Anzeige-Setting): Startdatum ändern → Zeitraum
// mitverschieben (true) oder Enddatum fixiert lassen (false, Standard).
// Am User persistiert; EventComponent liest dasselbe Setting.
const shiftPeriodOnStartDateChange = ref(usePage().props.auth.user.shift_period_on_start_date_change ?? false);
provide('shiftPeriodOnStartDateChange', shiftPeriodOnStartDateChange);
// Enddatum-Chip in den Zeilen kann die ausgeblendete Enddatum-Spalte per Klick einblenden
provide('bulkShowEndDate', showEndDate);

const onToggleShiftPeriodOnStartDateChange = () => {
    router.patch(
        route('user.update.shift_period_on_start_date_change', {user: usePage().props.auth.user.id}),
        {shift_period_on_start_date_change: shiftPeriodOnStartDateChange.value},
        {preserveScroll: true, preserveState: true}
    );
};

// --- Helpers
// Server-Payload (Shape von BulkEventChanged::eventPayload) → Bulk-Zeile.
// type/status/room werden über die Props aufgelöst, damit die Listboxen dieselben
// Objektinstanzen sehen wie alle anderen Zeilen.
const mapPayloadToBulkRow = (payload) => ({
    id: payload.id,
    project_id: payload.project_id,
    type: props.eventTypes.find(t => t.id === (payload.type?.id ?? payload.event_type_id)) ?? payload.type ?? null,
    status: props.eventStatuses.find(s => s.id === (payload.status?.id ?? payload.event_status_id)) ?? payload.status ?? null,
    name: payload.name ?? '',
    room: props.rooms.find(r => r.id === (payload.room?.id ?? payload.room_id)) ?? payload.room ?? null,
    day: payload.day,
    end_day: payload.end_day || payload.day,
    start_time: payload.start_time || '',
    end_time: payload.end_time || '',
    admission_time: payload.admission_time?.slice(0, 5) || null,
    copy: false,
    copyCount: 1,
    copyType: copyTypes.value[0],
    index: events.value.length + 1,
    description: payload.description ?? '',
    isNew: false,
    is_planning: payload.is_planning ?? false,
    occupancy_option: !!payload.occupancy_option,
    created_by_id: payload.created_by_id ?? null,
    is_series: payload.is_series || false,
    series_id: payload.series_id || null,
    process_chain_position: payload.process_chain_position ?? null,
    process_chain_id: payload.process_chain_id ?? null,
    process_rule_name: payload.process_rule_name ?? null,
    eventProperties: payload.eventProperties || payload.event_properties || [],
    created_at: payload.created_at,
    updated_at: payload.updated_at,
});

// Eigene Creates sofort aus der Server-Response in die Liste übernehmen —
// der eigene Client wartet nie auf seinen eigenen Broadcast (der bleibt für
// andere eingeloggte Nutzer zuständig und mergt später idempotent per id).
const upsertEventRowFromResponse = (payload, {markNew = false} = {}) => {
    if (!payload?.id) return;
    const idx = events.value.findIndex(e => e.id === payload.id);
    if (idx !== -1) {
        events.value[idx] = {...events.value[idx], ...mapPayloadToBulkRow(payload)};
        return;
    }
    const row = mapPayloadToBulkRow(payload);
    if (markNew) {
        events.value.forEach(e => {
            e.isNew = false;
        });
        row.isNew = true;
    }
    events.value.push(row);
};

const removeEventRowsByIds = (ids) => {
    const idSet = new Set(Array.isArray(ids) ? ids : [ids]);
    events.value = events.value.filter(e => !idSet.has(e.id));
};

// Guard gegen Doppel-Klicks: solange ein Create-Request läuft, sind die Plus-Buttons
// gesperrt (Spinner). Zähler statt Boolean, falls mehrere Aktionen (z.B. Kopien) laufen.
const pendingCreateCount = ref(0);
const isCreatingEvent = computed(() => pendingCreateCount.value > 0);

// Optimistisches Anlegen: Zeile erscheint SOFORT (Key = localUid) — die Server-Response
// ersetzt sie anhand der localUid durch die echte Zeile (mit id). Bei Fehler wird die
// optimistische Zeile wieder entfernt. So gibt es keine "unsichtbare" Wartezeit mehr,
// egal wie langsam der Server antwortet.
const persistNewEventRow = (base) => {
    events.value.push(base);
    pendingCreateCount.value++;

    axios.post(route('event.store.bulk.single', {project: props.project}), {event: base})
        .then(({data}) => {
            const idx = events.value.findIndex(e => e.localUid === base.localUid);
            if (data?.event?.id) {
                bumpCreateStamp(data.event.created_at);
                const row = {...mapPayloadToBulkRow(data.event), isNew: true};
                rekeyDescriptionEdit(base.localUid, row.id);
                if (idx !== -1) {
                    events.value[idx] = row;
                } else {
                    upsertEventRowFromResponse(data.event, {markNew: true});
                }
            } else if (idx !== -1) {
                events.value.splice(idx, 1);
            }
        })
        .catch((e) => {
            console.error('bulk:create-failed', e);
            const idx = events.value.findIndex(e2 => e2.localUid === base.localUid);
            if (idx !== -1) events.value.splice(idx, 1);
        })
        .finally(() => {
            pendingCreateCount.value--;
        });
};

// lokales Datum: Zeilen entstehen aus new Date() bzw. werden lokal (setDate/setMonth) verschoben
const toISO = (d) => toYmd(d);
const formatFullDate = (iso) => new Date(iso).toLocaleDateString('de-DE', {
    weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'
});

// Group events by current sorting criteria
const eventGroups = computed(() => {
    const groups = [];
    const sortId = usePage().props.auth.user?.bulk_sort_id;

    if (sortedEvents.value.length === 0) return groups;

    if (sortId === 0 || !sortId) {
        // No sorting - all events in one group
        groups.push({
            key: 'all',
            label: null,
            events: [...sortedEvents.value]
        });
    } else if (sortId === 1) {
        // Group by room
        let currentRoomId = null;
        let currentGroup = null;

        sortedEvents.value.forEach(event => {
            if (groupAnchorOf(event).room?.id !== currentRoomId) {
                if (currentGroup) groups.push(currentGroup);
                currentRoomId = groupAnchorOf(event).room?.id;
                currentGroup = {
                    key: `room_${currentRoomId}`,
                    label: groupAnchorOf(event).room?.name,
                    events: []
                };
            }
            currentGroup.events.push(event);
        });
        if (currentGroup) groups.push(currentGroup);
    } else if (sortId === 2) {
        // Group by event type
        let currentTypeId = null;
        let currentGroup = null;

        sortedEvents.value.forEach(event => {
            if (groupAnchorOf(event).type?.id !== currentTypeId) {
                if (currentGroup) groups.push(currentGroup);
                currentTypeId = groupAnchorOf(event).type?.id;
                currentGroup = {
                    key: `type_${currentTypeId}`,
                    label: groupAnchorOf(event).type?.name,
                    events: []
                };
            }
            currentGroup.events.push(event);
        });
        if (currentGroup) groups.push(currentGroup);
    } else if (sortId === 3) {
        // Group by day
        let currentDay = null;
        let currentGroup = null;

        sortedEvents.value.forEach(event => {
            if (groupAnchorOf(event).day !== currentDay) {
                if (currentGroup) groups.push(currentGroup);
                currentDay = groupAnchorOf(event).day;
                currentGroup = {
                    key: `day_${currentDay}`,
                    label: currentDay ? new Date(currentDay).toLocaleDateString('de-DE', {
                        weekday: 'long',
                        year: 'numeric',
                        month: 'long',
                        day: 'numeric'
                    }) : null,
                    events: []
                };
            }
            currentGroup.events.push(event);
        });
        if (currentGroup) groups.push(currentGroup);
    }

    return groups;
});

const hasEventChains = computed(() => eventChainsActive || events.value.some((event) => event.process_chain_id));

// Terminketten gruppieren: eigener Schalter neben der Sortierung, am User gespeichert
const groupEventChains = ref(usePage().props.auth.user.group_event_chains_in_bulk ?? false);
const onToggleGroupEventChains = () => {
    router.patch(
        route('user.update.group_event_chains_in_bulk', {user: usePage().props.auth.user.id}),
        {group_event_chains_in_bulk: groupEventChains.value},
        {preserveScroll: true, preserveState: true}
    );
};
// Anker je Kette (Raum/Typ des Ausgangstermins, Tag/Uhrzeit des frühesten Termins): bestimmt, in welcher
// Gruppe und an welcher Stelle der Kettenblock steht. Ohne Gruppierung leer, dann zählt jede Zeile für sich.
const chainAnchors = computed(() => (groupEventChains.value ? chainSortAnchors(events.value, $t) : new Map()));
const groupAnchorOf = (event) => chainAnchors.value.get(event.process_chain_id) ?? sortViewOf(event);

// Flache Zeilenliste für die Virtualisierung (DynamicScroller).
// Jede Zeile ist entweder ein Gruppen-Divider, ein Event oder ein "Event hinzufügen"-Button.
// Dadurch wird nur die sichtbare Teilmenge der (sehr schweren) BulkSingleEvent-Komponenten gerendert.
const flatRows = computed(() => {
    const rows = [];
    const sortId = usePage().props.auth.user?.bulk_sort_id;
    const showAddButtons = props.canEditComponent && hasCreateEventsPermission.value && !multiEdit.value;

    eventGroups.value.forEach((group) => {
        if (group.label && sortId !== 0 && sortId) {
            rows.push({id: `divider-${group.key}`, kind: 'divider', group});
        }

        let currentChainId = null;
        group.events.forEach((event, eventIndex) => {
            // Beginn eines Kettenblocks: eigene, linksbündige Überschrift mit Kettensymbol
            const chainId = chainAnchors.value.has(event.process_chain_id) ? event.process_chain_id : null;
            if (chainId && chainId !== currentChainId) {
                rows.push({
                    id: `chain-${group.key}-${chainId}`,
                    kind: 'divider',
                    group: {key: `chain_${chainId}`, label: chainAnchors.value.get(chainId).label, chain: true},
                });
            }
            currentChainId = chainId;
            rows.push({id: `event-${event.id ?? event.localUid}`, kind: 'event', event, eventIndex, group, inChainBlock: !!chainId});
        });

        if (showAddButtons) {
            rows.push({id: `add-${group.key}`, kind: 'add', group});
        }
    });

    // Gruppierte Ketten bekommen einen gemeinsamen Rahmen: Anfang und Ende je Kettenblock markieren
    return markChainFrames(rows);
});

// Vergleich der gewählten Sortierung. Jede Sortierung endet chronologisch (Tag, dann Uhrzeit).
const byDayAndTime = (a, b) => (a.day || '').localeCompare(b.day || '')
    || (a.start_time || '').localeCompare(b.start_time || '');
const sortComparators = {
    1: (a, b) => (a.room?.name || '').localeCompare(b.room?.name || '') || byDayAndTime(a, b),
    2: (a, b) => (a.type?.name || '').localeCompare(b.type?.name || '') || byDayAndTime(a, b),
    3: (a, b) => byDayAndTime(a, b) || (a.room?.position ?? 0) - (b.room?.position ?? 0),
};
const sortedEvents = computed(() => {
    const list = [...events.value];
    const baseCompare = sortComparators[usePage().props.auth.user?.bulk_sort_id] ?? byDayAndTime;
    // Zeilen in Bearbeitung zählen mit den Werten, die sie beim Betreten hatten (siehe frozenSortViews)
    const compare = (a, b) => baseCompare(sortViewOf(a), sortViewOf(b));
    // Mit gruppierten Terminketten wird je Kette nur ihr Anker einsortiert, die Kette bleibt ein Block
    list.sort(groupEventChains.value ? compareKeepingChainsTogether(compare, chainAnchors.value) : compare);
    return list;
});

// Reihenfolge der Terminzeilen: wechselt die zuletzt geänderte Zeile ihren Platz, Hinweis zeigen
const eventRowOrder = computed(() => flatRows.value
    .filter((row) => row.kind === 'event')
    .map((row) => rowKeyOf(row.event)));
watch(eventRowOrder, (orderNow, orderBefore) => {
    const {key, at, remote} = lastTouched;
    if (key == null || Date.now() - at > MOVE_WATCH_MS) return;
    if (!hasRowMoved(orderBefore ?? [], orderNow, key)) return;
    lastTouched = {key: null, at: 0, remote: false};
    announceMovedRow(key, remote);
});

const selectedMultiEditIds = computed(() =>
    events.value.filter(e => e.isSelectedForMultiEdit).map(e => e.id));
// Nur gespeicherte, feste Termine lassen sich umwandeln
const selectedFixedEventIds = computed(() =>
    events.value.filter(e => e.isSelectedForMultiEdit && e.id && !e.is_planning).map(e => e.id));
const canConvertToPlanning = computed(() => hasAdminRole() || can('can edit planning calendar'));
const showConvertToPlanningModal = ref(false);

// --- Actions
const UpdateMultiEditEmits = (value) => {
    multiEdit.value = value;
};

const mapBulkEventToModalEvent = (e) => {
    if (!e || typeof e !== 'object') return null;
    const day = e.day ?? null;
    const endDay = e.end_day ?? day;
    const startTime = e.start_time ?? null;
    const endTime = e.end_time ?? null;
    const hasTimes = Boolean(startTime && endTime);
    const start = day ? `${day}T${hasTimes ? startTime : '00:00'}` : null;
    const end = endDay ? `${endDay}T${hasTimes ? endTime : '23:59'}` : null;

    return {
        id: e.id,
        title: e.name ?? '',
        eventName: e.name ?? '',
        start,
        end,
        allDay: !hasTimes,
        eventType: e.type ?? e.eventType ?? null,
        eventTypeId: e.type?.id ?? e.eventTypeId ?? e.eventType?.id ?? null,
        eventStatus: e.status ?? e.eventStatus ?? null,
        eventStatusId: e.status?.id ?? e.eventStatusId ?? e.eventStatus?.id ?? null,
        roomId: e.room?.id ?? e.roomId ?? null,
        isPlanning: e.is_planning ?? e.isPlanning ?? false,
        project: e.project ?? props.project ?? null,
        description: e.description ?? null,
        created_by: e.created_by ?? e.creator ?? null,
        eventProperties: e.eventProperties ?? e.event_properties ?? [],
    };
};

// Terminketten (Prozessbaukasten): passende Regeln je Kombination aus Termintyp und Raum. Abgefragt wird
// gesammelt und nur für Kombinationen, die noch fehlen; ohne aktive Regel entsteht keine Anfrage.
const eventChainsActive = !!usePage().props.event_chains_active;
const chainsByPair = ref({});
const chainPairKey = (event) => `${event.type?.id ?? ''}:${event.room?.id ?? ''}`;
const neededChainPairs = computed(() => {
    if (!eventChainsActive) return '';
    const keys = new Set();
    events.value.forEach((event) => {
        if (event.type?.id) keys.add(chainPairKey(event));
    });
    return [...keys].sort().join('|');
});
let chainMatchTimer = null;
watch(neededChainPairs, (value) => {
    if (!value) return;
    clearTimeout(chainMatchTimer);
    chainMatchTimer = setTimeout(async () => {
        const missing = value.split('|').filter((key) => !(key in chainsByPair.value));
        if (!missing.length) return;
        try {
            const result = await matchEventChains(missing.map((key) => {
                const [typeId, roomId] = key.split(':');
                return {key, event_type_id: Number(typeId), room_id: roomId ? Number(roomId) : null};
            }));
            chainsByPair.value = {
                ...chainsByPair.value,
                ...Object.fromEntries(missing.map((key) => [key, result[key] ?? []])),
            };
        } catch (e) {
            console.error('bulk:event-chains-failed', e);
        }
    }, 300);
}, {immediate: true});

// Folgetermine einer Kette und Serientermine lösen keine Kette aus
const chainsForRow = (event) => {
    if (!eventChainsActive || !event || event.process_chain_position > 0 || event.is_series || event.series_id) return [];
    return chainsByPair.value[chainPairKey(event)] ?? [];
};
const chainRow = ref(null);
provide('bulkEventChains', {
    chainsForRow,
    open: (event) => { chainRow.value = event; },
    // Kettensymbol einer Zeile: Liste nach Terminketten gruppieren bzw. zurück zur vorigen Ansicht
    toggleGrouping: () => {
        groupEventChains.value = !groupEventChains.value;
        onToggleGroupEventChains();
    },
    // Symbolspalte am Zeilenanfang: nur wenn es Ketten gibt; der Hover-Text nennt die Wirkung des Klicks
    showColumn: computed(() => hasEventChains.value),
    isGrouped: groupEventChains,
});

// Bestätigte Folgetermine als neue Zeilen anlegen. Der Ausgangstermin wird gekennzeichnet: gespeicherte
// Zeilen über den Server, noch nicht gespeicherte (Fenster-Modus) beim späteren Speichern.
const onEventChainConfirmed = async ({rule, steps}) => {
    const origin = chainRow.value;
    chainRow.value = null;
    if (!origin || !steps.length) return;

    let chainId;
    if (origin.id) {
        try {
            chainId = await startEventChain(origin.id, rule.id);
        } catch (e) {
            console.error('bulk:event-chain-start-failed', e);
            return;
        }
    } else {
        chainId = origin.process_chain_id ?? newChainId();
    }
    // Auch die gespeicherte Zeile sofort kennzeichnen: sonst bekäme der Ausgangstermin sein Zeichen erst
    // nach dem Neuladen (der Server hat ihn schon markiert, die Zeile in der Liste noch nicht)
    origin.process_rule_id = origin.process_rule_id ?? rule.id;
    origin.process_rule_name = origin.process_rule_name ?? rule.name;
    origin.process_chain_id = chainId;
    origin.process_chain_position = origin.process_chain_position ?? 0;

    events.value.forEach((e) => {
        e.isNew = false;
    });
    steps.forEach(({draft, position}) => {
        const [startDay, startClock = ''] = String(draft.start_local).split(' ');
        const [endDay, endClock = ''] = String(draft.end_local).split(' ');
        const base = {
            localUid: nextLocalRowUid(),
            index: events.value.length + 1,
            status: props.eventStatuses?.find((status) => status.id === draft.eventStatusId)
                ?? props.eventStatuses?.find((status) => status.default) ?? null,
            type: props.eventTypes?.find((type) => type.id === draft.eventTypeId) ?? origin.type,
            name: draft.eventName ?? '',
            room: props.rooms?.find((room) => room.id === draft.roomId) ?? origin.room,
            day: startDay,
            end_day: endDay || startDay,
            start_time: draft.allDay ? '' : startClock.slice(0, 5),
            end_time: draft.allDay ? '' : endClock.slice(0, 5),
            admission_time: null,
            copy: false,
            copyCount: 1,
            copyType: copyTypes.value[0],
            description: draft.description ?? '',
            isNew: true,
            is_planning: !!origin.is_planning,
            process_rule_id: rule.id,
            process_rule_name: rule.name,
            process_chain_id: chainId,
            process_chain_position: position,
            event_property_ids: draft.eventPropertyIds ?? [],
        };
        if (props.isInModal) {
            events.value.push(base);
        } else {
            persistNewEventRow(base);
        }
    });
};

// Das Termin-Modal wird aus den Bulk-Daten befüllt (einen JSON-Endpunkt für Einzeltermine gibt es nicht).
const onOpenEventComponent = (payload) => {
    const id = (payload && typeof payload === 'object') ? payload.id : payload;
    let model = null;
    if (payload && typeof payload === 'object') {
        model = (payload.start || payload.end) ? payload : mapBulkEventToModalEvent(payload);
    } else {
        const found = events.value.find(e => e.id == id) ?? null; // loose equality to handle string/number
        model = found ? ((found.start || found.end) ? found : mapBulkEventToModalEvent(found)) : null;
    }
    if (model && props.project) model.project = props.project;
    eventToEdit.value = model;
    eventComponentIsVisible.value = !!model;
};

const onEventComponentClosed = () => {
    eventComponentIsVisible.value = false;
    eventToEdit.value = null;
};

const addEmptyEvent = () => {
    // Doppel-Klick-Guard: solange der vorherige Create läuft, nichts Neues abfeuern
    if (!props.isInModal && isCreatingEvent.value) return;

    events.value.forEach(e => {
        e.isNew = false;
    });

    let newDate = new Date();
    if (events.value.length > 0) {
        const last = events.value[events.value.length - 1];
        newDate = parseYmd(last.day) ?? new Date(last.day);
        newDate.setDate(newDate.getDate() + 1);
    }

    const base = {
        localUid: nextLocalRowUid(),
        index: events.value.length + 1,
        status: props.eventStatuses?.find(s => s.default) ?? null,
        type: props.eventTypes?.[0] ?? null,
        name: props.isInModal ? '' : 'Blocker',
        room: props.rooms?.[0] ?? null,
        day: toISO(newDate),
        end_day: toISO(newDate),
        start_time: '',
        end_time: '',
        admission_time: null,
        copy: false,
        copyCount: 1,
        copyType: copyTypes.value[0],
        description: '',
        isNew: true,
        is_planning: isPlanningEvent.value,
    };

    if (props.isInModal) {
        events.value.push(base);
        isLoading.value = false;
        return;
    }

    // Optimistisch einfügen + persistieren (sofort sichtbar, Guard via pendingCreateCount)
    persistNewEventRow(base);
};

const addEmptyEventForGroup = (groupRow) => {
    // Doppel-Klick-Guard: solange der vorherige Create läuft, nichts Neues abfeuern
    if (!props.isInModal && isCreatingEvent.value) return;

    events.value.forEach(e => {
        e.isNew = false;
    });

    // Gruppe zum Klickzeitpunkt frisch aus dem aktuellen State auflösen — das im
    // virtualisierten Row-Objekt mitgegebene group kann veraltet sein (recycelte Zeilen).
    const group = eventGroups.value.find(g => g.key === groupRow?.key) ?? groupRow;

    let newDate = new Date();
    let baseEvent = null;

    const groupEvents = group?.events ?? [];
    if (groupEvents.length > 0) {
        // Find the last event in this group (last in the array)
        const lastEventInGroup = groupEvents[groupEvents.length - 1];
        baseEvent = lastEventInGroup;

        const parsed = lastEventInGroup?.day ? (parseYmd(lastEventInGroup.day) ?? new Date(lastEventInGroup.day)) : null;
        if (parsed && !Number.isNaN(parsed.getTime())) {
            newDate = parsed;
            // When sorting by day, create event on the same day, otherwise add +1 day
            const sortId = usePage().props.auth.user?.bulk_sort_id;
            if (sortId !== 3) {
                newDate.setDate(newDate.getDate() + 1);
            }
        }
    }

    const base = {
        localUid: nextLocalRowUid(),
        index: events.value.length + 1,
        status: baseEvent?.status || props.eventStatuses?.find(s => s.default) || null,
        type: baseEvent?.type || props.eventTypes?.[0] || null,
        name: baseEvent?.name || '',
        room: baseEvent?.room || props.rooms?.[0] || null,
        day: toISO(newDate),
        end_day: toISO(newDate),
        start_time: baseEvent?.start_time || '',
        end_time: baseEvent?.end_time || '',
        admission_time: baseEvent?.admission_time || null,
        copy: false,
        copyCount: 1,
        copyType: copyTypes.value[0],
        description: baseEvent?.description || '',
        isNew: true,
        is_planning: isPlanningEvent.value,
    };

    if (props.isInModal) {
        events.value.push(base);
        return;
    }

    // Optimistisch einfügen + persistieren (sofort sichtbar, Guard via pendingCreateCount)
    persistNewEventRow(base);
};

// Laufende Delete-Requests (Event-Ids) — verhindert doppeltes Abfeuern pro Zeile
const pendingDeleteIds = new Set();

const deleteCurrentEvent = (event) => {
    if (!event.id || pendingDeleteIds.has(event.id)) return;
    pendingDeleteIds.add(event.id);

    // Optimistisch entfernen: Zeile verschwindet sofort; bei Fehler wieder einfügen.
    const removedRow = events.value.find(e => e.id === event.id);
    removeEventRowsByIds(event.id);

    axios.delete(route('event.bulk.delete', {event: event.id}))
        .catch((e) => {
            console.error('bulk:delete-failed', event.id, e);
            if (removedRow && !events.value.some(r => r.id === event.id)) {
                events.value.push(removedRow);
            }
        })
        .finally(() => {
            pendingDeleteIds.delete(event.id);
        });
};

const createCopyByEventWithData = (event) => {
    // Doppel-Klick-Guard: solange ein Create/Kopieren läuft, nichts Neues abfeuern
    if (!props.isInModal && isCreatingEvent.value) return;
    lastUsedCopyCount.value = event.copyCount;

    let cursor = parseYmd(event.day) ?? new Date(event.day);
    const createdEvents = [];
    const spanDays = (() => {
        try {
            const d1 = new Date(event.day);
            const d2 = new Date(event.end_day ?? event.day);
            return Math.max(0, Math.round((d2 - d1) / (1000 * 60 * 60 * 24)));
        } catch {
            return 0;
        }
    })();

    for (let i = 0; i < event.copyCount; i++) {
        if (event.copyType.type === 'daily') cursor.setDate(cursor.getDate() + 1);
        else if (event.copyType.type === 'weekly') cursor.setDate(cursor.getDate() + 7);
        else if (event.copyType.type === 'monthly') cursor.setMonth(cursor.getMonth() + 1);
        else if (event.copyType.type === 'same_day') cursor = parseYmd(event.day) ?? new Date(event.day);

        const endCursor = new Date(cursor);
        endCursor.setDate(endCursor.getDate() + spanDays);

        const clone = {
            localUid: nextLocalRowUid(),
            index: events.value.length + 1,
            status: event.status,
            type: event.type,
            name: event.name,
            room: event.room,
            day: toISO(cursor),
            end_day: toISO(endCursor),
            start_time: event.start_time,
            end_time: event.end_time,
            admission_time: event.admission_time || null,
            copy: false,
            copyCount: 1,
            copyType: copyTypes.value[0],
            description: event.description,
            isNew: true,
            is_planning: isPlanningEvent.value,
            is_series: false,
            series_id: null,
        };
        createdEvents.push(clone);
    }

    event.copy = false;
    event.copyCount = 1;
    event.copyType = copyTypes.value[0];

    // Only send request if we have events to create
    if (props.isInModal) {
        // In modal: append copies locally so the user sees them immediately
        events.value.push(...createdEvents);
        return;
    }

    if (createdEvents.length > 0 && !props.isInModal) {
        // Optimistisch einfügen: Kopien erscheinen sofort; die Response ersetzt sie
        // anhand der localUid (Reihenfolge der Response entspricht der Request-Reihenfolge).
        events.value.forEach(e => {
            e.isNew = false;
        });
        events.value.push(...createdEvents);
        pendingCreateCount.value++;

        axios.post(route('events.bulk.store', {project: props.project}), {events: createdEvents})
            .then(({data}) => {
                const stored = Array.isArray(data?.events) ? data.events : [];
                createdEvents.forEach((clone, i) => {
                    const idx = events.value.findIndex(e => e.localUid === clone.localUid);
                    const payload = stored[i];
                    if (payload?.id) {
                        bumpCreateStamp(payload.created_at);
                        const row = {...mapPayloadToBulkRow(payload), isNew: true};
                        if (idx !== -1) events.value[idx] = row;
                        else upsertEventRowFromResponse(payload, {markNew: false});
                    } else if (idx !== -1) {
                        events.value.splice(idx, 1);
                    }
                });
            })
            .catch((e) => {
                console.error('bulk:copy-failed', e);
                const uids = new Set(createdEvents.map(c => c.localUid));
                events.value = events.value.filter(row => !uids.has(row.localUid));
            })
            .finally(() => {
                pendingCreateCount.value--;
            });
    }
};

const submit = () => {
    events.value.forEach(e => {
        e.nameError = false;
        if (!e.id && e.is_planning === undefined) {
            e.is_planning = isPlanningEvent.value;
        }
    });

    invalidEvents.value = events.value.filter(e => e?.type?.individual_name && !e.name);

    if (invalidEvents.value.length > 0) {
        invalidEvents.value.forEach(e => e.nameError = true);
        return;
    }
    showEvents.value = false;
    axios.post(route('events.bulk.store', {project: props.project}), {events: events.value})
        .then(() => {
            emits('closed');
        })
        .catch((e) => {
            console.error('Bulk create failed', e);
            showEvents.value = true;
        });
};

const updateUserSortId = (id) => {
    isLoading.value = true;
    router.patch(
        route('user.update_bulk_sort_id', {user: usePage().props.auth.user.id}),
        {bulk_sort_id: id},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                isLoading.value = false;
            }
        }
    );
};

const deleteSelectedEvents = () => {
    isLoading.value = true;
    const selectedIds = selectedMultiEditIds.value;

    axios.delete(route('event.bulk.multi-edit.delete'), {
        data: {eventIds: selectedIds}
    })
        .then(() => {
            // Close the confirmation modal
            showConfirmDeleteModal.value = false;
            // Gelöschte sofort lokal entfernen; Broadcasts informieren andere Nutzer
            removeEventRowsByIds(selectedIds);
            events.value.forEach(e => e.isSelectedForMultiEdit = false);
        })
        .catch(error => {
            console.error('Delete failed', error);
        })
        .finally(() => {
            isLoading.value = false;
        });
};

const convertSelectedToPlanning = () => {
    const eventIds = selectedFixedEventIds.value;
    if (eventIds.length === 0 || isLoading.value) {
        return;
    }
    isLoading.value = true;
    axios.post(route('events.bulk.convert-to-planning'), {eventIds})
        .then(() => {
            const converted = new Set(eventIds);
            events.value.forEach(e => {
                if (converted.has(e.id)) {
                    e.is_planning = true;
                }
                e.isSelectedForMultiEdit = false;
            });
            showConvertToPlanningModal.value = false;
        })
        .catch(error => {
            console.error('Convert to planning failed', error);
        })
        .finally(() => {
            isLoading.value = false;
        });
};

const openMultiEditModal = () => {
    eventIdsForMultiEdit.value = selectedMultiEditIds.value;
    showMultiEditModal.value = true;
};

const closeMultiEditModal = () => {
    showMultiEditModal.value = false;
    // Clear selection on all events after multi-edit
    events.value.forEach(e => e.isSelectedForMultiEdit = false);
};

const getExportModalConfiguration = () => {
    const cfg = {};
    cfg[exportTabEnums.EXCEL_EVENT_LIST_EXPORT] = {
        show_artists: usePage().props.createSettings?.show_artists,
        project: props.project,
    };
    cfg[exportTabEnums.EXCEL_CALENDAR_EXPORT] = {project: props.project};
    return cfg;
};

const useProjectTimePeriodAndRedirect = () => {
    router.patch(
        route('user.calendar_settings.toggle_calendar_settings_use_project_period'),
        {use_project_time_period: true, project_id: props.project.id}
    );
};

const navigateToCalendarForDay = (groupKey, event) => {
    // groupKey format: "day_YYYY-MM-DD"
    const dateStr = groupKey.replace('day_', '');
    const url = route('calendar.redirect-by-day', { day: dateStr });

    // Open in new tab if cmd+click (Mac) or ctrl+click (Windows/Linux)
    if (event?.metaKey || event?.ctrlKey) {
        window.open(url, '_blank');
    } else {
        window.location.href = url;
    }
};

// Lifecycle
async function fetchBulkEditData() {
    const projectId = props.project?.id;
    if (!projectId) {
        return;
    }

    isLoadingBulkData.value = true;
    loadBulkDataError.value = '';

    try {
        const {data} = await axios.get(
            route('projects.tabs.bulk-edit', {project: projectId})
        );

        if (data?.events && Array.isArray(data.events)) {
            events.value = [];
            data.events.forEach(event => {
                events.value.push({
                    id: event.id,
                    project_id: event.project_id || projectId,
                    type: props.eventTypes.find(type => type.id === event.event_type_id),
                    status: props.eventStatuses.find(status => status.id === event.event_status_id),
                    name: event.eventName || event.name,
                    room: props.rooms.find(room => room.id === event.room_id),
                    day: event.event_date_without_time?.start_clear || event.day,
                    end_day: event.event_date_without_time?.end_clear || event.end_day,
                    start_time: !event.allDay ? (event.start_time_without_day || event.start_time || '') : '',
                    end_time: !event.allDay ? (event.end_time_without_day || event.end_time || '') : '',
                    admission_time: event.admission_time?.slice(0, 5) || null,
                    copy: false,
                    copyCount: 1,
                    copyType: copyTypes.value[0],
                    index: events.value.length + 1,
                    description: event.description,
                    isNew: false,
                    is_planning: event.is_planning,
                    occupancy_option: !!event.occupancy_option,
                    created_by_id: event.created_by?.id ?? event.user_id ?? null,
                    is_series: event.is_series || false,
                    series_id: event.series_id || null,
                    process_chain_position: event.process_chain_position ?? null,
                    process_chain_id: event.process_chain_id ?? null,
                    process_rule_name: event.process_rule_name ?? null,
                    eventProperties: event.eventProperties || event.event_properties || [],
                });
            });
        }

        if (Array.isArray(data?.lastEditEventIds)) {
            lastEditEventIds.value = data.lastEditEventIds;
        }

        // Update Inertia shared props if available
        if (data?.user_filters) {
            usePage().props.user_filters = data.user_filters;
        }
        if (data?.personalFilters) {
            usePage().props.personalFilters = data.personalFilters;
        }
        if (data?.filterOptions) {
            usePage().props.filterOptions = data.filterOptions;
        }
    } catch (error) {
        loadBulkDataError.value = 'Unable to load bulk edit data.';
    } finally {
        isLoadingBulkData.value = false;
    }
}

onMounted(async () => {
    updateBulkFunctionBarHeight();

    if (typeof ResizeObserver !== 'undefined') {
        bulkFunctionBarResizeObserver = new ResizeObserver(() => updateBulkFunctionBarHeight());
        if (bulkFunctionBarEl.value) bulkFunctionBarResizeObserver.observe(bulkFunctionBarEl.value);
    }

    window.addEventListener('resize', updateBulkFunctionBarHeight, {passive: true});
    window.addEventListener('scroll', onScrollOrResize, {passive: true});
    window.addEventListener('resize', onScrollOrResize, {passive: true});

    // persist showEndDate changes
    watch(showEndDate, (v) => {
        safeSetItem(showEndDateStorageKey.value, v ? 'true' : 'false');
    });

    // Try to fetch data first, fallback to props
    if (props.eventsInProject.length === 0) {
        await fetchBulkEditData();
    }

    if (props.eventsInProject.length > 0) {
        // FIX: kein splice(0,1)
        props.eventsInProject.forEach(event => {
            events.value.push({
                id: event.id,
                project_id: event.projectId,
                type: props.eventTypes.find(type => type.id === event.event_type_id),
                status: props.eventStatuses.find(status => status.id === event.event_status_id),
                name: event.eventName,
                room: props.rooms.find(room => room.id === event.room_id),
                day: event.event_date_without_time.start_clear,
                end_day: event.event_date_without_time.end_clear ?? event.event_date_without_time.end_clear,
                start_time: !event.allDay ? (event.start_time_without_day || '') : '',
                end_time: !event.allDay ? (event.end_time_without_day || '') : '',
                admission_time: event.admission_time?.slice(0, 5) || null,
                copy: false,
                copyCount: 1,
                copyType: copyTypes.value[0],
                index: events.value.length + 1,
                description: event.description,
                isNew: false,
                is_planning: event.is_planning,
                is_series: event.is_series || false,
                series_id: event.series_id || null,
                eventProperties: event.eventProperties || event.event_properties || [],
            });
        });

        // Zuletzt kopierte als "neu" markieren
        if (events.value.length > 0) {
            events.value.forEach(e => e.isNew = false);
            const copyCount = lastUsedCopyCount.value;
            for (let i = 0; i < copyCount; i++) {
                const idx = events.value.length - 1 - i;
                if (idx >= 0) events.value[idx].isNew = true;
            }
        }
    }

    // ursprüngliches Verhalten: initial sortieren nur bei Tag
    if (usePage().props.auth.user.bulk_sort_id === 3) {
        // sortedEvents kümmert sich darum – kein Mutieren von events nötig
    }

    if (props.isInModal && events.value.length === 0) {
        addEmptyEvent();
    }

    isLoading.value = false;

    // Initial sticky scrollbar check
    requestAnimationFrame(() => {
        updateStickyScrollbar();
        updateBulkHeaderStickyTop();
    });
});

onBeforeUnmount(() => {
    resetDescriptionEdits();
    if (movedRowTimer) clearTimeout(movedRowTimer);
    window.removeEventListener('resize', updateBulkFunctionBarHeight);
    window.removeEventListener('scroll', onScrollOrResize);
    window.removeEventListener('resize', onScrollOrResize);
    if (stickyScrollRAF) cancelAnimationFrame(stickyScrollRAF);
    if (bulkFunctionBarResizeObserver) {
        try {
            bulkFunctionBarResizeObserver.disconnect();
        } catch { /* ignore */
        }
        bulkFunctionBarResizeObserver = null;
    }
});

// reactive fixes
watch(() => events.value, (newEvents) => {
    newEvents.forEach(e => {
        if (e.name) {
            invalidEvents.value = invalidEvents.value.filter(inv => inv !== e);
        }
    });
}, {deep: true});

watch(isPlanningEvent, (newValue) => {
    safeSetItem(`isPlanningEvent_${props.project.id}`, newValue.toString());
});

// Virtualisierte Zeilen mounten asynchron – Sticky-Scrollbar-Breite neu vermessen,
// sobald sich die Zeilenanzahl ändert (initial laden, filtern, Multi-Edit umschalten).
watch(() => flatRows.value.length, () => {
    requestAnimationFrame(updateStickyScrollbar);
});

// --- Sticky scrollbar logic ---
const onMainScroll = () => {
    if (isSyncingScroll) return;
    isSyncingScroll = true;
    if (stickyScrollbarEl.value && bulkScrollContainer.value) {
        stickyScrollbarEl.value.scrollLeft = bulkScrollContainer.value.scrollLeft;
    }
    isSyncingScroll = false;
    updateStickyScrollbar();
};

const onStickyScroll = () => {
    if (isSyncingScroll) return;
    isSyncingScroll = true;
    if (bulkScrollContainer.value && stickyScrollbarEl.value) {
        bulkScrollContainer.value.scrollLeft = stickyScrollbarEl.value.scrollLeft;
    }
    isSyncingScroll = false;
};

const updateStickyScrollbar = () => {
    const container = bulkScrollContainer.value;
    if (!container || props.isInModal) {
        showStickyScrollbar.value = false;
        return;
    }
    const contentWidth = container.scrollWidth;
    const viewportWidth = container.clientWidth;
    const hasOverflow = contentWidth > viewportWidth;

    if (!hasOverflow) {
        showStickyScrollbar.value = false;
        return;
    }

    scrollContentWidth.value = contentWidth;

    // Show sticky scrollbar only when the native scrollbar is not visible in viewport
    const rect = container.getBoundingClientRect();
    const containerBottom = rect.bottom;
    const viewportHeight = window.innerHeight;
    showStickyScrollbar.value = containerBottom > viewportHeight;
};

let stickyScrollRAF = null;
const onScrollOrResize = () => {
    if (stickyScrollRAF) cancelAnimationFrame(stickyScrollRAF);
    stickyScrollRAF = requestAnimationFrame(() => {
        updateStickyScrollbar();
        updateBulkHeaderStickyTop();
    });
};
</script>

<style scoped>
/*
  vue-virtual-scroller setzt .vue-recycle-scroller__item-wrapper auf overflow:hidden und
  fixiert die item-views auf width:100% (= sichtbare Viewport-Breite). Die Bulk-Zeilen sind
  jedoch breiter als der Viewport (horizontaler Scroll über den äußeren Container). Dadurch
  wurden die rechtsbündigen Spalten – Notiz-Icon und das Aktions-/Kontextmenü – abgeschnitten.
  overflow:visible gibt den überstehenden Zeileninhalt wieder frei; der horizontale Scroll
  des äußeren Containers macht ihn weiterhin erreichbar und hält ihn mit dem Header synchron.
*/
:deep(.vue-recycle-scroller__item-wrapper) {
    overflow: visible;
}
</style>
