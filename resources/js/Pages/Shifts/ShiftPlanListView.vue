<template>
    <ShiftHeader :title="$t('Shift plan list view')">
        <div class="w-full bg-white">
            <ShiftPlanListViewFunctionBar
                ref="functionBarRef"
                :date-value="dateValue"
                :filter-options="filterOptions"
                :personal-filters="personalFilters"
                :user_filters="user_filters"
                :crafts="crafts"
                :filter-type="filterType"
                @openHistoryModal="showHistoryModal = true"
            >
                <template #moreButtons>
                    <ShiftPlanViewSwitch current="list" />
                    <SwitchIconTooltip
                        v-model="multiEditMode"
                        :tooltip-text="$t('Multi-edit: select multiple shifts to edit them together.')"
                        size="md"
                        icon="IconPencil"
                        @change="onMultiEditToggle"
                    />
                </template>
            </ShiftPlanListViewFunctionBar>

            <!-- Multi-edit action bar -->
            <div v-if="multiEditMode" ref="multiEditBarRef" class="sticky z-40 bg-white border-b border-border-subtle px-5 py-2 flex items-center gap-x-4" :style="{ top: functionBarHeight + 'px' }">
                <span class="text-sm text-text-muted">{{ selectedShiftIds.length }} {{ $t('selected') }}</span>
                <button
                    type="button"
                    :disabled="selectedShiftIds.length === 0 || duplicateInFlight"
                    @click="duplicateSelectedShifts"
                    :class="[(selectedShiftIds.length === 0 || duplicateInFlight) ? 'bg-border-strong cursor-not-allowed' : 'bg-accent-600 hover:bg-accent-600/90 cursor-pointer', 'rounded-md px-4 py-1.5 text-sm font-semibold text-white shadow-sm']"
                >
                    {{ $t('Duplicate') }}
                </button>
                <button
                    type="button"
                    :disabled="selectedShiftIds.length === 0"
                    @click="showDeleteConfirm = true"
                    :class="[selectedShiftIds.length === 0 ? 'bg-border-strong cursor-not-allowed' : 'bg-danger hover:bg-danger/90 cursor-pointer', 'rounded-md px-4 py-1.5 text-sm font-semibold text-white shadow-sm']"
                >
                    {{ $t('Delete') }}
                </button>
            </div>

            <div v-if="calendarWarningText" class="px-5 py-2 bg-warning-surface text-warning text-sm">
                {{ calendarWarningText }}
            </div>

            <div class="pb-10">
                <template v-if="hasContent">
                    <div v-for="dayData in localGroupedShifts" :key="dayData.day" :ref="el => setDayRef(dayData.day, el)">
                        <!-- Day header — black sticky bar (always rendered) -->
                        <div
                            class="sticky z-30 bg-surface-inverse text-white px-4 py-2.5 font-semibold text-base rounded-r-lg flex items-center gap-2"
                            :style="{ top: dayHeaderStickyTop + 'px' }"
                        >
                            {{ formatDayHeader(dayData.day) }}
                            <div v-if="dayData.holidays?.length" class="shrink-0">
                                <HolidayToolTip icon-color-class="text-white">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-full
                                           bg-white/10 hover:bg-white/15
                                           border border-white/10
                                           px-2 py-0.5 text-[10px] font-medium"
                                    >
                                        <PropertyIcon name="IconSparkles" class="h-3 w-3 opacity-90" />
                                        <span class="tabular-nums">{{ dayData.holidays.length }}</span>
                                    </button>

                                    <div class="space-y-1 divide-y divide-dashed divide-white/20">
                                        <div
                                            v-for="holiday in dayData.holidays"
                                            :key="holiday.date || holiday.name"
                                            class="pt-1 text-[11px]"
                                        >
                                            <div :style="{ color: holiday.color }" class="font-semibold">
                                                {{ holiday.name }}
                                            </div>
                                            <div class="text-white/80 text-[10px]" v-if="holiday.subdivisions?.length">
                                                {{ holiday.subdivisions.map((p) => p).join(', ') }}
                                            </div>
                                            <div class="text-white/70 text-[10px]" v-else>
                                                {{ $t('Germany-wide') }}
                                            </div>
                                        </div>
                                    </div>
                                </HolidayToolTip>
                            </div>
                        </div>

                        <!-- L2: Only render rooms/shifts when day is visible (or nearby via rootMargin) -->
                        <template v-if="visibleDays.has(dayData.day)">
                        <div v-for="roomData in dayData.rooms" :key="roomData.room_id" class="mb-1">
                            <!-- ============ Mode B/D: vertical room bar layout (show_appointments active) ============ -->
                            <template v-if="showAppointments">
                                <div class="flex border border-border-subtle rounded-r-lg overflow-hidden">
                                    <!-- Vertical room bar -->
                                    <div class="flex-shrink-0 w-32 bg-surface-sunken px-3 py-2 flex items-start font-semibold text-xs uppercase tracking-wide text-text-muted border-r border-border-subtle">
                                        {{ roomData.room ? roomData.room.name : $t('No room') }}
                                    </div>

                                    <!-- Appointments column -->
                                    <div class="flex-1 min-w-0 px-2 py-1.5 border-r border-border-subtle">
                                        <div
                                            v-for="event in roomData.events || []"
                                            :key="`evt-${event.id}`"
                                            class="border-b border-border-subtle py-1 px-1.5 border-l-4"
                                            :style="{ backgroundColor: hexToRgba(event.event_type?.hex_code || event.event_type?.color, 0.12), borderLeftColor: event.event_type?.hex_code || event.event_type?.color || '#d1d5db' }"
                                        >
                                            <div class="flex items-center gap-2">
                                                <span class="font-medium text-xs" :style="{ color: event.event_type?.hex_code || event.event_type?.color }">
                                                    {{ event.event_type?.abbreviation }}
                                                </span>
                                                <span class="text-xs text-text-muted truncate flex-1 min-w-0">
                                                    {{ event.eventName || event.name || event.event_type?.name }}
                                                </span>
                                                <span class="text-[11px] text-text-subtle tabular-nums shrink-0">
                                                    <template v-if="event.allDay">{{ $t('All day') }}</template>
                                                    <template v-else>{{ formatEventTime(event.start_time) }} – {{ formatEventTime(event.end_time) }}</template>
                                                </span>
                                                <Link
                                                    v-if="event.project"
                                                    :href="route('projects.tab', { project: event.project.id, projectTab: firstProjectShiftTabId })"
                                                    class="inline-flex items-center rounded-full border border-border bg-white px-2 py-0.5 text-[10px] font-medium text-black underline hover:bg-surface-sunken transition shrink-0"
                                                >
                                                    {{ event.project.name }}
                                                </Link>
                                            </div>
                                            <!-- Terminbeschreibung (Anzeigeeinstellung "Notizen einblenden") -->
                                            <div v-if="listViewSettings.shift_notes && event.description" class="text-xs text-text-subtle mt-0.5 pl-0.5 truncate">
                                                {{ event.description }}
                                            </div>
                                        </div>
                                        <button
                                            v-if="(can('can plan shifts') || hasAdminRole()) && !multiEditMode"
                                            type="button"
                                            class="mt-1 inline-flex items-center gap-1 px-2 py-1 text-xs text-text-subtle hover:text-text-muted hover:bg-surface-sunken rounded transition"
                                            @click="openAddEventForRoomAndDay(dayData.day, roomData.room?.id ?? null)"
                                        >
                                            <PropertyIcon name="IconCirclePlus" class="size-3" />
                                            {{ $t('Add appointment') }}
                                        </button>
                                    </div>

                                    <!-- Shifts column -->
                                    <div class="flex-[2] min-w-0 px-2 py-1.5">
                                        <template v-for="(section, sIdx) in renderShiftSections(roomData, dayData.day)" :key="sIdx">
                                            <!-- Shift group bar -->
                                            <div
                                                v-if="section.type === 'group_bar'"
                                                class="bg-surface-sunken border-l-4 border-border px-2 py-1 mt-1 first:mt-0 text-xs font-semibold flex items-center justify-between rounded-r"
                                            >
                                                <span>{{ section.name }}</span>
                                                <ToolTipComponent
                                                    v-if="(can('can plan shifts') || hasAdminRole()) && !multiEditMode"
                                                    direction="left"
                                                    :tooltip-text="$t('Add Shift')"
                                                    icon="IconCirclePlus"
                                                    icon-size="size-3.5"
                                                    @click="openAddShiftForRoomAndDay(dayData.day, roomData.room?.id ?? null, section.shiftGroupId)"
                                                    classes-button="border border-border-subtle inline-flex items-center justify-center cursor-pointer rounded-md size-5 text-sm font-medium bg-white hover:bg-surface-sunken transition duration-200 ease-in-out"
                                                />
                                            </div>
                                            <!-- Shift row -->
                                            <template v-else-if="section.type === 'shift'">
                                                <div
                                                    v-if="!hideShiftRow"
                                                    class="flex items-center gap-3 border-b border-border-subtle py-1.5 px-2 border-l-4"
                                                    :style="{ backgroundColor: hexToRgba(section.shift.craft?.color, 0.12), borderLeftColor: section.shift.craft?.color || '#d1d5db' }"
                                                >
                                                    <div v-if="multiEditMode" class="shrink-0">
                                                        <input
                                                            type="checkbox"
                                                            :checked="selectedShiftIds.includes(section.shift.id)"
                                                            @change="toggleShiftSelection(section.shift.id)"
                                                            class="input-checklist"
                                                        />
                                                    </div>
                                                    <div class="flex-1 min-w-0">
                                                        <div class="flex items-center gap-x-2 flex-wrap">
                                                            <div class="flex items-center gap-x-1.5 text-sm">
                                                                <ToolTipComponent v-if="section.shift.is_committed" icon="IconLock" icon-size="h-3 w-3 text-black" :stroke="2" :tooltip-text="$t('Committed')" direction="top" black-icon />
                                                        <ToolTipComponent v-if="section.shift.in_workflow && !section.shift.is_committed" icon="IconGitPullRequest" icon-size="h-3 w-3 text-black" :stroke="2" :tooltip-text="$t('Requested')" direction="top" black-icon />
                                                                <span v-if="getShiftGroup(section.shift) && listViewSettings.show_shift_group_tag" class="text-[10px] text-text-subtle">({{ getShiftGroup(section.shift).name }})</span>
                                                                <span class="font-medium" :style="{ color: section.shift.craft?.color }">{{ section.shift.craft?.abbreviation }}</span>
                                                                <span>{{ section.shift.start }} - {{ section.shift.end }}</span>
                                                            </div>
                                                            <div class="flex items-center text-xs text-text-subtle">
                                                                ({{ getUsedWorkerCount(section.shift) }}/{{ getMaxWorkerCount(section.shift) }})
                                                                <svg v-if="getUnavailableWorkers(section.shift).length"
                                                                     class="h-3.5 w-3.5 ml-1 shrink-0"
                                                                     :class="section.shift.is_committed ? 'text-danger' : 'text-warning'"
                                                                     fill="currentColor" viewBox="0 0 20 20">
                                                                    <title>{{ getUnavailableTooltip(section.shift) }}</title>
                                                                    <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                                                                </svg>
                                                                <span v-else class="inline-block w-2 h-2 rounded-full ml-1"
                                                                      :class="{
                                                                        'bg-danger': getUsedWorkerCount(section.shift) === 0 && getMaxWorkerCount(section.shift) !== 0,
                                                                        'bg-warning': getUsedWorkerCount(section.shift) > 0 && getUsedWorkerCount(section.shift) < getMaxWorkerCount(section.shift),
                                                                        'bg-success': getUsedWorkerCount(section.shift) >= getMaxWorkerCount(section.shift)
                                                                      }">
                                                                </span>
                                                            </div>
                                                            <div class="flex flex-row flex-wrap gap-x-2 text-[11px] text-text-subtle">
                                                                <div
                                                                    v-for="row in getQualificationRows(section.shift)"
                                                                    :key="row.shift_qualification_id"
                                                                    class="flex items-center"
                                                                >
                                                                    {{ row.workerCount }}/{{ row.maxWorkerCount }}
                                                                    <PropertyIcon
                                                                        stroke-width="1"
                                                                        class="text-black size-3 ml-0.5"
                                                                        :name="getShiftQualificationIcon(row.shift_qualification_id)"
                                                                    />
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div v-if="listViewSettings.shift_notes && section.shift.description" class="text-xs text-text-subtle mt-0.5 pl-0.5">
                                                            {{ section.shift.description }}
                                                        </div>
                                                    </div>
                                                    <div v-if="getProject(section.shift)" class="shrink-0">
                                                        <Link
                                                            :href="getProjectShiftTabUrl(section.shift)"
                                                            class="inline-flex items-center rounded-full border border-border bg-white px-3 py-0.5 text-xs font-medium text-black underline hover:bg-surface-sunken transition"
                                                        >
                                                            {{ getProject(section.shift).name }}
                                                        </Link>
                                                    </div>
                                                    <div class="shrink-0">
                                                        <BaseMenu white-menu-background>
                                                            <BaseMenuItem icon="IconEdit" :title="$t('Edit shift')" white-menu-background @click="openEditShift(section.shift)" />
                                                            <BaseMenuItem icon="IconCalendarEvent" :title="$t('Show in shift plan')" white-menu-background @click="navigateToShiftPlan(section.shift, dayData.day)" />
                                                        </BaseMenu>
                                                    </div>
                                                </div>
                                                <div v-if="listViewSettings.detailed_shift_overview" :class="hideShiftRow ? 'mb-1' : 'ml-2 mb-1'">
                                                    <SingleShiftInDailyShiftView
                                                        :shift="normalizeShift(section.shift)"
                                                        :shift-qualifications="shiftQualifications"
                                                        :crafts="crafts"
                                                        :first_project_calendar_tab_id="firstProjectShiftTabId"
                                                        :has-collision="false"
                                                        :prepend-craft-abbreviation="hideShiftRow"
                                                        details-only
                                                    />
                                                </div>
                                            </template>
                                            <!-- Buttons at bottom of shifts column; „Schicht hinzufügen" only when not grouped (or no groups) -->
                                            <div
                                                v-else-if="section.type === 'add_button' && (can('can plan shifts') || hasAdminRole()) && !multiEditMode"
                                                class="mt-1 flex flex-wrap items-center gap-x-1"
                                            >
                                                <button
                                                    v-if="section.showAddShift"
                                                    type="button"
                                                    class="inline-flex items-center gap-1 px-2 py-1 text-xs text-text-subtle hover:text-text-muted hover:bg-surface-sunken rounded transition"
                                                    @click="openAddShiftForRoomAndDay(dayData.day, roomData.room?.id ?? null)"
                                                >
                                                    <PropertyIcon name="IconCirclePlus" class="size-3" />
                                                    {{ $t('Add Shift') }}
                                                </button>
                                                <button
                                                    v-if="roomData.room"
                                                    type="button"
                                                    class="inline-flex items-center gap-1 px-2 py-1 text-xs text-text-subtle hover:text-text-muted hover:bg-surface-sunken rounded transition"
                                                    @click="openAddShiftsFromTemplates(dayData.day, roomData.room)"
                                                >
                                                    <PropertyIcon name="IconCopyPlus" class="size-3" />
                                                    {{ $t('Add Shift based on templates') }}
                                                </button>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            <!-- ============ Mode C: only group_by_shift_groups active (horizontal layout, group bars) ============ -->
                            <template v-else-if="groupByShiftGroups">
                                <div class="flex items-center justify-between px-4 py-2.5 text-xs border-1 shadow-sm font-semibold text-text-muted uppercase tracking-wide border-border-subtle bg-surface-sunken rounded-r-lg">
                                    <span>{{ roomData.room ? roomData.room.name : $t('No room') }}</span>
                                    <ToolTipComponent
                                        v-if="roomData.room && (can('can plan shifts') || hasAdminRole()) && !multiEditMode"
                                        direction="left"
                                        :tooltip-text="$t('Add Shift based on templates')"
                                        icon="IconCopyPlus"
                                        icon-size="size-4"
                                        @click="openAddShiftsFromTemplates(dayData.day, roomData.room)"
                                        classes-button="border border-border-subtle inline-flex items-center justify-center cursor-pointer rounded-md size-6 text-sm font-medium bg-white hover:bg-surface-sunken transition duration-200 ease-in-out mr-2"
                                    />
                                </div>
                                <template v-for="(section, sIdx) in renderShiftSections(roomData, dayData.day)" :key="sIdx">
                                    <div
                                        v-if="section.type === 'group_bar'"
                                        class="bg-surface-sunken border-l-4 border-border px-3 py-1 text-xs font-semibold flex items-center justify-between"
                                    >
                                        <span>{{ section.name }}</span>
                                        <ToolTipComponent
                                            v-if="(can('can plan shifts') || hasAdminRole()) && !multiEditMode"
                                            direction="left"
                                            :tooltip-text="$t('Add Shift')"
                                            icon="IconCirclePlus"
                                            icon-size="size-4"
                                            @click="openAddShiftForRoomAndDay(dayData.day, roomData.room?.id ?? null, section.shiftGroupId)"
                                            classes-button="border border-border-subtle inline-flex items-center justify-center cursor-pointer rounded-md size-6 text-sm font-medium bg-white hover:bg-surface-sunken transition duration-200 ease-in-out"
                                        />
                                    </div>
                                    <template v-else-if="section.type === 'shift'">
                                        <div
                                            v-if="!hideShiftRow"
                                            class="flex items-center gap-3 border-b border-border-subtle py-1.5 px-2 border-l-4"
                                            :style="{ backgroundColor: hexToRgba(section.shift.craft?.color, 0.12), borderLeftColor: section.shift.craft?.color || '#d1d5db' }"
                                        >
                                            <div v-if="multiEditMode" class="shrink-0">
                                                <input
                                                    type="checkbox"
                                                    :checked="selectedShiftIds.includes(section.shift.id)"
                                                    @change="toggleShiftSelection(section.shift.id)"
                                                    class="input-checklist"
                                                />
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <div class="flex items-center gap-x-2">
                                                    <div class="flex items-center gap-x-1.5 text-sm">
                                                        <ToolTipComponent v-if="section.shift.is_committed" icon="IconLock" icon-size="h-3 w-3 text-black" :stroke="2" :tooltip-text="$t('Committed')" direction="top" black-icon />
                                                        <ToolTipComponent v-if="section.shift.in_workflow && !section.shift.is_committed" icon="IconGitPullRequest" icon-size="h-3 w-3 text-black" :stroke="2" :tooltip-text="$t('Requested')" direction="top" black-icon />
                                                        <span v-if="getShiftGroup(section.shift) && listViewSettings.show_shift_group_tag" class="text-[10px] text-text-subtle">({{ getShiftGroup(section.shift).name }})</span>
                                                        <span class="font-medium" :style="{ color: section.shift.craft?.color }">{{ section.shift.craft?.abbreviation }}</span>
                                                        <span>{{ section.shift.start }} - {{ section.shift.end }}</span>
                                                    </div>
                                                    <div class="flex items-center text-xs text-text-subtle">
                                                        ({{ getUsedWorkerCount(section.shift) }}/{{ getMaxWorkerCount(section.shift) }})
                                                        <svg v-if="getUnavailableWorkers(section.shift).length"
                                                             class="h-3.5 w-3.5 ml-1 shrink-0"
                                                             :class="section.shift.is_committed ? 'text-danger' : 'text-warning'"
                                                             fill="currentColor" viewBox="0 0 20 20">
                                                            <title>{{ getUnavailableTooltip(section.shift) }}</title>
                                                            <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                                                        </svg>
                                                        <span v-else class="inline-block w-2 h-2 rounded-full ml-1"
                                                              :class="{
                                                                'bg-danger': getUsedWorkerCount(section.shift) === 0 && getMaxWorkerCount(section.shift) !== 0,
                                                                'bg-warning': getUsedWorkerCount(section.shift) > 0 && getUsedWorkerCount(section.shift) < getMaxWorkerCount(section.shift),
                                                                'bg-success': getUsedWorkerCount(section.shift) >= getMaxWorkerCount(section.shift)
                                                              }">
                                                        </span>
                                                    </div>
                                                    <div class="flex flex-row flex-wrap gap-x-2 text-[11px] text-text-subtle">
                                                        <div
                                                            v-for="row in getQualificationRows(section.shift)"
                                                            :key="row.shift_qualification_id"
                                                            class="flex items-center"
                                                        >
                                                            {{ row.workerCount }}/{{ row.maxWorkerCount }}
                                                            <PropertyIcon
                                                                stroke-width="1"
                                                                class="text-black size-3 ml-0.5"
                                                                :name="getShiftQualificationIcon(row.shift_qualification_id)"
                                                            />
                                                        </div>
                                                    </div>
                                                </div>
                                                <div v-if="listViewSettings.shift_notes && section.shift.description" class="text-xs text-text-subtle mt-0.5 pl-0.5">
                                                    {{ section.shift.description }}
                                                </div>
                                            </div>
                                            <div v-if="getProject(section.shift)" class="shrink-0">
                                                <Link
                                                    :href="getProjectShiftTabUrl(section.shift)"
                                                    class="inline-flex items-center rounded-full border border-border bg-white px-3 py-0.5 text-xs font-medium text-black underline hover:bg-surface-sunken transition"
                                                >
                                                    {{ getProject(section.shift).name }}
                                                </Link>
                                            </div>
                                            <div class="shrink-0">
                                                <BaseMenu white-menu-background>
                                                    <BaseMenuItem icon="IconEdit" :title="$t('Edit shift')" white-menu-background @click="openEditShift(section.shift)" />
                                                    <BaseMenuItem icon="IconCalendarEvent" :title="$t('Show in shift plan')" white-menu-background @click="navigateToShiftPlan(section.shift, dayData.day)" />
                                                </BaseMenu>
                                            </div>
                                        </div>
                                        <div v-if="listViewSettings.detailed_shift_overview" :class="hideShiftRow ? 'mb-1' : 'ml-2 mb-1'">
                                            <SingleShiftInDailyShiftView
                                                :shift="normalizeShift(section.shift)"
                                                :shift-qualifications="shiftQualifications"
                                                :crafts="crafts"
                                                :first_project_calendar_tab_id="firstProjectShiftTabId"
                                                :has-collision="false"
                                                :prepend-craft-abbreviation="hideShiftRow"
                                                details-only
                                            />
                                        </div>
                                    </template>
                                </template>
                            </template>

                            <!-- ============ Mode A: default layout (no toggles) ============ -->
                            <template v-else>
                                <div class="flex items-center justify-between px-4 py-2.5 text-xs border-1 shadow-sm font-semibold text-text-muted uppercase tracking-wide border-border-subtle bg-surface-sunken rounded-r-lg">
                                    <span>{{ roomData.room ? roomData.room.name : $t('No room') }}</span>
                                    <div v-if="(can('can plan shifts') || hasAdminRole()) && !multiEditMode" class="flex items-center gap-x-1 mr-2">
                                        <ToolTipComponent
                                            v-if="roomData.room"
                                            direction="left"
                                            :tooltip-text="$t('Add Shift based on templates')"
                                            icon="IconCopyPlus"
                                            icon-size="size-4"
                                            @click="openAddShiftsFromTemplates(dayData.day, roomData.room)"
                                            classes-button="border border-border-subtle inline-flex items-center justify-center cursor-pointer rounded-md size-6 text-sm font-medium bg-white hover:bg-surface-sunken transition duration-200 ease-in-out"
                                        />
                                        <ToolTipComponent
                                            direction="left"
                                            :tooltip-text="$t('Add Shift')"
                                            icon="IconCirclePlus"
                                            icon-size="size-4"
                                            @click="openAddShiftForRoomAndDay(dayData.day, roomData.room?.id ?? null)"
                                            classes-button="border border-border-subtle inline-flex items-center justify-center cursor-pointer rounded-md size-6 text-sm font-medium bg-white hover:bg-surface-sunken transition duration-200 ease-in-out"
                                        />
                                    </div>
                                </div>
                                <template v-for="shift in roomData.shifts" :key="shift.id">
                                    <div v-if="!hideShiftRow"
                                         class="flex items-center gap-3 border-b border-border-subtle py-1.5 px-2 border-l-4"
                                         :style="{ backgroundColor: hexToRgba(shift.craft?.color, 0.12), borderLeftColor: shift.craft?.color || '#d1d5db' }">
                                        <div v-if="multiEditMode" class="shrink-0">
                                            <input
                                                type="checkbox"
                                                :checked="selectedShiftIds.includes(shift.id)"
                                                @change="toggleShiftSelection(shift.id)"
                                                class="input-checklist"
                                            />
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center gap-x-2">
                                                <div class="flex items-center gap-x-1.5 text-sm">
                                                    <ToolTipComponent v-if="shift.is_committed" icon="IconLock" icon-size="h-3 w-3 text-black" :stroke="2" :tooltip-text="$t('Committed')" direction="top" black-icon />
                                                    <ToolTipComponent v-if="shift.in_workflow && !shift.is_committed" icon="IconGitPullRequest" icon-size="h-3 w-3 text-black" :stroke="2" :tooltip-text="$t('Requested')" direction="top" black-icon />
                                                    <span v-if="getShiftGroup(shift) && listViewSettings.show_shift_group_tag" class="text-[10px] text-text-subtle">({{ getShiftGroup(shift).name }})</span>
                                                    <span class="font-medium" :style="{ color: shift.craft?.color }">{{ shift.craft?.abbreviation }}</span>
                                                    <span>{{ shift.start }} - {{ shift.end }}</span>
                                                </div>
                                                <div class="flex items-center text-xs text-text-subtle">
                                                    ({{ getUsedWorkerCount(shift) }}/{{ getMaxWorkerCount(shift) }})
                                                    <svg v-if="getUnavailableWorkers(shift).length"
                                                         class="h-3.5 w-3.5 ml-1 shrink-0"
                                                         :class="shift.is_committed ? 'text-danger' : 'text-warning'"
                                                         fill="currentColor" viewBox="0 0 20 20">
                                                        <title>{{ getUnavailableTooltip(shift) }}</title>
                                                        <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                                                    </svg>
                                                    <span v-else class="inline-block w-2 h-2 rounded-full ml-1"
                                                          :class="{
                                                            'bg-danger': getUsedWorkerCount(shift) === 0 && getMaxWorkerCount(shift) !== 0,
                                                            'bg-warning': getUsedWorkerCount(shift) > 0 && getUsedWorkerCount(shift) < getMaxWorkerCount(shift),
                                                            'bg-success': getUsedWorkerCount(shift) >= getMaxWorkerCount(shift)
                                                          }">
                                                    </span>
                                                </div>
                                                <div class="flex flex-row flex-wrap gap-x-2 text-[11px] text-text-subtle">
                                                    <div
                                                        v-for="row in getQualificationRows(shift)"
                                                        :key="row.shift_qualification_id"
                                                        class="flex items-center"
                                                    >
                                                        {{ row.workerCount }}/{{ row.maxWorkerCount }}
                                                        <PropertyIcon
                                                            stroke-width="1"
                                                            class="text-black size-3 ml-0.5"
                                                            :name="getShiftQualificationIcon(row.shift_qualification_id)"
                                                        />
                                                    </div>
                                                </div>
                                            </div>
                                            <div v-if="listViewSettings.shift_notes && shift.description" class="text-xs text-text-subtle mt-0.5 pl-0.5">
                                                {{ shift.description }}
                                            </div>
                                        </div>
                                        <div v-if="getProject(shift)" class="shrink-0">
                                            <Link
                                                :href="getProjectShiftTabUrl(shift)"
                                                class="inline-flex items-center rounded-full border border-border bg-white px-3 py-0.5 text-xs font-medium text-black underline hover:bg-surface-sunken transition"
                                            >
                                                {{ getProject(shift).name }}
                                            </Link>
                                        </div>
                                        <div class="shrink-0">
                                            <BaseMenu white-menu-background>
                                                <BaseMenuItem icon="IconEdit" :title="$t('Edit shift')" white-menu-background @click="openEditShift(shift)" />
                                                <BaseMenuItem icon="IconCalendarEvent" :title="$t('Show in shift plan')" white-menu-background @click="navigateToShiftPlan(shift, dayData.day)" />
                                            </BaseMenu>
                                        </div>
                                    </div>
                                    <div v-if="listViewSettings.detailed_shift_overview" :class="hideShiftRow ? 'mb-1' : 'ml-2 mb-1'">
                                        <SingleShiftInDailyShiftView
                                            :shift="normalizeShift(shift)"
                                            :shift-qualifications="shiftQualifications"
                                            :crafts="crafts"
                                            :first_project_calendar_tab_id="firstProjectShiftTabId"
                                            :has-collision="false"
                                            :prepend-craft-abbreviation="hideShiftRow"
                                            details-only
                                        />
                                    </div>
                                </template>
                            </template>
                        </div>
                        </template>
                        <div v-else style="min-height: 100px" />
                    </div>
                    <!-- Weitere Tage werden blockweise nachgeladen (erste Woche kommt mit der Seite) -->
                    <div v-if="loadingMoreDays" class="flex items-center justify-center gap-2 py-6 text-text-subtle text-sm">
                        <span class="inline-block h-3 w-3 rounded-full border-2 border-border-strong border-t-transparent animate-spin"></span>
                        {{ $t('Loading...') }}
                    </div>
                    <div v-else-if="dayChunkFailed" class="flex items-center justify-center gap-3 py-6 text-text-subtle text-sm">
                        {{ $t('The data could not be loaded.') }}
                        <button type="button" class="underline text-text" @click="reloadGroupedShifts()">{{ $t('Try again') }}</button>
                    </div>
                </template>

                <div v-else class="flex flex-col items-center justify-center gap-2 py-20 text-text-subtle text-sm">
                    <p>{{ $t('No shifts found for the selected time range.') }}</p>
                    <p v-for="reason in emptyReasons" :key="reason" class="text-xs">{{ $t(reason) }}</p>
                </div>
            </div>
        </div>

        <!-- Add/Edit Shift Modal -->
        <AddShiftModal
            v-if="showAddShiftModal"
            :crafts="crafts"
            :event="null"
            :shift="shiftToEdit"
            :current-user-crafts="currentUserCrafts"
            :buffer="null"
            :shift-qualifications="shiftQualifications"
            :shift-groups="shiftGroups"
            :global-qualifications="globalQualifications"
            @closed="closeAddShiftModal"
            :shift-time-presets="shiftTimePresets"
            :rooms="rooms"
            :room="roomForShiftAdd"
            :day="dayForShiftAdd"
            :default-shift-group-id="shiftGroupForShiftAdd"
            :shift-plan-modal="true"
            :edit="shiftToEdit !== null"
        />

        <!-- Schichtvorlagen anwenden -->
        <AddShiftsByPresetsAndGroupsModal
            v-if="showAddShiftsFromTemplatesModal"
            :single-shift-presets="singleShiftPresets ?? []"
            :preset-groups="shiftGroupPresets ?? []"
            :day="dayForTemplates"
            :room="roomForTemplates"
            @close="closeAddShiftsFromTemplatesModal"
            @added="onShiftsFromTemplatesAdded"
        />

        <!-- Add Event Modal -->
        <EventComponent
            v-if="showAddEventModal"
            @closed="closeAddEventModal"
            :show-hints="$page.props?.can?.show_hints"
            :event-types="eventTypes"
            :rooms="rooms"
            :event="null"
            :wanted-room-id="roomForEventAdd"
            :wanted-date="dayForEventAdd"
            :is-admin="hasAdminRole()"
            :room-collisions="{}"
            :first_project_calendar_tab_id="firstProjectShiftTabId"
            :event-statuses="eventStatuses || []"
        />

        <!-- History Modal -->
        <ShiftHistoryModal
            v-if="showHistoryModal"
            :crafts="crafts"
            :initialStartDate="dateValue[0]"
            :initialEndDate="dateValue[1]"
            @close="showHistoryModal = false"
        />

        <!-- Delete confirmation -->
        <ConfirmDeleteModal
            v-if="showDeleteConfirm"
            @closed="showDeleteConfirm = false"
            @delete="deleteSelectedShifts"
            :title="$t('Delete shifts')"
            :description="$t('Are you sure you want to delete the selected shifts?')"
            :button="$t('Delete')"
        />

        <NotificationToast
            v-model:show="bulkActionErrorVisible"
            :title="bulkActionError"
            type="error"
        />
    </ShiftHeader>
