<template>
    <RoomSettingsHeader
        :title="$t('Rooms & areas')"
        :description="$t('Create areas and rooms and assign side rooms to individual rooms. Also define global properties for rooms.')"
    >
        <template #actions>
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="Add area" @click="openAddAreaModal()" />
        </template>
                        <SettingsGuideBanner
                            class="mb-6"
                            storage-key="settings-guide.rooms.areas"
                            title="How does this area work?"
                            :paragraphs="[
                                'Areas group your rooms in the calendar. Rooms inherit the color of their area unless they have their own color.',
                                'Room categories and room properties are global filter dimensions: they let you filter the room rows in the calendars.',
                            ]"
                        />
                        <h2 class="font-lexend font-semibold text-[clamp(18px,2.5vw,20px)]/[25px] text-text w-full">{{ $t('Room properties') }}</h2>
                        <div class="text-sm/5 font-bold text-text-subtle flex mt-4 w-full">
                            {{
                                $t('Define room categories and properties. These can then be filtered in the calendars.')
                            }}
                        </div>
                        <SettingsGuideBanner
                            variant="inline"
                            class="w-full mt-4"
                            storage-key="settings-guide.rooms.areas.properties"
                            title="Categories or properties?"
                            :paragraphs="[
                                'Categories describe what a room is (e.g. stage, rehearsal stage, storage). Properties describe what a room offers (e.g. air conditioning, accessible).',
                                'Both are used purely for filtering in the calendars and have no effect on permissions.',
                                'Deleting a category or property removes its assignments from all rooms.',
                            ]"
                        />
                        <div class="my-8 grid w-full grid-cols-1 items-start gap-4 md:grid-cols-2">
                            <SettingsCard
                                v-for="list in propertyLists"
                                :key="list.kind"
                                :title="$t(list.title)"
                                :count="list.items.length"
                            >
                                <template #actions>
                                    <BaseUIButton
                                        variant="secondary"
                                        size="sm"
                                        icon="IconCirclePlus"
                                        :label="list.addLabel"
                                        @click="openNameModal(list.kind)"
                                    />
                                </template>
                                <ul v-if="list.items.length > 0" class="divide-y divide-border-subtle border-y border-border-subtle">
                                    <SettingsRow
                                        v-for="item in list.items"
                                        :key="item.id"
                                        :name="item.name"
                                        :icon="list.icon"
                                        @open="openNameModal(list.kind, item)"
                                    >
                                        <template #meta>
                                            <span v-if="(list.usage[item.id] ?? 0) > 0">
                                                {{ $t('Assigned to {count} rooms', {count: list.usage[item.id]}, list.usage[item.id]) }}
                                            </span>
                                            <span v-else>{{ $t('Not assigned to any room yet') }}</span>
                                        </template>
                                        <template #actions>
                                            <SettingsRowAction icon="IconEdit" :label="$t('Rename')" :subject="item.name" @click="openNameModal(list.kind, item)" />
                                            <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="item.name" danger @click="askDelete(list.kind, item)" />
                                        </template>
                                    </SettingsRow>
                                </ul>
                                <SettingsListEmpty
                                    v-else
                                    :text="$t(list.emptyText)"
                                    :action-label="list.addLabel"
                                    @action="openNameModal(list.kind)"
                                />
                            </SettingsCard>
                        </div>

                        <div class="flex w-full justify-between">
                            <h2 class="font-lexend font-semibold text-[clamp(18px,2.5vw,20px)]/[25px] text-text">{{ $t('Areas ') }}</h2>
                        </div>
                        <div class="flex w-full justify-between mt-6">
                            <div class="flex flex-wrap items-center gap-3">
                                <BaseUIButton
                                    v-if="areas.length > 1"
                                    variant="secondary"
                                    hide-icon
                                    :label="allAreasAreOpen ? $t('Collapse all') : $t('Expand all')"
                                    :disabled="hasActiveRoomFilters"
                                    @click="toggleAllAreas"
                                />
                                <BaseUIButton
                                    v-if="areas.some((area) => area.rooms?.length)"
                                    variant="secondary"
                                    icon="IconFileSpreadsheet"
                                    :label="$t('Export')"
                                    :title="hasActiveRoomFilters ? $t('Exports the rooms currently shown.') : $t('Exports all rooms.')"
                                    @click="exportRooms(hasActiveRoomFilters ? visibleRoomIds : [])"
                                />
                            </div>
                            <div class="flex items-end gap-3">
                                <div class="w-64">
                                    <BaseInput
                                        id="roomSearch"
                                        v-model="roomSearch"
                                        :label="$t('Search rooms')"
                                        is-small
                                    />
                                </div>
                            <BaseFilter only-icon white-background :has-active-filters="hasActivePropertyFilters">
                                <div class="p-3 space-y-5">
                                    <div class="flex items-center justify-between">
                                        <span class="text-sm font-semibold text-text">{{ $t('Filter rooms') }}</span>
                                        <button type="button"
                                                v-if="hasActivePropertyFilters"
                                                class="text-xs text-accent-600 hover:text-accent-700"
                                                @click="resetRoomFilter">
                                            {{ $t('Reset filters') }}
                                        </button>
                                    </div>
                                    <RoomPropertyCheckboxGroup
                                        :label="$t('Room categories')"
                                        :items="room_categories"
                                        v-model="roomFilterCategoryIds"
                                        :empty-text="$t('No room categories created yet')"
                                        single-column
                                    />
                                    <RoomPropertyCheckboxGroup
                                        :label="$t('Room properties')"
                                        :items="room_attributes"
                                        v-model="roomFilterAttributeIds"
                                        :empty-text="$t('No room properties created yet')"
                                        single-column
                                    />
                                </div>
                            </BaseFilter>
                            </div>
                        </div>
                    <div class="flex w-full flex-wrap mt-8">
                        <!-- Modernisierte Liste: Bereiche & Räume -->
                        <div v-if="hasActiveRoomFilters && filteredAreas.length === 0"
                             class="w-full my-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-border-subtle bg-surface-sunken/40 p-4 text-sm text-text-subtle">
                            <span>{{ $t('No rooms found') }}</span>
                            <button type="button" class="text-accent-600 hover:text-accent-700" @click="resetRoomFilter">
                                {{ $t('Reset filters') }}
                            </button>
                        </div>
                        <div v-else-if="areas.length === 0"
                             class="w-full my-4 rounded-xl border border-dashed border-border-subtle bg-surface-sunken/40 p-4 text-sm text-text-subtle">
                            {{ $t('No areas yet. Create an area first, then add rooms to it.') }}
                        </div>
                        <div
                            v-for="area in filteredAreas"
                            :key="area.id"
                            class="group relative my-4 w-full rounded-2xl border border-border-subtle bg-white shadow-sm transition-shadow hover:shadow-md"
                        >
                            <div class="flex items-center justify-between gap-3 pl-5 pr-4 py-4">
                                <BaseUIButton
                                    variant="primary"
                                    hide-icon
                                    @click="changeAreaStatus(area)"
                                    :aria-expanded="isAreaOpen(area)"
                                    :aria-controls="`area-panel-${area.id}`"
                                >
                                    <PropertyIcon name="IconChevronUp"
                                        v-if="isAreaOpen(area)"
                                        class="h-5 w-5"
                                        stroke-width="1.5"
                                    />
                                    <PropertyIcon name="IconChevronDown"
                                        v-else
                                        class="h-5 w-5"
                                        stroke-width="1.5"
                                    />
                                    <span class="sr-only">
                                        {{ isAreaOpen(area) ? $t('Collapse') : $t('Expand') }}
                                    </span>
                                </BaseUIButton>

                                <div class="flex min-w-0 items-center gap-3">
                                    <SelectionCheckbox
                                        v-if="area.rooms?.length"
                                        :checked="areaSelectionState(area) === 'all'"
                                        :indeterminate="areaSelectionState(area) === 'some'"
                                        :label="$t('Select all rooms of this area')"
                                        @toggle="toggleAreaSelection(area)"
                                    />
                                    <span class="inline-block h-3.5 w-3.5 shrink-0 rounded-full border border-border"
                                          :style="{ backgroundColor: area.color ?? '#000000' }"
                                          :title="$t('Color')"></span>
                                    <span class="font-lexend font-semibold text-[clamp(18px,2.5vw,20px)]/[25px] text-text truncate">{{ area.name }}</span>

                                    <!-- Zähler-Chips (schöner) -->
                                    <div class="flex items-center gap-2">
                                        <!-- Rooms -->
                                        <span
                                            :title="$t('Rooms')"
                                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] leading-none font-medium border border-text-inverse/30
           bg-gradient-to-br from-text-inverse/10 to-transparent
           text-accent-700
           shadow-[inset_0_1px_0_rgba(255,255,255,0.45)]
           ring-1 ring-inset ring-white/40
           transition hover:ring-text-inverse/30"
                                            role="status"
                                            aria-live="polite"
                                        >
                                        <component :is="IconLayoutGrid" class="h-3.5 w-3.5 opacity-75"
                                                   stroke-width="1.75" aria-hidden="true"/>
                                        <span class="tabular-nums">
                                          {{ area.rooms?.filter(r => !r.temporary).length || 0 }}
                                        </span>
                                        <span class="opacity-80">{{ (area.rooms?.filter(r => !r.temporary).length || 0) === 1 ? $t('Room') : $t('Rooms') }}</span>
                                      </span>

                                        <!-- Temporary -->
                                        <span
                                            v-if="area.rooms?.some(r => r.temporary)"
                                            :title="$t('Temporary rooms')"
                                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] leading-none font-medium border border-warning-border/60
                                               bg-gradient-to-br from-warning-surface/90 to-warning-surface
                                               text-warning
                                               shadow-[inset_0_1px_0_rgba(255,255,255,0.6)]
                                               ring-1 ring-inset ring-white/50
                                               transition hover:ring-warning-border"
                                            role="status"
                                            aria-live="polite"
                                        >
                                        <!-- Pulsierender Status-Dot -->
                                        <span class="relative flex h-2 w-2">
                                          <span
                                              class="absolute inline-flex h-full w-full animate-ping rounded-full bg-warning/40"></span>
                                          <span class="relative inline-flex h-2 w-2 rounded-full bg-warning"></span>
                                        </span>
                                        <span class="tabular-nums">
                                          {{ area.rooms.filter(r => r.temporary).length }}
                                        </span>
                                        <span class="opacity-80">{{ $t('Temporary') }}</span>
                                      </span>
                                    </div>
                                </div>

                                <!-- Aktionen Bereich -->
                                <div class="ml-auto">
                                    <BaseMenu white-menu-background has-no-offset>
                                        <BaseMenuItem :icon="IconEdit" title="Edit" white-menu-background
                                                      @click="openEditAreaModal(area)"/>
                                        <BaseMenuItem :icon="IconCopy" title="Duplicate" white-menu-background
                                                      @click="duplicateArea(area)"/>
                                        <BaseMenuItem v-if="area.rooms?.length" :icon="IconRecycle" title="Remove all rooms" white-menu-background
                                                      @click="askDelete('areaRooms', area)"/>
                                        <BaseMenuItem :icon="IconTrash" title="In the recycle bin" white-menu-background
                                                      @click="askDelete('area', area)"/>
                                    </BaseMenu>
                                </div>
                            </div>

                            <!-- Inhalt (ein-/ausklappbar) -->
                            <Transition name="accordion">
                                <div
                                    v-if="isAreaOpen(area)"
                                    :id="`area-panel-${area.id}`"
                                    class="px-5 pb-5"
                                >
                                    <!-- Add Room + Hint -->
                                    <div class="flex items-center gap-3">
                                        <BaseUIButton @click="openAddRoomModal(area)" :label="$t('Add room')" is-add-button />
                                        <div v-if="this.$page.props.show_hints"
                                             class="flex items-center text-text-subtle">
                                            <SvgCollection svgName="arrowLeft" class="ml-1 h-4 w-4 opacity-70"/>
                                            <span class="ml-1 text-sm">{{ $t('Create new rooms') }}</span>
                                        </div>
                                    </div>

                                    <!-- Aktive Räume -->
                                    <div class="mt-6">
                                        <div
                                            v-if="(area.rooms?.filter(r => !r.temporary).length || 0) === 0"
                                            class="rounded-xl border border-dashed border-border-subtle bg-surface-sunken/40 p-4 text-sm text-text-subtle"
                                        >
                                            {{ $t('No rooms yet') }}.
                                        </div>

                                        <div v-else v-for="element in area.rooms" :key="element.id">
                                                <div v-show="!element.temporary" class="relative group mt-3">
                                                    <div
                                                        class="relative rounded-2xl border border-border-subtle bg-white/90 p-4 pl-5 shadow-sm ring-1 ring-transparent transition hover:border-text-inverse/30 hover:shadow-md focus-within:ring-2 focus-within:ring-text-inverse/30"
                                                    >
                                                        <div class="flex items-start justify-between gap-4">
                                                            <!-- Titel & Meta -->
                                                            <div class="min-w-0">
                                                                <div class="flex items-center gap-2">
                                                                    <SelectionCheckbox
                                                                        :checked="selectedRoomIds.includes(element.id)"
                                                                        :label="$t('Select room')"
                                                                        @toggle="toggleRoomSelection(element.id)"
                                                                    />
                                                                    <span class="inline-block h-2.5 w-2.5 shrink-0 rounded-full border border-border"
                                                                          :style="{ backgroundColor: element.color ?? area.color ?? '#000000' }"
                                                                          :title="element.color ? $t('Color') : $t('Inherit color from area')"></span>
                                                                    <Link
                                                                        :href="route('rooms.show', { room: element.id })"
                                                                        class="text-sm/5 font-semibold text-text block truncate hover:underline decoration-accent-700/50"
                                                                    >
                                                                        {{ element.name }}
                                                                    </Link>
                                                                </div>

                                                                <div
                                                                    class="mt-1 flex flex-wrap items-center gap-2 text-[11px] leading-tight text-text-subtle">
                                                                    <span class="inline-flex items-center gap-1">
                                                                        <PropertyIcon name="IconCalendar" class="h-3.5 w-3.5"
                                                                                      stroke-width="1.5"/>
                                                                        {{
                                                                            element.created_by ? $t('created on { created_at } by', {'created_at': element.created_at}) : element.created_at
                                                                        }}
                                                                    </span>
                                                                    <UserPopoverTooltip
                                                                        v-if="element.created_by"
                                                                        :user="element.created_by"
                                                                        lazy-load
                                                                        :id="element.created_by.id + '-room-' + element.id"
                                                                        height="5"
                                                                        width="5"
                                                                    />
                                                                    <span v-if="roomRowFacts(element).capacity" class="inline-flex items-center gap-1" :title="$t('Capacity')">
                                                                        <PropertyIcon name="IconArmchair" class="h-3.5 w-3.5" stroke-width="1.5"/>
                                                                        {{ roomRowFacts(element).capacity }}
                                                                    </span>
                                                                    <span v-for="categoryName in roomRowFacts(element).categories" :key="categoryName"
                                                                          class="rounded-full border border-border-subtle bg-surface-sunken px-2 py-0.5">
                                                                        {{ categoryName }}
                                                                    </span>
                                                                    <span v-if="roomRowFacts(element).hiddenFromCalendars"
                                                                          class="inline-flex items-center gap-1 rounded-full border border-warning-border bg-warning-surface px-2 py-0.5 text-warning"
                                                                          :title="$t('If \'Relevant for disposition\' is off, the room does not appear in any calendar, shift plan or export.')">
                                                                        <PropertyIcon name="IconCalendarOff" class="h-3.5 w-3.5" stroke-width="1.5"/>
                                                                        {{ $t('Not relevant for disposition') }}
                                                                    </span>
                                                                </div>
                                                            </div>

                                                            <!-- Actions -->
                                                            <div class="flex items-center gap-1">
                                                                <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="element.name" @click="openEditRoomModal(element, area)" />
                                                                <SettingsRowAction icon="IconCopy" :label="$t('Duplicate')" :subject="element.name" :disabled="duplicating" @click="duplicateRoom(element)" />
                                                                <SettingsRowAction icon="IconTrash" :label="$t('In the recycle bin')" :subject="element.name" danger @click="askDelete('room', element)" />
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                        </div>
                                    </div>

                                    <!-- Temporäre Räume (einklappbar) -->
                                    <div
                                        v-show="area.rooms?.some(r => r.temporary)"
                                        class="mt-10"
                                    >
                                        <button
                                            class="flex w-full items-center gap-2 rounded-lg px-2 py-1 text-left text-xs/[15px] font-semibold text-text text-warning hover:bg-warning-surface"
                                            @click="switchVisibility(area.id)"
                                        >
                                            {{ $t('Temporary rooms') }}
                                            <PropertyIcon name="IconChevronUp"
                                                v-if="showTemporaryRooms.includes(area.id)"
                                                class="h-4 w-4"
                                                stroke-width="1.5"
                                            />
                                            <PropertyIcon name="IconChevronDown"
                                                v-else
                                                class="h-4 w-4"
                                                stroke-width="1.5"
                                            />
                                        </button>

                                        <Transition name="fade">
                                            <div v-show="showTemporaryRooms.includes(area.id)">
                                                <div v-for="element in area.rooms.filter(r => r.temporary)"
                                                    :key="element.id"
                                                    class="mt-2"
                                                >
                                                        <div class="relative group mt-3">
                                                            <div
                                                                class="relative rounded-2xl border border-warning-border/80 bg-warning-surface/70 p-4 pl-5 shadow-sm ring-1 ring-transparent transition hover:border-warning-border hover:shadow-md focus-within:ring-2 focus-within:ring-warning-border/50"
                                                                @mouseover="showMenu = element.id"
                                                                @mouseout="showMenu = null"
                                                            >

                                                                <div class="flex items-start justify-between gap-4">
                                                                    <!-- Titel & Meta -->
                                                                    <div class="min-w-0">
                                                                        <div class="flex items-center gap-2">
                                                                            <SelectionCheckbox
                                                                                :checked="selectedRoomIds.includes(element.id)"
                                                                                :label="$t('Select room')"
                                                                                @toggle="toggleRoomSelection(element.id)"
                                                                            />
                                                                            <Link
                                                                                :href="route('rooms.show', { room: element.id })"
                                                                                class="text-sm/5 font-semibold text-text block truncate hover:underline decoration-warning"
                                                                            >
                                                                                {{ element.name }}
                                                                            </Link>
                                                                            <!-- Temporary-Status -->
                                                                            <span
                                                                                class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] leading-none font-medium border border-warning-border/60/60 bg-warning-surface/80 text-warning ring-1 ring-inset ring-white/50"
                                                                                :title="$t('Temporary rooms')"
                                                                            >
                                                                            <span class="relative flex h-2 w-2">
                                                                              <span
                                                                                  class="absolute inline-flex h-full w-full animate-ping rounded-full bg-warning/40"></span>
                                                                              <span
                                                                                  class="relative inline-flex h-2 w-2 rounded-full bg-warning"></span>
                                                                            </span>
                                                                            {{ $t('Temporary') }}
                                                                          </span>
                                                                        </div>

                                                                        <!-- Chips: Zeitraum + Temporary -->
                                                                        <div
                                                                            class="mt-2 flex flex-wrap items-center gap-1.5">
                                                                            <!-- Zeitraum -->
                                                                            <span
                                                                                class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] leading-none font-medium border border-warning-border
                       bg-gradient-to-br from-warning-surface/90 to-warning-surface
                       text-warning shadow-[inset_0_1px_0_rgba(255,255,255,0.6)] ring-1 ring-inset ring-white/40"
                                                                                :title="$t('Date range')"
                                                                            >
                                                                            <PropertyIcon name="IconCalendar" class="h-3.5 w-3.5"
                                                                                          stroke-width="1.5"/>
                                                                            <span class="tabular-nums">{{
                                                                                    element.start_date
                                                                                }}</span>
                                                                            <span class="opacity-60">–</span>
                                                                            <span class="tabular-nums">{{
                                                                                    element.end_date
                                                                                }}</span>
                                                                          </span>
                                                                        </div>

                                                                        <!-- Meta: erstellt am / von -->
                                                                        <div
                                                                            class="mt-2 flex flex-wrap items-center gap-2 text-[11px] leading-tight text-warning/90">
                                                                          <span class="inline-flex items-center gap-1">
                                                                            <component :is="IconClock"
                                                                                       class="h-3.5 w-3.5"
                                                                                       stroke-width="1.5"/>
                                                                            {{
                                                                                  element.created_by ? $t('created on { created_at } by', {'created_at': element.created_at}) : element.created_at
                                                                              }}
                                                                          </span>
                                                                            <UserPopoverTooltip
                                                                                v-if="element.created_by"
                                                                                :user="element.created_by"
                                                                                lazy-load
                                                                                :id="element.created_by.id + '-room-' + element.id"
                                                                                height="5"
                                                                                width="5"
                                                                            />
                                                                        </div>
                                                                    </div>

                                                                    <!-- Actions -->
                                                                    <div class="flex items-center gap-1">
                                                                        <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="element.name" @click="openEditRoomModal(element, area)" />
                                                                        <SettingsRowAction icon="IconCopy" :label="$t('Duplicate')" :subject="element.name" :disabled="duplicating" @click="duplicateRoom(element)" />
                                                                        <SettingsRowAction icon="IconTrash" :label="$t('In the recycle bin')" :subject="element.name" danger @click="askDelete('room', element)" />
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                </div>

                                            </div>
                                        </Transition>
                                    </div>
                                </div>
                            </Transition>
                        </div>

                    </div>
    <!-- Areal Hinzufügen-->
    <ArtworkBaseModal
        v-if="showAddAreaModal"
        title="New area"
        modal-size="sm:max-w-lg"
        @close="closeAddAreaModal"
    >
        <form id="addAreaForm" @submit.prevent="addArea">
            <BaseInput
                id="newAreaName"
                v-model="newAreaForm.name"
                label="Name of the area"
                required
                autofocus
                :error="newAreaForm.errors.name"
            />
        </form>
        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="newAreaForm.processing"
                @click="closeAddAreaModal"
            />
            <BaseUIButton
                type="submit"
                form="addAreaForm"
                label="Create"
                variant="primary"
                :processing="newAreaForm.processing"
                :disabled="newAreaForm.processing || newAreaForm.name.trim() === ''"
            />
        </template>
    </ArtworkBaseModal>
    <!-- Areal Bearbeiten-->
    <ArtworkBaseModal
        v-if="showEditAreaModal"
        title="Edit area"
        modal-size="sm:max-w-lg"
        @close="closeEditAreaModal"
    >
        <form id="editAreaForm" class="space-y-4" @submit.prevent="editArea">
            <BaseInput
                id="areaEditName"
                v-model="editAreaForm.name"
                label="Name of the area"
                required
                :error="editAreaForm.errors.name"
            />
            <div>
                <div class="mb-1 font-lexend text-xs font-medium text-text">{{ $t('Color') }}</div>
                <p class="mb-2 text-xs text-text-muted">{{ $t('The color visually separates the rooms of this area in the calendar. Rooms inherit this color unless they have their own.') }}</p>
                <ColorPickerComponent @updateColor="(color) => editAreaForm.color = color" :color="editAreaForm.color"/>
            </div>
        </form>
        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="editAreaForm.processing"
                @click="closeEditAreaModal"
            />
            <BaseUIButton
                type="submit"
                form="editAreaForm"
                label="Save"
                variant="primary"
                icon="IconDeviceFloppy"
                :processing="editAreaForm.processing"
                :disabled="editAreaForm.processing || editAreaForm.name.trim() === ''"
            />
        </template>
    </ArtworkBaseModal>
    <!-- Raum Hinzufügen-->
    <ArtworkBaseModal
        v-if="showAddRoomModal"
        title="New room"
        description="Create a new room."
        modal-size="sm:max-w-2xl"
        @close="closeAddRoomModal"
    >
        <form id="addRoomForm" class="grid grid-cols-1 gap-4" @submit.prevent="addRoom">
            <BaseInput
                id="newRoomName"
                v-model="newRoomForm.name"
                label="Room name"
                required
                autofocus
                :error="newRoomForm.errors.name"
            />
            <BaseTextarea
                id="newRoomDescription"
                v-model="newRoomForm.description"
                label="Short description"
                :rows="4"
            />
            <div class="space-y-6 rounded-lg border border-border-subtle bg-surface-sunken p-4">
                <RoomPropertyCheckboxGroup
                    :label="$t('Room categories')"
                    :items="room_categories"
                    v-model="newRoomForm.room_categories"
                    :empty-text="$t('No room categories created yet')"
                />
                <RoomPropertyCheckboxGroup
                    :label="$t('Room properties')"
                    :items="room_attributes"
                    v-model="newRoomForm.room_attributes"
                    :empty-text="$t('No room properties created yet')"
                />
                <RoomPropertyCheckboxGroup
                    :label="$t('Adjoining rooms')"
                    :items="adjoiningRoomItems"
                    v-model="newRoomForm.adjoining_rooms"
                    :empty-text="$t('No rooms created yet')"
                />
            </div>
            <SettingsGuideBanner
                variant="static"
                title="What do these switches do?"
                :paragraphs="[
                    'Adjoining rooms record which rooms are next to each other. This is information about the room only: the conflict check still looks at the room itself, and events in an adjoining room neither block it nor trigger a warning.',
                    'Temporary rooms appear in the calendar only during the set period.',
                    'If \'Can be booked by anyone\' is off, other users can only send booking requests for this room.',
                    'If \'Relevant for disposition\' is off, the room does not appear in any calendar, shift plan or export.',
                ]"
            />
            <BaseCheckbox
                id="newRoomTemporary"
                v-model="newRoomForm.temporary"
                :label="$t('Temporary room')"
                :description="$page.props.show_hints ? $t('Set up a temporary room - e.g. if part of a room is partitioned off. This is only displayed in the calendar during this period.') : undefined"
            />
            <div v-if="newRoomForm.temporary" class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <BaseInput
                    id="newRoomStartDate"
                    type="date"
                    v-model="newRoomForm.start_date"
                    label="Start date"
                    :error="newRoomForm.errors.start_date"
                />
                <BaseInput
                    id="newRoomEndDate"
                    type="date"
                    v-model="newRoomForm.end_date"
                    label="End date"
                    :error="newRoomForm.errors.end_date"
                />
            </div>
            <BaseCheckbox
                id="newRoomEveryoneCanBook"
                v-model="newRoomForm.everyone_can_book"
                :description="$page.props.show_hints ? $t('Decides whether everyone who may create events books this room directly or only the room admins. If it is off, the others can only request the room.') : undefined"
            >
                <template #label>
                    {{ $t('Can be booked by anyone') }}<span v-if="$page.props.event_direct_booking_only" class="ml-1 font-normal text-text-muted">({{ $t('no effect') }})</span>
                </template>
            </BaseCheckbox>
            <BaseCheckbox
                id="newRoomRelevantForDisposition"
                v-model="newRoomForm.relevant_for_disposition"
                :label="$t('Relevant for disposition')"
                :description="$t('Activate this field if the room is to be included in the calendars.')"
            />
            <div>
                <BaseInput
                    type="number"
                    id="newRoomCapacity"
                    v-model.number="newRoomForm.capacity"
                    label="Capacity"
                    :min="0"
                    :step="1"
                    :error="newRoomForm.errors.capacity"
                />
                <p class="mt-1 text-xs text-text-muted">{{ $t('Used by the BI module as the seat capacity per performance (occupancy rate); projects can override it.') }}</p>
            </div>
            <RoomAddressFields :form="newRoomForm" id-prefix="newRoom" />
        </form>
        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="newRoomForm.processing"
                @click="closeAddRoomModal"
            />
            <BaseUIButton
                type="submit"
                form="addRoomForm"
                label="Create"
                variant="primary"
                :processing="newRoomForm.processing"
                :disabled="newRoomForm.processing || newRoomForm.name.trim() === ''"
            />
        </template>
    </ArtworkBaseModal>

    <!-- Raum Bearbeiten-->
    <ArtworkBaseModal
        v-if="showEditRoomModal"
        title="Edit room"
        modal-size="sm:max-w-2xl"
        @close="closeEditRoomModal"
    >
        <form id="editRoomForm" class="grid grid-cols-1 gap-4" @submit.prevent="editRoom">
            <BaseInput
                id="editRoomName"
                v-model="editRoomForm.name"
                label="Room name"
                required
                :error="editRoomForm.errors.name"
            />
            <div v-if="areas.length > 1">
                <ArtworkBaseListbox
                    v-model="editRoomArea"
                    :items="areaOptions"
                    by="id"
                    option-label="name"
                    label="Room area"
                    show-color-indicator
                />
                <p v-if="editRoomForm.errors.area_id" class="mt-1 text-xs text-danger" role="alert">{{ editRoomForm.errors.area_id }}</p>
                <p v-else-if="editRoomArea?.id !== editRoomOriginalAreaId" class="mt-1 text-xs text-text-muted">
                    {{ $t('The room moves to this area when you save. Events, access rights and its place in the calendar order stay as they are.') }}
                </p>
            </div>
            <BaseTextarea
                id="editRoomDescription"
                v-model="editRoomForm.description"
                label="Short description"
                :rows="4"
            />
            <div class="space-y-3 rounded-lg border border-border-subtle bg-surface-sunken p-4">
                <div class="font-lexend text-xs font-medium text-text">{{ $t('Color') }}</div>
                <BaseCheckbox
                    id="editRoomInheritColor"
                    v-model="editRoomInheritColor"
                    :label="$t('Inherit color from area')"
                />
                <div v-if="!editRoomInheritColor">
                    <ColorPickerComponent @updateColor="(color) => editRoomForm.color = color" :color="editRoomForm.color ?? editRoomAreaColor"/>
                </div>
            </div>
            <div class="space-y-6 rounded-lg border border-border-subtle bg-surface-sunken p-4">
                <RoomPropertyCheckboxGroup
                    :label="$t('Room categories')"
                    :items="room_categories"
                    v-model="editRoomForm.room_categories"
                    :empty-text="$t('No room categories created yet')"
                />
                <RoomPropertyCheckboxGroup
                    :label="$t('Room properties')"
                    :items="room_attributes"
                    v-model="editRoomForm.room_attributes"
                    :empty-text="$t('No room properties created yet')"
                />
                <RoomPropertyCheckboxGroup
                    :label="$t('Adjoining rooms')"
                    :items="editAdjoiningRoomItems"
                    v-model="editRoomForm.adjoining_rooms"
                    :empty-text="$t('No rooms created yet')"
                />
            </div>
            <SettingsGuideBanner
                variant="static"
                title="What do these switches do?"
                :paragraphs="[
                    'Adjoining rooms record which rooms are next to each other. This is information about the room only: the conflict check still looks at the room itself, and events in an adjoining room neither block it nor trigger a warning.',
                    'Temporary rooms appear in the calendar only during the set period.',
                    'If \'Can be booked by anyone\' is off, other users can only send booking requests for this room.',
                    'If \'Relevant for disposition\' is off, the room does not appear in any calendar, shift plan or export.',
                ]"
            />
            <BaseCheckbox
                id="editRoomTemporary"
                v-model="editRoomForm.temporary"
                :label="$t('Temporary room')"
                :description="$page.props.show_hints ? $t('Set up a temporary room - e.g. if part of a room is partitioned off. This is only displayed in the calendar during this period.') : undefined"
            />
            <div v-if="editRoomForm.temporary" class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <BaseInput
                    id="editRoomStartDate"
                    type="date"
                    v-model="editRoomForm.start_date_dt_local"
                    label="Start date"
                    :error="editRoomForm.errors.start_date"
                />
                <BaseInput
                    id="editRoomEndDate"
                    type="date"
                    v-model="editRoomForm.end_date_dt_local"
                    label="End date"
                    :error="editRoomForm.errors.end_date"
                />
            </div>
            <BaseCheckbox
                id="editRoomEveryoneCanBook"
                v-model="editRoomForm.everyone_can_book"
                :description="$page.props.show_hints ? $t('Decides whether everyone who may create events books this room directly or only the room admins. If it is off, the others can only request the room.') : undefined"
            >
                <template #label>
                    {{ $t('Can be booked by anyone') }}<span v-if="$page.props.event_direct_booking_only" class="ml-1 font-normal text-text-muted">({{ $t('no effect') }})</span>
                </template>
            </BaseCheckbox>
            <BaseCheckbox
                id="editRoomRelevantForDisposition"
                v-model="editRoomForm.relevant_for_disposition"
                :label="$t('Relevant for disposition')"
                :description="$t('Activate this field if the room is to be included in the calendars.')"
            />
            <div>
                <BaseInput
                    type="number"
                    id="editRoomCapacity"
                    v-model.number="editRoomForm.capacity"
                    label="Capacity"
                    :min="0"
                    :step="1"
                    :error="editRoomForm.errors.capacity"
                />
                <p class="mt-1 text-xs text-text-muted">{{ $t('Used by the BI module as the seat capacity per performance (occupancy rate); projects can override it.') }}</p>
            </div>
            <RoomAddressFields :form="editRoomForm" id-prefix="editRoom" />
        </form>
        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="editRoomForm.processing"
                @click="closeEditRoomModal"
            />
            <BaseUIButton
                type="submit"
                form="editRoomForm"
                label="Save"
                variant="primary"
                icon="IconDeviceFloppy"
                :processing="editRoomForm.processing"
                :disabled="editRoomForm.processing || editRoomForm.name.trim() === ''"
            />
        </template>
    </ArtworkBaseModal>
    <!-- Löschrückfrage für Areal, Raum, Sammelauswahl, Kategorie und Eigenschaft -->
    <ConfirmDeleteModal
        v-if="deleting"
        :title="deleteTitle"
        :description="deleteDescription"
        :button="deleteButton"
        :loading="deletingInProgress"
        @delete="confirmDelete"
        @closed="closeDelete"
    />
    <!-- Kategorie oder Eigenschaft anlegen und umbenennen -->
    <SettingsNameModal
        v-if="nameTarget"
        :key="nameTarget.kind + '-' + (nameTarget.item?.id ?? 'new')"
        :title="nameModalTitle"
        :description="nameTarget.item ? 'The assignments to rooms are kept.' : ''"
        :initial-name="nameTarget.item?.name ?? ''"
        :other-names="nameModalOtherNames"
        :error="nameForm.errors.name ?? ''"
        :processing="nameForm.processing"
        @save="saveName"
        @close="closeNameModal"
    />
    <!-- Mehrfachauswahl -->
    <RoomBulkBar
        :count="selectedRoomIds.length"
        :processing="bulkDeleting"
        @edit="bulkEditMode = $event"
        @export="exportRooms(selectedRoomIds)"
        @delete="askDelete('bulk', null)"
        @clear="selectedRoomIds = []"
    />
    <RoomBulkEditModal
        v-if="bulkEditMode"
        :mode="bulkEditMode"
        :room-ids="selectedRoomIds"
        :categories="room_categories"
        :attributes="room_attributes"
        :areas="areaOptions"
        @close="bulkEditMode = null"
        @done="onBulkEditDone"
    />
    </RoomSettingsHeader>
