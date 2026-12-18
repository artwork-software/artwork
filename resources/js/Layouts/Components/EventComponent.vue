<template>
    <ArtworkBaseModal
        :title="modalTitle"
        :description="modalDescription"
        modal-size="max-w-4xl"
        @close="handleCloseAttempt"
    >
        <div v-if="requestSubmitted || skippedSeriesEvents > 0" class="space-y-5">
            <div v-if="skippedSeriesEvents > 0" class="rounded-lg border border-warning-border bg-warning-surface p-5" role="status">
                <h3 class="text-base font-semibold text-warning">{{ $t('Saved with exceptions') }}</h3>
                <p class="mt-1 text-sm text-warning">
                    {{ $t('Your other changes were saved. {count} events of the series were not changed because you are not allowed to edit them.', { count: skippedSeriesEvents }, skippedSeriesEvents) }}
                </p>
            </div>
            <div v-if="requestSubmitted" class="space-y-5 rounded-lg border border-success-border bg-success-surface p-5">
                <div v-if="submittedRequestKind === 'change'">
                    <h3 class="text-base font-semibold text-success">{{ $t('Change sent as room request') }}</h3>
                    <p class="mt-1 text-sm text-success">
                        {{ $t('The change goes beyond the confirmed booking and was sent as a room request. If it is declined, the event keeps its confirmed booking. You will be notified after it has been reviewed.') }}
                    </p>
                </div>
                <div v-else>
                    <h3 class="text-base font-semibold text-success">{{ $t('Room request submitted') }}</h3>
                    <p class="mt-1 text-sm text-success">
                        {{ $t('The event was created as a room request and is not firmly booked yet. You will be notified after it has been reviewed.') }}
                    </p>
                </div>
            </div>
            <div class="flex justify-end">
                <FormButton @click="closeModal(true)" :text="$t('Close')" />
            </div>
        </div>

        <!-- Terminkette nachträglich starten (Kontextmenü): passende Kette wählen bzw. Vorbelegung laden -->
        <div v-else-if="chainStartState" class="space-y-4">
            <p v-if="chainStartState === 'loading'" class="text-sm text-text-muted">{{ $t('Loading event chain …') }}</p>
            <p v-else-if="chainStartState === 'none'" class="text-sm text-text">
                {{ chainStartMessage || $t('No active rule matches this event, so there is no event chain to create.') }}
            </p>
            <!-- Ganze Kette auf einen Blick: auswählen, dann einzeln prüfen oder alle anlegen -->
            <template v-else-if="chainStartState === 'overview'">
                <div>
                    <p class="text-sm font-medium text-text">
                        {{ $t('Event chain "{name}": {count} follow-up event(s)', { name: chain?.rule?.name, count: chainPlan.length }) }}
                    </p>
                    <p class="mt-1 text-sm text-text-muted">
                        {{ chainPlan.some((step) => step.already_exists)
                            ? $t('Follow-up events that already exist are deselected. Choose the missing ones you want. You can check each one in the event window or create all selected ones at once with the values shown.')
                            : $t('Nothing has been created yet. Choose the follow-up events you want. You can check each one in the event window or create all selected ones at once with the values shown.') }}
                    </p>
                </div>
                <p v-if="chainPlanLoading && !chainPlan.length" class="text-sm text-text-muted">{{ $t('Loading event chain …') }}</p>
                <EventChainStepList
                    v-else
                    :steps="chainPlan"
                    :entities="{ room: rooms }"
                    selectable
                    :selected="chainPlanSelected"
                    :class="chainPlanLoading ? 'opacity-60' : ''"
                    @toggle="toggleChainPlan"
                />
                <div class="flex flex-wrap justify-end gap-2">
                    <!-- Nur nach "Speichern und Terminkette": das Formular hält dann noch die Werte des Ausgangstermins -->
                    <BaseUIButton
                        v-if="chainTriggerInForm"
                        type="button"
                        hide-icon
                        class="mr-auto"
                        :disabled="chainPlanLoading"
                        :title="$t('Opens the initial event again so you can correct it. Afterwards you return to this overview.')"
                        @click="editChainTrigger"
                    >
                        {{ $t('Back') }}
                    </BaseUIButton>
                    <BaseUIButton type="button" hide-icon @click="closeModal(false)">{{ $t('Create no follow-up events') }}</BaseUIButton>
                    <BaseUIButton type="button" hide-icon :disabled="!chainPlanCount || chainPlanLoading" @click="runChainPlan('steps')">
                        {{ $t('Check one by one') }}
                    </BaseUIButton>
                    <BaseUIButton type="button" variant="primary" hide-icon :disabled="!chainPlanCount || chainPlanLoading" @click="runChainPlan('auto')">
                        {{ $t('Create {count} follow-up event(s)', { count: chainPlanCount }) }}
                    </BaseUIButton>
                </div>
            </template>
            <!-- Kette fertig: statt des Terminformulars die angelegten Termine, jeder öffnet sein Terminfenster -->
            <template v-else-if="chainStartState === 'done'">
                <p v-if="chainSummary.loading" class="text-sm text-text-muted" role="status">{{ $t('Loading event chain …') }}</p>
                <template v-else>
                    <div class="rounded-lg border border-success-border bg-success-surface p-4" role="status">
                        <p class="text-sm font-medium text-success">
                            {{ $t('Event chain "{name}": {count} event(s) created.', { name: chainSummary.ruleName, count: chainSummary.events.length }) }}
                        </p>
                        <p class="mt-1 text-sm text-success">{{ $t('The new events appear in the calendar without reloading.') }}</p>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-text">{{ $t('Created events') }}</h3>
                        <p v-if="openChainEvent" class="mt-0.5 text-xs text-text-muted">{{ $t('Click an event to open it for editing.') }}</p>
                        <ul class="mt-2 space-y-2">
                            <li v-for="entry in chainSummary.events" :key="entry.id">
                                <component
                                    :is="openChainEvent ? 'button' : 'div'"
                                    :type="openChainEvent ? 'button' : undefined"
                                    class="flex w-full flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-border-subtle bg-surface px-3 py-2 text-left text-sm"
                                    :class="openChainEvent ? 'hover:bg-surface-hover' : ''"
                                    :title="openChainEvent ? $t('Open this event') : undefined"
                                    @click="openChainEvent ? jumpToChainEvent(entry) : null"
                                >
                                    <span class="w-28 shrink-0 text-xs text-text-muted">
                                        {{ entry.position > 0 ? $t('Follow-up event {number}', { number: entry.position }) : $t('Initial event') }}
                                    </span>
                                    <span class="min-w-0 flex-1 font-medium text-text">{{ describeChainEvent(entry, $t) }}</span>
                                </component>
                            </li>
                        </ul>
                    </div>
                    <div class="flex justify-end">
                        <BaseUIButton type="button" variant="primary" hide-icon @click="closeChainSummary()">{{ $t('Close') }}</BaseUIButton>
                    </div>
                </template>
            </template>
            <p v-else-if="chainStartState === 'creating'" class="text-sm text-text-muted" role="status">
                {{ $t('Creating follow-up event {step} of {total} …', { step: chain?.step, total: chain?.total }) }}
            </p>
            <!-- Kette mitverschieben: nur auf Bestätigung, mit Vorschau der neuen Zeiten -->
            <template v-else-if="chainStartState === 'shift'">
                <div>
                    <p class="text-sm font-medium text-text">
                        {{ $t('The event was saved {shift}. Move other events of the chain along?', { shift: describeShift(chainShift.delta, $t) }) }}
                    </p>
                    <p class="mt-1 text-sm text-text-muted">
                        {{ $t('The selected events are moved by the same distance. Without your confirmation they stay where they are.') }}
                    </p>
                </div>
                <p v-if="chainShift.loading" class="text-sm text-text-muted">{{ $t('Loading event chain …') }}</p>
                <!-- Der gerade verschobene Termin: gesondert und ohne Auswahl, er ist schon gespeichert -->
                <div v-if="!chainShift.loading && chainShift.movedEvent" class="rounded-lg border border-info/40 bg-info/5 p-3 text-sm">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 font-medium text-text">
                        <span>{{ describeChainMember(chainShift.movedEvent, $t) }}</span>
                        <span v-if="chainShift.movedEvent.is_initial" class="rounded-full bg-info px-2 py-0.5 text-xs font-normal text-white">{{ $t('Initial event') }}</span>
                    </div>
                    <p class="mt-0.5 text-xs text-text-muted">{{ $t('Already moved: this is the event you just saved.') }}</p>
                </div>
                <ul v-if="!chainShift.loading" class="space-y-2">
                    <li
                        v-for="(entry, index) in chainShift.events"
                        :key="entry.id"
                        class="flex items-start gap-3 rounded-lg border border-border-subtle bg-surface p-3"
                        :class="chainShift.selected[index] ? '' : 'opacity-60'"
                    >
                        <BaseCheckbox
                            :model-value="!!chainShift.selected[index]"
                            :disabled="!entry.can_update"
                            class="mt-0.5"
                            @update:model-value="(value) => chainShift.selected[index] = !!value && entry.can_update"
                        />
                        <div class="min-w-0 flex-1 text-sm">
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 font-medium text-text">
                                <span>{{ describeChainMember({ ...entry, start_local: entry.new_start_local, end_local: entry.new_end_local }, $t) }}</span>
                                <span v-if="entry.is_initial" class="rounded-full bg-info px-2 py-0.5 text-xs font-normal text-white">{{ $t('Initial event') }}</span>
                                <span v-if="entry.conflicts > 0" class="rounded-full bg-warning-surface px-2 py-0.5 text-xs font-normal text-warning">
                                    {{ $t('{count} room conflict(s)', { count: entry.conflicts }) }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs text-text-muted">
                                {{ $t('so far: {period}', { period: describeChainPeriod(entry, $t) }) }}
                                <template v-if="!entry.can_update"> · {{ $t('You may not change this event.') }}</template>
                            </p>
                        </div>
                    </li>
                </ul>
                <p v-if="chainShift.error" class="text-sm text-danger">{{ chainShift.error }}</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <BaseUIButton type="button" hide-icon :disabled="chainShift.saving" @click="closeModal(true)">{{ $t('Do not move') }}</BaseUIButton>
                    <BaseUIButton type="button" variant="primary" hide-icon :disabled="!chainShiftCount || chainShift.loading || chainShift.saving" @click="applyChainShift">
                        {{ $t('Move {count} event(s) along', { count: chainShiftCount }) }}
                    </BaseUIButton>
                </div>
            </template>
            <div v-else-if="chainStartState === 'choose'" class="space-y-2">
                <p class="text-sm text-text">{{ $t('Several event chains match this event. Which one do you want to create?') }}</p>
                <button
                    v-for="option in availableChains"
                    :key="option.id"
                    type="button"
                    class="flex w-full items-center justify-between rounded-lg border border-border-subtle px-3 py-2 text-left text-sm hover:bg-surface-hover"
                    @click="beginStartedChain(option)"
                >
                    <span class="font-medium text-text">{{ option.name }}</span>
                    <span class="text-xs text-text-muted">{{ $t('{count} follow-up event(s)', { count: option.steps }) }}</span>
                </button>
            </div>
            <div v-if="['loading', 'none', 'choose'].includes(chainStartState)" class="flex justify-end">
                <BaseUIButton type="button" hide-icon @click="closeModal(false)">{{ $t('Close') }}</BaseUIButton>
            </div>
        </div>

        <div v-else class="space-y-4">

            <!-- Zurück aus der Kettenübersicht: der Ausgangstermin ist schon gespeichert und wird hier nur korrigiert -->
            <div v-if="chainEditingTrigger" class="rounded-lg border border-info-border bg-info-surface/70 px-3 py-2" role="status">
                <div class="text-sm font-semibold text-text">
                    {{ $t('Event chain "{name}": correct initial event', { name: chain?.rule?.name }) }}
                </div>
                <p class="mt-0.5 text-xs text-text-muted">
                    {{ $t('This event is already saved. Save your changes to return to the event chain; the follow-up events are then recalculated.') }}
                </p>
            </div>

            <!-- Terminkette: dieser Folgetermin ist noch nicht angelegt, erst die Bestätigung legt ihn an -->
            <div v-if="chain && chainDraft" class="rounded-lg border border-info-border bg-info-surface/70 px-3 py-2" role="status">
                <div class="text-sm font-semibold text-text">
                    {{ $t('Event chain "{name}": follow-up event {step} of {total}', { name: chain.rule.name, step: chain.step, total: chain.total }) }}
                    <span v-if="chainDraft.label" class="font-normal">· {{ chainDraft.label }}</span>
                </div>
                <p class="mt-0.5 text-xs text-text-muted">
                    {{ $t('This event has not been created yet. Check the pre-filled values and confirm. "Skip" leaves out only this follow-up event. If you decline, the chain ends and no further follow-up events are offered.') }}
                </p>
                <p class="mt-0.5 text-xs text-text-muted">{{ describeDraftDerivation(chainDraft, $t) }}</p>
                <p v-if="chainDraft.derivation?.adjusted" class="mt-0.5 text-xs text-warning">
                    {{ $t('The distances result in an end before the start. The end was set to one hour after the start.') }}
                </p>
                <p v-if="chain.lastWasRequest" class="mt-0.5 text-xs text-text-muted">
                    {{ $t('The previous event was submitted as a room request.') }}
                </p>
            </div>

            <!-- Top Meta + Tip -->
            <div class="flex flex-col gap-2">
                <!-- Herkunft aus einer Terminkette (Prozessbaukasten) -->
                <div
                    v-if="processChain && event?.id"
                    class="rounded-lg border border-border-hairline px-3 py-2 text-[12px] text-text-subtle"
                >
                    <div class="flex flex-wrap items-center gap-x-1.5 gap-y-1">
                        <IconLink class="size-3.5 shrink-0" stroke-width="1.5" />
                        <span class="font-medium text-text">
                            {{ processChain.position > 0
                                ? $t('Follow-up event {position} of event chain "{name}"', { position: processChain.position, name: processChain.rule_name })
                                : $t('Initial event of event chain "{name}"', { name: processChain.rule_name }) }}
                        </span>
                        <button
                            v-if="chainEvents.length > 1"
                            type="button"
                            class="ml-auto underline underline-offset-2 hover:text-text"
                            :aria-expanded="showChainEvents"
                            @click="showChainEvents = !showChainEvents"
                        >
                            {{ showChainEvents
                                ? $t('Hide events of the chain')
                                : $t('Show events of the chain ({count})', { count: chainEvents.length }) }}
                        </button>
                    </div>
                    <p class="mt-1">
                        {{ $t('The events of a chain are independent: if you change or delete this event, the other events of the chain stay as they are. If you move it, you are asked which other events should follow.') }}
                    </p>
                    <ul v-if="showChainEvents" class="mt-2 space-y-1 border-t border-border-hairline pt-2">
                        <li
                            v-for="entry in chainEvents"
                            :key="entry.id"
                            class="flex flex-wrap gap-x-2"
                            :class="entry.current ? 'font-medium text-text' : ''"
                        >
                            <span class="w-28 shrink-0">
                                {{ entry.position > 0 ? $t('Follow-up event {number}', { number: entry.position }) : $t('Initial event') }}
                            </span>
                            <button
                                v-if="openChainEvent && !entry.current"
                                type="button"
                                class="text-left underline underline-offset-2 hover:text-text"
                                :title="$t('Open this event')"
                                @click="jumpToChainEvent(entry)"
                            >
                                {{ describeChainEvent(entry, $t) }}
                            </button>
                            <span v-else>{{ describeChainEvent(entry, $t) }}</span>
                            <span v-if="entry.current">({{ $t('this event') }})</span>
                        </li>
                        <li v-if="deletableChainEvents.length > 1" class="flex flex-wrap items-center gap-x-3 gap-y-1 pt-1">
                            <template v-if="!confirmChainTrash">
                                <button type="button" class="text-danger underline underline-offset-2" @click="confirmChainTrash = true">
                                    {{ $t('Move all {count} events of the chain to the trash', { count: deletableChainEvents.length }) }}
                                </button>
                            </template>
                            <template v-else>
                                <span class="text-text">{{ $t('Really move all {count} events of the chain to the trash? They can be restored from the trash.', { count: deletableChainEvents.length }) }}</span>
                                <button type="button" class="font-medium text-danger underline underline-offset-2" :disabled="isLoading" @click="trashChain">
                                    {{ $t('Yes, move to trash') }}
                                </button>
                                <button type="button" class="underline underline-offset-2" @click="confirmChainTrash = false">{{ $t('Cancel') }}</button>
                            </template>
                        </li>
                    </ul>
                </div>
                <!-- Created by -->
                <div
                    v-if="(isRoomAdmin || hasAdminRole()) && event?.id"
                    class="flex items-center gap-2 text-[12px] text-text-subtle"
                >
                    {{ $t('Created by') }}
                    <UserPopoverTooltip
                        :user="event?.created_by"
                        :id="event?.created_by?.id ?? 'deletedUserTooltip'"
                        height="5"
                        width="5"
                    />
                    <template v-if="event?.occupancy_option && requestedBy">
                        <span class="ml-2">{{ $t('Requested by') }}</span>
                        <UserPopoverTooltip
                            :user="requestedBy"
                            :id="`requestedBy-${requestedBy.id}`"
                            height="5"
                            width="5"
                        />
                    </template>
                </div>
            </div>
            <!-- EDIT MODE -->
            <div v-if="canEdit">

                <!-- Recht „Name, Termintyp und Uhrzeit von Terminen ändern“: alle übrigen Bereiche sind gesperrt -->
                <div
                    v-if="basicsOnly"
                    class="mb-3 rounded-lg border border-border-subtle bg-surface-sunken px-3 py-2 text-[12.5px] text-text-muted"
                    role="status"
                >
                    {{ $t('You can change the name, the event type and the time of this event directly, without a room request. All other details are locked for you because you are not allowed to edit this event.') }}
                </div>

                <!-- Voll bearbeitbar, aber ohne Direktbuchrecht im Raum: was gilt direkt, was wird zur Raumanfrage -->
                <div
                    v-else-if="showRequestRuleHint"
                    class="mb-3 rounded-lg border border-border-subtle bg-surface-sunken px-3 py-2 text-[12.5px] text-text-muted"
                    role="status"
                >
                    <template v-if="canChangeBasicsDirectly">
                        {{ $t('Name, event type and time apply directly, without a room request. If you change the day or the room, the event becomes a room request and is only firmly booked again once it has been confirmed. All other details never trigger a request.') }}
                    </template>
                    <template v-else>
                        {{ $t('This event is firmly booked. If you extend the time or change the day or the room, the event becomes a room request and is only firmly booked again once it has been confirmed. All other details never trigger a request.') }}
                    </template>
                </div>

                <!-- Serie: Tabs (Termin / Serie bzw. Vorschau) + Reichweite der Änderung -->
                <div v-if="showSeriesHeader" class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-[10px] border border-border-subtle bg-surface-sunken px-3 py-2">
                    <div class="inline-flex gap-[2px] rounded-[8px] bg-border-subtle p-[3px]" role="tablist">
                        <button
                            type="button"
                            role="tab"
                            class="inline-flex items-center justify-center h-[26px] px-3 rounded-[6px] text-[12.5px] font-semibold transition"
                            :class="activeTab === 'event' ? 'bg-surface shadow-raised text-text' : 'text-text hover:bg-white/60'"
                            :aria-selected="activeTab === 'event'"
                            @click="activeTab = 'event'"
                        >
                            {{ $t('Event') }}
                        </button>
                        <button
                            type="button"
                            role="tab"
                            class="inline-flex items-center justify-center gap-1.5 h-[26px] px-3 rounded-[6px] text-[12.5px] font-semibold transition"
                            :class="activeTab === 'series' ? 'bg-surface shadow-raised text-text' : 'text-text hover:bg-white/60'"
                            :aria-selected="activeTab === 'series'"
                            @click="activeTab = 'series'"
                        >
                            <IconRepeat class="size-3.5" />
                            {{ isSeriesEvent ? $t('Series') : $t('Preview') }}
                            <span v-if="seriesTabCount !== null" class="inline-flex min-w-[18px] items-center justify-center rounded-full bg-accent-100 px-1.5 text-[11px] text-accent-700">{{ seriesTabCount }}</span>
                        </button>
                    </div>

                    <div v-if="isSeriesEvent" class="flex flex-wrap items-center gap-2" :inert="basicsOnly" :class="{ 'opacity-60': basicsOnly }">
                        <span class="text-[12px] text-text-muted">{{ $t('Changes apply to') }}:</span>
                        <div class="inline-flex gap-[2px] rounded-[8px] bg-border-subtle p-[3px]" role="radiogroup" :aria-label="$t('Changes apply to')">
                            <button
                                v-for="opt in scopeOptions"
                                :key="opt.id"
                                type="button"
                                role="radio"
                                class="inline-flex items-center justify-center h-[26px] px-3 rounded-[6px] text-[12.5px] font-semibold transition"
                                :class="seriesScope === opt.id ? 'bg-surface shadow-raised text-text' : 'text-text hover:bg-white/60'"
                                :aria-checked="seriesScope === opt.id"
                                @click="seriesScope = opt.id"
                            >
                                {{ opt.label }}
                            </button>
                        </div>
                    </div>
                </div>
                <p v-if="isSeriesEvent" class="ui-hint mb-3 -mt-1">{{ scopeHint }}</p>
                <div
                    v-if="isSeriesEvent && notEditableSeriesCount > 0"
                    class="mb-3 rounded-lg border border-warning-border bg-warning-surface px-3 py-2 text-[12.5px] text-warning"
                    role="status"
                >
                    {{ $t('{count} events of this series may not be edited by you. They stay unchanged when you save.', { count: notEditableSeriesCount }, notEditableSeriesCount) }}
                </div>

                <div v-show="activeTab === 'event'">

                <!-- Basics -->
                <section class="pb-4">
                    <h3 class="mb-3 font-lexend font-semibold text-[11px] uppercase tracking-[0.08em] text-accent-600">{{ $t('Basics') }}</h3>

                    <div class="ui-grid-2">
                        <ArtworkBaseListbox
                            v-model="selectedEventType"
                            :items="eventTypes"
                            by="id"
                            option-label="name"
                            option-key="id"
                            label="Event type"
                            :use-translations="false"
                            :show-color-indicator="true"
                            color-property="hex_code"
                        />
                        <ArtworkBaseListbox
                            v-if="statusModule"
                            v-model="selectedEventStatus"
                            :items="eventStatuses"
                            by="id"
                            option-label="name"
                            option-key="id"
                            label="Event Status"
                            :disabled="basicsOnly"
                            :use-translations="false"
                            :show-color-indicator="true"
                            color-property="color"
                        >
                        </ArtworkBaseListbox>
                        <BaseInput
                            v-model="eventName"
                            id="eventTitle"
                            :label="selectedEventType?.individual_name ? $t('Event name') + '*' : $t('Event name')"
                            class="ui-input"
                        />
                    </div>

                    <div class="ui-grid-2 mt-0.5">
                        <p class="ui-error" v-if="errorMsg('eventType')" v-html="errorMsg('eventType')" />
                        <span v-if="statusModule" />
                        <p class="ui-error" v-if="selectedEventType?.individual_name && errorMsg('eventName')" v-html="errorMsg('eventName')" />
                    </div>
                </section>

                <!-- Date & Time -->
                <section class="border-t border-border-hairline py-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h3 class="font-lexend font-semibold text-[11px] uppercase tracking-[0.08em] text-accent-600">{{ $t('Date & Time') }}</h3>
                        <SwitchIconTooltip
                            v-if="!basicsOnly"
                            v-model="shiftPeriodOnStartDateChange"
                            :tooltip-text="$t('Move the end date along when the start date is changed')"
                            :icon="IconArrowsMoveHorizontal"
                            size="sm"
                            @change="onToggleShiftPeriodOnStartDateChange"
                        />
                    </div>

                    <label class="inline-flex items-center gap-2">
                        <input
                            type="checkbox"
                            v-model="allDayEvent"
                            class="ui-checkbox"
                            :disabled="basicsOnly"
                            @change="checkChanges"
                        />
                        <span class="text-[13px] text-text-muted">{{ $t('Full day') }}</span>
                    </label>

                    <div class="ui-grid-2 mt-2">
                        <div class="flex gap-2 items-end">
                            <BaseInput type="date" id="startDate" v-model="startDate" :disabled="basicsOnly" :label="$t('Start')" @change="() => { shiftEndByStartDelta('date'); checkChanges() }" class="ui-input" />
                            <BaseInput
                                v-if="!allDayEvent"
                                type="time"
                                id="startTime"
                                v-model="startTime"
                                :label="$t('Start time')"
                                @change="() => { shiftEndByStartDelta('time'); endAutoFilled = !endTime; checkChanges() }"
                                class="ui-input"
                            />
                        </div>
                        <div class="flex gap-2 items-end">
                            <BaseInput type="date" id="endDate" v-model="endDate" :disabled="basicsOnly" :label="$t('End')" @change="() => { endAutoFilled = false; checkChanges() }" class="ui-input" />
                            <BaseInput
                                v-if="!allDayEvent"
                                type="time"
                                id="endTime"
                                v-model="endTime"
                                :label="$t('End time')"
                                @change="() => { endAutoFilled = false; checkChanges() }"
                                class="ui-input"
                            />
                        </div>
                    </div>

                    <!-- Einlass: optionale Uhrzeit, bezogen auf den Starttag (Instanz-Setting) -->
                    <div class="ui-grid-2 mt-2" v-if="admissionModule" :inert="basicsOnly" :class="{ 'opacity-60': basicsOnly }">
                        <div class="flex gap-2 items-end">
                            <BaseInput
                                type="time"
                                id="admissionTime"
                                v-model="admissionTime"
                                :label="$t('Admission')"
                                class="ui-input"
                            />
                        </div>
                        <div class="flex items-end pb-2 text-[12px] text-text-muted" v-if="startDate && endDate && startDate !== endDate">
                            {{ $t('Refers to the start day') }}
                        </div>
                    </div>

                    <!-- Quick duration pills -->
                    <div class="mt-4 flex flex-wrap items-center gap-2" v-if="startDate && endDate && startTime">
                        <div class="text-[12px] text-text-muted">{{ $t('Duration Shortcuts:')}}</div>
                        <button
                            v-for="m in quickDurations"
                            :key="m"
                            type="button"
                            class="inline-flex items-center rounded-full h-[26px] px-3 text-xs border border-border bg-surface hover:bg-surface-hover disabled:text-text-subtle disabled:cursor-not-allowed"
                            :disabled="!startDate || allDayEvent || !startTime"
                            @click="applyQuickDuration(m)"
                            :aria-label="$t('Set end to {0} minutes after start', [m])"
                            :title="$t('Set end to {0} minutes after start', [m])"
                        >
                            {{ m }} {{ $t('min') }}
                        </button>

                        <!-- optional: Pill mit Standarddauer aus PageProps -->
                        <button
                            v-if="defaultDurationMin > 0 && ![...quickDurations].includes(defaultDurationMin)"
                            type="button"
                            class="inline-flex items-center rounded-full h-[26px] px-3 text-xs border border-accent-200 bg-accent-50 text-accent-700 hover:bg-accent-100 disabled:text-text-subtle disabled:cursor-not-allowed"
                            :disabled="!startDate || allDayEvent || !startTime"
                            @click="applyQuickDuration(defaultDurationMin)"
                            :aria-label="$t('Set end to {0} minutes after start', [defaultDurationMin])"
                            :title="$t('Set end to {0} minutes after start', [defaultDurationMin])"
                        >
                            {{ $t('Default') }}: {{ defaultDurationMin }} {{ $t('min') }}
                        </button>
                    </div>

                    <div class="ui-grid-2">
                        <p class="ui-error" v-if="errorMsg('start')" v-html="errorMsg('start')" />
                        <p class="ui-error" v-if="errorMsg('end')" v-html="errorMsg('end')" />
                    </div>
                    <p v-if="helpTextLengthRoom" class="ui-error mt-1">{{ helpTextLengthRoom }}</p>
                </section>

                <!-- Repeat: Folgetermine einer Terminkette sind nie Serientermine -->
                <section v-if="!chain" class="border-t border-border-hairline py-4" :inert="basicsOnly" :class="{ 'opacity-60': basicsOnly }">
                    <h3 class="mb-3 font-lexend font-semibold text-[11px] uppercase tracking-[0.08em] text-accent-600">{{ $t('Repeat') }}</h3>

                    <div class="flex flex-wrap items-center gap-2">
                        <label class="inline-flex items-center gap-2">
                            <input type="checkbox" v-model="series" class="ui-checkbox" :disabled="seriesLoading" @change="onSeriesToggle" />
                            <span class="text-[13px] text-text-muted">{{ $t('Repeat event') }}</span>
                        </label>
                        <span v-if="!isSeriesEvent" class="ui-hint">{{ $t('Enable if this event should repeat automatically.') }}</span>
                    </div>

                    <!-- Bestehende Serie: Zusammenfassung; Turnus/Ende nur mit Reichweite über den Termin hinaus -->
                    <p v-if="isSeriesEvent && series" class="mt-2 text-[13px] text-text">
                        <IconRepeat class="mr-1 inline size-3.5 align-[-2px] text-accent-600" />
                        {{ seriesSummaryText }}
                    </p>
                    <p v-if="isSeriesEvent && series && seriesFieldsLocked" class="ui-hint mt-1">
                        {{ $t('To change the frequency or the end of the series, choose "This and following" or "Whole series" above.') }}
                    </p>

                    <div v-show="series" class="mt-2 space-y-3" :class="seriesFieldsLocked ? 'pointer-events-none opacity-60' : ''">
                        <div class="ui-grid-2">
                            <ArtworkBaseListbox
                                v-model="selectedFrequency"
                                :items="frequencies"
                                by="id"
                                option-label="name"
                                option-key="id"
                                label="Frequency"
                                :use-translations="false"
                            />
                            <div>
                                <div class="mb-1 inline-flex gap-[2px] rounded-[8px] bg-border-subtle p-[3px]" role="radiogroup" :aria-label="$t('Series ends')">
                                    <button
                                        type="button"
                                        role="radio"
                                        class="inline-flex items-center justify-center h-[24px] px-2.5 rounded-[6px] text-[12px] font-semibold transition"
                                        :class="seriesEndMode === 'date' ? 'bg-surface shadow-raised text-text' : 'text-text hover:bg-white/60'"
                                        :aria-checked="seriesEndMode === 'date'"
                                        @click="seriesEndMode = 'date'"
                                    >
                                        {{ $t('Ends on date') }}
                                    </button>
                                    <button
                                        type="button"
                                        role="radio"
                                        class="inline-flex items-center justify-center h-[24px] px-2.5 rounded-[6px] text-[12px] font-semibold transition"
                                        :class="seriesEndMode === 'count' ? 'bg-surface shadow-raised text-text' : 'text-text hover:bg-white/60'"
                                        :aria-checked="seriesEndMode === 'count'"
                                        @click="seriesEndMode = 'count'"
                                    >
                                        {{ $t('Ends after') }}
                                    </button>
                                </div>
                                <BaseInput
                                    v-if="seriesEndMode === 'date'"
                                    id="seriesEndDate"
                                    type="date"
                                    v-model="seriesEndDate"
                                    :min="startDate || undefined"
                                    :label="$t('End date Repeat event')"
                                    :disabled="seriesFieldsLocked"
                                    class="ui-input"
                                />
                                <BaseInput
                                    v-else
                                    id="seriesOccurrenceCount"
                                    type="number"
                                    min="1"
                                    max="500"
                                    v-model="seriesOccurrenceCount"
                                    :label="$t('Number of events')"
                                    :disabled="seriesFieldsLocked"
                                    class="ui-input"
                                />
                            </div>
                        </div>

                        <!-- Wochentage (nur wöchentlich / alle 2 Wochen) -->
                        <div v-if="showWeekdayPicker">
                            <div class="mb-1 ui-hint">{{ $t('On these weekdays') }}</div>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="wd in weekdayOptions"
                                    :key="wd.id"
                                    type="button"
                                    class="inline-flex h-[28px] min-w-[38px] items-center justify-center rounded-full border px-2.5 text-xs font-medium transition"
                                    :class="[
                                        seriesWeekdays.includes(wd.id) ? 'bg-accent-50 text-accent-700 border-accent-200' : 'bg-surface border-border text-text-muted hover:bg-surface-hover',
                                        wd.id === anchorWeekday ? 'ring-1 ring-accent-300' : '',
                                    ]"
                                    :aria-pressed="seriesWeekdays.includes(wd.id)"
                                    :title="wd.id === anchorWeekday ? $t('Weekday of the first event, always included') : ''"
                                    @click="toggleWeekday(wd.id)"
                                >
                                    {{ wd.label }}
                                </button>
                            </div>
                        </div>

                        <p class="ui-error" v-if="seriesValidationMessage">{{ seriesValidationMessage }}</p>
                    </div>
                </section>

                <!-- Room -->
                <section class="border-t border-border-hairline py-4" :inert="basicsOnly" :class="{ 'opacity-60': basicsOnly }">
                    <h3 class="mb-3 font-lexend font-semibold text-[11px] uppercase tracking-[0.08em] text-accent-600">{{ $t('Room') }}</h3>

                    <div v-if="declinedRoomId" class="flex items-center gap-2 text-[12px] text-danger mb-1">
                        <span>{{ $t('Previously declined from') }}:</span>
                        <span class="font-medium line-through">{{ declinedRoomName }}</span>
                    </div>

                    <div class="mb-1">
                        <span class="ui-hint">{{ $t('Pick a room for this event.') }}</span>
                    </div>

                    <div class="grid grid-cols-1 gap-2 md:grid-cols-[1fr_auto]">
                        <RoomSearch v-if="!selectedRoom" :label="$t('Search for Rooms')" @room-selected="onRoomSelected" />
                        <div v-if="selectedRoom"
                             class="flex items-center gap-1.5 rounded-md border border-border-subtle bg-surface-sunken px-2.5 py-4 text-sm/5 font-semibold text-text"
                        >
                            <span class="truncate">{{ selectedRoom.name }}</span>
                            <button class="ml-0.5 text-text-subtle transition hover:text-danger" @click="removeSelectedRoom" type="button">
                                <IconCircleX class="size-4" />
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="selectedRoom && roomCollisionArray?.[selectedRoom.id] > 0"
                        class="mt-2 rounded-[8px] border border-warning-border bg-warning-surface px-3 py-2 text-[13px] text-warning"
                    >
                        <div class="flex items-center gap-2">
                            <IconAlertTriangle class="size-4 shrink-0" />
                            <span>{{ roomCollisionArray[selectedRoom.id] === 1
                                ? $t('1 potential conflict found with:')
                                : $t('{0} potential conflicts found with:', [roomCollisionArray[selectedRoom.id]]) }}</span>
                        </div>
                        <!-- Konflikt-Details: erst bei Konflikt nachgeladen, höchstens 10 Termine -->
                        <div v-if="collisionDetailsLoading && !collisionDetails" class="mt-1.5 space-y-1.5 pl-6" aria-hidden="true">
                            <div class="h-3 w-4/5 animate-pulse rounded bg-warning-border/60" />
                            <div class="h-3 w-3/5 animate-pulse rounded bg-warning-border/60" />
                        </div>
                        <ul v-else-if="collisionDetails?.events?.length" class="mt-1.5 space-y-1 pl-6" :class="collisionDetailsLoading ? 'opacity-60' : ''">
                            <li v-for="collision in collisionDetails.events" :key="collision.id" class="text-[12px] leading-[18px] text-text">
                                <span class="font-semibold">{{ formatCollisionPeriod(collision, $t('All day')) }}</span>
                                <span> · {{ collision.name || collision.event_type?.name || $t('Event') }}</span>
                                <span v-if="collision.event_type" class="whitespace-nowrap"> ·
                                    <span class="inline-block size-2 rounded-full align-middle" :style="{ backgroundColor: collision.event_type.color || 'transparent' }" />
                                    {{ collision.event_type.name }}
                                </span>
                                <span v-if="collision.project"> · {{ collision.project.name }}</span>
                                <span v-if="collision.is_planning" class="text-text-muted"> ({{ $t('Planned Event') }})</span>
                            </li>
                        </ul>
                        <p v-if="collisionDetails && unlistedCollisionCount(collisionDetails) > 0" class="mt-1 pl-6 text-[12px] text-text-muted">
                            {{ $t('and {0} more', [unlistedCollisionCount(collisionDetails)]) }}
                        </p>
                    </div>

                    <p class="ui-error mt-1" v-if="errorMsg('roomId')" v-html="errorMsg('roomId')" />
                </section>

                <!-- Project -->
                <section class="border-t border-border-hairline py-4" :inert="basicsOnly" :class="{ 'opacity-60': basicsOnly }">
                    <h3 class="mb-3 font-lexend font-semibold text-[11px] uppercase tracking-[0.08em] text-accent-600">{{ $t('Project') }}</h3>

                    <!-- Fehlerhinweis immer oben beim Abschnittstitel anzeigen -->
                    <div class="mt-1">
                        <p class="ui-error" v-if="errorMsg('projectId')" v-html="errorMsg('projectId')" />
                    </div>

                    <!-- Aktivierung -->
                    <label for="showProjectInfo" class="flex items-center gap-2 mt-1 cursor-pointer">
                        <input id="showProjectInfo" type="checkbox" v-model="showProjectInfo" class="ui-checkbox" />
                        <span class="text-[13px] text-text-muted">{{ $t('Enable project assignment') }}</span>
                    </label>

                    <div v-if="showProjectInfo" class="mt-2 space-y-2">

                        <!-- Chip-Ansicht: nur anzeigen, wenn ein bestehendes Projekt ausgewählt ist -->
                        <template v-if="!creatingProject && selectedProject?.id">
                            <div class="ui-project-chip">
                                <div class="min-w-0">
                                    <a
                                        v-if="canAccessProject()"
                                        :href="route('projects.tab', { project: selectedProject.id, projectTab: first_project_calendar_tab_id })"
                                        class="ui-project-link"
                                        :title="selectedProject?.name"
                                    >
                                        {{ selectedProject?.name }}
                                    </a>
                                    <span v-else class="truncate text-sm/5 font-semibold text-text text-text">{{ selectedProject?.name }}</span>
                                    <span v-if="projectGroupLabel" class="ml-2 text-[12px] text-text-muted" :title="projectGroupLabel">
                                        {{ $t('Project group') }}: {{ projectGroupLabel }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button" class="ui-icon-btn" @click="removeProject" :aria-label="$t('Remove project')">
                                        <IconCircleX class="size-4" />
                                    </button>
                                </div>
                            </div>
                        </template>

                        <!-- Segment: Bestehend / Neu (ohne Projektanlage aus Terminen nur Bestehend) -->
                        <div v-if="projectCreationFromEventsEnabled" class="inline-flex gap-[2px] rounded-[8px] bg-border-subtle p-[3px]" role="tablist" aria-label="Project source">
                            <button
                                type="button"
                                class="inline-flex items-center justify-center h-[26px] px-3 rounded-[6px] text-[12.5px] font-semibold transition"
                                :class="!creatingProject ? 'bg-surface shadow-raised text-text' : 'text-text hover:bg-white/60'"
                                role="tab"
                                :aria-selected="!creatingProject"
                                @click="switchToExisting()"
                            >
                                {{ $t('Existing project') }}
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center justify-center h-[26px] px-3 rounded-[6px] text-[12.5px] font-semibold transition"
                                :class="creatingProject ? 'bg-surface shadow-raised text-text' : 'text-text hover:bg-white/60'"
                                role="tab"
                                :aria-selected="creatingProject"
                                @click="switchToNew()"
                            >
                                {{ $t('New project') }}
                            </button>
                        </div>

                        <!-- Inhalt: Bestehend = Suche / Neu = freies Input -->
                        <div>
                            <!-- Bestehendes Projekt: Suche. Hinweis: Chip oben blendet die Suche aus, bis "Ändern" -->
                            <ProjectSearch
                                v-if="!creatingProject && !selectedProject?.id"
                                ref="projectSearchRef"
                                :label="$t('Search for projects')"
                                @project-selected="chooseProjectFromPicker"
                            />

                            <!-- Neues Projekt: freies Feld, keine Bestätigung, NICHT auto-umschalten -->
                            <BaseInput
                                v-if="creatingProject"
                                id="projectName"
                                ref="projectNameRef"
                                :label="$t('New project name')"
                                v-model="projectName"
                                class="ui-input"
                                :placeholder="$t('e.g. The Nutcracker')"
                            />

                            <LastedProjects
                                v-if="!creatingProject && !selectedProject?.id"
                                :limit="10"
                                @select="chooseProjectFromPicker"
                            />
                        </div>

                        <!-- Hinweise/Fehler -->
                        <p class="ui-hint mt-2" v-if="creatingProject">
                            {{ $t('The project will be created when saving the event.') }}
                        </p>
                        <p class="ui-error" v-if="errorMsg('projectName')" v-html="errorMsg('projectName')" />
                    </div>
                </section>


                <!-- Notes / Booking -->
                <section class="border-t border-border-hairline py-4" :inert="basicsOnly" :class="{ 'opacity-60': basicsOnly }">
                    <header class="mb-3 flex items-center gap-2">
                        <h3 class="font-lexend font-semibold text-[11px] uppercase tracking-[0.08em] text-accent-600">{{ $t('Description') }}</h3>
                        <ToolTipComponent
                            :tooltip-text="$t('Other users can see this description in the project\'s event list and in the calendar.')"
                            direction="right"
                            icon="IconInfoCircle"
                            icon-size="h-4 w-4"
                        />
                    </header>

                    <div class="space-y-3">
                        <BaseTextarea
                            :label="$t('What do I need to bear in mind for the event?')"
                            id="description"
                            v-model="description"
                            rows="4"
                            @update:model-value="descriptionTouched = true"
                        />
                        <p v-if="descriptionLoadFailed && !descriptionTouched" class="text-xs text-red-600">
                            {{ $t('The description could not be loaded. Please reopen the event before saving.') }}
                        </p>

                        <!-- Antwort auf die Raumanfrage: nur für Personen, die sie beantworten dürfen, nicht für Anfragende -->
                        <div v-if="answersRoomRequest" class="space-y-2">
                            <BaseTextarea
                                :label="$t('Comment on the booking (inquirer will be notified)')"
                                id="adminComment"
                                v-model="adminComment"
                                rows="3"
                            />

                            <div class="flex flex-wrap items-center gap-x-6 gap-y-1.5">
                                <label class="inline-flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        v-model="accept"
                                        class="ui-checkbox ui-checkbox-emerald"
                                        @change="toggleAccept('accept')"
                                    />
                                    <span class="text-[13px]" :class="accept ? 'text-text' : 'text-text-muted'">{{ $t('Commitments') }}</span>
                                </label>

                                <label class="inline-flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        v-model="optionAccept"
                                        class="ui-checkbox ui-checkbox-amber"
                                        @change="toggleAccept('option')"
                                    />
                                    <span class="text-[13px]" :class="optionAccept ? 'text-text' : 'text-text-muted'">{{ $t('Optional commitment') }}</span>
                                </label>
                            </div>

                            <div v-if="optionAccept" class="max-w-sm">
                                <ArtworkBaseListbox
                                    v-model="optionString"
                                    :items="bookingOptions"
                                    option-label="name"
                                    option-key="name"
                                    by="name"
                                    label="Option"
                                    :use-translations="false"
                                />
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Properties -->
                <section v-if="(event_properties?.length || 0) > 0" class="border-t border-border-hairline py-4" :inert="basicsOnly" :class="{ 'opacity-60': basicsOnly }">
                    <h3 class="mb-3 font-lexend font-semibold text-[11px] uppercase tracking-[0.08em] text-accent-600">{{ $t('Properties') }}</h3>

                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="ep in event_properties"
                            :key="ep.id"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-full h-[26px] px-3 text-xs border transition has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-accent-600"
                            :class="ep.checked ? 'bg-accent-50 text-accent-700 border-accent-200' : 'bg-surface border-border text-text-muted hover:bg-surface-hover'"
                        >
                            <input type="checkbox" v-model="ep.checked" class="sr-only" />
                            <IconCheck v-if="ep.checked" class="size-3.5" />
                            <PropertyIcon :name="ep.icon" class="size-3.5" />
                            <span>{{ ep.name }}</span>
                        </label>
                    </div>
                </section>

                </div>

                <!-- Serien-Tab: Liste aller Termine der Serie (Bearbeiten) bzw. Vorschau (Anlegen) -->
                <div v-if="activeTab === 'series'" class="pb-4">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-lexend font-semibold text-[11px] uppercase tracking-[0.08em] text-accent-600">
                            {{ isSeriesEvent ? $t('Events of this series') : $t('Preview of the series') }}
                        </h3>
                        <span class="ui-hint">{{ seriesSummaryText }}</span>
                    </div>

                    <div v-if="seriesLoading || seriesPreviewLoading" class="py-6 text-center text-[13px] text-text-muted">
                        {{ $t('Loading…') }}
                    </div>
                    <div v-else-if="seriesLoadFailed" class="ui-error py-4">
                        {{ $t('Data could not be loaded.') }}
                    </div>
                    <div v-else-if="!isSeriesEvent && !seriesDefinitionValid" class="py-6 text-center text-[13px] text-text-muted">
                        {{ $t('Choose a frequency and an end for the series to see the preview.') }}
                    </div>
                    <div v-else-if="seriesRows.length === 0" class="py-6 text-center text-[13px] text-text-muted">
                        {{ $t('No events') }}
                    </div>
                    <ul v-else class="max-h-[46vh] overflow-y-auto divide-y divide-border-hairline rounded-[10px] border border-border-subtle">
                        <li
                            v-for="row in seriesRows"
                            :key="row.key"
                            class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-[13px]"
                            :class="[
                                row.isCurrent ? 'bg-accent-50' : '',
                                row.isTrashed || row.isPast ? 'text-text-subtle' : 'text-text',
                                row.isTrashed ? 'line-through decoration-border' : '',
                            ]"
                        >
                            <span class="w-6 shrink-0 text-right text-[11px] tabular-nums text-text-subtle">{{ row.index }}</span>
                            <span class="w-[132px] shrink-0 font-medium">{{ row.dateLabel }}</span>
                            <span class="w-[104px] shrink-0 tabular-nums">{{ row.timeLabel }}</span>
                            <span class="min-w-0 flex-1 truncate text-text-muted">{{ row.roomName ?? '' }}</span>
                            <span class="flex shrink-0 flex-wrap items-center gap-1">
                                <span v-if="row.isCurrent" class="rounded-full bg-accent-600 px-2 py-0.5 text-[11px] font-semibold text-white">{{ $t('This event') }}</span>
                                <span v-if="row.isException" class="rounded-full border border-warning-border bg-warning-surface px-2 py-0.5 text-[11px] text-warning">{{ $t('Deviating') }}</span>
                                <span v-if="row.isTrashed" class="rounded-full border border-border bg-surface px-2 py-0.5 text-[11px] text-text-subtle">{{ $t('In the trash') }}</span>
                                <span v-if="row.shiftsCount > 0" class="rounded-full border border-border bg-surface px-2 py-0.5 text-[11px] text-text-muted" :title="$t('Shifts')">{{ row.shiftsCount }} {{ $t('Shifts') }}</span>
                                <span v-if="row.collisions > 0" class="inline-flex items-center gap-1 rounded-full border border-warning-border bg-warning-surface px-2 py-0.5 text-[11px] text-warning">
                                    <IconAlertTriangle class="size-3" />
                                    {{ $t('{0} potential conflicts detected', [row.collisions]) }}
                                </span>
                            </span>
                            <a
                                v-if="row.id && !row.isCurrent && !row.isTrashed"
                                :href="route('dashboard.redirect-to-calendar', { event: row.id })"
                                class="ml-1 shrink-0 text-[12px] text-accent-600 hover:underline"
                                :title="$t('Show in calendar')"
                            >
                                {{ $t('Show in calendar') }}
                            </a>
                        </li>
                    </ul>
                    <p v-if="seriesPreview?.capped" class="ui-hint mt-2">{{ $t('A series is limited to {0} events.', [500]) }}</p>
                </div>

                <!-- Sticky Action Bar -->
                <div class="ui-footer">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <BaseUIButton
                                v-if="event?.id && canDelete"
                                type="button"
                                variant="danger"
                                hide-icon
                                @click="onDeleteClick"
                            >
                                <IconTrash class="size-4" />
                                {{ $t('Put in the trash') }}
                            </BaseUIButton>
                        </div>

                        <div class="flex items-center gap-2">
                            <span v-if="ticketsReleased" class="text-xs text-secondary">{{ $t('On sale: time and room changes reach the shop. Buyers are not notified automatically.') }}</span>
                            <BaseUIButton v-if="ticketsReleased" type="button" hide-icon @click="showTicketDetails = true">
                                <IconTicket class="size-4" />
                                {{ $t('Ticket details') }}
                            </BaseUIButton>

                            <!-- Kette mit nur einem Folgetermin: ohne Übersicht führt "Zurück" direkt vom Folgetermin zum Ausgangstermin -->
                            <BaseUIButton
                                v-if="canReturnFromDraft"
                                type="button"
                                hide-icon
                                class="mr-auto"
                                :disabled="isLoading"
                                :title="$t('Opens the initial event again so you can correct it. Afterwards you return to this follow-up event.')"
                                @click="editChainTriggerFromDraft"
                            >
                                {{ $t('Back') }}
                            </BaseUIButton>
                            <BaseUIButton v-if="chainEditingTrigger" type="button" hide-icon :disabled="isLoading" @click="returnToChainOverview">
                                {{ $t('Back to event chain without saving') }}
                            </BaseUIButton>
                            <BaseUIButton v-else type="button" hide-icon @click="closeModal(false)">
                                {{ chain ? $t('Decline') : $t('Cancel') }}
                            </BaseUIButton>
                            <BaseUIButton
                                v-if="chain && !chainEditingTrigger"
                                type="button"
                                hide-icon
                                :disabled="isLoading"
                                :title="$t('Leaves out only this follow-up event and continues with the next one.')"
                                @click="skipChainStep"
                            >
                                {{ $t('Skip') }}
                            </BaseUIButton>

                            <!-- Terminkette: speichert den Termin und öffnet danach den ersten Folgetermin -->
                            <template v-if="showChainButton">
                                <!-- Breit genug für lange Regelnamen; in der Liste brechen sie um, statt abgeschnitten zu werden -->
                                <div v-if="availableChains.length > 1" class="w-96 max-w-full" :title="selectedChain?.name">
                                    <ArtworkBaseListbox
                                        v-model="selectedChain"
                                        :items="availableChains"
                                        by="id"
                                        option-label="name"
                                        :enable-search="false"
                                        wrap-option-labels
                                    />
                                </div>
                                <BaseUIButton
                                    type="button"
                                    hide-icon
                                    :disabled="canCreateDirect ? isPrimaryDisabled : requestDisabled"
                                    :title="$t('Saves this event and then opens the first follow-up event, pre-filled. Each follow-up event is only created after you confirm it.')"
                                    @click="saveWithChain"
                                >
                                    {{ chainButtonText }}
                                </BaseUIButton>
                            </template>

                            <BaseUIButton
                                v-if="canCreateDirect"
                                type="button"
                                variant="primary"
                                hide-icon
                                :disabled="isPrimaryDisabled"
                                @click="updateOrCreateEvent()"
                            >
                                {{ primaryButtonText }}
                            </BaseUIButton>
                            <span v-else-if="lacksCreateRight" class="text-xs text-secondary">
                                {{ $t('To create events you need a calendar permission or a role as room admin or requester in this room.') }}
                            </span>
                            <span v-else-if="planningWithoutCreateRight" class="text-xs text-secondary">
                                {{ $t('You lack the permission "Plan directly in the planning calendar" to create planned events in this room.') }}
                            </span>
                            <template v-else>
                                <span v-if="editNeedsApproval" class="max-w-xs text-xs text-secondary">
                                    {{ $t('This change goes beyond the confirmed booking and has to be requested again.') }}
                                </span>
                                <BaseUIButton
                                    type="button"
                                    variant="primary"
                                    hide-icon
                                    :disabled="requestDisabled"
                                    @click="updateOrCreateEvent(true)"
                                >
                                    {{ requestButtonText }}
                                </BaseUIButton>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <!-- READONLY MODE -->
            <div v-else class="py-4">
                <h3 class="mb-3 font-lexend font-semibold text-[11px] uppercase tracking-[0.08em] text-accent-600">{{ $t('Event overview') }}</h3>

                <div class="flex items-center gap-3">
                    <div class="size-9 rounded-full ring-1 ring-border-subtle" :style="{ backgroundColor: selectedEventType?.hex_code }" />
                    <div class="min-w-0">
                        <h2 class="truncate text-[15px] font-semibold text-text">{{ eventName }}</h2>
                        <div class="mt-0.5 flex items-center gap-3 text-[12.5px] text-text-muted">
                            <span>{{ selectedEventType?.name }}</span>
                            <span v-if="selectedEventStatus" class="inline-flex items-center gap-1">
                            <span class="inline-block size-2 rounded-full" :style="{ backgroundColor: selectedEventStatus?.color }"></span>
                                {{ selectedEventStatus?.name }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="mt-3 ui-grid-2">
                    <div class="space-y-1.5">
                        <div class="ui-hint">{{ $t('Date & Time') }}</div>
                        <div class="text-[13px] text-text">
                            <span v-if="startDate === endDate">{{ formatDateGerman(startDate) }} • {{ startTime }} – {{ endTime }}</span>
                            <span v-else>{{ formatDateGerman(startDate) }} {{ startTime }} — {{ formatDateGerman(endDate) }} {{ endTime }}</span>
                        </div>
                        <div class="text-[13px] text-text" v-if="admissionModule && admissionTime">
                            {{ $t('Admission') }}: {{ admissionTime }}
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <div class="ui-hint">{{ $t('Room') }}</div>
                        <div class="text-[13px] text-text">{{ selectedRoom?.name }}</div>
                    </div>
                    <div v-if="selectedProject?.id" class="space-y-1.5">
                        <div class="ui-hint">{{ $t('Project') }}</div>
                        <div class="text-[13px]">
                            <a
                                v-if="canAccessProject()"
                                :href="route('projects.tab', { project: selectedProject.id, projectTab: first_project_calendar_tab_id })"
                                class="text-accent-600 hover:underline"
                            >
                                {{ selectedProject?.name }}
                            </a>
                            <span v-else class="text-text">{{ selectedProject?.name }}</span>
                            <span v-if="projectGroupLabel" class="ml-2 text-text-muted">
                                {{ $t('Project group') }}: {{ projectGroupLabel }}
                            </span>
                        </div>
                    </div>
                </div>

                <div v-if="description" class="mt-3 border-t border-border-subtle pt-3 text-[13px] text-text">
                    {{ description }}
                </div>

                <div v-if="checkedEventProperties.length" class="mt-3 border-t border-border-subtle pt-3">
                    <div class="mb-1 ui-hint">{{ $t('Properties') }}</div>
                    <div class="flex flex-wrap gap-1.5">
            <span
                v-for="(ep, i) in checkedEventProperties"
                :key="ep.id ?? i"
                class="inline-flex items-center gap-1.5 rounded-full border border-border-subtle bg-surface-sunken px-2.5 py-1 text-[12.5px] text-text"
            >
              <component :is="ep.icon" class="size-3.5" />
              <span>{{ ep.name }}</span>
            </span>
                    </div>
                </div>

                <div class="mt-3 flex w-full justify-end">
                    <BaseUIButton type="button" hide-icon @click="closeModal(false)">{{ $t('Close') }}</BaseUIButton>
                </div>
            </div>
        </div>

        <!-- Confirmations / Series -->
        <ConfirmationComponent
            v-if="deleteComponentVisible"
            :confirm="$t('Delete')"
            :titel="$t('Delete event?')"
            :description="$t('Are you sure you want to put the event {0} in the trash? You can restore it within 30 days.', [event?.title ?? ''])"
            @closed="afterConfirm"
        />
    </ArtworkBaseModal>

    <!-- Serientermin löschen: Reichweite wählen -->
    <ArtworkBaseModal
        v-if="showSeriesDeleteModal"
        :title="$t('Put in the trash')"
        :description="$t('This event is part of a series. Which events should be put in the trash?')"
        modal-size="sm:max-w-lg"
        @close="showSeriesDeleteModal = false"
    >
        <div class="mt-4 grid gap-2">
            <button
                v-for="opt in scopeOptions"
                :key="opt.id"
                type="button"
                class="flex w-full flex-col items-start rounded-[10px] border border-border-subtle px-4 py-3 text-left transition hover:border-accent-300 hover:bg-accent-50"
                :disabled="isLoading"
                @click="deleteSeriesScoped(opt.id)"
            >
                <span class="text-[13px] font-semibold text-text">{{ opt.label }}</span>
                <span class="text-[12px] text-text-muted">{{ deleteScopeDescription(opt.id) }}</span>
            </button>
        </div>
        <div class="mt-4 flex justify-end">
            <BaseUIButton type="button" hide-icon @click="showSeriesDeleteModal = false">{{ $t('Cancel') }}</BaseUIButton>
        </div>
    </ArtworkBaseModal>

    <!-- Serie abwählen: Termin lösen oder Serie beenden -->
    <ArtworkBaseModal
        v-if="showSeriesDetachModal"
        :title="$t('Remove from series?')"
        :description="$t('This event is part of a series. What should happen?')"
        modal-size="sm:max-w-lg"
        @close="cancelDetach"
    >
        <div class="mt-4 grid gap-2">
            <button
                type="button"
                class="flex w-full flex-col items-start rounded-[10px] border border-border-subtle px-4 py-3 text-left transition hover:border-accent-300 hover:bg-accent-50"
                :disabled="isLoading"
                @click="confirmDetach('single')"
            >
                <span class="text-[13px] font-semibold text-text">{{ $t('Detach only this event') }}</span>
                <span class="text-[12px] text-text-muted">{{ $t('This event becomes a single event. The other events of the series stay as they are.') }}</span>
            </button>
            <button
                type="button"
                class="flex w-full flex-col items-start rounded-[10px] border border-border-subtle px-4 py-3 text-left transition hover:border-danger hover:bg-danger/5"
                :disabled="isLoading"
                @click="confirmDetach('end')"
            >
                <span class="text-[13px] font-semibold text-text">{{ $t('End the series') }}</span>
                <span class="text-[12px] text-text-muted">{{ $t('All other events of the series ({0}) are put in the trash. This event becomes a single event.', [seriesOtherActiveCount]) }}</span>
            </button>
        </div>
        <div class="mt-4 flex justify-end">
            <BaseUIButton type="button" hide-icon @click="cancelDetach">{{ $t('Cancel') }}</BaseUIButton>
        </div>
    </ArtworkBaseModal>

    <!-- Warnung vor Turnus-/Ende-Änderung -->
    <ArtworkBaseModal
        v-if="showSeriesImpactModal"
        :title="$t('Change series?')"
        :description="seriesImpact?.rebuild
            ? $t('Changing the frequency re-creates the future events of the series from this event on.')
            : $t('Changing the end of the series adds or removes events at the end of the series.')"
        modal-size="sm:max-w-lg"
        @close="showSeriesImpactModal = false"
    >
        <ul class="mt-4 space-y-1.5 text-[13px] text-text">
            <li v-if="seriesImpact?.trash > 0" class="flex items-start gap-2">
                <IconAlertTriangle class="mt-0.5 size-4 shrink-0 text-warning" />
                <span>{{ $t('{0} events are put in the trash', [seriesImpact.trash]) }}<span v-if="seriesImpact?.shifts > 0">, {{ $t('including {0} shifts', [seriesImpact.shifts]) }}</span>.</span>
            </li>
            <li v-if="seriesImpact?.create > 0" class="flex items-start gap-2">
                <IconRepeat class="mt-0.5 size-4 shrink-0 text-accent-600" />
                <span>{{ $t('{0} events are created', [seriesImpact.create]) }}.</span>
            </li>
            <li v-if="seriesImpact?.exceptions > 0" class="flex items-start gap-2">
                <IconCheck class="mt-0.5 size-4 shrink-0 text-success" />
                <span>{{ $t('{0} individually adjusted events are kept', [seriesImpact.exceptions]) }}.</span>
            </li>
            <li class="flex items-start gap-2 text-text-muted">
                <IconCheck class="mt-0.5 size-4 shrink-0" />
                <span>{{ $t('Events in the trash can be restored. No date is created twice.') }}</span>
            </li>
        </ul>
        <div class="mt-6 flex justify-end gap-2">
            <BaseUIButton type="button" variant="secondary" hide-icon @click="showSeriesImpactModal = false">{{ $t('Cancel') }}</BaseUIButton>
            <BaseUIButton type="button" variant="primary" hide-icon :disabled="isLoading" @click="confirmSeriesImpactAndSave">{{ $t('Apply changes') }}</BaseUIButton>
        </div>
    </ArtworkBaseModal>

    <TicketingSalesModal
        v-if="showTicketDetails"
        :event-id="props.event.id"
        :description="props.event.eventName || props.event.title || ''"
        @close="showTicketDetails = false"
    />


    <!-- Confirm: Verschiebung löst Einzeltag-Projektzuordnungen auf -->
    <ArtworkBaseModal
        v-if="showAssignmentImpactModal"
        :title="$t('Dissolve project assignments?')"
        :description="$t('If you move this event, the following project assignments will be dissolved because they fall outside the new project period.')"
        modal-size="sm:max-w-lg"
        @close="showAssignmentImpactModal = false"
    >
        <div class="mt-4 space-y-2">
            <div
                v-for="(affected, index) in assignmentImpactList"
                :key="index"
                class="flex items-start gap-2 rounded-lg border border-border-subtle bg-surface-sunken/70 px-3 py-2 text-xs text-text-muted"
            >
                <span class="mt-1 inline-flex h-1.5 w-1.5 shrink-0 rounded-full" :class="affected.type === 'wish' ? 'bg-success' : 'bg-danger'"></span>
                <span>
                    <span class="font-medium" :class="affected.type === 'wish' ? 'italic' : ''">{{ affected.worker_name }}</span>
                    <span v-if="affected.type === 'wish'" class="italic"> ({{ $t('Wish') }})</span>
                    <span class="text-text-subtle"> &middot; {{ affected.dates.join(', ') }}</span>
                </span>
            </div>
        </div>
        <div class="flex justify-end gap-2 mt-6">
            <BaseUIButton type="button" variant="secondary" hide-icon @click="showAssignmentImpactModal = false">
                {{ $t('Cancel') }}
            </BaseUIButton>
            <BaseUIButton type="button" variant="primary" hide-icon @click="confirmAssignmentImpactAndSave">
                {{ $t('Move anyway') }}
            </BaseUIButton>
        </div>
    </ArtworkBaseModal>

    <!-- Bestätigungsdialog beim Schließen -->
    <ArtworkBaseModal
        v-if="showDiscardConfirmation"
        @close="showDiscardConfirmation = false"
        modal-size="sm:max-w-md"
        :title="$t('Discard data')"
        :description="$t('Should the entered data be discarded?')"
    >
        <div class="flex justify-end gap-3 mt-4">
            <button
                type="button"
                class="inline-flex items-center rounded-lg px-4 py-2 text-sm font-medium text-text-muted hover:bg-surface-sunken transition"
                @click="showDiscardConfirmation = false"
            >
                {{ $t('No, continue editing') }}
            </button>
            <button
                type="button"
                class="inline-flex items-center rounded-lg bg-danger px-4 py-2 text-sm font-semibold text-white hover:bg-danger transition"
                @click="confirmDiscard"
            >
                {{ $t('Discard') }}
            </button>
        </div>
    </ArtworkBaseModal>
</template>


<script setup>
import {computed, inject, nextTick, onBeforeUnmount, onMounted, ref, watch} from 'vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import dayjs from 'dayjs'
import { can } from 'laravel-permission-to-vuejs'
import { mayCreateEventIn } from '@/Helper/roomAdminRights.js'
import { changeNeedsApproval, requestSubmittedKind } from '@/Helper/roomChangeApproval.js'
import { notEditableSeriesEventsInScope } from '@/Helper/seriesEditRights.js'

import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import TicketingSalesModal from '@/Pages/Projects/Tab/Components/Ticketing/TicketingSalesModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import FormButton from '@/Layouts/Components/General/Buttons/FormButton.vue'
import UserPopoverTooltip from '@/Layouts/Components/UserPopoverTooltip.vue'
import NewUserToolTip from '@/Layouts/Components/NewUserToolTip.vue'
import ConfirmationComponent from '@/Layouts/Components/ConfirmationComponent.vue'
import ProjectSearch from '@/Components/SearchBars/ProjectSearch.vue'
import RoomSearch from '@/Components/SearchBars/RoomSearch.vue'

import { IconAlertTriangle, IconArrowsMoveHorizontal, IconCheck, IconChevronUp, IconCircleX, IconLink, IconRepeat, IconTicket, IconTrash } from '@tabler/icons-vue'
import SwitchIconTooltip from '@/Artwork/Toggles/SwitchIconTooltip.vue'
import { useEvent } from '@/Composeables/Event.js'
import { ticketingActive, ticketingMoveHeaders } from '@/Composeables/useTicketingMove.js'
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import {useI18n} from "vue-i18n";
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import BasePageTitle from "@/Artwork/Titles/BasePageTitle.vue";
import LastedProjects from "@/Artwork/LastedProjects.vue";
import { defaultSeriesEndDate, followStartDate } from '@/Helper/seriesEndDateDefault.js'
import { collisionDetailsKey, formatCollisionPeriod, unlistedCollisionCount } from '@/Helper/collisionDetails.js'
import {
    fetchChainEvent,
    fetchEventChainStep,
    matchEventChains,
    newChainId,
    previewChainShift,
    previewEventChainForEvent,
    shiftChainEvents,
    startEventChainWithExisting,
} from '@/Composeables/useEventChain.js'
import EventChainStepList from '@/Pages/Settings/ProcessBuilder/EventChainStepList.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import { createdChainEntries, describeChainEvent, describeChainMember, describeChainPeriod, describeDraftDerivation, describeShift, nextPlannedStep, wallClockMinutes } from '@/Helper/processChain.js'
const { t } = useI18n(), $t = t;
const props = defineProps({
    showHints: { type: Boolean, default: false },
    eventTypes: { type: Array, required: true },
    // Rooms can arrive a bit later depending on the caller. Provide a safe default.
    rooms: { type: Array, required: false, default: () => [] },
    isAdmin: { type: Boolean, default: false },
    event: { type: [Object, Boolean], default: null, required: false },
    project: { type: Object, default: null },
    wantedRoomId: { type: [Number, String], default: null },
    roomCollisions: { type: Object, default: () => ({}) },
    showComments: { type: Boolean, default: false },
    first_project_calendar_tab_id: { type: [Number, String], required: true },
    usedInBulkComponent: { type: Boolean, default: false },
    requiresAxiosRequests: { type: Boolean, default: false },
    calendarProjectPeriod: { type: Boolean, default: false },
    eventStatuses: { type: Array, default: () => [] },
    isPlanning: { type: Boolean, default: false },
    wantedDate: { type: String, default: null },
    // Im Kalender aufgezogener Zeitraum ("HH:MM") für einen neuen Termin am wantedDate
    wantedStartTime: { type: String, default: null },
    wantedEndTime: { type: String, default: null },
    declinedRoomId: { type: [Number, String], default: null },
    // Terminkette nachträglich starten: gespeicherter Ausgangstermin { id, eventTypeId, roomId }
    chainStartEvent: { type: Object, default: null },
})
const emit = defineEmits(['closed'])

const page = usePage()
const statusModule = computed(() => page.props.event_status_module)
const admissionModule = computed(() => page.props.event_admission_module)
const { getDaysOfEvent } = useEvent()
const event_properties = inject('event_properties', [])

// --- State
const submit = ref(true)
const startDate = ref(null)
const startTime = ref(null)
const endDate = ref(null)
const endTime = ref(null)
const admissionTime = ref(null)
const oldStartDate = ref(null)
const oldStartTime = ref(null)
const oldEndDate = ref(null)
const oldEndTime = ref(null)

// Bearbeitungsverhalten beim Ändern des Startdatums: Zeitraum mitverschieben (true)
// oder Enddatum fixiert lassen (false, Standard). Persistiertes User-Setting;
// im Bulk-Kontext wird die von BulkBody bereitgestellte Ref geteilt, damit beide
// Umschalter synchron bleiben.
const injectedShiftPeriod = inject('shiftPeriodOnStartDateChange', null)
// Serien-Änderungen (Löschen, Beenden, Bearbeiten mehrerer Termine) senden kein Live-Update je Termin:
// im Kalender danach selbst nachladen
const calendarRefetchLoadedMonths = inject('calendarRefetchLoadedMonths', null)
function refetchCalendarAfterSeriesChange() {
    if (typeof calendarRefetchLoadedMonths === 'function') calendarRefetchLoadedMonths()
}
const shiftPeriodOnStartDateChange = injectedShiftPeriod
    ?? ref(usePage().props.auth.user?.shift_period_on_start_date_change ?? false)

const onToggleShiftPeriodOnStartDateChange = () => {
    axios.patch(
        route('user.update.shift_period_on_start_date_change', {user: usePage().props.auth.user.id}),
        {shift_period_on_start_date_change: shiftPeriodOnStartDateChange.value}
    ).catch((e) => console.error('shift-period-setting:patch-failed', e))
}

const showTicketDetails = ref(false)
/* Only a released date has ticket details; the answer costs nothing when there are none. */
const ticketsReleased = ref(false)
watch(() => props.event?.id, async (eventId) => {
    ticketsReleased.value = false
    if (!eventId || !ticketingActive()) return
    try {
        const { data } = await axios.get(route('ticketing.sales', eventId), { params: { only_state: 1 } })
        ticketsReleased.value = data.released === true
    } catch {
        ticketsReleased.value = false
    }
}, { immediate: true })

// --- Wiederholungstermine (KONZEPT_Wiederholungstermine.md)
const series = ref(false)
const seriesEndDate = ref(null)
const frequencies = computed(() => [
    { id: 1, name: $t('Daily') },
    { id: 2, name: $t('Weekly') },
    { id: 3, name: $t('Every 2 weeks') },
    { id: 4, name: $t('Monthly') },
])
const selectedFrequency = ref(frequencies.value[1])
// Ende: Datum ODER Anzahl Termine
const seriesEndMode = ref('date')
const seriesOccurrenceCount = ref(10)
// ISO-Wochentage 1..7, nur bei wöchentlich / alle 2 Wochen
const seriesWeekdays = ref([])
// Reichweite beim Bearbeiten eines Serientermins
const seriesScope = ref('single')
const activeTab = ref('event')
// Definition + alle Termine der Serie (beim Öffnen nachgeladen, hält das Kalender-Paket schlank)
const seriesInfo = ref(null)
const seriesLoading = ref(false)
const seriesLoadFailed = ref(false)
let initialSeriesDefinition = null
// Vorschau beim Anlegen
const seriesPreview = ref(null)
const seriesPreviewLoading = ref(false)
let seriesPreviewTimer = null
// Dialoge
const showSeriesDeleteModal = ref(false)
const showSeriesDetachModal = ref(false)
const showSeriesImpactModal = ref(false)
const seriesImpact = ref(null)
let seriesImpactConfirmed = false

const WEEKDAY_KEYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']
const weekdayOptions = computed(() => WEEKDAY_KEYS.map((key, i) => ({ id: i + 1, label: $t(key) })))
const isSeriesEvent = computed(() => !!props.event?.id && !!props.event?.is_series)
const showSeriesHeader = computed(() => isSeriesEvent.value || (!props.event?.id && series.value))
const seriesFieldsLocked = computed(() => isSeriesEvent.value && (seriesScope.value === 'single' || seriesLoading.value || seriesLoadFailed.value))
const showWeekdayPicker = computed(() => [2, 3].includes(selectedFrequency.value?.id))
const anchorWeekday = computed(() => {
    const d = dayjs(startDate.value)
    return d.isValid() ? ((d.day() + 6) % 7) + 1 : null
})
const scopeOptions = computed(() => [
    { id: 'single', label: $t('Only this event') },
    { id: 'following', label: $t('This and following') },
    { id: 'all', label: $t('Whole series') },
])
const scopeHint = computed(() => {
    if (seriesScope.value === 'following') return $t('Changes apply to this and all following events of the series. Changed times are applied as a shift.')
    if (seriesScope.value === 'all') return $t('Changes apply to all events of the series, including past ones. Changed times are applied as a shift.')
    return $t('Changes apply only to this event. Changing date, time or room makes it a deviating event of the series.')
})
const seriesDefinitionValid = computed(() => {
    if (!series.value || !selectedFrequency.value) return false
    if (seriesEndMode.value === 'count') {
        const n = Number(seriesOccurrenceCount.value)
        return Number.isInteger(n) && n >= 1 && n <= 500
    }
    if (!seriesEndDate.value) return false
    return !startDate.value || seriesEndDate.value >= startDate.value
})
const seriesValidationMessage = computed(() => {
    if (!series.value || seriesFieldsLocked.value) return ''
    if (seriesEndMode.value === 'count') {
        const n = Number(seriesOccurrenceCount.value)
        return Number.isInteger(n) && n >= 1 && n <= 500 ? '' : $t('Please enter a number between 1 and 500.')
    }
    if (!seriesEndDate.value) return $t('Please choose an end date for the series.')
    if (startDate.value && seriesEndDate.value < startDate.value) return $t('The end of the series must not be before the start of the event.')
    return ''
})
function normalizedWeekdays() {
    if (!showWeekdayPicker.value) return null
    const set = new Set(seriesWeekdays.value.map(Number))
    if (anchorWeekday.value) set.add(anchorWeekday.value)
    const list = [...set].sort((a, b) => a - b)
    return list.length === 1 && list[0] === anchorWeekday.value ? null : list
}
function currentSeriesDefinition() {
    return {
        frequency: selectedFrequency.value?.id ?? null,
        end_date: seriesEndMode.value === 'date' ? (seriesEndDate.value || null) : null,
        weekdays: normalizedWeekdays(),
        occurrence_count: seriesEndMode.value === 'count' ? Number(seriesOccurrenceCount.value) : null,
    }
}
function seriesDefinitionChanged() {
    return initialSeriesDefinition !== null && JSON.stringify(currentSeriesDefinition()) !== initialSeriesDefinition
}
const activeSeriesOccurrences = computed(() => (seriesInfo.value?.occurrences ?? []).filter(o => !o.isTrashed))
const seriesOtherActiveCount = computed(() => activeSeriesOccurrences.value.filter(o => !o.isCurrent).length)
// Serientermine im gewählten Bereich, die die Person nicht bearbeiten darf: sie bleiben beim Speichern unverändert
const notEditableSeriesCount = computed(() => isSeriesEvent.value ? notEditableSeriesEventsInScope(seriesInfo.value?.occurrences, seriesScope.value) : 0)
const seriesTabCount = computed(() => {
    if (isSeriesEvent.value) return seriesInfo.value ? activeSeriesOccurrences.value.length : null
    return seriesPreview.value?.total ?? null
})
const seriesSummaryText = computed(() => {
    if (!series.value) return ''
    let text = selectedFrequency.value?.name ?? ''
    const weekdays = normalizedWeekdays()
    if (weekdays) text += ' (' + weekdays.map(d => $t(WEEKDAY_KEYS[d - 1])).join(', ') + ')'
    if (seriesEndMode.value === 'count') text += ' · ' + $t('{0} events', [Number(seriesOccurrenceCount.value) || 0])
    else if (seriesEndDate.value) text += ' · ' + $t('until {0}', [convertDateFormat(seriesEndDate.value)])
    const count = isSeriesEvent.value ? activeSeriesOccurrences.value.length : seriesPreview.value?.total
    if (seriesEndMode.value !== 'count' && count) text += ' · ' + $t('{0} events', [count])
    return text
})
function weekdayLabelOf(dateString) {
    const d = dayjs(dateString)
    return d.isValid() ? $t(WEEKDAY_KEYS[(d.day() + 6) % 7]) : ''
}
function occurrenceRow(o, index, extra = {}) {
    const start = dayjs(o.start)
    const end = dayjs(o.end)
    const sameDay = start.format('YYYY-MM-DD') === end.format('YYYY-MM-DD')
    return {
        key: o.id ?? o.start,
        id: o.id ?? null,
        index,
        dateLabel: `${weekdayLabelOf(o.start)}, ${start.format('DD.MM.YYYY')}`,
        timeLabel: o.allDay ? $t('Full day') : (sameDay ? `${start.format('HH:mm')}–${end.format('HH:mm')}` : `${start.format('HH:mm')} – ${end.format('DD.MM. HH:mm')}`),
        roomName: o.roomName ?? null,
        isCurrent: !!o.isCurrent,
        isException: !!o.isException,
        isTrashed: !!o.isTrashed,
        isPast: !!o.isPast,
        shiftsCount: o.shiftsCount ?? 0,
        collisions: o.collisions ?? 0,
        ...extra,
    }
}
const seriesRows = computed(() => {
    if (isSeriesEvent.value) {
        return (seriesInfo.value?.occurrences ?? []).map((o, i) => occurrenceRow(o, i + 1))
    }
    return (seriesPreview.value?.occurrences ?? []).map((o, i) => occurrenceRow(
        { ...o, allDay: allDayEvent.value, roomName: selectedRoom.value?.name ?? null },
        i + 1,
        { isCurrent: i === 0 }
    ))
})
function toggleWeekday(id) {
    if (id === anchorWeekday.value) return
    const idx = seriesWeekdays.value.indexOf(id)
    if (idx >= 0) seriesWeekdays.value.splice(idx, 1)
    else seriesWeekdays.value.push(id)
}
function applySeriesDefinition(def) {
    if (!def) return
    const found = frequencies.value.find(f => f.id === def.frequency_id)
    if (found) selectedFrequency.value = found
    seriesWeekdays.value = Array.isArray(def.weekdays) ? [...def.weekdays] : []
    if (def.occurrence_count) {
        seriesEndMode.value = 'count'
        seriesOccurrenceCount.value = def.occurrence_count
        seriesEndDate.value = def.end_date ?? null
    } else {
        seriesEndMode.value = 'date'
        seriesEndDate.value = def.end_date ?? null
        seriesOccurrenceCount.value = seriesInfo.value?.counts?.active ?? 10
    }
    initialSeriesDefinition = JSON.stringify(currentSeriesDefinition())
}
async function loadSeriesInfo() {
    seriesInfo.value = null
    seriesLoadFailed.value = false
    initialSeriesDefinition = null
    if (!props.event?.id || !props.event?.is_series) return
    seriesLoading.value = true
    try {
        const { data } = await axios.get(route('events.series.show', { event: props.event.id }))
        seriesInfo.value = data
        applySeriesDefinition(data.series)
    } catch {
        seriesLoadFailed.value = true
    } finally {
        seriesLoading.value = false
    }
}
function scheduleSeriesPreview() {
    clearTimeout(seriesPreviewTimer)
    if (isSeriesEvent.value || !series.value || !seriesDefinitionValid.value) {
        seriesPreview.value = null
        return
    }
    seriesPreviewTimer = setTimeout(fetchSeriesPreview, 350)
}
async function fetchSeriesPreview() {
    const start = formatDate(startDate.value, allDayEvent.value ? '00:00' : startTime.value)
    const end = formatDate(endDate.value, allDayEvent.value ? '23:59' : endTime.value)
    if (!start || !end) return
    seriesPreviewLoading.value = true
    try {
        const { data } = await axios.post(route('events.series.preview'), {
            start,
            end,
            roomId: selectedRoom.value?.id ?? null,
            ...seriesDefinitionPayload(),
        }, { skipErrorToast: true }) // Lesezugriff im Hintergrund (Vorschau beim Tippen)
        seriesPreview.value = data
    } catch {
        seriesPreview.value = null
    } finally {
        seriesPreviewLoading.value = false
    }
}
function seriesDefinitionPayload() {
    return {
        seriesFrequency: selectedFrequency.value?.id ?? null,
        seriesEndDate: seriesEndMode.value === 'date' ? (seriesEndDate.value || null) : null,
        seriesWeekdays: showWeekdayPicker.value ? seriesWeekdays.value.map(Number) : null,
        seriesOccurrenceCount: seriesEndMode.value === 'count' ? Number(seriesOccurrenceCount.value) : null,
    }
}
// Serie abwählen: nie still löschen – Rückfrage „lösen“ oder „beenden“
function onSeriesToggle() {
    if (isSeriesEvent.value && !series.value) {
        series.value = true
        showSeriesDetachModal.value = true
        return
    }
    prefillSeriesEndDate()
}
/**
 * Beim Anhaken von „Wiederholungstermin“ steht im Enddatum das Startdatum des Termins statt eines leeren Felds,
 * dessen Datumsauswahl beim heutigen Tag aufging.
 */
function prefillSeriesEndDate() {
    const prefill = defaultSeriesEndDate(series.value, seriesEndDate.value, startDate.value)
    if (prefill) seriesEndDate.value = prefill
}
// Neue Serie: ein vorbelegtes Enddatum zieht mit, wenn das Startdatum danach noch geändert wird
watch(startDate, (newStart, previousStart) => {
    if (!series.value || isSeriesEvent.value || seriesEndMode.value !== 'date') return
    const followed = followStartDate(seriesEndDate.value, previousStart, newStart)
    if (followed) seriesEndDate.value = followed
})
function cancelDetach() {
    showSeriesDetachModal.value = false
}
async function confirmDetach(mode) {
    isLoading.value = true
    try {
        await axios.post(route('events.series.detach', { event: props.event.id }), { mode })
        if (mode === 'end') refetchCalendarAfterSeriesChange()
        showSeriesDetachModal.value = false
        isLoading.value = false
        closeModal(true)
    } catch (e) {
        isLoading.value = false
        error.value = e?.response?.data?.errors ?? e
    }
}
function onDeleteClick() {
    if (isSeriesEvent.value) showSeriesDeleteModal.value = true
    else deleteComponentVisible.value = true
}
function deleteScopeDescription(scope) {
    if (scope === 'single') return $t('Only this event is put in the trash.')
    const currentStart = props.event?.start ?? ''
    const following = activeSeriesOccurrences.value.filter(o => o.isCurrent || o.start >= currentStart).length
    if (scope === 'following') return $t('This and all following events of the series ({0}).', [following])
    return $t('All events of the series ({0}).', [activeSeriesOccurrences.value.length])
}
async function deleteSeriesScoped(scope) {
    isLoading.value = true
    try {
        if (scope === 'single') await axios.delete(`/events/${props.event.id}`)
        else {
            await axios.delete(route('events.series.delete', { event: props.event.id }), { data: { scope } })
            refetchCalendarAfterSeriesChange()
        }
        showSeriesDeleteModal.value = false
        isLoading.value = false
        closeModal(true)
    } catch (e) {
        isLoading.value = false
        error.value = e?.response?.data?.errors ?? e
    }
}
// Warnung vor Turnus-/Ende-Änderung (Dry-Run im Backend)
async function checkSeriesImpact() {
    if (!isSeriesEvent.value || seriesScope.value === 'single' || !series.value || seriesImpactConfirmed) return true
    if (!seriesDefinitionValid.value || !seriesDefinitionChanged()) return true
    try {
        const { data } = await axios.post(route('events.series.impact', { event: props.event.id }), seriesDefinitionPayload(), { skipErrorToast: true }) // Dry-Run, Speichern meldet selbst
        if (data?.changed && (data.trash > 0 || data.create > 0 || data.rebuild)) {
            seriesImpact.value = data
            showSeriesImpactModal.value = true
            return false
        }
    } catch {
        // Der Precheck darf das Speichern nie blockieren
    }
    return true
}
async function confirmSeriesImpactAndSave() {
    seriesImpactConfirmed = true
    showSeriesImpactModal.value = false
    await doSaveEvent()
}
// Zeitraum, den der Kalender nach dem Schließen neu laden soll
function affectedDayRange() {
    let from = startDate.value
    let to = endDate.value
    const push = (d) => {
        if (!d) return
        const day = String(d).slice(0, 10)
        if (!from || day < from) from = day
        if (!to || day > to) to = day
    }
    push(oldStartDate.value)
    push(oldEndDate.value)
    if (series.value && seriesEndMode.value === 'date') push(seriesEndDate.value)
    if (isSeriesEvent.value) {
        push(seriesInfo.value?.counts?.first)
        push(seriesInfo.value?.counts?.last)
    } else if (series.value) {
        const last = seriesPreview.value?.occurrences?.at(-1)?.start
        push(last)
    }
    return [from, to]
}

const projectName = ref(null)
const title = ref(null)
const isOption = ref(null)
const eventName = ref(null)
const selectedEventType = ref(props.eventTypes?.[0] ?? null)
const selectedEventStatus = ref(props.eventStatuses?.find(s => s.default) ?? props.eventStatuses?.[0] ?? null)

const showProjectInfo = ref(Boolean(props.project) || (props.calendarProjectPeriod && page.props.auth.user.calendar_settings.time_period_project_id))
const allDayEvent = ref(!!usePage().props.event_all_day_default)
const selectedProject = ref(null)
const selectedRoom = ref(null)
// Nur ein bewusst entfernter Raum wird als null gesendet – ist der Raum des Termins nicht in der
// Raumliste (z. B. im Papierkorb), bleibt das Feld leer, darf den Raum beim Speichern aber nicht löschen
const roomRemovedByUser = ref(false)
function removeSelectedRoom() {
    selectedRoom.value = null
    roomRemovedByUser.value = true
}
const error = ref(null)
const creatingProject = ref(false)
// Kalender-Einstellung: ohne Projektanlage aus Terminen nur bestehende Projekte verknüpfen
const projectCreationFromEventsEnabled = computed(() => page.props.project_creation_from_events_enabled !== false)
const description = ref(null)
// Der Kalender liefert den Beschreibungs-Volltext nur mit, wenn die Anzeige-
// einstellung ihn in der Kachel zeigt. Sonst wird er beim Oeffnen nachgeladen —
// ohne das wuerde Speichern einen vorhandenen Text ueberschreiben.
const descriptionTouched = ref(false)
const descriptionLoadFailed = ref(false)
let descriptionRequest = null

// Zeit-/Projekt-Stand beim Oeffnen (Snapshot passiert in openModal). Muss VOR
// loadFullDescription deklariert sein: der immediate-Watcher auf props.event
// ruft openModal -> loadFullDescription bereits waehrend des setup() auf —
// eine spaetere const-Deklaration crasht dort mit einem TDZ-ReferenceError
// und das Termin-Modal oeffnet gar nicht.
const initialTiming = ref(null)

function loadFullDescription() {
    descriptionTouched.value = false
    descriptionLoadFailed.value = false
    descriptionRequest = null
    initialTiming.value = null
    approvedBooking.value = null
    requestedBy.value = null
    if (!props.event?.id) return

    const prefilled = description.value
    descriptionRequest = axios.get(route('events.description', { event: props.event.id }))
        .then(({ data }) => {
            // Nur uebernehmen, wenn zwischenzeitlich niemand getippt hat
            if (!descriptionTouched.value && description.value === prefilled) {
                description.value = data?.description ?? ''
            }
            if (typeof data?.can_update === 'boolean') {
                // Ohne volles Bearbeiten-Recht öffnet das kleinere Recht das Formular mit gesperrten Bereichen
                basicsOnly.value = !data.can_update && data.can_update_basics === true
                canEdit.value = data.can_update || basicsOnly.value
            }
            if (typeof data?.can_answer_room_request === 'boolean') {
                canAnswerRoomRequest.value = data.can_answer_room_request
            }
            canDelete.value = data?.can_delete === true
            approvedBooking.value = data?.approved_booking ?? null
            processChain.value = data?.process_chain ?? null
            requestedBy.value = data?.requested_by ?? null
        })
        .catch(() => { descriptionLoadFailed.value = true })
        .finally(() => { descriptionRequest = null })
}

// Vor dem Speichern muss der Volltext stehen, sonst geht er verloren.
async function ensureDescriptionLoaded() {
    if (descriptionTouched.value) return true
    if (descriptionRequest) await descriptionRequest
    if (!descriptionLoadFailed.value) return true

    loadFullDescription()
    if (descriptionRequest) await descriptionRequest
    return !descriptionLoadFailed.value
}
const canEdit = ref(false)
// Nur Terminname, Termintyp und Uhrzeit änderbar (EventPolicy::updateBasics ohne EventPolicy::update)
const basicsOnly = ref(false)
// Zusagen, optional zusagen und der Kommentar der Raumverwaltung: nur wer die Raumanfrage beantworten darf
// (EventPolicy::answerRoomRequest), nicht die anfragende Person selbst
const canAnswerRoomRequest = ref(false)
// Ergebnis der EventPolicy (can_delete): der Knopf hing an einem Feld, das nie gesetzt wurde
const canDelete = ref(false)
const declinedRoomId = ref(null)
const deleteComponentVisible = ref(false)
const adminComment = ref('')
const optionString = ref(null)
const accept = ref(true)
const optionAccept = ref(false)
const roomCollisionArray = ref(props.roomCollisions ?? {})
const helpTextLengthRoom = ref('')
const initialRoomId = ref(null)
const showRejections = ref(false)
const isLoading = ref(false)
const requestSubmitted = ref(false)
// 'new' (Termin als Raumanfrage angelegt) | 'change' (Änderung als Raumanfrage) – bestimmt den Text danach
const submittedRequestKind = ref('new')
// Vom Server gemeldete Serientermine, die das Speichern mangels Recht unverändert gelassen hat (Hinweis danach)
const skippedSeriesEvents = ref(0)
// Aus events.description: bestätigte Belegung (fest gebuchte Termine) und wer die laufende Anfrage gestellt hat
const approvedBooking = ref(null)
const requestedBy = ref(null)
// Kennung je Öffnen des Dialogs: ein erneutes Absenden nach einem Abbruch legt keinen zweiten Termin an
const clientRequestId = ref(null)

// --- Terminketten (Prozessbaukasten, KONZEPT_Prozessbaukasten_Terminketten.md)
// Passt ein neuer Termin zu einer Regel, bietet das Fenster "Speichern und Terminkette" an. Danach folgt je
// Folgetermin dasselbe Fenster, vorbelegt; angelegt wird erst mit der Bestätigung. Ablehnen beendet die Kette.
const chainsEnabled = computed(() => page.props.event_chains_active === true)
const availableChains = ref([])
const selectedChain = ref(null)
// Beim Klick auf "Speichern und Terminkette" gewählte Kette, bis der Ausgangstermin gespeichert ist
let pendingChain = null
// Laufende Kette: { rule, chainId, triggerEventId, previousEventId, step, total, lastWasRequest }
const chain = ref(null)
const chainDraft = ref(null)
const chainAffected = { rooms: new Set(), days: new Set() }
// In dieser Kette gerade angelegte Termine (Ausgangstermin eingeschlossen) für die Abschlussübersicht
let chainCreatedIds = []
let chainSummaryClose = null
// Nach "Speichern und Terminkette" hält das Formular noch den Ausgangstermin: die Übersicht bietet "Zurück" an
const chainTriggerInForm = ref(false)
// "Zurück" gewählt: das Formular korrigiert den schon gespeicherten Ausgangstermin
const chainEditingTrigger = ref(false)
// Formularstand des Ausgangstermins, bevor der Entwurf des einzigen Folgetermins ihn überschreibt
const chainTriggerSnapshot = ref(null)
const canReturnFromDraft = computed(() => !!chain.value && !!chainDraft.value && !!chainTriggerSnapshot.value && !chainEditingTrigger.value)
const chainSummary = ref({ loading: false, ruleName: '', events: [] })
// Herkunft eines bestehenden Termins aus einer Kette (aus events.description)
const processChain = ref(null)
const chainEvents = computed(() => processChain.value?.events ?? [])
const showChainEvents = ref(false)
const deletableChainEvents = computed(() => chainEvents.value.filter((entry) => entry.can_delete))
const confirmChainTrash = ref(false)
// Kalender stellt das Öffnen eines anderen Termins bereit; ohne ihn ist die Kettenübersicht nur Text
const openChainEvent = inject('calendarOpenChainEvent', null)
// Ganze Kette auf einen Blick (vor dem ersten Folgetermin)
const chainPlan = ref([])
const chainPlanSelected = ref([])
const chainPlanLoading = ref(false)
const chainPlanCount = computed(() => chainPlanSelected.value.filter(Boolean).length)
// Kette mitverschieben (nach dem Speichern eines verschobenen Kettentermins)
const chainShift = ref({ delta: 0, events: [], movedEvent: null, selected: [], loading: false, saving: false, error: '' })
const chainShiftCount = computed(() => chainShift.value.selected.filter(Boolean).length)
let initialWallStart = null
let pendingShiftDelta = 0
// Nachträglicher Start über das Kontextmenü: 'loading' | 'choose' | 'none' | null
const chainStartState = ref(props.chainStartEvent ? 'loading' : null)
const chainStartMessage = ref('')
const quickDurations = [30, 60, 90]

const bookingOptions = [{ name: 'Option 1' }, { name: 'Option 2' }, { name: 'Option 3' }, { name: 'Option 4' }]

const answerRequestForm = useForm({ accepted: false })
const endAutoFilled = ref(false) // darf anfänglich auto-füllen
const defaultDurationMin = computed(() => {
    const raw = Number(page.props.event_time_length_minutes)
    return Number.isFinite(raw) && raw > 0 ? raw : 60
})

function setEndFromDuration() {
    if (!startDate.value || !startTime.value || allDayEvent.value) return
    const startDT = dayjs(`${startDate.value}T${startTime.value}`)
    const endDT = startDT.add(defaultDurationMin.value, 'minute')
    endDate.value = endDT.format('YYYY-MM-DD')
    endTime.value  = endDT.format('HH:mm')
    endAutoFilled.value = true
}
// --- Computeds
// Manche Aufrufer liefern rooms als Objekt-Map statt als Array – hier vereinheitlichen
const roomsList = computed(() => Array.isArray(props.rooms) ? props.rooms : Object.values(props.rooms || {}))
// admins kommt je nach Seite als ID-Liste (Kalender) oder als Personen-Liste (Benachrichtigungen) –
// vorher nur IDs geprüft, Raumadmins sahen aus der Benachrichtigung nur die Leseansicht
const adminIdsOf = (room) => (room?.admins ?? []).map((admin) => admin?.id ?? admin)
const isRoomAdmin = computed(() => {
    return adminIdsOf(roomsList.value.find(r => r.id === props.event?.roomId)).includes(page.props.auth.user.id)
})
const answersRoomRequest = computed(() => !!props.event?.occupancy_option && canAnswerRoomRequest.value)
const isCreator = computed(() => (props.event ? props.event.created_by?.id === page.props.auth.user.id : false))
const hasAdminRole = () => props.isAdmin || page.props.auth.user?.roles?.some?.(r => r.name?.toLowerCase?.().includes('admin'))

const roomAdminIds = computed(() => adminIdsOf(selectedRoom.value))
const declinedRoomName = computed(() => {
    if (!declinedRoomId.value) return null
    return roomsList.value.find(r => r.id === Number(declinedRoomId.value))?.name ?? null
})

const modalTitle = computed(() => {
    if (chainStartState.value === 'shift') return $t('Move event chain along')
    if (chainStartState.value === 'done') return $t('Event chain created successfully')
    if (chainStartState.value) return $t('Create event chain')
    if (chainEditingTrigger.value) return $t('Event')
    if (chain.value) return $t('Follow-up event')
    if (props.event?.id) {
        if (answersRoomRequest.value) return $t('Change & confirm occupancy')
        if (props.event?.occupancy_option && !props.event?.isPlanning) return $t('Room request')
        if (props.event?.isPlanning) return $t('Planned Event')
        return $t('Event')
    }
    return props.isPlanning ? $t('Create planned Event') : $t('New room allocation')
})

const modalDescription = computed(() => {
    if (chainStartState.value === 'shift') return $t('Your change is saved. Here you decide which other events of the chain follow.')
    if (chainStartState.value === 'done') return $t('These events were created and are independent of each other from now on.')
    if (chainStartState.value) return $t('Follow-up events are only created after you confirm them.')
    if (chainEditingTrigger.value) return $t('Here you can view and edit the details of the event. Make sure to save any changes you make.')
    if (props.event?.id) {
        if (props.event?.occupancy_option && !props.event?.isPlanning && !answersRoomRequest.value) return $t('Room request: this event is not firmly booked until the request has been accepted.')
        if (answersRoomRequest.value) return $t('Please review the event details and confirm the booking by selecting "Commitments" or "Optional commitment". You can also send a message to the inquirer if needed.')
        if (props.event?.isPlanning) return $t('Here you can view and edit the details of the planned event. Planned events are never room requests; saving keeps the event firmly planned.')
        return $t('Here you can view and edit the details of the event. Make sure to save any changes you make.')
    }
    if (lacksCreateRight.value) return $t('To create events you need a calendar permission or a role as room admin or requester in this room.')
    return props.isPlanning
        ? $t('You are about to create a planned event. Please fill in the necessary details and save it. The event will not be visible to regular users until it is confirmed.')
        : !canCreateDirect.value
            ? $t('This booking requires approval. Saving creates a room request; the event is not firmly booked until it has been accepted.')
        : $t('Fill in the details for the new room allocation. Once you save, the event will be created and visible to users with access to the selected room.')
})

const checkedEventProperties = computed(() => (event_properties ?? []).filter(p => p.checked))

// Bestehende Termine richten sich nach ihrem eigenen Planungs-Flag, nicht nach dem Kalender, aus dem der
// Dialog geöffnet wurde (vorher wurde ein geplanter Termin im normalen Kalender wie ein regulärer behandelt).
const effectiveIsPlanning = computed(() => {
    // Folgetermine einer Kette erben den Planungsstatus des Ausgangstermins
    if (chain.value && chainDraft.value) return !!chainDraft.value.isPlanning
    return props.event?.id ? !!props.event.isPlanning : props.isPlanning
})

// Neue Termine nur mit Anlegerecht (EventPolicy::create). "Kann von jedem fest gebucht werden" allein reicht nicht:
// vorher zeigte der Dialog dort "Speichern" auch ohne jedes Kalenderrecht, der Server antwortete mit 403.
const lacksCreateRight = computed(() => !props.event?.id && !mayCreateEventIn({
    room: selectedRoom.value,
    userId: page.props.auth.user.id,
    isAdmin: hasAdminRole(),
    canRequestRooms: can('request room occupancy'),
    canBookWithoutRequest: can('create events without request'),
    canEditPlanning: can('can edit planning calendar'),
    canPlanFixed: can('can plan fixed in planning calendar'),
}))

// "Termine immer direkt buchbar" (Instanz-Setting): nie Anfrage-Modus, jede anlegeberechtigte Person bucht direkt –
// geplante Termine brauchen auch dann "Im Planungskalender fest planen" (EventPolicy::book)
const canCreateDirect = computed(
    () => !lacksCreateRight.value && ((!!page.props.event_direct_booking_only && !effectiveIsPlanning.value) || hasAdminRole() || selectedRoom.value?.everyone_can_book || roomAdminIds.value.includes(page.props.auth.user.id) || (effectiveIsPlanning.value ? can('can plan fixed in planning calendar') : can('create events without request')))
)
// Geplante Termine kennen keine Raumanfrage: ohne Anlegerecht gibt es keinen Anfrage-Button, nur einen Hinweis
const planningWithoutCreateRight = computed(() => effectiveIsPlanning.value && !canCreateDirect.value && !lacksCreateRight.value && !basicsOnly.value)

const isPrimaryDisabled = computed(() => {
    const invalidSeries = series.value && !seriesFieldsLocked.value && !seriesDefinitionValid.value
    const missingRoom = !selectedRoom.value
    const missingSubmit = !submit.value
    const needDecision = answersRoomRequest.value && accept.value === false && optionAccept.value === false && adminComment.value === ''
    return missingRoom || missingSubmit || invalidSeries || needDecision || isLoading.value
})
const primaryButtonText = computed(() => {
    if (chainEditingTrigger.value) return $t('Save and back to event chain')
    if (chain.value) return $t('Confirm')
    if (!answersRoomRequest.value) return $t('Save')
    if (accept.value) return $t('Commitments')
    if (optionAccept.value) return $t('Optional commitment')
    if (adminComment.value) return $t('Send message')
    return $t('Save')
})
const isRequestableForRoom = computed(() => {
    return selectedRoom.value?.requestable_by?.includes(page.props.auth.user.id) || false
})

const requestDisabled = computed(() => {
    const invalidSeries = series.value && !seriesFieldsLocked.value && !seriesDefinitionValid.value
    if (!selectedRoom.value || !submit.value || invalidSeries || isLoading.value) return true
    const canRequestGlobal = can('request room occupancy')
    const canRequestRoom = isRequestableForRoom.value
    // Bestehende Termine darf speichern, wer sie bearbeiten darf; ob daraus eine Anfrage wird, entscheidet der Server
    if (!props.event?.id && !canRequestGlobal && !canRequestRoom && !canCreateDirect.value) return true
    if (effectiveIsPlanning.value) return true
    return false
})

// Fest gebuchter Termin, bearbeitet ohne Direktbuchrecht: über die bestätigte Belegung hinaus wird neu angefragt
const canChangeBasicsDirectly = computed(() => can('can edit name, type and time of events'))
const editNeedsApproval = computed(() => {
    if (!props.event?.id || props.event?.occupancy_option || effectiveIsPlanning.value) return false
    return changeNeedsApproval({
        approvedBooking: approvedBooking.value,
        roomId: selectedRoom.value?.id,
        start: formatDate(startDate.value, allDayEvent.value ? '00:00' : startTime.value),
        end: formatDate(endDate.value, allDayEvent.value ? '23:59' : endTime.value),
        canBookDirectly: canCreateDirect.value,
        canChangeTimeDirectly: canChangeBasicsDirectly.value,
    })
})
// Fest gebuchter Termin, voll bearbeitbar, aber ohne Direktbuchrecht im Raum: der Hinweis oben erklärt, welche
// Änderung direkt gilt und welche den Termin zur Raumanfrage macht
const showRequestRuleHint = computed(() => !!props.event?.id && !basicsOnly.value && !props.event?.occupancy_option
    && !effectiveIsPlanning.value && !!approvedBooking.value && !canCreateDirect.value)
const requestButtonText = computed(() => {
    if (!props.event?.id) return $t('Request occupancy')
    return editNeedsApproval.value ? $t('Request change') : $t('Save')
})

// --- Terminketten: Angebot im Fenster
const showChainButton = computed(() => !props.event?.id && !chain.value && !chainStartState.value
    && availableChains.value.length > 0 && !series.value
    && (canCreateDirect.value || (!lacksCreateRight.value && !planningWithoutCreateRight.value)))
const chainButtonText = computed(() => {
    const name = selectedChain.value?.name ?? ''
    if (availableChains.value.length > 1) {
        return canCreateDirect.value ? $t('Save and start event chain') : $t('Request and start event chain')
    }
    return canCreateDirect.value
        ? $t('Save and event chain: {name}', { name })
        : $t('Request and event chain: {name}', { name })
})
let chainMatchTimer = null
watch(
    [() => selectedEventType.value?.id, () => selectedRoom.value?.id, series, () => props.event?.id, () => chain.value],
    () => {
        clearTimeout(chainMatchTimer)
        const eventTypeId = selectedEventType.value?.id
        if (!chainsEnabled.value || props.event?.id || chain.value || props.chainStartEvent || series.value || !eventTypeId) {
            if (!props.chainStartEvent) availableChains.value = []
            return
        }
        const roomId = selectedRoom.value?.id ?? null
        chainMatchTimer = setTimeout(async () => {
            try {
                const chains = (await matchEventChains([{ key: 'event', event_type_id: eventTypeId, room_id: roomId }])).event ?? []
                // Antwort verwerfen, wenn inzwischen umgestellt wurde
                if (selectedEventType.value?.id !== eventTypeId || (selectedRoom.value?.id ?? null) !== roomId) return
                availableChains.value = chains
                selectedChain.value = chains.find((entry) => entry.id === selectedChain.value?.id) ?? chains[0] ?? null
            } catch (e) {
                // Das Angebot ist eine Eingabehilfe: ohne Antwort bleibt es beim normalen Speichern
                availableChains.value = []
            }
        }, 200)
    },
    { immediate: true }
)

// --- Watches / Mount
watch(selectedRoom, () => checkChanges(), { deep: true })
// Nur die Antwort der zuletzt gestarteten Konfliktabfrage zählt; Tippen löst mehrere kurz hintereinander aus.
// Steht vor dem sofort laufenden Watcher, der über openModal() schon checkCollisions() aufruft.
let collisionCountRequestId = 0
watch(() => props.event, () => openModal(), { deep: true, immediate: true })
// Falls Räume asynchron/als Map eintreffen: gewünschten Raum nachtragen
watch(
    () => props.rooms,
    (roomsNow) => {
        if (selectedRoom.value || !props.wantedRoomId) return
        const list = Array.isArray(roomsNow) ? roomsNow : Object.values(roomsNow || {})
        const rid = Number(props.wantedRoomId)
        const found = list.find(r => Number(r?.id) === rid || Number(r?.roomId) === rid) || null
        if (found) selectedRoom.value = found
    },
    { deep: false }
)

onMounted(() => {
    if (props.chainStartEvent) initChainStart()
    if (props.wantedDate) {
        startDate.value = props.wantedDate
        startTime.value = page.props.event_start_time || '09:00'
        setEndFromDuration()
    }
    applyWantedTimes()
    if (props.wantedRoomId) {
        const rid = Number(props.wantedRoomId)
        selectedRoom.value = findRoomById(rid)
    } else if (props.event) {
        const rid = Number(props.event.roomId)
        selectedRoom.value = findRoomById(rid)
    }
})

// --- Methods
// Im Kalender aufgezogener Zeitraum schlägt die Standard-Uhrzeit und den Ganztags-Standard
function applyWantedTimes() {
    if (!props.wantedDate || !props.wantedStartTime || !props.wantedEndTime) return
    allDayEvent.value = false
    startDate.value = props.wantedDate
    endDate.value = props.wantedDate
    startTime.value = props.wantedStartTime
    endTime.value = props.wantedEndTime
}
// Anzeige im Read-only-Modus: ISO (Input-Format) → DD.MM.YYYY
function formatDateGerman(isoDate) {
    const parts = (isoDate ?? '').split('-')
    if (parts.length !== 3) return isoDate ?? ''
    return `${parts[2]}.${parts[1]}.${parts[0]}`
}
function canAccessProject() {
    if (can('view projects') || can('write projects')) return true
    if (selectedProject.value?.creator_id === page.props.auth.user.id) return true
    if (selectedProject.value?.team_members?.some?.(m => m.id === page.props.auth.user.id)) return true
    return false
}
function convertDateFormat(dateString) {
    const parts = (dateString ?? '').split('-')
    if (parts.length !== 3) return dateString
    return `${parts[2]}.${parts[1]}.${parts[0]}`
}
// Hilfsfunktion: robustes Finden eines Raums anhand id/roomId, inkl. Typ-Coercion
function findRoomById(rawId) {
    const rid = Number(rawId)
    if (!Number.isFinite(rid)) return null
    const list = roomsList.value || []
    return list.find(r => Number(r?.id) === rid || Number(r?.roomId) === rid) || null
}
function openModal() {
    // Vorläufig aus den Rechten des Clients; für bestehende Termine liefert loadFullDescription das
    // Ergebnis der EventPolicy (can_update) nach, inkl. Projekt-Schreibrecht.
    canEdit.value = (!props.event?.id) || isCreator.value || isRoomAdmin.value || hasAdminRole() || can('create events without request')
        || (!!props.event?.isPlanning && can('can edit planning calendar'))
    // Vorläufig wie canEdit: mit dem kleineren Recht startet das Formular gesperrt, bis der Server antwortet
    basicsOnly.value = !canEdit.value && can('can edit name, type and time of events')
    canEdit.value = canEdit.value || basicsOnly.value
    // Vorläufig und eng gefasst, damit die Antwortfelder bei Anfragenden nicht kurz aufblitzen; der Server
    // liefert das Ergebnis der Policy nach (can_answer_room_request)
    canAnswerRoomRequest.value = !props.event?.isPlanning
        && (isRoomAdmin.value || hasAdminRole() || can('create events without request'))
    if (!props.event) {
        selectedEventType.value = props.eventTypes?.[0] ?? null
        selectedEventStatus.value = props.eventStatuses?.find(s => s.default) ?? props.eventStatuses?.[0] ?? null
        // Direkt vorbelegen: Datum/Zeit und Raum, falls gewünscht
        if (props.wantedDate) {
            startDate.value = props.wantedDate
            startTime.value = page.props.event_start_time || '09:00'
            setEndFromDuration()
        }
        applyWantedTimes()
        if (props.wantedRoomId && !selectedRoom.value) {
            const rid = Number(props.wantedRoomId)
            selectedRoom.value = findRoomById(rid)
        }
        // NEU: Wenn ein Projekt-Prop gesetzt ist (z. B. im Projekt-Schichttab), Projekt vorauswählen
        if (props.project && !selectedProject.value) {
            selectedProject.value = { id: props.project.id, name: props.project.name }
            showProjectInfo.value = true
        } else if (props.calendarProjectPeriod && page.props.auth.user.calendar_settings.time_period_project_id) {
            selectedProject.value = { id: page.props.auth.user.calendar_settings.time_period_project_id, name: page.props.projectNameOfCalendarProject }
        }
        return
    }

    if (props.event?.project) {
        selectedProject.value = { id: props.event.project.id, name: props.event.project.name }
    } else if (props.calendarProjectPeriod && page.props.auth.user.calendar_settings.time_period_project_id) {
        selectedProject.value = { id: page.props.auth.user.calendar_settings.time_period_project_id, name: page.props.projectNameOfCalendarProject }
    }

    const start = dayjs(props.event.start)
    const end = dayjs(props.event.end)
    startDate.value = start.format('YYYY-MM-DD')
    startTime.value = start.format('HH:mm')
    endDate.value = end.format('YYYY-MM-DD')
    endTime.value = end.format('HH:mm')
    // TIME-Spalte kommt als "HH:mm:ss" — Inputs erwarten "HH:mm"
    admissionTime.value = (props.event.admission_time ?? props.event.admissionTime ?? null)?.slice(0, 5) ?? null
    oldStartDate.value = startDate.value
    oldStartTime.value = startTime.value
    oldEndDate.value = endDate.value
    oldEndTime.value = endTime.value

    title.value = props.event.title
    eventName.value = props.event.eventName

    const eventStatusId = props.event?.eventStatus?.id ?? props.event?.eventStatusId ?? props.event?.event_status_id
    selectedEventStatus.value = props.eventStatuses?.find(s => s.id === eventStatusId) ?? selectedEventStatus.value
    allDayEvent.value = !!props.event.allDay

    selectedEventType.value = props.event.eventType?.id
        ? props.eventTypes?.find(t => t.id === props.event.eventType.id) ?? props.eventTypes?.[0]
        : props.eventTypes?.[0]
    if (props.event?.eventTypeId) {
        selectedEventType.value = props.eventTypes?.find(t => t.id === props.event.eventTypeId) ?? selectedEventType.value
    }

    series.value = !!props.event.is_series
    seriesScope.value = 'single'
    activeTab.value = 'event'
    // Turnus, Wochentage, Ende und die Terminliste kommen aus events.series.show (nicht aus dem Kalender-Paket)
    loadSeriesInfo()

    if (selectedProject.value?.id) showProjectInfo.value = true

    if (props.wantedRoomId) {
        const rid = Number(props.wantedRoomId)
        selectedRoom.value = findRoomById(rid)
    } else {
        const rid = Number(props.event.roomId)
        selectedRoom.value = findRoomById(rid)
    }

    if (props.wantedDate) {
        startDate.value = props.wantedDate
        startTime.value = '09:00'
        endDate.value = props.wantedDate
        endTime.value = '10:00'
    }

    initialRoomId.value = selectedRoom.value?.id ?? null
    declinedRoomId.value = props.declinedRoomId ?? props.event.declinedRoomId ?? null
    description.value = props.event.description ?? ''
    loadFullDescription()
    initialTiming.value = timingSnapshot()
    initialWallStart = wallClockMinutes(startDate.value, allDayEvent.value ? '00:00' : startTime.value)

    ;(event_properties ?? []).forEach(ep => {
        ep.checked = props.event?.eventProperties?.some(eep => eep.id === ep.id) || false
    })

    checkCollisions()
}
function closeModal(closedOnPurpose = false) {
    // Laufende Terminkette: Schließen oder Ablehnen beendet sie; schon bestätigte Termine bleiben bestehen
    if (chain.value) {
        finishChain()
        return
    }
    if (chainStartState.value === 'done') {
        closeChainSummary()
        return
    }
    pendingChain = null
    if (closedOnPurpose) {
        emit(
            'closed',
            closedOnPurpose,
            Array.from(new Set([initialRoomId.value, selectedRoom.value?.id].filter(Boolean))),
            getDaysOfEvent(...affectedDayRange()),
            getDaysOfEvent(oldStartDate.value, oldEndDate.value),
        )
    } else {
        emit('closed', closedOnPurpose)
    }

    resetState()
}

/** Formular auf den Stand eines neuen, leeren Termins setzen. */
function resetState() {
    startDate.value = startTime.value = endDate.value = endTime.value = admissionTime.value = null
    oldStartDate.value = oldStartTime.value = oldEndDate.value = oldEndTime.value = null
    eventName.value = description.value = null
    descriptionTouched.value = false
    descriptionLoadFailed.value = false
    descriptionRequest = null
    selectedProject.value = selectedRoom.value = null
    roomRemovedByUser.value = false
    selectedEventType.value = props.eventTypes?.[0] ?? null
    selectedEventStatus.value = props.eventStatuses?.find(s => s.default) ?? props.eventStatuses?.[0] ?? null
    allDayEvent.value = !!page.props.event_all_day_default
    series.value = false
    seriesEndDate.value = null
    seriesEndMode.value = 'date'
    seriesOccurrenceCount.value = 10
    seriesWeekdays.value = []
    selectedFrequency.value = frequencies.value[1]
    seriesScope.value = 'single'
    activeTab.value = 'event'
    seriesInfo.value = null
    seriesPreview.value = null
    initialSeriesDefinition = null
    seriesImpactConfirmed = false
    showSeriesDeleteModal.value = showSeriesDetachModal.value = showSeriesImpactModal.value = false
    requestSubmitted.value = false
    submittedRequestKind.value = 'new'
    skippedSeriesEvents.value = 0
    clientRequestId.value = newClientRequestId()
    showProjectInfo.value = Boolean(props.project) || (props.calendarProjectPeriod && page.props.auth.user.calendar_settings.time_period_project_id)
    creatingProject.value = false
    projectName.value = null
    adminComment.value = ''
    accept.value = true
    optionAccept.value = false
    optionString.value = null
    error.value = null
    ;(event_properties ?? []).forEach(p => (p.checked = false))
    initialRoomId.value = null
}

const showDiscardConfirmation = ref(false)

function handleCloseAttempt() {
    // Headless-UI-Falle: Schließt ein innerer Dialog (Warnung, Lösch-/Lösen-Rückfrage) per Klick,
    // wertet der äußere Dialog denselben Klick als „außerhalb“ und würde das Termin-Modal mitschließen.
    if (innerDialogOpen.value || Date.now() < suppressOuterCloseUntil) return
    // "Alle anlegen" läuft: nicht mitten im Anlegen schließen
    if (chainStartState.value === 'creating') return
    // Übersicht, Auswahl und Abschluss einer Terminkette enthalten keine Eingaben: ohne "Daten verwerfen?" schließen
    if (chainStartState.value && chainStartState.value !== 'shift') {
        closeModal(false)
        return
    }
    // Raumanfrage ist schon gespeichert (Erfolgsanzeige): Schließen wie über „Schließen“, damit der Kalender neu lädt
    if (requestSubmitted.value || skippedSeriesEvents.value > 0) {
        closeModal(true)
        return
    }
    if (!props.event?.id) {
        showDiscardConfirmation.value = true
        return
    }
    closeModal()
}

function confirmDiscard() {
    showDiscardConfirmation.value = false
    closeModal()
}

function formatDate(date, time, toUTC = true) {
    // fehlende Werte abfangen
    if (!date || !time) return null

    // ISO-8601-kompatibel: "YYYY-MM-DDTHH:mm"
    const isoLocal = `${date}T${time}`

    // sicher parsen (alle Browser)
    const d = new Date(isoLocal)
    if (Number.isNaN(d.getTime())) return null

    // Wenn dein Backend UTC erwartet -> toUTC=true
    // Wenn lokales ISO ohne Z erwartet wird -> return isoLocal
    return toUTC ? d.toISOString() : isoLocal
}

function normalizeDateInput(raw) {
    if (!raw) return null
    // BaseInput (type=date) liefert normalerweise "YYYY-MM-DD".
    // Falls doch mal ein Date-Objekt oder ISO-String reinkommt: robust normalisieren.
    if (raw instanceof Date) {
        const d = dayjs(raw)
        return d.isValid() ? d.format('YYYY-MM-DD') : null
    }
    const s = String(raw).trim()
    // Wenn bereits korrekt: direkt zurück
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s

    const d = dayjs(s)
    return d.isValid() ? d.format('YYYY-MM-DD') : null
}
// Konflikt-Details zum gewählten Raum: nur bei Konflikt, nur der gewählte Raum, gleiche Abfrage wird nicht wiederholt
const collisionDetails = ref(null)
const collisionDetailsLoading = ref(false)
let loadedCollisionDetailsKey = null
let collisionDetailsAbort = null
let collisionDetailsTimer = null
function collisionPeriod() {
    if (!((startTime.value && startDate.value && endTime.value && endDate.value) || (allDayEvent.value && startDate.value && endDate.value))) {
        return null
    }
    return {
        start: formatDate(startDate.value, startTime.value ?? '00:00'),
        end: formatDate(endDate.value, endTime.value ?? '23:59'),
    }
}
async function loadCollisionDetails() {
    const roomId = selectedRoom.value?.id ?? null
    const period = collisionPeriod()
    const key = collisionDetailsKey(roomId, period?.start, period?.end, props.event?.id ?? null, roomCollisionArray.value?.[roomId])
    if (key === null) {
        collisionDetailsAbort?.abort()
        loadedCollisionDetailsKey = null
        collisionDetails.value = null
        collisionDetailsLoading.value = false
        return
    }
    if (key === loadedCollisionDetailsKey) return
    collisionDetailsAbort?.abort()
    const controller = new AbortController()
    collisionDetailsAbort = controller
    collisionDetailsLoading.value = true
    try {
        const { data } = await axios.get(route('collisions.room.events', { room: roomId }), {
            params: { start: period.start, end: period.end, currentEventId: collisionEventId() },
            signal: controller.signal,
            skipErrorToast: true, // Lesezugriff im Hintergrund, der Zähler bleibt auch ohne Details sichtbar
        })
        loadedCollisionDetailsKey = key
        collisionDetails.value = data
    } catch {
        if (!controller.signal.aborted) collisionDetails.value = null
    } finally {
        if (collisionDetailsAbort === controller) collisionDetailsLoading.value = false
    }
}
function scheduleCollisionDetails() {
    clearTimeout(collisionDetailsTimer)
    collisionDetailsTimer = setTimeout(loadCollisionDetails, 250)
}
// Raumwechsel oder neuer Zählerstand; Zeitänderungen kommen über checkCollisions()
watch(() => [selectedRoom.value?.id, roomCollisionArray.value?.[selectedRoom.value?.id]], scheduleCollisionDetails, { immediate: true })
onBeforeUnmount(() => {
    clearTimeout(collisionDetailsTimer)
    collisionDetailsAbort?.abort()
})
/** Der Termin, der gerade bearbeitet wird, zählt nicht als Konflikt: auch der Ausgangstermin einer Kette bei "Zurück". */
function collisionEventId() {
    if (props.event?.id) return props.event.id
    return chainEditingTrigger.value ? (chain.value?.triggerEventId ?? null) : null
}

async function checkCollisions() {
    if ((startTime.value && startDate.value && endTime.value && endDate.value) || (allDayEvent.value && startDate.value && endDate.value)) {
        const startFull = formatDate(startDate.value, startTime.value ?? '00:00')
        const endFull = formatDate(endDate.value, endTime.value ?? '23:59')
        // halb getippte Uhrzeiten wie „9“ oder „12:“ ergeben kein gültiges Datum
        if (!startFull || !endFull) return
        const requestId = ++collisionCountRequestId
        try {
            const { data } = await axios.post('/collision/room', { params: { start: startFull, end: endFull, currentEventId: collisionEventId() } }, { skipErrorToast: true }) // Lesezugriff im Hintergrund
            if (requestId !== collisionCountRequestId) return
            roomCollisionArray.value = data
            scheduleCollisionDetails()
        } catch { /* ignore */ }
    }
}
function checkYear(date) {
    return parseInt(String(date).split('-')[0]) > 1900
}
function getNextHourString(timeString) {
    const h = Number(timeString.slice(0, 2)) + 1
    const m = timeString.slice(3, 5)
    return `${h < 10 ? '0' + h : h}:${m}`
}
function validateStartBeforeEndTime() {
    error.value = null
    if (startDate.value && endDate.value && startTime.value && endTime.value) {
        // optional server-side validation hook
    }
}

// Liste der Schnell-Intervalle (anpassbar)


// Endzeit/Datum aus Start + Minuten setzen
function applyQuickDuration(minutes) {
    if (!startDate.value || allDayEvent.value) return
    if (!startTime.value) return

    const startDT = dayjs(`${startDate.value}T${startTime.value}`)
    const endDT = startDT.add(minutes, 'minute')

    endDate.value = endDT.format('YYYY-MM-DD')
    endTime.value  = endDT.format('HH:mm')

    // Kennzeichnen: automatisch gesetzt (manuelle Änderungen sollen danach Vorrang haben)
    endAutoFilled.value = true

    validateStartBeforeEndTime()
    checkCollisions()
}

function shiftEndByStartDelta(type) {
    // Nur bei bestehenden Terminen (oldStart-Werte vorhanden)
    if (!oldStartDate.value || !endDate.value) return

    if (type === 'date') {
        const oldStart = dayjs(oldStartDate.value)
        const newStart = dayjs(startDate.value)
        if (!oldStart.isValid() || !newStart.isValid()) return

        const diffDays = newStart.diff(oldStart, 'day')
        if (diffDays === 0) return

        if (shiftPeriodOnStartDateChange.value) {
            // Zeitraum mitverschieben: Dauer beibehalten
            endDate.value = dayjs(endDate.value).add(diffDays, 'day').format('YYYY-MM-DD')
        } else if (dayjs(endDate.value).isBefore(newStart, 'day')) {
            // Standard: Enddatum bleibt stehen. Läge es vor dem neuen Start, auf den Start clampen.
            endDate.value = newStart.format('YYYY-MM-DD')
        }
        // oldStartDate immer nachführen — auch ohne Verschiebung, sonst rechnet
        // die Uhrzeit-Verschiebung ('time') später mit tagesgroßen Deltas.
        oldStartDate.value = startDate.value
    } else if (type === 'time') {
        if (!oldStartTime.value || !startTime.value || !endTime.value || !endDate.value) return

        const oldDT = dayjs(`${oldStartDate.value}T${oldStartTime.value}`)
        const newDT = dayjs(`${startDate.value}T${startTime.value}`)
        if (!oldDT.isValid() || !newDT.isValid()) return

        const diffMinutes = newDT.diff(oldDT, 'minute')
        if (diffMinutes === 0) return

        const newEnd = dayjs(`${endDate.value}T${endTime.value}`).add(diffMinutes, 'minute')
        endDate.value = newEnd.format('YYYY-MM-DD')
        endTime.value = newEnd.format('HH:mm')
        oldStartTime.value = startTime.value
        oldStartDate.value = startDate.value
    }
}

function updateTimes() {
    // Start-/Enddatum immer in das gleiche Format bringen wie bei manueller Eingabe
    if (startDate.value) startDate.value = normalizeDateInput(startDate.value)
    if (endDate.value) endDate.value = normalizeDateInput(endDate.value)

    // Enddatum soll beim Anlegen automatisch dem Startdatum folgen,
    // solange das Ende nicht manuell geändert wurde.
    if (startDate.value && (!endDate.value || endAutoFilled.value)) {
        endDate.value = startDate.value
        endAutoFilled.value = true
    }

    if (startDate.value && startTime.value) {
        // Endzeit nur setzen, wenn leer ODER zuletzt auto-gefüllt
        if (!endTime.value || endAutoFilled.value) {
            setEndFromDuration()
        }
    }

    validateStartBeforeEndTime()
    checkCollisions()
}

function checkChanges() {
    if (selectedRoom.value?.temporary) {
        const startFull = formatDate(startDate.value, startTime.value)
        const endFull = formatDate(endDate.value, endTime.value)
        const start = dayjs(startFull)
        const end = dayjs(endFull)
        const roomStart = dayjs(selectedRoom.value.start_date)
        const roomEnd = dayjs(selectedRoom.value.end_date)

        if (start.isBefore(roomStart)) {
            helpTextLengthRoom.value = $t('The start time is before the availability of this temporary room.')
            submit.value = false
        } else if (end.isAfter(roomEnd)) {
            helpTextLengthRoom.value = $t('The end time is after the availability of this temporary room.')
            submit.value = false
        } else {
            helpTextLengthRoom.value = ''
            submit.value = true
        }
    }
    updateTimes()
}

function toggleAccept(type) {
    if (type === 'option') {
        if (optionAccept.value) {
            accept.value = false
            optionString.value = bookingOptions[0].name
        }
    } else {
        if (accept.value) {
            optionAccept.value = false
            optionString.value = null
        }
    }
}
function chooseProject(project) {
    selectedProject.value = project
    projectName.value = ''
}
function onRoomSelected(room) {
    selectedRoom.value = room
    roomRemovedByUser.value = false
    checkChanges()
}
function errorMsg(field) {
    const e = error.value
    if (!e) return ''
    const raw = Array.isArray(e?.[field]) ? e[field].join('.<br> ') : e?.[field]
    return raw || ''
}
function payload() {
    return {
        title: title.value,
        eventName: eventName.value,
        eventStatusId: selectedEventStatus.value?.id,
        start: formatDate(startDate.value, allDayEvent.value ? '00:00' : startTime.value),
        end: formatDate(endDate.value, allDayEvent.value ? '23:59' : endTime.value),
        admissionTime: admissionTime.value || null,
        // undefined lässt den Raum im Backend unverändert, null entfernt ihn (nur nach Klick auf X)
        roomId: selectedRoom.value?.id ?? (roomRemovedByUser.value ? null : undefined),
        description: description.value,
        isOption: isOption.value,
        eventNameMandatory: !!selectedEventType.value?.individual_name,
        // null statt undefined: ein weggelassenes Feld lässt das Backend unverändert (Projekt entfernen)
        projectId: showProjectInfo.value ? (selectedProject.value?.id ?? null) : null,
        projectName: showProjectInfo.value ? (creatingProject.value ? projectName.value : '') : '',
        eventTypeId: selectedEventType.value?.id,
        projectIdMandatory: !!(selectedEventType.value?.project_mandatory && !creatingProject.value),
        creatingProject: showProjectInfo.value ? creatingProject.value : false,
        declinedRoomId: declinedRoomId.value,
        is_series: !!series.value,
        seriesScope: isSeriesEvent.value ? seriesScope.value : 'single',
        // Turnus/Ende nur mitschicken, wenn sie gelten: beim Anlegen, beim Umwandeln in eine Serie
        // oder bei Reichweite über den Termin hinaus. Sonst bleibt die Serie unangetastet.
        ...((series.value && (!isSeriesEvent.value || seriesScope.value !== 'single'))
            ? seriesDefinitionPayload()
            : { seriesFrequency: null, seriesEndDate: null, seriesWeekdays: null, seriesOccurrenceCount: null }),
        adminComment: adminComment.value,
        // Ohne Antwortrecht weglassen: ein weggelassenes Feld lässt die Option im Backend unverändert
        optionString: props.event?.occupancy_option && !answersRoomRequest.value
            ? undefined
            : (optionAccept.value ? optionString.value : null),
        accept: accept.value,
        optionAccept: optionAccept.value,
        allDay: allDayEvent.value,
        usedInBulkComponent: props.usedInBulkComponent,
        showProjectPeriodInCalendar: props.calendarProjectPeriod,
        event_properties: (event_properties ?? []).filter(p => p.checked).map(p => p.id),
        // Folgetermine übernehmen "geplant" vom Ausgangstermin, auch beim Start über das Kontextmenü
        isPlanning: chain.value && chainDraft.value
            ? !!chainDraft.value.isPlanning
            : (props.event ? props.event.isPlanning : props.isPlanning),
        clientRequestId: props.event?.id ? undefined : clientRequestId.value,
        ...chainPayload(),
    }
}

// --- Terminketten: Ablauf
/** Herkunft für den Hinweis im Terminfenster: Position 0 = Ausgangstermin, ab 1 = Folgetermin. */
function chainPayload() {
    if (chain.value) {
        return {
            processRuleId: chain.value.rule.id,
            processChainId: chain.value.chainId,
            processChainPosition: chain.value.step,
        }
    }
    if (pendingChain) {
        return { processRuleId: pendingChain.rule.id, processChainId: pendingChain.chainId, processChainPosition: 0 }
    }
    return {}
}

function chainFlowActive() {
    return !!chain.value || !!pendingChain
}

/** Speichern läuft in diesem Kontext über Inertia (Seite lädt neu) statt über axios. */
function savesViaInertia() {
    return !props.requiresAxiosRequests &&
        (props.usedInBulkComponent ||
            (page.props.auth.user.calendar_settings.time_period_project_id === selectedProject.value?.id &&
                props.calendarProjectPeriod))
}

function saveWithChain() {
    if (!selectedChain.value) return
    updateOrCreateEvent(!canCreateDirect.value, { rule: selectedChain.value, chainId: newChainId() })
}

/** Nach dem Speichern des Ausgangstermins bzw. eines Folgetermins: nächsten Folgetermin vorbelegen. */
async function advanceChain(createdEvent) {
    if (createdEvent?.id) chainCreatedIds.push(createdEvent.id)
    if (selectedRoom.value?.id) chainAffected.rooms.add(selectedRoom.value.id)
    getDaysOfEvent(...affectedDayRange()).forEach((day) => chainAffected.days.add(day))

    if (!chain.value) {
        chain.value = {
            rule: pendingChain.rule,
            chainId: pendingChain.chainId,
            triggerEventId: createdEvent.id,
            previousEventId: null,
            step: 0,
            total: pendingChain.rule.steps,
            lastWasRequest: !!createdEvent.occupancy_option,
            reloadPage: savesViaInertia(),
            existing: {},
            plan: null,
            mode: 'steps',
        }
        pendingChain = null
        chainTriggerInForm.value = true
        await beginChain()
        return
    }
    chain.value.previousEventId = createdEvent.id
    chain.value.lastWasRequest = !!createdEvent.occupancy_option
    await continueChain(chain.value.step)
}

/** Kette beginnen: bei mehreren Folgeterminen erst die Übersicht, sonst gleich der eine Folgetermin. */
async function beginChain() {
    if (chain.value.total > 1 || Object.keys(chain.value.existing ?? {}).length > 0) {
        await openChainOverview()
        return
    }
    // Der Entwurf überschreibt gleich das Formular: Stand des Ausgangstermins für "Zurück" festhalten
    chainTriggerSnapshot.value = chainTriggerInForm.value ? snapshotEventForm() : null
    await loadChainStep(1)
    if (chain.value && chainDraft.value) chainStartState.value = null
}

/** Eingaben des Terminformulars festhalten, damit "Zurück" den Ausgangstermin wieder zeigen kann. */
function snapshotEventForm() {
    return {
        allDay: allDayEvent.value,
        startDate: startDate.value,
        startTime: startTime.value,
        endDate: endDate.value,
        endTime: endTime.value,
        admissionTime: admissionTime.value,
        eventType: selectedEventType.value,
        eventStatus: selectedEventStatus.value,
        room: selectedRoom.value,
        eventName: eventName.value,
        description: description.value,
        project: selectedProject.value,
        showProjectInfo: showProjectInfo.value,
        propertyIds: (event_properties ?? []).filter((property) => property.checked).map((property) => property.id),
    }
}

function restoreEventForm(snapshot) {
    resetState()
    allDayEvent.value = snapshot.allDay
    // Das Ende stammt aus den Eingaben: die Automatik "Ende = Start + Standarddauer" darf es nicht überschreiben
    endAutoFilled.value = false
    startDate.value = snapshot.startDate
    startTime.value = snapshot.startTime
    endDate.value = snapshot.endDate
    endTime.value = snapshot.endTime
    admissionTime.value = snapshot.admissionTime
    selectedEventType.value = snapshot.eventType
    selectedEventStatus.value = snapshot.eventStatus
    selectedRoom.value = snapshot.room
    eventName.value = snapshot.eventName
    description.value = snapshot.description
    selectedProject.value = snapshot.project
    showProjectInfo.value = snapshot.showProjectInfo
    ;(event_properties ?? []).forEach((property) => {
        property.checked = snapshot.propertyIds.includes(property.id)
    })
    checkCollisions()
}

function skippedPlanSteps() {
    return chainPlanSelected.value.map((on, index) => (on ? null : index + 1)).filter(Boolean)
}

async function loadChainPlan(initial = false) {
    chainPlanLoading.value = true
    try {
        const load = (skip) => previewEventChainForEvent(chain.value.rule.id, chain.value.triggerEventId, skip)
        let steps = await load(initial ? [] : skippedPlanSteps())
        if (initial) {
            // Folgetermine, die es in der Kette schon gibt, sind abgewählt: es entsteht nichts doppelt
            chainPlanSelected.value = steps.map((step) => !step.already_exists)
            if (skippedPlanSteps().length) steps = await load(skippedPlanSteps())
        }
        if (chain.value) chainPlan.value = steps
    } finally {
        chainPlanLoading.value = false
    }
}

/**
 * Meldung, wenn Übersicht oder Folgetermin nicht geladen werden konnten. Nur ein 404 heißt, dass die Regel
 * fehlt oder deaktiviert ist; alles andere (Verbindung, Serverfehler) soll nicht nach geänderter Regel klingen.
 */
function chainLoadErrorMessage(e) {
    return e?.response?.status === 404
        ? $t('The event chain could not be continued, for example because the rule was changed or deactivated in the meantime. Events already created are kept; no further follow-up events are offered.')
        : $t('The event chain could not be loaded. Events already created are kept. Please try again via "Create event chain" on the initial event.')
}

async function openChainOverview() {
    chainPlan.value = []
    chainStartState.value = 'overview'
    try {
        await loadChainPlan(true)
    } catch (e) {
        chainStartMessage.value = chainLoadErrorMessage(e)
        chainStartState.value = 'none'
    }
}

/** "Zurück" in der Übersicht: Formular mit dem schon gespeicherten Ausgangstermin wieder zeigen. */
function editChainTrigger() {
    if (!chain.value || !chainTriggerInForm.value) return
    error.value = null
    chainEditingTrigger.value = true
    chainStartState.value = null
    checkCollisions()
}

/** "Zurück" im einzigen Folgetermin einer Kette: der Entwurf weicht dem schon gespeicherten Ausgangstermin. */
function editChainTriggerFromDraft() {
    if (!canReturnFromDraft.value || isLoading.value) return
    // Zuerst umschalten: die Konfliktprüfung beim Wiederherstellen soll den Ausgangstermin schon ausnehmen
    chainEditingTrigger.value = true
    chainDraft.value = null
    chain.value.step = 0
    restoreEventForm(chainTriggerSnapshot.value)
}

/** Zurück in die Kette: Übersicht bzw. der eine Folgetermin, neu berechnet aus dem gespeicherten Ausgangstermin. */
async function returnToChainOverview() {
    chainEditingTrigger.value = false
    await beginChain()
}

/** Korrektur des Ausgangstermins speichern (er existiert schon, also Update) und zurück in die Übersicht. */
async function saveChainTriggerCorrection(data) {
    await axios.put(`/events/${chain.value.triggerEventId}`, data)
    if (selectedRoom.value?.id) chainAffected.rooms.add(selectedRoom.value.id)
    getDaysOfEvent(...affectedDayRange()).forEach((day) => chainAffected.days.add(day))
    isLoading.value = false
    await returnToChainOverview()
}

/** Auswahl geändert: neu rechnen, weil abgewählte Folgetermine kein "vorheriger Termin" sind. */
async function toggleChainPlan(index, value) {
    chainPlanSelected.value[index] = value
    try {
        await loadChainPlan()
    } catch (e) {
        // Vorschau bleibt auf dem letzten Stand; beim Anlegen rechnet der Server ohnehin neu
    }
}

/** Übersicht bestätigt: einzeln durchgehen ('steps') oder alle ausgewählten anlegen ('auto'). */
async function runChainPlan(mode) {
    chain.value.plan = [...chainPlanSelected.value]
    chain.value.mode = mode
    // Ab hier belegen die Folgetermine das Formular: der Ausgangstermin steht nicht mehr darin
    chainTriggerInForm.value = false
    chainStartState.value = mode === 'auto' ? 'creating' : null
    await continueChain(0)
}

/** Nächster ausgewählter Folgetermin nach diesem Schritt; nichts mehr übrig beendet die Kette. */
async function continueChain(afterStep) {
    const { step, previousEventId } = nextPlannedStep(afterStep, chain.value.total, chain.value.plan, chain.value.existing)
    if (previousEventId) chain.value.previousEventId = previousEventId
    if (step === null) {
        finishChain()
        return
    }
    await loadChainStep(step)
}

/** "Überspringen": nur diesen Folgetermin auslassen, die Kette läuft weiter. */
async function skipChainStep() {
    if (!chain.value || isLoading.value) return
    await continueChain(chain.value.step)
}

/** "Alle anlegen": vorbelegten Folgetermin ohne weiteren Klick speichern; bei Hindernissen einzeln weiter. */
async function autoConfirmChainStep(step) {
    await nextTick()
    await nextTick()
    const blocked = canCreateDirect.value ? isPrimaryDisabled.value : requestDisabled.value
    if (!blocked) await updateOrCreateEvent(!canCreateDirect.value)
    // Nicht gespeichert (Pflichtangabe fehlt, Fehler vom Server): diesen Folgetermin im Fenster zeigen
    if (chain.value && chain.value.step === step && chainStartState.value === 'creating') {
        chain.value.mode = 'steps'
        chainStartState.value = null
    }
}

async function loadChainStep(step) {
    if (step > chain.value.total) {
        finishChain()
        return
    }
    isLoading.value = true
    try {
        const draft = await fetchEventChainStep({
            ruleId: chain.value.rule.id,
            step,
            triggerEventId: chain.value.triggerEventId,
            previousEventId: chain.value.previousEventId,
        })
        resetState()
        chain.value.step = step
        chainDraft.value = draft
        applyChainDraft(draft)
    } catch (e) {
        // Regel inzwischen geändert oder deaktiviert, oder Verbindungsfehler: nicht still schließen, sondern
        // sagen, dass die Kette hier endet. Schließen meldet die schon angelegten Termine an den Kalender.
        chainDraft.value = null
        chainStartMessage.value = chainLoadErrorMessage(e)
        chainStartState.value = 'none'
    } finally {
        isLoading.value = false
    }
    if (chain.value?.mode === 'auto' && chainDraft.value && chain.value.step === step) {
        await autoConfirmChainStep(step)
    }
}

/** Vorbelegung eines Folgetermins ins Formular übernehmen; alles bleibt änderbar. */
function applyChainDraft(draft) {
    const start = dayjs(draft.start)
    const end = dayjs(draft.end)
    allDayEvent.value = !!draft.allDay
    // Das Ende kommt aus der Regel: die Automatik "Ende = Start + Standarddauer" darf es nicht überschreiben
    endAutoFilled.value = false
    startDate.value = start.format('YYYY-MM-DD')
    startTime.value = start.format('HH:mm')
    endDate.value = end.format('YYYY-MM-DD')
    endTime.value = end.format('HH:mm')
    selectedEventType.value = props.eventTypes?.find(type => type.id === draft.eventTypeId) ?? props.eventTypes?.[0] ?? null
    selectedEventStatus.value = props.eventStatuses?.find(status => status.id === draft.eventStatusId)
        ?? props.eventStatuses?.find(status => status.default) ?? props.eventStatuses?.[0] ?? null
    selectedRoom.value = draft.roomId ? findRoomById(draft.roomId) : null
    eventName.value = draft.eventName ?? null
    description.value = draft.description ?? ''
    if (draft.project?.id) {
        selectedProject.value = { id: draft.project.id, name: draft.project.name }
        showProjectInfo.value = true
    } else {
        selectedProject.value = null
        showProjectInfo.value = false
    }
    ;(event_properties ?? []).forEach(property => {
        property.checked = (draft.eventPropertyIds ?? []).includes(property.id)
    })
    checkCollisions()
}

/** Kette beenden (letzter Folgetermin bestätigt, abgelehnt oder Fenster geschlossen). */
function finishChain() {
    const finished = {
        reloadPage: chain.value?.reloadPage,
        rooms: Array.from(chainAffected.rooms),
        days: Array.from(chainAffected.days),
    }
    const triggerEventId = chain.value?.triggerEventId
    const ruleName = chain.value?.rule?.name ?? ''
    const createdIds = chainCreatedIds
    // Folgetermine sind entstanden, wenn mehr angelegt wurde als nur der Ausgangstermin
    const createdFollowUps = createdIds.filter((id) => id !== triggerEventId).length > 0
    chain.value = null
    chainDraft.value = null
    chainTriggerInForm.value = false
    chainEditingTrigger.value = false
    chainTriggerSnapshot.value = null
    chainPlan.value = []
    chainPlanSelected.value = []
    pendingChain = null
    chainCreatedIds = []
    chainAffected.rooms.clear()
    chainAffected.days.clear()
    if (createdFollowUps && triggerEventId) {
        void showChainSummary(finished, triggerEventId, ruleName, createdIds)
        return
    }
    chainStartState.value = null
    leaveFinishedChain(finished)
}

/**
 * Abschluss einer Kette: zeigt die gerade angelegten Termine statt des leeren Terminformulars. Der Kalender
 * bekommt sie per Live-Update, deshalb lädt hier nichts neu.
 */
async function showChainSummary(finished, triggerEventId, ruleName, createdIds) {
    chainSummaryClose = finished
    chainSummary.value = { loading: true, ruleName, events: [] }
    chainStartState.value = 'done'
    try {
        const { data } = await axios.get(route('events.description', { event: triggerEventId }))
        chainSummary.value = {
            loading: false,
            ruleName,
            events: createdChainEntries(data?.process_chain?.events, createdIds),
        }
    } catch (e) {
        chainSummary.value = { loading: false, ruleName, events: [] }
    }
    // Ohne Liste gibt es nichts zu zeigen: wie bisher schließen
    if (chainStartState.value === 'done' && chainSummary.value.events.length === 0) closeChainSummary()
}

function closeChainSummary() {
    const finished = chainSummaryClose
    chainSummaryClose = null
    chainSummary.value = { loading: false, ruleName: '', events: [] }
    chainStartState.value = null
    if (finished) leaveFinishedChain(finished)
}

function leaveFinishedChain({ reloadPage, rooms, days }) {
    // liveUpdated: die Termine kamen einzeln per Live-Update an, der Kalender muss dafür nicht neu laden
    emit('closed', true, rooms, days, days, { liveUpdated: true })
    resetState()
    // Kontexte, die sonst über Inertia speichern, bekommen die neuen Termine nur durch Neuladen
    if (reloadPage) router.reload({ preserveScroll: true })
}

/** Nachträglicher Start (Kontextmenü): passende Ketten zum gespeicherten Termin suchen. */
async function initChainStart() {
    const origin = props.chainStartEvent
    try {
        const chains = (await matchEventChains([{
            key: 'event',
            event_type_id: origin.eventTypeId ?? null,
            room_id: origin.roomId ?? null,
        }])).event ?? []
        availableChains.value = chains
        if (chains.length === 0) {
            chainStartState.value = 'none'
        } else if (chains.length === 1) {
            await beginStartedChain(chains[0])
        } else {
            chainStartState.value = 'choose'
        }
    } catch (e) {
        chainStartState.value = 'none'
    }
}

async function beginStartedChain(rule) {
    chainStartState.value = 'loading'
    try {
        const { chainId, existing } = await startEventChainWithExisting(props.chainStartEvent.id, rule.id)
        chain.value = {
            rule,
            chainId,
            triggerEventId: props.chainStartEvent.id,
            previousEventId: null,
            step: 0,
            total: rule.steps,
            lastWasRequest: false,
            reloadPage: savesViaInertia(),
            existing,
            plan: null,
            mode: 'steps',
        }
        await beginChain()
    } catch (e) {
        chainStartMessage.value = e?.response?.status === 422
            ? $t('For series events and for events that were created by an event chain themselves, no event chain can be started.')
            : ''
        chainStartState.value = 'none'
    }
}

async function updateOrCreateEvent(isOptionParam = false, chainToStart = null) {
    // Läuft schon ein Speichervorgang, legt ein zweiter Klick sonst einen zweiten Termin an
    if (isLoading.value) return
    pendingChain = chainToStart
    isOption.value = isOptionParam

    if (allDayEvent.value) {
        startTime.value = '00:00'
        endTime.value = '23:59'
    }
    if (accept.value === false && optionAccept.value === false) {
        isOption.value = true
    }
    // Eigene offene Anfrage bearbeiten ist keine Zusage: sie bleibt Anfrage (sonst lehnt der Server mit 403 ab)
    if (props.event?.occupancy_option && !answersRoomRequest.value) {
        isOption.value = true
    }

    await doSaveEvent()
}
// --- Confirm-Dialog: Terminverschiebung löst Einzeltag-Projektzuordnungen auf ---
const showAssignmentImpactModal = ref(false)
const assignmentImpactList = ref([])
let assignmentImpactConfirmed = false
// Der Precheck fragt nur nach, wenn sich am initialTiming-Snapshot (Deklaration
// weiter oben bei loadFullDescription) wirklich etwas geaendert hat — sonst kam
// der Dialog auch beim reinen Bearbeiten der Beschreibung.
function timingSnapshot() {
    return {
        start: formatDate(startDate.value, allDayEvent.value ? '00:00' : startTime.value),
        end: formatDate(endDate.value, allDayEvent.value ? '23:59' : endTime.value),
        projectId: showProjectInfo.value ? (selectedProject.value?.id ?? null) : null,
        roomId: selectedRoom.value?.id ?? null,
        admissionTime: admissionTime.value || null,
    }
}

/** Zeit oder Raum geändert: das, was einen Termin im Verkauf betrifft. */
function movesTheDate(data) {
    const before = initialTiming.value
    return !before ||
        before.start !== data.start ||
        before.end !== data.end ||
        before.roomId !== (data.roomId ?? null) ||
        before.admissionTime !== data.admissionTime
}

async function checkProjectAssignmentImpact(data) {
    // Globaler Schalter „Projektzuordnungen“ aus → nichts zu bestätigen
    if (!props.event?.id || assignmentImpactConfirmed || page.props.project_assignments_enabled === false) return true
    // Nur Name, Typ und Uhrzeit: Tag und Projekt bleiben, also fällt keine Tageszuordnung heraus
    if (basicsOnly.value) return true

    // Zuordnungen fallen nur durch verschobene Zeiten oder einen Projektwechsel
    // heraus. Bleibt beides gleich, gibt es nichts zu bestaetigen.
    const before = initialTiming.value
    if (
        before &&
        before.start === data.start &&
        before.end === data.end &&
        before.projectId === (data.projectId ?? null)
    ) {
        return true
    }

    try {
        const { data: response } = await axios.get(
            route('events.project-assignment-impact', { event: props.event.id }),
            { params: { start_time: data.start, end_time: data.end, project_id: data.projectId } },
        )

        if ((response.affected ?? []).length) {
            assignmentImpactList.value = response.affected
            showAssignmentImpactModal.value = true
            return false
        }
    } catch (e) {
        // Der Precheck darf das Speichern nie blockieren
    }

    return true
}

async function confirmAssignmentImpactAndSave() {
    assignmentImpactConfirmed = true
    showAssignmentImpactModal.value = false
    await doSaveEvent()
}

async function doSaveEvent() {
    if (isLoading.value) return
    // Vor dem ersten await sperren: solange die Beschreibung nachlädt, war der
    // Speichern-Button sonst noch klickbar und schickte den Termin doppelt
    isLoading.value = true

    // Alle Speicherwege laufen hier durch: ohne geladenen Volltext wuerde
    // payload() eine leere Beschreibung schicken und den Text loeschen.
    if (!await ensureDescriptionLoaded()) {
        isLoading.value = false
        error.value = { description: $t('The description could not be loaded. Please reopen the event before saving.') }
        return
    }

    const data = payload()

    if (!(await checkSeriesImpact())) {
        isLoading.value = false
        return
    }
    if (!(await checkProjectAssignmentImpact(data))) {
        isLoading.value = false
        return
    }
    let headers = {}
    if (props.event?.id && movesTheDate(data)) {
        headers = await ticketingMoveHeaders([props.event.id], { withSeries: data.seriesScope !== 'single' })
        if (!headers) {
            isLoading.value = false
            return
        }
    }
    seriesImpactConfirmed = false
    // Bestätigung gilt nur für genau diesen Speichervorgang — sonst überspringt
    // ein späteres erneutes Verschieben im selben Modal den Precheck stumm
    assignmentImpactConfirmed = false

    // Vor dem Speichern festhalten: danach können die Termindaten schon neu geladen sein
    const predictedRequest = props.event?.id ? editNeedsApproval.value : (isOption.value && !canCreateDirect.value)
    pendingShiftDelta = chainShiftDelta()
    // Terminketten brauchen die Antwort mit dem gespeicherten Termin: immer über axios, Neuladen am Ende der Kette
    if (!chainFlowActive() && savesViaInertia()) {
        if (!props.event?.id) {
            router.post(route('events.store'), data, {
                preserveScroll: true,
                preserveState: (pg) => typeof pg?.component === 'undefined',
                onSuccess: () => {
                    handleSuccessfulSave({ predictedRequest })
                },
                onError: (resp) => {
                    isLoading.value = false
                    error.value = resp
                },
            })
        } else {
            router.put(route('events.update', { event: props.event.id }), data, {
                headers,
                preserveScroll: true,
                preserveState: (pg) => typeof pg?.component === 'undefined',
                onSuccess: () => {
                    handleSuccessfulSave({ predictedRequest })
                },
                onError: (resp) => {
                    isLoading.value = false
                    error.value = resp
                },
            })
        }
        return
    }

    const definitionChangedOnSave = seriesDefinitionChanged()
    try {
        if (chainEditingTrigger.value && chain.value?.triggerEventId) {
            await saveChainTriggerCorrection(data)
            return
        }
        if (!props.event?.id) {
            const { data: created } = await axios.post('/events', data)
            const createdEvent = created?.data ?? created
            if (chainFlowActive()) {
                isLoading.value = false
                // Ohne gespeicherten Termin in der Antwort fehlt der Kette der Bezug: nicht mit leerer ID weiterrechnen
                if (!createdEvent?.id) {
                    pendingChain = null
                    chainDraft.value = null
                    chainStartMessage.value = chainLoadErrorMessage(null)
                    chainStartState.value = 'none'
                    return
                }
                await advanceChain(createdEvent)
                return
            }
            handleSuccessfulSave({ createdAsRequest: createdEvent?.occupancy_option, predictedRequest })
            return
        }
        const { data: updated } = await axios.put(`/events/${props.event.id}`, data, { headers })
        // Mitgeänderte Serientermine kommen einzeln per Live-Update; eine Turnus-/Ende-Änderung legt aber Termine
        // ohne Einzel-Signal in den Papierkorb
        if (isSeriesEvent.value && seriesScope.value !== 'single' && definitionChangedOnSave) refetchCalendarAfterSeriesChange()
        handleSuccessfulSave({ serverState: updated?.room_request, predictedRequest, skippedSeries: updated?.skipped_series_events })
    } catch (e) {
        isLoading.value = false
        pendingChain = null
        error.value = e?.response?.data?.errors ?? e
    }
}

/**
 * Hinweis „Raumanfrage gestellt“ nur, wenn wirklich eine entstanden ist: vorher kam er nach jedem Speichern ohne
 * Direktbuchrecht, auch wenn ein bestätigter Termin fest blieb. Ohne Server-Antwort (Inertia-Weg) gilt die Vorhersage.
 */
function handleSuccessfulSave({ serverState = null, createdAsRequest = null, predictedRequest = null, skippedSeries = 0 } = {}) {
    isLoading.value = false
    // Inertia-Weg: der Server meldet übersprungene Serientermine als Flash-Toast
    skippedSeriesEvents.value = Number(skippedSeries) > 0 ? Number(skippedSeries) : 0

    const kind = requestSubmittedKind({
        isNewEvent: !props.event?.id,
        serverState,
        createdAsRequest,
        predictedRequest: !!predictedRequest,
    })
    if (kind) {
        submittedRequestKind.value = kind
        requestSubmitted.value = true
        return
    }
    if (skippedSeriesEvents.value > 0) return

    // Kettentermin verschoben: anbieten, die späteren Termine der Kette mitzunehmen (nie ungefragt)
    if (pendingShiftDelta !== 0 && !savesViaInertia()) {
        openChainShiftOffer(pendingShiftDelta)
        return
    }
    closeModal(true)
}

/** Um wie viele Minuten (nach Uhrzeit) wurde der Beginn dieses Kettentermins verschoben? 0 = kein Angebot. */
function chainShiftDelta() {
    if (!props.event?.id || !processChain.value || initialWallStart === null) return 0
    // Angeboten wird, sobald es weitere Termine der Kette gibt, frühere wie spätere
    if (!chainEvents.value.some((entry) => !entry.current)) return 0
    const now = wallClockMinutes(startDate.value, allDayEvent.value ? '00:00' : startTime.value)
    return now === null ? 0 : now - initialWallStart
}

async function openChainShiftOffer(delta) {
    pendingShiftDelta = 0
    chainShift.value = { delta, events: [], movedEvent: null, selected: [], loading: true, saving: false, error: '' }
    chainStartState.value = 'shift'
    try {
        const { events, movedEvent } = await previewChainShift(props.event.id, delta)
        if (!events.length) {
            closeModal(true)
            return
        }
        chainShift.value.events = events
        chainShift.value.movedEvent = movedEvent
        // Vorausgewählt sind die Termine, die in der Kette nach dem verschobenen kommen; frühere Termine
        // (auch der Ausgangstermin) lassen sich dazuwählen
        chainShift.value.selected = events.map((entry) => !!entry.can_update && !!entry.later)
    } catch (e) {
        closeModal(true)
        return
    } finally {
        chainShift.value.loading = false
    }
}

async function applyChainShift() {
    const ids = chainShift.value.events.filter((entry, index) => chainShift.value.selected[index]).map((entry) => entry.id)
    if (!ids.length || chainShift.value.saving) return
    chainShift.value.saving = true
    chainShift.value.error = ''
    try {
        await shiftChainEvents(props.event.id, chainShift.value.delta, ids)
        refetchCalendarAfterSeriesChange()
        closeModal(true)
    } catch (e) {
        chainShift.value.error = e?.response?.data?.message ?? $t('The events could not be moved.')
    } finally {
        chainShift.value.saving = false
    }
}

/** Aus der Kettenübersicht zu einem anderen Termin der Kette wechseln. */
async function jumpToChainEvent(entry) {
    if (!openChainEvent || isLoading.value) return
    try {
        openChainEvent(await fetchChainEvent(entry.id))
    } catch (e) {
        error.value = e?.response?.data?.errors ?? e
    }
}

/** Alle Termine der Kette, die die Person löschen darf, in den Papierkorb legen. */
async function trashChain() {
    const ids = deletableChainEvents.value.map((entry) => entry.id)
    if (!ids.length || isLoading.value) return
    isLoading.value = true
    try {
        await axios.delete(route('event.bulk.multi-edit.delete'), { data: { eventIds: ids } })
        refetchCalendarAfterSeriesChange()
        isLoading.value = false
        closeModal(true)
    } catch (e) {
        isLoading.value = false
        confirmChainTrash.value = false
        error.value = e?.response?.data?.errors ?? e
    }
}

function newClientRequestId() {
    // crypto.randomUUID fehlt ohne HTTPS und in alten Browsern
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') return crypto.randomUUID()
    return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`
}
async function afterConfirm(confirmed) {
    if (!confirmed) {
        deleteComponentVisible.value = false
        return
    }
    isLoading.value = true
    try {
        await axios.delete(`/events/${props.event.id}`)
        isLoading.value = false
        closeModal(true)
    } catch (e) {
        isLoading.value = false
        error.value = e?.response?.data?.errors ?? e
    }
}

// neue lokale UI-States/Methoden
const showProjectPicker = ref(false)

// beim Öffnen initial steuern (falls Projekt schon gesetzt, Picker ausblenden)
const _origOpenModal = openModal
openModal = function () {
    _origOpenModal()
    showProjectPicker.value = !selectedProject.value?.id
}

const projectSearchRef = ref(null)
const projectNameRef = ref(null)

// Umschalten: Bestehend
function switchToExisting() {
    creatingProject.value = false
    nextTick(() => projectSearchRef.value?.focus?.())
}

// Umschalten: Neu
function switchToNew() {
    // NICHTS automatisch bestätigen – einfach editierbares Feld lassen
    creatingProject.value = true
    selectedProject.value = null // wichtig: kein bestehendes Projekt aktiv
    nextTick(() => projectNameRef.value?.focus?.())
}

// Entfernen
function removeProject() {
    selectedProject.value = null
    // bleib in bestehendem Modus? Dann zeig Suche; oder wechsel optional zu "Neu":
    // creatingProject.value = true
}

watch([startDate, startTime, allDayEvent], () => {
    // Endzeit ggf. automatisch anpassen, wenn Start sich ändert
    if (!endTime.value || endAutoFilled.value) updateTimes()
})

// Projektgruppen des gewählten Projekts neben dem Namen anzeigen (Suche/zuletzt geöffnet liefern sie nicht mit)
const projectGroups = ref([])
const projectGroupLabel = computed(() => projectGroups.value.map(group => group.name).join(', '))
watch(() => selectedProject.value?.id, async (projectId) => {
    projectGroups.value = []
    if (!projectId) return
    try {
        const { data } = await axios.get(route('project.groupNames', { project: projectId }), { skipErrorToast: true }) // Lesezugriff, best effort
        if (selectedProject.value?.id === projectId) projectGroups.value = Array.isArray(data) ? data : []
    } catch {
        // ohne Gruppenangabe weiter
    }
}, { immediate: true })

// Auswahl aus Suche
function chooseProjectFromPicker(project) {
    chooseProject(project)      // deine vorhandene Methode (setzt selectedProject)
    // nach Auswahl → Chip anzeigen (Suche verschwindet automatisch)
}

// Innere Dialoge: solange einer offen ist (und kurz danach) darf der äußere Dialog nicht auf „close“ reagieren
const innerDialogOpen = computed(() =>
    showSeriesDeleteModal.value || showSeriesDetachModal.value || showSeriesImpactModal.value
    || showAssignmentImpactModal.value || showDiscardConfirmation.value
)
let suppressOuterCloseUntil = 0
watch(innerDialogOpen, (open) => {
    if (!open) suppressOuterCloseUntil = Date.now() + 500
})

// Vorschau beim Anlegen nachziehen (steht am Ende, weil die Quellen erst weiter oben deklariert werden)
watch(
    [series, startDate, startTime, endDate, endTime, allDayEvent, selectedFrequency, seriesEndDate, seriesEndMode, seriesOccurrenceCount, seriesWeekdays, () => selectedRoom.value?.id],
    () => scheduleSeriesPreview(),
    { deep: true }
)
</script>