</template>

<script setup>
import {ref, shallowRef, computed, watch, onMounted, onBeforeUnmount, onUnmounted, nextTick, defineAsyncComponent, provide} from 'vue';
import { parseYmd, toYmd } from '@/Helper/IsoWeek.js';
import {Link, router, usePage} from '@inertiajs/vue3';
import NotificationToast from '@/Artwork/Feedback/NotificationToast.vue';
import {useI18n} from 'vue-i18n';
import {usePermission} from '@/Composeables/Permission.js';
import axios from 'axios';
import {shiftListEmptyReasons} from '@/Layouts/Components/ShiftPlanComponents/shiftPlanEmptyState.js';
import {createdShiftDays} from '@/Helper/shiftPlanReloads.js';
import {mergeShiftUpdate} from '@/Helper/listViewShiftUpdate.js';
import {chunkRanges, chunksOwningDays, chunksToLoadNow, mergeDayChunk, ownedRange, prioritizeChunks, rangesNearVisibleDays} from '@/Helper/listViewChunks.js';
import ShiftHeader from '@/Pages/Shifts/ShiftHeader.vue';
import ShiftPlanListViewFunctionBar from '@/Layouts/Components/ShiftPlanComponents/ShiftPlanListViewFunctionBar.vue';
import BaseMenu from '@/Components/Menu/BaseMenu.vue';
import BaseMenuItem from '@/Components/Menu/BaseMenuItem.vue';
import SwitchIconTooltip from '@/Artwork/Toggles/SwitchIconTooltip.vue';
import ShiftPlanViewSwitch from '@/Layouts/Components/ShiftPlanComponents/ShiftPlanViewSwitch.vue';
import ToolTipComponent from '@/Components/ToolTips/ToolTipComponent.vue';
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue';
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue';
import HolidayToolTip from '@/Components/ToolTips/HolidayToolTip.vue';
import {provideShiftPlanLookups} from '@/Composeables/useShiftPlanLookups.js';

