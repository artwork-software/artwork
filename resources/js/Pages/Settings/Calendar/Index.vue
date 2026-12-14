<template>
    <CalendarSettingsHeader :title="$t('Calendar Settings')" :description="$t('Define global settings for the calendar.')">
        <SettingsGuideBanner
            class="mb-5"
            storage-key="settings-guide.calendar.general"
            title="How does this area work?"
            :paragraphs="[
                '“Hidden from” and “Hidden until” define a range of hours that the day view of the calendar and the shift plan hides, as long as nothing is scheduled in it on that day. The range may span midnight: to keep 08:00 to 23:00 visible, enter 23:00 under “Hidden from” and 08:00 under “Hidden until”.',
                'Day remarks add one shared remark per day as a separate column in the calendar, the planning calendar and the shift plan.',
                '“Events past midnight” controls whether an event that ends in the early hours of the following day is also shown on that day.',
                'If project creation from events is deactivated, events can only be linked to existing projects.',
                'If event conflicts are highlighted, the calendar frames events in the same room that overlap by at least one minute in red, so double bookings stand out.',
            ]"
        />
        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5">
            <div>
                <BasePageTitle
                    :title="$t('Calendar Settings')"
                    :description="$t('Defines which hours the day view of the calendar and the shift plan hides. Hours with events or shifts stay visible. The range may span midnight (e.g. hidden from 22:00 until 08:00).')" />
            </div>

            <div class="my-5">
               <VisualFeedback :text="visualFeedbackText" :showSaveSuccess="showVisualFeedback" :background-color="visualFeedbackBackgroundColor" />

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 max-w-2xl mt-5">
                    <div>
                        <BaseInput type="time"
                            id="start"
                            v-model="tinyTimePeriod.start"
                            :label="$t('Hidden from')"
                            @focusout="saveTinyCalendarSettings"

                        />
                    </div>
                    <div>
                        <BaseInput type="time"
                            id="end"
                            v-model="tinyTimePeriod.end"
                            :label="$t('Hidden until')"
                            @focusout="saveTinyCalendarSettings"
                        />
                    </div>
                </div>
            </div>
        </div>

        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5 mt-5">
            <BasePageTitle
                :title="$t('Day remarks')"
                :description="$t('If activated, the calendar, planning calendar and shift plan show a separate day remarks column with one shared remark per day. Who can see and edit the remarks is controlled via the user permissions.')" />

            <SwitchGroup as="div" class="flex flex-row items-center gap-x-2 cursor-pointer mt-4">
                <SwitchLabel as="span" class="text-sm">
                    <span :class="[!tinyTimePeriod.day_remarks_enabled ? 'font-bold' : 'font-medium', 'text-text']">
                        {{ $t('Deactivated') }}
                    </span>
                </SwitchLabel>
                <Switch v-model="tinyTimePeriod.day_remarks_enabled"
                        @update:model-value="saveDayRemarksSettings"
                        :class="[
                            tinyTimePeriod.day_remarks_enabled ?
                                'bg-accent-600' :
                                'bg-border-subtle',
                            'relative inline-flex h-3 w-6 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-accent-600 focus:ring-offset-2'
                        ]">
                    <span aria-hidden="true" :class="[tinyTimePeriod.day_remarks_enabled ? 'translate-x-3' : 'translate-x-0', 'pointer-events-none inline-block h-2 w-2 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out']" />
                </Switch>
                <SwitchLabel as="span" class="text-sm">
                    <span :class="[tinyTimePeriod.day_remarks_enabled ? 'font-bold' : 'font-medium', 'text-text']">
                        {{ $t('Activate day remarks column') }}
                    </span>
                </SwitchLabel>
            </SwitchGroup>

            <fieldset v-if="tinyTimePeriod.day_remarks_enabled" class="mt-5">
                <legend class="text-sm font-semibold text-text">{{ $t('Visibility of the column') }}</legend>
                <div class="mt-2 space-y-3">
                    <label class="flex items-start gap-x-2 cursor-pointer">
                        <input type="radio"
                               name="day_remarks_mandatory"
                               :value="false"
                               v-model="tinyTimePeriod.day_remarks_mandatory"
                               @change="saveDayRemarksSettings"
                               class="mt-0.5 h-4 w-4 border-border text-accent-600 focus:ring-accent-600"/>
                        <span class="text-sm text-text">
                            <span class="font-medium">{{ $t('Users decide themselves') }}</span>
                            <span class="block text-xs text-text-subtle">{{ $t('Users can show or hide the column via their display settings. It is shown by default.') }}</span>
                        </span>
                    </label>
                    <label class="flex items-start gap-x-2 cursor-pointer">
                        <input type="radio"
                               name="day_remarks_mandatory"
                               :value="true"
                               v-model="tinyTimePeriod.day_remarks_mandatory"
                               @change="saveDayRemarksSettings"
                               class="mt-0.5 h-4 w-4 border-border text-accent-600 focus:ring-accent-600"/>
                        <span class="text-sm text-text">
                            <span class="font-medium">{{ $t('Column is mandatory for all users') }}</span>
                            <span class="block text-xs text-text-subtle">{{ $t('The column is always shown and cannot be hidden via the display settings.') }}</span>
                        </span>
                    </label>
                </div>
            </fieldset>
        </div>

        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5 mt-5">
            <BasePageTitle
                :title="$t('Events past midnight')"
                :description="$t('By default, an event that runs past midnight also appears on the following day. If activated, events that end on the following day no later than the set time are only shown on their start day in the calendar, the planning calendar and the PDF export. The day view with hour grid and the shift plan remain unchanged.')" />

            <SwitchGroup as="div" class="flex flex-row items-center gap-x-2 cursor-pointer mt-4">
                <Switch v-model="tinyTimePeriod.overnight_events_on_start_day_only"
                        @update:model-value="postCalendarSettings"
                        :class="[
                            tinyTimePeriod.overnight_events_on_start_day_only ?
                                'bg-accent-600' :
                                'bg-border-subtle',
                            'relative inline-flex h-3 w-6 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-accent-600 focus:ring-offset-2'
                        ]">
                    <span aria-hidden="true" :class="[tinyTimePeriod.overnight_events_on_start_day_only ? 'translate-x-3' : 'translate-x-0', 'pointer-events-none inline-block h-2 w-2 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out']" />
                </Switch>
                <SwitchLabel as="span" class="text-sm">
                    <span :class="[tinyTimePeriod.overnight_events_on_start_day_only ? 'font-bold' : 'font-medium', 'text-text']">
                        {{ $t('Show events past midnight only on their start day') }}
                    </span>
                </SwitchLabel>
            </SwitchGroup>

            <div v-if="tinyTimePeriod.overnight_events_on_start_day_only" class="max-w-xs mt-5">
                <BaseInput type="time"
                    id="overnight_events_until"
                    v-model="tinyTimePeriod.overnight_events_until"
                    :label="$t('End on the following day no later than')"
                    @focusout="saveTinyCalendarSettings"
                />
            </div>
        </div>

        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5 mt-5">
            <BasePageTitle
                :title="$t('Project link of events')"
                :description="$t('Controls whether a new project can be created directly from an event.')" />

            <SwitchGroup as="div" class="flex flex-row items-center gap-x-2 cursor-pointer mt-4">
                <Switch v-model="tinyTimePeriod.project_creation_from_events_enabled"
                        @update:model-value="postCalendarSettings"
                        :class="[
                            tinyTimePeriod.project_creation_from_events_enabled ?
                                'bg-accent-600' :
                                'bg-border-subtle',
                            'relative inline-flex h-3 w-6 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-accent-600 focus:ring-offset-2'
                        ]">
                    <span aria-hidden="true" :class="[tinyTimePeriod.project_creation_from_events_enabled ? 'translate-x-3' : 'translate-x-0', 'pointer-events-none inline-block h-2 w-2 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out']" />
                </Switch>
                <SwitchLabel as="span" class="text-sm">
                    <span :class="[tinyTimePeriod.project_creation_from_events_enabled ? 'font-bold' : 'font-medium', 'text-text']">
                        {{ $t('Project creation possible when creating events') }}
                    </span>
                </SwitchLabel>
                <ToolTipComponent
                    icon="IconInfoCircle"
                    icon-size="h-4 w-4"
                    :tooltip-text="$t('If activated, a new project can be created directly in the event dialog when linking a project. If deactivated, events can only be linked to existing projects, so that projects are not created by accident.')"
                    direction="top"
                    gray-icon
                    classes-button=""
                    tooltip-css-class="aw-tooltip-wide"
                />
            </SwitchGroup>
        </div>
        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5 mt-5">
            <BasePageTitle
                :title="$t('Event conflicts')"
                :description="$t('Controls whether overlapping events in the same room are marked in the calendar.')" />

            <SwitchGroup as="div" class="flex flex-row items-center gap-x-2 cursor-pointer mt-4">
                <Switch v-model="tinyTimePeriod.highlight_event_conflicts"
                        @update:model-value="postCalendarSettings"
                        :class="[
                            tinyTimePeriod.highlight_event_conflicts ?
                                'bg-accent-600' :
                                'bg-border-subtle',
                            'relative inline-flex h-3 w-6 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-accent-600 focus:ring-offset-2'
                        ]">
                    <span aria-hidden="true" :class="[tinyTimePeriod.highlight_event_conflicts ? 'translate-x-3' : 'translate-x-0', 'pointer-events-none inline-block h-2 w-2 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out']" />
                </Switch>
                <SwitchLabel as="span" class="text-sm">
                    <span :class="[tinyTimePeriod.highlight_event_conflicts ? 'font-bold' : 'font-medium', 'text-text']">
                        {{ $t('Highlight event conflicts in the calendar') }}
                    </span>
                </SwitchLabel>
                <ToolTipComponent
                    icon="IconInfoCircle"
                    icon-size="h-4 w-4"
                    :tooltip-text="$t('If activated, events in the same room that overlap by at least one minute get a shared red frame in the calendar. Events that directly follow each other are not a conflict.')"
                    direction="top"
                    gray-icon
                    classes-button=""
                    tooltip-css-class="aw-tooltip-wide"
                />
            </SwitchGroup>
        </div>
    </CalendarSettingsHeader>