</template>

<script>

import RoomSettingsHeader from '@/Pages/Areas/Components/RoomSettingsHeader.vue'
import SvgCollection from "@/Layouts/Components/SvgCollection.vue";
import {defineComponent} from 'vue'
import {Link, router, useForm} from "@inertiajs/vue3";
import Permissions from "@/Mixins/Permissions.vue";
import UserPopoverTooltip from "@/Layouts/Components/UserPopoverTooltip.vue";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import SettingsCard from "@/Artwork/Settings/SettingsCard.vue";
import SettingsRow from "@/Artwork/Settings/SettingsRow.vue";
import SettingsRowAction from "@/Artwork/Settings/SettingsRowAction.vue";
import SettingsListEmpty from "@/Artwork/Settings/SettingsListEmpty.vue";
import SettingsNameModal from "@/Artwork/Settings/SettingsNameModal.vue";
import {namesExcept, sortByName} from "@/Artwork/Settings/settingsList.js";
import {showAppToast} from "@/Helper/appToast.js";
import BaseMenu from "@/Components/Menu/BaseMenu.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import RoomAddressFields from "@/Pages/Rooms/Components/RoomAddressFields.vue";
import BaseTextarea from "@/Artwork/Inputs/BaseTextarea.vue";
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue";
import BaseMenuItem from "@/Components/Menu/BaseMenuItem.vue";
import {IconClock, IconCopy, IconEdit, IconLayoutGrid, IconRecycle, IconTrash} from "@tabler/icons-vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";
import BaseFilter from "@/Layouts/Components/BaseFilter.vue";
import RoomPropertyCheckboxGroup from "@/Pages/Areas/Components/RoomPropertyCheckboxGroup.vue";
import ColorPickerComponent from "@/Components/Globale/ColorPickerComponent.vue";
import SettingsGuideBanner from "@/Artwork/Guide/SettingsGuideBanner.vue";
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import RoomBulkBar from "@/Pages/Areas/Components/RoomBulkBar.vue";
import RoomBulkEditModal from "@/Pages/Areas/Components/RoomBulkEditModal.vue";
import SelectionCheckbox from "@/Pages/Areas/Components/SelectionCheckbox.vue";
import axios from "axios";
import {
    allAreasOpened,
    deleteDialogTexts,
    filterAreas,
    hasActiveRoomCriteria,
    pruneSelection,
    roomIdsOf,
    roomRowFacts,
    selectionState,
    toggleRoomIds,
    usageCounts,
} from "@/Pages/Areas/Composables/areaListTools.js";