const AddShiftModal = defineAsyncComponent({
    loader: () => import('@/Pages/Projects/Components/AddShiftModal.vue'),
    delay: 200,
    timeout: 5000,
});

const EventComponent = defineAsyncComponent({
    loader: () => import('@/Layouts/Components/EventComponent.vue'),
    delay: 200,
    timeout: 5000,
});

const SingleShiftInDailyShiftView = defineAsyncComponent({
    loader: () => import('@/Pages/Shifts/DailyViewComponents/SingleShiftInDailyShiftView.vue'),
    delay: 200,
});

const AddShiftsByPresetsAndGroupsModal = defineAsyncComponent({
    loader: () => import('@/Pages/Shifts/Components/AddShiftsByPresetsAndGroupsModal.vue'),
    delay: 200,
    timeout: 5000,
});

const ShiftHistoryModal = defineAsyncComponent({
    loader: () => import('@/Pages/Shifts/Components/ShiftHistoryModal.vue'),
    delay: 200,
    timeout: 3000,
});

const {t: $t, locale} = useI18n();
const {can, hasAdminRole} = usePermission(usePage().props);

const props = defineProps({
    groupedShifts: Array,
    // Zeitraum + bereits geladener erster Block: {start, end, loadedUntil, chunkDays}
    groupedShiftsChunk: Object,
    dateValue: Array,
    listViewSettings: Object,
    user_filters: Object,
    crafts: Array,
    eventTypes: Array,
    eventStatuses: Array,
    filterOptions: Object,
    personalFilters: Array,
    shiftQualifications: Array,
    firstProjectShiftTabId: [String, Number],
    filterType: String,
    calendarWarningText: String,
    rooms: [Array, Object],
    shiftTimePresets: Array,
    singleShiftPresets: [Array, Object],
    shiftGroupPresets: [Array, Object],
    shiftGroups: [Array, Object],
    globalQualifications: [Array, Object],
    currentUserCrafts: Array,
});