</template>

<script setup>
import { toastValidationErrors } from "@/Helper/appToast";

import CalendarSettingsHeader from "@/Pages/Settings/Components/CalendarSettingsHeader.vue";
import TinyPageHeadline from "@/Components/Headlines/TinyPageHeadline.vue";
import TimeInputComponent from "@/Components/Inputs/TimeInputComponent.vue";
import {useForm, usePage} from "@inertiajs/vue3";
import {ref} from "vue";
import VisualFeedback from "@/Components/Feedback/VisualFeedback.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BasePageTitle from "@/Artwork/Titles/BasePageTitle.vue";
import SettingsGuideBanner from "@/Artwork/Guide/SettingsGuideBanner.vue";
import {Switch, SwitchGroup, SwitchLabel} from "@headlessui/vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";

const props = defineProps({
    calendarSettings: {
        type: Object,
        required: true
    }
})

const tinyTimePeriod = useForm({
    start: props.calendarSettings ? props.calendarSettings.start : '00:00',
    end: props.calendarSettings ? props.calendarSettings.end : '08:00',
    day_remarks_enabled: props.calendarSettings?.day_remarks_enabled ?? false,
    day_remarks_mandatory: props.calendarSettings?.day_remarks_mandatory ?? false,
    project_creation_from_events_enabled: props.calendarSettings?.project_creation_from_events_enabled ?? true,
    highlight_event_conflicts: props.calendarSettings?.highlight_event_conflicts ?? true,
    overnight_events_on_start_day_only: props.calendarSettings?.overnight_events_on_start_day_only ?? false,
    overnight_events_until: props.calendarSettings?.overnight_events_until ?? '04:00',
})