export default defineComponent({
    mixins: [Permissions],
    components: {
        ArtworkBaseListbox,
        RoomBulkBar,
        RoomBulkEditModal,
        SelectionCheckbox,
        RoomAddressFields,
        SettingsGuideBanner,
        PropertyIcon,
        ColorPickerComponent,
        BaseFilter,
        RoomPropertyCheckboxGroup,
        ArtworkBaseModal,
        BaseUIButton,
        BaseMenuItem,
        BaseTextarea,
        BaseCheckbox,
        BaseInput,
        BaseMenu,
        ConfirmDeleteModal,
        SettingsCard,
        SettingsRow,
        SettingsRowAction,
        SettingsListEmpty,
        SettingsNameModal,
        UserPopoverTooltip,
        SvgCollection,
        RoomSettingsHeader,
        Link,
    },
    name: 'Area Management',
    props: {
        areas: {type: Array, default: () => []},
        opened_areas: {type: Array, default: () => []},
        room_categories: {type: Array, default: () => []},
        room_attributes: {type: Array, default: () => []},
        /** Laufende und künftige Termine je Raum-ID; Räume ohne solche Termine fehlen (leer kommt als Liste an) */
        room_event_counts: {type: [Object, Array], default: () => ({})},
    },
    data() {
        return {
            showMenu: null,
            showAddAreaModal: false,
            showAddRoomModal: false,
            showEditAreaModal: false,
            // Löschrückfrage: {kind: 'area'|'areaRooms'|'room'|'bulk'|'category'|'attribute', item}
            deleting: null,
            deletingInProgress: false,
            duplicating: false,
            showTemporaryRooms: [],
            showEditRoomModal: false,
            roomFilterCategoryIds: [],
            roomFilterAttributeIds: [],
            roomSearch: '',
            newAreaForm: useForm({
                name: ''
            }),
            newRoomForm: useForm({
                name: '',
                description: '',
                temporary: false,
                start_date: null,
                end_date: null,
                area_id: null,
                user_id: this.$page.props.auth.user.id,
                // neue Räume erscheinen standardmäßig in Kalendern und Dienstplan
                relevant_for_disposition: true,
                everyone_can_book: false,
                capacity: null,
                street: '',
                zip_code: '',
                city: '',
                room_categories: [],
                room_attributes: [],
                adjoining_rooms: []
            }),
            editRoomInheritColor: true,
            editRoomAreaColor: '#000000',
            editRoomForm: useForm({
                id: null,
                name: '',
                color: null,
                description: '',
                temporary: false,
                start_date: null,
                start_date_dt_local: null,
                end_date: null,
                end_date_dt_local: null,
                area_id: null,
                user_id: null,
                everyone_can_book: false,
                relevant_for_disposition: false,
                capacity: null,
                street: '',
                zip_code: '',
                city: '',
                room_categories: [],
                room_attributes: [],
                adjoining_rooms: []
            }),
            editAreaForm: useForm({
                id: null,
                name: '',
                color: '#000000',
                rooms: [],
            }),
            editRoomArea: null,
            editRoomOriginalAreaId: null,
            // Namensdialog für Kategorie oder Eigenschaft: {kind, item}; item null = neu anlegen
            nameTarget: null,
            nameForm: useForm({name: ''}),
            selectedRoomIds: [],
            bulkEditMode: null,
            bulkDeleting: false,
        }
    },
    watch: {
        // Räume, die es nicht mehr gibt, fallen aus der Auswahl
        areas() {
            this.selectedRoomIds = pruneSelection(this.selectedRoomIds, this.areas);
        },
        // Suche oder Filter blenden Räume aus: Sammelaktionen dürfen nur treffen, was noch zu sehen ist
        filteredAreas(filteredAreas) {
            const pruned = pruneSelection(this.selectedRoomIds, filteredAreas);
            if (pruned.length !== this.selectedRoomIds.length) {
                this.selectedRoomIds = pruned;
            }
        },
    },
    computed: {
        // Kategorien und Eigenschaften als zwei gleich aufgebaute Listen
        propertyLists() {
            return [
                {
                    kind: 'category',
                    title: 'Room categories',
                    addLabel: 'Add category',
                    icon: 'IconTag',
                    emptyText: 'No room categories created yet',
                    items: sortByName(this.room_categories),
                    usage: this.categoryUsage,
                },
                {
                    kind: 'attribute',
                    title: 'Room properties',
                    addLabel: 'Add property',
                    icon: 'IconListCheck',
                    emptyText: 'No room properties created yet',
                    items: sortByName(this.room_attributes),
                    usage: this.attributeUsage,
                },
            ];
        },
        nameModalTitle() {
            const isCategory = this.nameTarget?.kind === 'category';
            if (this.nameTarget?.item) {
                return isCategory ? 'Rename room category' : 'Rename room property';
            }
            return isCategory ? 'Create room category' : 'Create room property';
        },
        nameModalOtherNames() {
            const items = this.nameTarget?.kind === 'category' ? this.room_categories : this.room_attributes;
            return namesExcept(items, this.nameTarget?.item?.id ?? null);
        },
        deleteTexts() {
            if (!this.deleting) {
                return null;
            }
            return deleteDialogTexts(this.deleting.kind, this.deleting.item, {
                selectedRoomIds: this.selectedRoomIds,
                eventCounts: this.room_event_counts,
                categoryUsage: this.categoryUsage,
                attributeUsage: this.attributeUsage,
            });
        },
        deleteTitle() {
            return this.deleteTexts ? this.$t(this.deleteTexts.title) : '';
        },
        deleteDescription() {
            return (this.deleteTexts?.sentences ?? [])
                .map((sentence) => sentence.count === undefined
                    ? this.$t(sentence.key, sentence.params ?? {})
                    : this.$t(sentence.key, {...(sentence.params ?? {}), count: sentence.count}, sentence.count))
                .join(' ');
        },
        deleteButton() {
            return this.deleteTexts?.toTrash ? this.$t('In the recycle bin') : this.$t('Delete');
        },
        computedAreasAndRooms() {
            if (this.showEditRoomModal) {
                let areas = JSON.parse(JSON.stringify(this.areas));
                areas.forEach((area) => {
                    area.rooms = area.rooms.filter((room) => this.editRoomForm.id !== room.id);
                });

                return areas;
            }

            return this.areas;
        },
        adjoiningRoomItems() {
            return this.computedAreasAndRooms.flatMap((area) =>
                area.rooms.map((room) => ({id: room.id, name: room.name, hint: area.name}))
            );
        },
        editAdjoiningRoomItems() {
            // ein Raum kann nicht sein eigener Nebenraum sein
            return this.adjoiningRoomItems.filter((room) => room.id !== this.editRoomForm.id);
        },
        roomCriteria() {
            return {
                search: this.roomSearch,
                categoryIds: this.roomFilterCategoryIds,
                attributeIds: this.roomFilterAttributeIds,
            };
        },
        hasActivePropertyFilters() {
            return this.roomFilterCategoryIds.length > 0 || this.roomFilterAttributeIds.length > 0;
        },
        // Suche oder Filter aktiv: Areale ohne Treffer fallen weg, die übrigen stehen aufgeklappt
        hasActiveRoomFilters() {
            return hasActiveRoomCriteria(this.roomCriteria);
        },
        filteredAreas() {
            return filterAreas(this.areas, this.roomCriteria);
        },
        allAreasAreOpen() {
            return allAreasOpened(this.areas, this.opened_areas);
        },
        areaOptions() {
            return this.areas.map((area) => ({id: area.id, name: area.name, color: area.color}));
        },
        categoryUsage() {
            return usageCounts(this.areas, 'room_categories');
        },
        attributeUsage() {
            return usageCounts(this.areas, 'room_attributes');
        },
        visibleRoomIds() {
            return roomIdsOf(this.filteredAreas);
        },
    },
    methods: {
        IconTrash,
        IconRecycle,
        IconCopy,
        IconEdit,
        IconClock,
        IconLayoutGrid,
        roomRowFacts,
        isAreaOpen(area) {
            return this.hasActiveRoomFilters || this.opened_areas.includes(area.id);
        },
        toggleAllAreas() {
            router.patch(
                `/users/${this.$page.props.auth.user.id}/areas`,
                {opened_areas: this.allAreasAreOpen ? [] : this.areas.map((area) => area.id)},
                {preserveScroll: true, preserveState: true}
            );
        },
        toggleRoomSelection(roomId) {
            this.selectedRoomIds = toggleRoomIds(this.selectedRoomIds, [roomId]);
        },
        // bei aktiver Suche oder aktivem Filter gilt "alle" für die angezeigten Räume des Areals
        areaSelectionState(area) {
            return selectionState(this.selectedRoomIds, roomIdsOf([area]));
        },
        toggleAreaSelection(area) {
            this.selectedRoomIds = toggleRoomIds(this.selectedRoomIds, roomIdsOf([area]));
        },
        exportRooms(roomIds = []) {
            window.location.href = route('rooms.export', roomIds.length ? {ids: roomIds.join(',')} : {});
        },
        reloadRooms(onSuccess = null) {
            router.reload({only: ['areas'], preserveScroll: true, onSuccess: () => onSuccess?.()});
        },
        onBulkEditDone() {
            this.bulkEditMode = null;
            this.reloadRooms();
        },
        // --- Löschen: eine Rückfrage für alle Arten; Erfolg und Fehler kommen als Toast ---------
        askDelete(kind, item) {
            this.deleting = {kind, item};
        },
        closeDelete() {
            if (!this.deletingInProgress) {
                this.deleting = null;
            }
        },
        finishDelete() {
            this.deletingInProgress = false;
            this.deleting = null;
        },
        confirmDelete() {
            if (!this.deleting || this.deletingInProgress) {
                return;
            }
            const {kind, item} = this.deleting;
            this.deletingInProgress = true;

            if (kind === 'bulk' || kind === 'areaRooms') {
                const roomIds = kind === 'bulk' ? [...this.selectedRoomIds] : (item?.rooms ?? []).map((room) => room.id);
                this.bulkDeleteRooms(roomIds).finally(() => this.finishDelete());
                return;
            }

            const urls = {
                area: () => `/areas/${item.id}`,
                room: () => `/rooms/${item.id}`,
                category: () => route('room_categories.destroy', {roomCategory: item.id}),
                attribute: () => route('room_attribute.destroy', {roomAttribute: item.id}),
            };
            // die Erfolgsmeldung flasht der Server erst nach dem Löschen
            router.delete(urls[kind](), {preserveScroll: true, onFinish: () => this.finishDelete()});
        },
        // ein Request für alle Räume; die Erfolgsmeldung kommt erst nach der Bestätigung des Servers
        bulkDeleteRooms(roomIds) {
            if (this.bulkDeleting || roomIds.length === 0) {
                return Promise.resolve();
            }
            this.bulkDeleting = true;
            return axios.post(route('rooms.bulk-delete'), {ids: roomIds})
                .then(() => this.reloadRooms(() => showAppToast(
                    'success',
                    this.$t('The rooms have been successfully moved to the trash.')
                )))
                // den Fehler meldet der globale Hinweis; die Liste zeigt wieder den Stand des Servers
                .catch(() => this.reloadRooms())
                .finally(() => this.bulkDeleting = false);
        },
        // --- Kategorie oder Eigenschaft anlegen und umbenennen -------------------------------
        openNameModal(kind, item = null) {
            this.nameForm.clearErrors();
            this.nameTarget = {kind, item};
        },
        closeNameModal() {
            this.nameTarget = null;
            this.nameForm.reset();
            this.nameForm.clearErrors();
        },
        saveName({name}) {
            const {kind, item} = this.nameTarget;
            const isCategory = kind === 'category';
            const options = {preserveScroll: true, onSuccess: () => this.closeNameModal()};
            this.nameForm.name = name;
            if (item) {
                this.nameForm.patch(
                    isCategory
                        ? route('room_categories.update', {roomCategory: item.id})
                        : route('room_attribute.update', {roomAttribute: item.id}),
                    options
                );
                return;
            }
            this.nameForm.post(route(isCategory ? 'room_categories.store' : 'room_attribute.store'), options);
        },
        changeAreaStatus(area) {
            if (!this.opened_areas.includes(area.id)) {
                const openedAreas = this.opened_areas;

                openedAreas.push(area.id)
                router.patch(`/users/${this.$page.props.auth.user.id}/areas`, {"opened_areas": openedAreas}, {
                    preserveScroll: true,
                    preserveState: true
                });
            } else {
                const filteredList = this.opened_areas.filter(function (value) {
                    return value !== area.id;
                })
                router.patch(`/users/${this.$page.props.auth.user.id}/areas`, {"opened_areas": filteredList}, {
                    preserveScroll: true,
                    preserveState: true
                });
            }
        },
        openAddAreaModal() {
            this.showAddAreaModal = true;
        },
        closeAddAreaModal() {
            this.showAddAreaModal = false;
            this.newAreaForm.name = "";
            this.newAreaForm.clearErrors();
        },
        addArea() {
            // erst nach erfolgreichem Speichern schließen, damit Validierungsfehler sichtbar bleiben
            this.newAreaForm.post(route('areas.store'), {
                preserveScroll: true,
                onSuccess: () => this.closeAddAreaModal(),
            });
        },
        resetRoomFilter() {
            this.roomFilterCategoryIds = [];
            this.roomFilterAttributeIds = [];
            this.roomSearch = '';
        },
        addRoom() {
            this.newRoomForm.post(
                route('rooms.store'),
                {
                    preserveScroll: true,
                    onSuccess: this.closeAddRoomModal
                }
            );
        },
        openAddRoomModal(area) {
            this.newRoomForm.area_id = area.id;
            this.showAddRoomModal = true;
        },
        closeAddRoomModal() {
            this.showAddRoomModal = false;
            this.newRoomForm.reset();
            this.newRoomForm.clearErrors();
        },
        openEditAreaModal(area) {
            this.editAreaForm.id = area.id;
            this.editAreaForm.name = area.name;
            this.editAreaForm.color = area.color ?? '#000000';
            this.editAreaForm.rooms = area.rooms;
            this.showEditAreaModal = true;
        },
        closeEditAreaModal() {
            this.showEditAreaModal = false;
            this.editAreaForm.id = null;
            this.editAreaForm.name = "";
            this.editAreaForm.color = '#000000';
            this.editAreaForm.rooms = [];
            this.editAreaForm.clearErrors();
        },
        editArea() {
            this.editAreaForm.patch(route('areas.update', {area: this.editAreaForm.id}), {
                preserveScroll: true,
                onSuccess: () => this.closeEditAreaModal(),
            });
        },
        duplicateArea(area) {
            this.duplicate(`/areas/${area.id}/duplicate`);
        },
        duplicateRoom(room) {
            this.duplicate(`/rooms/${room.id}/duplicate`);
        },
        // ein Duplikat nach dem anderen: ein Doppelklick legte sonst zwei Kopien an
        duplicate(url) {
            if (this.duplicating) {
                return;
            }
            this.duplicating = true;
            router.post(url, {}, {preserveScroll: true, onFinish: () => this.duplicating = false});
        },
        openEditRoomModal(room, area = null) {
            this.editRoomForm.id = room.id;
            this.editRoomForm.name = room.name;
            this.editRoomForm.color = room.color;
            this.editRoomInheritColor = !room.color;
            this.editRoomAreaColor = area?.color ?? '#000000';
            this.editRoomArea = this.areaOptions.find((option) => option.id === area?.id) ?? null;
            this.editRoomOriginalAreaId = area?.id ?? null;
            this.editRoomForm.description = room.description ?? '';
            this.editRoomForm.start_date = room.start_date;
            this.editRoomForm.end_date = room.end_date;
            this.editRoomForm.start_date_dt_local = room.start_date_dt_local;
            this.editRoomForm.end_date_dt_local = room.end_date_dt_local;
            this.editRoomForm.adjoining_rooms = room.adjoining_rooms.map((adjoining_room) => adjoining_room.id);
            this.editRoomForm.room_categories = room.room_categories.map((room_category) => room_category.id);
            this.editRoomForm.room_attributes = room.room_attributes.map((room_attribute) => room_attribute.id);
            this.editRoomForm.temporary = room.temporary === true;
            this.editRoomForm.everyone_can_book = room.everyone_can_book === true;
            this.editRoomForm.relevant_for_disposition = room.relevant_for_disposition === true;
            this.editRoomForm.capacity = room.capacity ?? null;
            this.editRoomForm.street = room.street ?? '';
            this.editRoomForm.zip_code = room.zip_code ?? '';
            this.editRoomForm.city = room.city ?? '';
            this.showEditRoomModal = true;
        },
        closeEditRoomModal() {
            this.showEditRoomModal = false;
            this.editRoomForm.reset();
            this.editRoomForm.clearErrors();
        },
        switchVisibility(areaId) {
            if (this.showTemporaryRooms.includes(areaId)) {
                this.showTemporaryRooms.splice(this.showTemporaryRooms.indexOf(areaId), 1);
            } else {
                this.showTemporaryRooms.push(areaId);
            }
        },
        editRoom() {
            // Zeitraum nur für temporäre Räume mitschicken
            this.editRoomForm.start_date = this.editRoomForm.temporary ? (this.editRoomForm.start_date_dt_local || null) : null;
            this.editRoomForm.end_date = this.editRoomForm.temporary ? (this.editRoomForm.end_date_dt_local || null) : null;
            if (this.editRoomForm.capacity === '') {
                this.editRoomForm.capacity = null;
            }

            // Areal nur mitschicken, wenn es gewechselt wurde
            this.editRoomForm.transform((data) => {
                const {area_id: _unused, ...rest} = data;
                return this.editRoomArea?.id && this.editRoomArea.id !== this.editRoomOriginalAreaId
                    ? {...rest, area_id: this.editRoomArea.id}
                    : rest;
            });

            if (this.editRoomInheritColor) {
                // null = Farbe des Areals erben
                this.editRoomForm.color = null;
            } else if (!this.editRoomForm.color) {
                // Erben abgewählt, aber keine Farbe gewählt → aktuelle Areal-Farbe übernehmen
                this.editRoomForm.color = this.editRoomAreaColor;
            }

            this.editRoomForm.patch(
                route('rooms.update', {room: this.editRoomForm.id}),
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        this.closeEditRoomModal();
                        showAppToast('success', this.$t('Room saved'));
                    },
                }
            );
        }
    },
})
</script>


<style scoped>
/* Sanfte Ein-/Ausklapp-Transition */
.accordion-enter-active,
.accordion-leave-active {
    transition: height 220ms ease, opacity 220ms ease, transform 220ms ease;
}

.accordion-enter-from,
.accordion-leave-to {
    height: 0;
    opacity: 0;
    transform: translateY(-4px);
}

.accordion-enter-to,
.accordion-leave-from {
    height: auto;
    opacity: 1;
    transform: translateY(0);
}

/* Fade für temporäre Räume */
.fade-enter-active,
.fade-leave-active {
    transition: opacity 180ms ease;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}

.drag-ghost {
    opacity: 0.5 !important;
    transform: scale(0.98);
    border-radius: 1rem;
}

.chip-fade-enter-active,
.chip-fade-leave-active {
    transition: all 160ms ease;
}

.chip-fade-enter-from {
    opacity: 0;
    transform: translateY(-4px) scale(0.98);
}

.chip-fade-leave-to {
    opacity: 0;
    transform: translateY(4px) scale(0.98);
}
</style>