// Lookups für die Kind-Komponenten (SingleEntityInShift/SingleShiftInDailyShiftView):
// craftsById liefert u.a. craft_shift_planer für die Planer-Erkennung,
// shiftGroupsById die Gruppennamen — ohne Provider laufen die Kinder im No-op-Fallback.
const {setLookups} = provideShiftPlanLookups();
const buildLookups = () => {
    const craftsById = {};
    (Array.isArray(props.crafts) ? props.crafts : Object.values(props.crafts || {}))
        .forEach((c) => { craftsById[c.id] = c; });
    const shiftGroupsById = {};
    (Array.isArray(props.shiftGroups) ? props.shiftGroups : Object.values(props.shiftGroups || {}))
        .forEach((g) => { shiftGroupsById[g.id] = g; });
    setLookups({craftsById, shiftGroupsById});
};
buildLookups();
watch(() => [props.crafts, props.shiftGroups], buildLookups);

// --- L3: Local reactive copy of groupedShifts + WebSocket listeners ---
const localGroupedShifts = shallowRef(props.groupedShifts || []);

// --- Blockweises Laden: die Seite bringt die erste Woche, der Rest kommt über shifts.plan.list-view.days ---
const loadingMoreDays = ref(false);
const dayChunkFailed = ref(false);
// Zeitraum + Einstellungen, für die die geladenen Tage gelten — ändern sie sich, wird neu aufgebaut
const chunkPeriodKey = () => JSON.stringify([
    props.groupedShiftsChunk?.start,
    props.groupedShiftsChunk?.end,
    props.user_filters,
    props.listViewSettings,
]);
let loadedPeriodKey = chunkPeriodKey();