const showVisualFeedback = ref(false)
const visualFeedbackText = ref('')
const visualFeedbackBackgroundColor = ref('bg-success')
const saveTinyCalendarSettings = () => {
    if(!tinyTimePeriod.isDirty) {
        return
    }


    /*if ( tinyTimePeriod.end < tinyTimePeriod.start ) {
        visualFeedbackText.value = 'The end time must be greater than the start time.'
        visualFeedbackBackgroundColor.value = 'bg-danger'
        showVisualFeedback.value = true
        setTimeout(() => {
            showVisualFeedback.value = false
            visualFeedbackBackgroundColor.value = 'bg-success'
            visualFeedbackText.value = ''
        }, 3000)
        return
    }*/


    postCalendarSettings()
}

// Toggle/Radio speichern sofort — isDirty-Check entfällt, da @update:model-value
// bereits nur bei echter Änderung feuert
const saveDayRemarksSettings = () => {
    postCalendarSettings()
}

const postCalendarSettings = () => {
    tinyTimePeriod.post(route('calendar-settings.store'),{
        preserveScroll: true,
        onSuccess: () => {
            visualFeedbackText.value = 'Saved. The changes have been successfully applied.'
            visualFeedbackBackgroundColor.value = 'bg-success'
            showVisualFeedback.value = true
            setTimeout(() => {
                showVisualFeedback.value = false
                visualFeedbackBackgroundColor.value = 'bg-success'
                visualFeedbackText.value = ''
            }, 3000)
        },
        onError: (errors) => toastValidationErrors(errors),
    })
}

</script>

<style scoped>

</style>