// Blöcke (Schlüssel = Starttag), die noch nie geladen wurden bzw. nach einer Aktion/einem fremden Broadcast
// veraltet sind. Noch nie geladene kommen im Hintergrund nach, veraltete erst, wenn sie in Sicht kommen.
const unloadedChunkStarts = new Set();
const staleChunkStarts = new Set();
let chunkQueue = [];
let chunkQueueGeneration = 0;
let chunkInFlight = null;
let chunkWorkerGeneration = null;

const periodRanges = () => {
    const period = props.groupedShiftsChunk;
    return period?.start ? chunkRanges(period.start, period.end, period.chunkDays) : [];
};
const chunkView = (affectedDays = []) => ({
    periodStart: props.groupedShiftsChunk?.start,
    periodEnd: props.groupedShiftsChunk?.end,
    visibleDays: visibleDays.value,
    renderedDays: localGroupedShifts.value.map((dayData) => dayData.day),
    affectedDays,
});

function applyDayChunk(chunk, days) {
    const period = props.groupedShiftsChunk;
    localGroupedShifts.value = mergeDayChunk(localGroupedShifts.value, days, ownedRange(chunk, period.start, period.end));
    shiftsVersion.value++;
    subscribeMissingRooms();
}

/**
 * Blöcke zum Laden einreihen. restart verwirft die Warteschlange und macht laufende Antworten ungültig (sie
 * können älter als die auslösende Aktion sein); front stellt die Blöcke vor die Hintergrund-Ladevorgänge.
 */
function queueDayChunks(ranges, { restart = false, front = false } = {}) {
    if (restart) {
        chunkQueue = [];
        chunkQueueGeneration++;
        chunkInFlight = null;
    }
    const queued = new Set(chunkQueue.map((range) => range.start));
    if (chunkInFlight) queued.add(chunkInFlight.start);
    const additional = ranges.filter((range) => !queued.has(range.start));
    chunkQueue = front ? [...additional, ...chunkQueue] : [...chunkQueue, ...additional];
    dayChunkFailed.value = false;
    runChunkQueue();
}

/**
 * Warteschlange nacheinander abarbeiten. Je Generation läuft ein eigener Durchlauf: nach einem Neustart wartet
 * der neue nicht auf die Antwort des alten, der alte verwirft sie. Bricht ab, wenn der Server einen anderen
 * Zeitraum meldet (z. B. in einem anderen Tab geändert).
 */
async function runChunkQueue() {
    if (chunkWorkerGeneration === chunkQueueGeneration) return;
    const generation = chunkQueueGeneration;
    chunkWorkerGeneration = generation;
    const isCurrent = () => generation === chunkQueueGeneration;
    try {
        while (chunkQueue.length && isCurrent()) {
            loadingMoreDays.value = true;
            const range = chunkQueue.shift();
            chunkInFlight = range;
            let data;
            try {
                ({ data } = await axios.get(route('shifts.plan.list-view.days'), {
                    params: { chunk_start: range.start, chunk_end: range.end },
                }));
            } catch (error) {
                if (isCurrent()) {
                    dayChunkFailed.value = true;
                    chunkQueue = [];
                }
                break;
            }
            // Neu eingeplant (Aktion, Broadcast, Zeitraumwechsel): der Block ist dort erneut eingereiht bzw. veraltet
            if (!isCurrent()) break;
            chunkInFlight = null;
            const period = props.groupedShiftsChunk;
            if (data.start !== period?.start || data.end !== period?.end) {
                chunkQueue = [];
                router.reload({ preserveScroll: true });
                break;
            }
            applyDayChunk({ start: data.chunkStart, end: data.chunkEnd }, data.groupedShifts || []);
            unloadedChunkStarts.delete(range.start);
            staleChunkStarts.delete(range.start);
        }
    } finally {
        if (isCurrent()) {
            chunkInFlight = null;
            chunkWorkerGeneration = null;
            loadingMoreDays.value = false;
        }
    }
}

/** Neuer Zeitraum: alle Blöcke nach dem mit der Seite gelieferten ersten im Hintergrund laden */
function loadRemainingDays() {
    const period = props.groupedShiftsChunk;
    unloadedChunkStarts.clear();
    staleChunkStarts.clear();
    const remaining = period?.loadedUntil ? periodRanges().filter((range) => range.start > period.loadedUntil) : [];
    remaining.forEach((range) => unloadedChunkStarts.add(range.start));
    queueDayChunks(remaining, { restart: true });
}

/**
 * Nach Aktionen und fremden Broadcasts: nur Blöcke am sichtbaren Bereich und mit betroffenen Tagen sofort
 * neu laden, die übrigen als veraltet markieren — sie laden beim Hineinscrollen nach (loadStaleChunksInView).
 * Jeder Block ersetzt nur seine Tage, sodass die Vereinigung aller Blöcke dem Server-Ergebnis entspricht.
 *
 * @param {Iterable<string>} affectedDays Tage ('YYYY-MM-DD'), deren Blöcke auch außerhalb der Sicht sofort laden
 * @param {{firstBlockFresh?: boolean}} options firstBlockFresh: der erste Block kam gerade frisch mit der Seite
 */
function refreshDayChunks(affectedDays = [], { firstBlockFresh = false } = {}) {
    const period = props.groupedShiftsChunk;
    if (firstBlockFresh) staleChunkStarts.delete(period.start);
    const ranges = periodRanges().filter((range) => !firstBlockFresh || range.start > period.loadedUntil);
    const loaded = ranges.filter((range) => !unloadedChunkStarts.has(range.start));
    loaded.forEach((range) => staleChunkStarts.add(range.start));
    queueDayChunks([
        ...chunksToLoadNow(loaded, chunkView(affectedDays)),
        ...ranges.filter((range) => unloadedChunkStarts.has(range.start)),
    ], { restart: true });
}

function reloadGroupedShifts(affectedDays = []) {
    if (!props.groupedShiftsChunk?.start) {
        router.reload({ only: ['groupedShifts', 'groupedShiftsChunk'], preserveScroll: true });
        return;
    }
    refreshDayChunks(affectedDays);
}

/** Veraltete Blöcke laden, sobald sie (bzw. ihre gerenderten Nachbartage) in Sicht kommen */
function loadStaleChunksInView() {
    if (!staleChunkStarts.size) return;
    const stale = periodRanges().filter((range) => staleChunkStarts.has(range.start));
    const due = rangesNearVisibleDays(stale, chunkView());
    if (due.length) queueDayChunks(prioritizeChunks(due, visibleDays.value), { front: true });
}

/** Blöcke mit diesen Tagen als veraltet markieren (Broadcast zu einer hier nicht gezeigten Schicht) */
function markDaysStale(days) {
    const period = props.groupedShiftsChunk;
    if (!period?.start) return;
    chunksOwningDays(periodRanges(), days, period.start, period.end)
        .filter((range) => !unloadedChunkStarts.has(range.start))
        .forEach((range) => staleChunkStarts.add(range.start));
    loadStaleChunksInView();
}

// Inertia-Reload (Zeitraum/Filter geändert oder Redirect nach einer Aktion): erster Block kommt neu mit
watch(() => props.groupedShifts, (newVal) => {
    const periodKey = chunkPeriodKey();
    if (periodKey !== loadedPeriodKey) {
        loadedPeriodKey = periodKey;
        localGroupedShifts.value = newVal || [];
        shiftsVersion.value++;
        // Neu hinzugekommene Räume (Raumwechsel, Filter) ebenfalls abonnieren
        setupListeners();
        loadRemainingDays();
        return;
    }
    // Gleicher Zeitraum: ersten Block übernehmen, übrige Blöcke wie nach einer Aktion auffrischen
    const period = props.groupedShiftsChunk;
    applyDayChunk({ start: period.start, end: period.loadedUntil }, newVal || []);
    refreshDayChunks([], { firstBlockFresh: true });
});

// --- L4: Version counter for cache invalidation ---
const shiftsVersion = ref(0);

// --- L3b: WebSocket listeners ---
const activeChannels = new Set();

function setupListeners() {
    cleanupListeners();
    const roomIds = new Set();
    for (const dayData of localGroupedShifts.value) {
        for (const roomData of dayData.rooms || []) {
            if (roomData.room_id) roomIds.add(roomData.room_id);
        }
    }
    for (const roomId of roomIds) {
        const shiftChannel = `shift-plan.room.${roomId}`;
        const destroyChannel = `destroy.events.room.${roomId}`;
        activeChannels.add(shiftChannel);
        activeChannels.add(destroyChannel);
        window.Echo.private(shiftChannel)
            .listen('.shift-created', (data) => updateShiftLocally(data))
            .listen('.shift-assign-entity', (data) => updateShiftLocally(data))
            .listen('.shift-remove-entity', (data) => updateShiftLocally(data))
            .listen('.shift-updated', (data) => updateShiftLocally(data))
            .listen('.shift-updated.in.event', (data) => updateShiftLocally(data));
        window.Echo.private(destroyChannel)
            .listen('.shift-destroyed.in.event', (data) => removeShiftLocally(data));
    }
}

// Räume aus nachgeladenen Blöcken zusätzlich abonnieren (ohne bestehende Abos neu aufzubauen)
function subscribeMissingRooms() {
    for (const dayData of localGroupedShifts.value) {
        for (const roomData of dayData.rooms || []) {
            const roomId = roomData.room_id;
            if (!roomId || activeChannels.has(`shift-plan.room.${roomId}`)) continue;
            const shiftChannel = `shift-plan.room.${roomId}`;
            const destroyChannel = `destroy.events.room.${roomId}`;
            activeChannels.add(shiftChannel);
            activeChannels.add(destroyChannel);
            window.Echo.private(shiftChannel)
                .listen('.shift-created', (data) => updateShiftLocally(data))
                .listen('.shift-assign-entity', (data) => updateShiftLocally(data))
                .listen('.shift-remove-entity', (data) => updateShiftLocally(data))
                .listen('.shift-updated', (data) => updateShiftLocally(data))
                .listen('.shift-updated.in.event', (data) => updateShiftLocally(data));
            window.Echo.private(destroyChannel)
                .listen('.shift-destroyed.in.event', (data) => removeShiftLocally(data));
        }
    }
}

function cleanupListeners() {
    for (const ch of activeChannels) window.Echo.leave(ch);
    activeChannels.clear();
}

function shiftMovedToAnotherGroup(existing, shiftData, targetRoomId) {
    const existingProjectId = existing.project_id ?? existing.project?.id ?? null;
    return (targetRoomId != null && Number(existing.room_id) !== Number(targetRoomId))
        || (shiftData.startDate && existing.start_date && shiftData.startDate !== String(existing.start_date).slice(0, 10))
        || ('projectId' in shiftData && (shiftData.projectId ?? null) !== existingProjectId)
        || (shiftData.shiftGroupId !== undefined && (shiftData.shiftGroupId ?? null) !== (existing.shift_group_id ?? null));
}

let groupedShiftsReloadTimer = null;
const pendingAffectedDays = new Set();
function scheduleGroupedShiftsReload(affectedDays = []) {
    affectedDays.filter(Boolean).forEach((day) => pendingAffectedDays.add(day));
    if (groupedShiftsReloadTimer) clearTimeout(groupedShiftsReloadTimer);
    groupedShiftsReloadTimer = setTimeout(() => {
        groupedShiftsReloadTimer = null;
        const days = [...pendingAffectedDays];
        pendingAffectedDays.clear();
        reloadGroupedShifts(days);
    }, 300);
}

function updateShiftLocally(data) {
    if (!data?.shift) return;
    const shiftData = data.shift;
    const targetRoomId = data.roomId ?? shiftData.roomId;

    for (const dayData of localGroupedShifts.value) {
        for (const roomData of dayData.rooms || []) {
            const idx = (roomData.shifts || []).findIndex(s => s.id === shiftData.id);
            if (idx !== -1) {
                const existing = roomData.shifts[idx];

                // Raum, Tag, Projekt oder Gruppe geändert: die Schicht gehört in eine andere Gruppierung —
                // Liste neu laden statt sie an der alten Stelle mit alten Daten stehen zu lassen
                if (shiftMovedToAnotherGroup(existing, shiftData, targetRoomId)) {
                    scheduleGroupedShiftsReload([
                        existing.start_date ? String(existing.start_date).slice(0, 10) : null,
                        shiftData.startDate,
                    ]);
                    return;
                }

                // Neues Objekt statt Ändern in place: Schichten aus nachgeladenen Blöcken sind nicht reaktiv,
                // die Schicht-Komponente sähe die neue Person sonst nicht (gleiche Prop-Referenz)
                roomData.shifts.splice(idx, 1, mergeShiftUpdate(existing, shiftData, props.crafts));

                localGroupedShifts.value = [...localGroupedShifts.value];
                shiftsVersion.value++;
                return;
            }
        }
    }

    // Shift not found — it might be newly created, add it to the correct day/room
    if (shiftData.startDate && targetRoomId) {
        const shiftDay = shiftData.startDate;
        for (const dayData of localGroupedShifts.value) {
            if (dayData.day === shiftDay) {
                for (const roomData of dayData.rooms || []) {
                    if (roomData.room_id === targetRoomId) {
                        roomData.shifts = roomData.shifts || [];
                        roomData.shifts.push({
                            id: shiftData.id,
                            start: shiftData.start,
                            end: shiftData.end,
                            start_date: shiftData.startDate,
                            end_date: shiftData.endDate,
                            break_minutes: shiftData.break_minutes,
                            description: shiftData.description,
                            craft_id: shiftData.craftId,
                            room_id: targetRoomId,
                            event_id: shiftData.eventId,
                            is_committed: shiftData.isCommitted ?? false,
                            shift_group_id: shiftData.shiftGroupId,
                            craft: shiftData.craft,
                            shift_group: shiftData.shift_group,
                            project_id: shiftData.projectId ?? null,
                            project: shiftData.projectId
                                ? { id: shiftData.projectId, name: shiftData.projectName ?? '' }
                                : null,
                            event: shiftData.event,
                            workers: shiftData.workers || [],
                            shifts_qualifications: shiftData.shifts_qualifications || [],
                            globalQualifications: shiftData.globalQualifications || [],
                        });
                        localGroupedShifts.value = [...localGroupedShifts.value];
                        shiftsVersion.value++;
                        return;
                    }
                }
            }
        }
    }

    // Tag/Raum hier (noch) nicht vorhanden, z. B. erste Schicht in einem Raum: Block des Tages neu laden
    if (shiftData.startDate) markDaysStale([shiftData.startDate]);
}

function removeShiftLocally(data) {
    if (!data?.shift) return;
    const shiftId = data.shift.id;

    for (const dayData of localGroupedShifts.value) {
        for (const roomData of dayData.rooms || []) {
            const idx = (roomData.shifts || []).findIndex(s => s.id === shiftId);
            if (idx !== -1) {
                roomData.shifts.splice(idx, 1);
                localGroupedShifts.value = [...localGroupedShifts.value];
                shiftsVersion.value++;
                return;
            }
        }
    }
}

/**
 * Speicher-Antwort einer Schicht sofort übernehmen (wie in der Tagesansicht): die Schicht-Komponenten
 * (Person entfernen, Funktion/Überbuchung, Löschen, Bearbeiten) laden nicht mehr neu und verlassen
 * sich sonst allein auf den WebSocket.
 */
function applySavedShift(savedShift) {
    if (!savedShift) return;
    if (savedShift.removed) {
        removeShiftLocally(savedShift);
        return;
    }
    const shifts = Array.isArray(savedShift.shifts) ? savedShift.shifts : [savedShift.shift];
    for (const shift of shifts.filter(Boolean)) {
        updateShiftLocally({shift, roomId: shift === savedShift.shift ? savedShift.roomId : undefined});
    }
}
provide('applySavedShift', applySavedShift);

/** Tage ('YYYY-MM-DD') der hier geladenen Schichten mit diesen IDs */
function daysOfLoadedShifts(shiftIds) {
    const ids = new Set(shiftIds);
    const days = new Set();
    for (const dayData of localGroupedShifts.value) {
        for (const roomData of dayData.rooms || []) {
            for (const shift of roomData.shifts || []) {
                if (ids.has(shift.id) && shift.start_date) days.add(String(shift.start_date).slice(0, 10));
            }
        }
    }
    return [...days];
}

// --- L2: Lazy rendering via IntersectionObserver ---
const visibleDays = ref(new Set());
let dayObserver = null;

function initDayObserver() {
    dayObserver = new IntersectionObserver((entries) => {
        let changed = false;
        for (const entry of entries) {
            const key = entry.target.__dayKey;
            if (!key) continue;
            if (entry.isIntersecting) {
                if (!visibleDays.value.has(key)) { visibleDays.value.add(key); changed = true; }
            } else {
                if (visibleDays.value.has(key)) { visibleDays.value.delete(key); changed = true; }
            }
        }
        if (changed) visibleDays.value = new Set(visibleDays.value);
    }, { rootMargin: '400px 0px' });
}

watch(visibleDays, loadStaleChunksInView);

const setDayRef = (dayKey, el) => {
    if (el && dayObserver) {
        el.__dayKey = dayKey;
        dayObserver.observe(el);
    }
};

// Sticky offset measurement
const functionBarRef = ref(null);
const multiEditBarRef = ref(null);
const functionBarHeight = ref(0);
let resizeObserver = null;

const dayHeaderStickyTop = computed(() => {
    let top = functionBarHeight.value;
    if (multiEditMode.value && multiEditBarRef.value) {
        top += multiEditBarRef.value.offsetHeight;
    }
    return top;
});

onMounted(() => {
    initDayObserver();
    setupListeners();
    loadRemainingDays();
    nextTick(() => {
        const el = functionBarRef.value?.$el || functionBarRef.value;
        if (el) {
            functionBarHeight.value = el.offsetHeight;
            resizeObserver = new ResizeObserver((entries) => {
                for (const entry of entries) {
                    functionBarHeight.value = entry.target.offsetHeight;
                }
            });
            resizeObserver.observe(el);
        }
    });
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
});

onUnmounted(() => {
    if (groupedShiftsReloadTimer) clearTimeout(groupedShiftsReloadTimer);
    // laufendes blockweises Laden verwerfen
    chunkQueue = [];
    chunkQueueGeneration++;
    cleanupListeners();
    dayObserver?.disconnect();
});

// Multi-edit state
const multiEditMode = ref(false);
const selectedShiftIds = ref([]);

// Shift add/edit state
const showAddShiftModal = ref(false);
const shiftToEdit = ref(null);
const roomForShiftAdd = ref(null);
const dayForShiftAdd = ref(null);
const shiftGroupForShiftAdd = ref(null);

// Event add state
const showAddEventModal = ref(false);
const roomForEventAdd = ref(null);
const dayForEventAdd = ref(null);

// History modal
const showHistoryModal = ref(false);

// Delete confirm
const showDeleteConfirm = ref(false);

// Display option toggles
const showAppointments = computed(() => !!props.listViewSettings?.show_appointments);
const groupByShiftGroups = computed(() => !!props.listViewSettings?.group_by_shift_groups);
const hideShiftRow = computed(() =>
    !!props.listViewSettings?.hide_shift_row && !!props.listViewSettings?.detailed_shift_overview
);

// Normalize shift data for downstream components
const normalizeShift = (shift) => shift;

const hasContent = computed(() => {
    return (localGroupedShifts.value && localGroupedShifts.value.length > 0)
        || loadingMoreDays.value
        || dayChunkFailed.value;
});

// Leere Liste: benennen, was vorhandene Schichten ausblenden kann (Einstellung "voll besetzte", Filter)
const FILTER_ID_KEYS = [
    'craft_ids', 'room_ids', 'event_type_ids', 'area_ids',
    'room_category_ids', 'room_attribute_ids', 'event_property_ids',
];
const emptyReasons = computed(() => shiftListEmptyReasons({
    filtersActive: FILTER_ID_KEYS.some((key) => (props.user_filters?.[key]?.length ?? 0) > 0),
    showFullyStaffedShifts: !!props.listViewSettings?.show_fully_staffed_shifts,
}));

const formatDayHeader = (dateString) => {
    const date = new Date(dateString);
    const options = {weekday: 'long', year: 'numeric', month: '2-digit', day: '2-digit'};
    return date.toLocaleDateString(locale.value, options);
};

const formatEventTime = (isoString) => {
    if (!isoString) return '';
    const date = new Date(isoString);
    if (isNaN(date.getTime())) return '';
    const hh = String(date.getHours()).padStart(2, '0');
    const mm = String(date.getMinutes()).padStart(2, '0');
    return `${hh}:${mm}`;
};

const getProject = (shift) => {
    return shift.project ?? shift.event?.project ?? null;
};

const getProjectShiftTabUrl = (shift) => {
    const project = getProject(shift);
    if (!project) return '#';
    return route('projects.tab', {project: project.id, projectTab: props.firstProjectShiftTabId});
};

// Craft color helper — same pattern as DailyRoomSplitTimeline
const hexToRgba = (hex, alpha = 0.12) => {
    if (!hex) return 'transparent';
    try {
        hex = hex.replace(/^#/, '');
        if (hex.length === 3) {
            hex = hex.split('').map(c => c + c).join('');
        }
        const r = parseInt(hex.substring(0, 2), 16);
        const g = parseInt(hex.substring(2, 4), 16);
        const b = parseInt(hex.substring(4, 6), 16);
        return `rgba(${r}, ${g}, ${b}, ${alpha})`;
    } catch {
        return 'transparent';
    }
};

// Per-shift display data is pre-computed once and cached by shift.id, so
// templates don't recompute worker counts / qualification rows / colors on
// every render pass — important when many shifts are visible.
const shiftDisplayCache = computed(() => {
    shiftsVersion.value; // dependency tracking for reactive invalidation
    const cache = new Map();
    if (!localGroupedShifts.value) return cache;

    for (const dayData of localGroupedShifts.value) {
        for (const roomData of dayData.rooms || []) {
            for (const shift of roomData.shifts || []) {
                const workers = shift.workers || [];
                let used = workers.length;
                // Eingeplant, aber am Schichttag nicht verfügbar (z.B. krank) —
                // Schicht zählt dann nicht mehr als voll besetzt
                const unavailable = workers.filter((w) => w?.is_unavailable);

                let max = 0;
                const rows = [];
                shift.shifts_qualifications?.forEach((sq) => {
                    max += sq.value ?? 0;
                    if (!sq.value || sq.value === 0) return;
                    let assigned = workers.filter(
                        (w) => w.pivot?.shift_qualification_id === sq.shift_qualification_id
                    ).length;
                    rows.push({
                        shift_qualification_id: sq.shift_qualification_id,
                        maxWorkerCount: sq.value,
                        workerCount: assigned,
                    });
                });

                const craftColor = shift.craft?.color;
                cache.set(shift.id, {
                    used,
                    max,
                    rows,
                    unavailable,
                    bgColor: hexToRgba(craftColor, 0.12),
                    borderColor: craftColor || '#d1d5db',
                    project: shift.project ?? shift.event?.project ?? null,
                });
            }
        }
    }
    return cache;
});

const getShiftDisplay = (shift) => shiftDisplayCache.value.get(shift.id) || {
    used: 0, max: 0, rows: [], unavailable: [], bgColor: 'transparent', borderColor: '#d1d5db', project: null,
};

// Backwards-compatible thin helpers (used in places we don't want to touch).
const getMaxWorkerCount = (shift) => getShiftDisplay(shift).max;
const getUsedWorkerCount = (shift) => getShiftDisplay(shift).used;
const getQualificationRows = (shift) => getShiftDisplay(shift).rows;
const getUnavailableWorkers = (shift) => getShiftDisplay(shift).unavailable ?? [];
const getUnavailableTooltip = (shift) => {
    const names = getUnavailableWorkers(shift).map((w) => w.name).filter(Boolean);
    const label = shift?.is_committed
        ? $t('Assigned but not available (committed shift)')
        : $t('Assigned but not available');
    return names.length ? `${label}: ${names.join(', ')}` : label;
};

// Shift-qualification icon lookup is hot in the template, so we build a Map once.
const shiftQualificationIconMap = computed(() => {
    const m = new Map();
    (props.shiftQualifications || []).forEach((q) => m.set(q.id, q.icon ?? null));
    return m;
});

const getShiftQualificationIcon = (id) => shiftQualificationIconMap.value.get(id) ?? null;

// Sections per (day,room) are pre-computed once per groupedShifts change.
// Templates read from the Map instead of calling renderShiftSections() inline,
// which would re-run on every render tick.
const sectionsByRoomKey = computed(() => {
    shiftsVersion.value; // dependency tracking for reactive invalidation
    const map = new Map();
    if (!localGroupedShifts.value) return map;

    for (const dayData of localGroupedShifts.value) {
        for (const roomData of dayData.rooms || []) {
            const shifts = roomData.shifts || [];
            const sections = [];

            if (groupByShiftGroups.value) {
                const groups = groupShiftsByShiftGroup(shifts);
                groups.forEach((g) => {
                    sections.push({ type: 'group_bar', name: g.name, shiftGroupId: g.id });
                    g.shifts.forEach((shift) => sections.push({ type: 'shift', shift }));
                });
                // Gruppen haben eigene „Schicht hinzufügen"-Buttons; Vorlagen gelten für den ganzen Raum
                sections.push({ type: 'add_button', showAddShift: groups.length === 0 });
            } else {
                shifts.forEach((shift) => sections.push({ type: 'shift', shift }));
                sections.push({ type: 'add_button', showAddShift: true });
            }

            map.set(`${dayData.day}|${roomData.room_id}`, sections);
        }
    }
    return map;
});

const renderShiftSections = (roomData, day) =>
    sectionsByRoomKey.value.get(`${day}|${roomData.room_id}`) || [];

// Resolve shift group across Laravel serialization forms (snake_cased relation `shift_group`,
// camelCased relation `shiftGroup`, or via column `shift_group_id`).
const getShiftGroup = (s) => s?.shift_group ?? s?.shiftGroup ?? null;
const getShiftGroupId = (s) => s?.shift_group_id ?? s?.shiftGroupId ?? getShiftGroup(s)?.id ?? null;

const groupShiftsByShiftGroup = (shifts) => {
    const map = new Map();
    shifts.forEach((s) => {
        const key = getShiftGroupId(s);
        if (!map.has(key)) {
            map.set(key, {
                id: key,
                name: getShiftGroup(s)?.name ?? $t('No shift group'),
                firstStart: s.start || '99:99',
                shifts: [],
            });
        }
        const g = map.get(key);
        g.shifts.push(s);
        if ((s.start || '99:99') < g.firstStart) g.firstStart = s.start;
    });
    return Array.from(map.values()).sort((a, b) => {
        if (a.id === null || a.id === undefined) return 1;
        if (b.id === null || b.id === undefined) return -1;
        return (a.firstStart || '').localeCompare(b.firstStart || '');
    });
};

// Navigation to shift plan (always weekly view) with highlight + scroll
const navigateToShiftPlan = async (shift, dayString) => {
    const shiftDate = parseYmd(dayString) ?? new Date(dayString);
    const dayOfWeek = shiftDate.getDay();
    const daysToMonday = dayOfWeek === 0 ? 6 : dayOfWeek - 1;
    const daysToSunday = dayOfWeek === 0 ? 0 : 7 - dayOfWeek;

    const monday = new Date(shiftDate);
    monday.setDate(shiftDate.getDate() - daysToMonday);
    const sunday = new Date(shiftDate);
    sunday.setDate(shiftDate.getDate() + daysToSunday);

    const userId = usePage().props.auth.user.id;

    // Ensure weekly (non-daily) view is active
    await axios.patch(route('user.update.daily_view', userId), { daily_view: false, context: 'shift_plan' });

    router.patch(route('update.user.shift.calendar.filter.dates', userId), {
        start_date: toYmd(monday),
        end_date: toYmd(sunday),
        isDailyView: false,
    }, {
        preserveState: false,
        preserveScroll: false,
        onSuccess: () => {
            router.visit(route('shifts.plan') + '?highlightShift=' + shift.id);
        }
    });
};

// Shift edit
const openEditShift = (shift) => {
    shiftToEdit.value = shift;
    shiftGroupForShiftAdd.value = null;
    showAddShiftModal.value = true;
};

// Add shift for room/day (optionally with shift group)
const openAddShiftForRoomAndDay = (day, roomId, shiftGroupId = null) => {
    shiftToEdit.value = null;
    roomForShiftAdd.value = roomId;
    dayForShiftAdd.value = day;
    shiftGroupForShiftAdd.value = shiftGroupId;
    showAddShiftModal.value = true;
};

// Schichtvorlagen anwenden (gleicher Dialog wie in der Wochenansicht)
const showAddShiftsFromTemplatesModal = ref(false);
const dayForTemplates = ref(null);
const roomForTemplates = ref(null);

const openAddShiftsFromTemplates = (day, room) => {
    if (!room?.id) return;
    dayForTemplates.value = {withoutFormat: day, fullDay: formatDayHeader(day)};
    roomForTemplates.value = {roomId: room.id, roomName: room.name};
    showAddShiftsFromTemplatesModal.value = true;
};

const closeAddShiftsFromTemplatesModal = () => {
    showAddShiftsFromTemplatesModal.value = false;
    dayForTemplates.value = null;
    roomForTemplates.value = null;
};

/** Angelegte Schichten (flash.shiftPlanUpdate): nur die betroffenen Tage und den sichtbaren Bereich nachladen */
const onShiftsFromTemplatesAdded = (savedShifts) => {
    if (!savedShifts?.shifts?.length) return;
    reloadGroupedShifts(createdShiftDays(savedShifts));
};

/**
 * @param success Speichern erfolgreich (Abbrechen lädt nichts nach)
 * @param savedShift Antwort des Speicherns: { shift, roomId } (Bearbeiten), { removed, shift } (Löschen)
 *                   oder { shifts } (Anlegen, flash.shiftPlanUpdate)
 */
const closeAddShiftModal = (success = false, savedShift = null) => {
    const editedShift = shiftToEdit.value;
    showAddShiftModal.value = false;
    shiftToEdit.value = null;
    roomForShiftAdd.value = null;
    dayForShiftAdd.value = null;
    shiftGroupForShiftAdd.value = null;
    if (!success) return;

    if (savedShift?.removed && savedShift.shift) {
        removeShiftLocally(savedShift);
        return;
    }
    if (savedShift?.shift) {
        updateShiftLocally(savedShift);
        // Gewerk gewechselt: Gewerksfilter/Sortierung kennt nur der Server — den Tag nachladen
        const craftId = savedShift.shift.craftId ?? null;
        if (editedShift && craftId !== null && craftId !== (editedShift.craft_id ?? editedShift.craft?.id ?? null)) {
            reloadGroupedShifts([savedShift.shift.startDate]);
        }
        return;
    }
    // Angelegt: nur die betroffenen Tage und den sichtbaren Bereich nachladen
    reloadGroupedShifts(createdShiftDays(savedShift));
};

// Add event for room/day
const openAddEventForRoomAndDay = (day, roomId) => {
    roomForEventAdd.value = roomId;
    dayForEventAdd.value = day;
    showAddEventModal.value = true;
};

const closeAddEventModal = () => {
    showAddEventModal.value = false;
    roomForEventAdd.value = null;
    dayForEventAdd.value = null;
    reloadGroupedShifts();
};

// Multi-edit
const onMultiEditToggle = () => {
    if (!multiEditMode.value) {
        selectedShiftIds.value = [];
    }
};

const toggleShiftSelection = (shiftId) => {
    const idx = selectedShiftIds.value.indexOf(shiftId);
    if (idx >= 0) {
        selectedShiftIds.value.splice(idx, 1);
    } else {
        selectedShiftIds.value.push(shiftId);
    }
};

// Fehler (z.B. fehlende Gewerksplanung) anzeigen statt still zu schlucken
const bulkActionError = ref('');
const bulkActionErrorVisible = ref(false);
const showBulkActionError = (error) => {
    bulkActionError.value = error?.response?.data?.message || 'The action could not be carried out.';
    bulkActionErrorVisible.value = true;
};

const deleteSelectedShifts = () => {
    const shiftIds = [...selectedShiftIds.value];
    axios.post(route('shifts.multi.delete'), {
        shift_ids: shiftIds,
    }, { skipErrorToast: true }).then(() => { // Fehler zeigt showBulkActionError
        selectedShiftIds.value = [];
        // Gelöschte Schichten lokal herausnehmen statt die Liste neu zu laden
        shiftIds.forEach((id) => removeShiftLocally({ shift: { id } }));
    }).catch(showBulkActionError).finally(() => {
        showDeleteConfirm.value = false;
    });
};

// In-Flight-Guard: Doppelklick auf "Duplizieren" erzeugte jede Schicht zweimal
const duplicateInFlight = ref(false);
const duplicateSelectedShifts = () => {
    if (duplicateInFlight.value) {
        return;
    }
    duplicateInFlight.value = true;
    const affectedDays = daysOfLoadedShifts(selectedShiftIds.value);
    axios.post(route('shifts.multi.duplicate'), {
        shift_ids: selectedShiftIds.value,
    }, { skipErrorToast: true }).then(() => { // Fehler zeigt showBulkActionError
        selectedShiftIds.value = [];
        // Kopien liegen am selben Tag wie das Original: nur diese Tage (und den sichtbaren Bereich) nachladen
        reloadGroupedShifts(affectedDays);
    }).catch(showBulkActionError).finally(() => {
        duplicateInFlight.value = false;
    });
};
</script>
