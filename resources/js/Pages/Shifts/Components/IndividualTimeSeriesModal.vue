<!-- resources/js/Components/IndividualTimes/IndividualTimeSeriesModal.vue -->
<template>

    <ArtworkBaseModal
        :modal-size="'sm:max-w-5xl'"
        :title="$t('Recurring individual times')"
        :description="$t('Define recurring individual times for selected people.')"
        :is-in-shift-plan="isInShiftPlan"
        @close="handleClose"
    >

        <div class="space-y-6">
            <!-- Top Info -->
            <div class="flex flex-col gap-3 rounded-xl border border-border-subtle bg-surface-sunken/80 px-4 py-3 text-xs text-text-muted">
                <div class="flex items-center gap-2 font-medium text-text">
                    <PropertyIcon name="IconRepeat" class="h-4 w-4" />
                    <span>{{ $t('Series configuration') }}</span>
                </div>
                <p class="leading-snug">
                    {{ $t('Define date range, recurrence and weekdays. Then select all people for whom the times should be created automatically.') }}
                </p>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <!-- LEFT: Time & Recurrence -->
                <div class="space-y-5">
                    <!-- Series title -->
                    <div class="space-y-1.5">
                        <label class="flex items-center gap-2 text-xs font-medium text-text-muted">
                            <PropertyIcon name="IconCalendar" class="h-4 w-4" />
                            <span>{{ $t('Series title (optional)') }}</span>
                        </label>
                        <BaseInput
                            id="series_title"
                            v-model="form.title"
                            :placeholder="$t('e.g. Office time, Homeoffice, Training')"
                            :is-small="true"
                        />
                    </div>

                    <!-- Dates -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <label class="flex items-center gap-2 text-xs font-medium text-text-muted">
                                <PropertyIcon name="IconCalendar" class="h-4 w-4" />
                                <span>{{ $t('Start date') }}</span>
                            </label>
                            <BaseInput
                                id="series_start_date"
                                v-model="form.start_date"
                                type="date"
                                :is-small="true"
                                :min="minDate ?? undefined"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <label class="flex items-center gap-2 text-xs font-medium text-text-muted">
                                <PropertyIcon name="IconCalendar" class="h-4 w-4" />
                                <span>{{ $t('End date') }}</span>
                            </label>
                            <BaseInput
                                id="series_end_date"
                                v-model="form.end_date"
                                type="date"
                                :is-small="true"
                                :min="form.start_date || minDate || undefined"
                            />
                        </div>
                    </div>

                    <!-- Times -->
                    <div class="space-y-2 rounded-xl border border-border-subtle bg-white/80 p-4 shadow-sm">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-xs font-medium text-text-muted">
                                <PropertyIcon name="IconClock" class="h-4 w-4" />
                                <span>{{ $t('Time') }}</span>
                            </div>
                            <label class="inline-flex cursor-pointer items-center gap-2 text-xs text-text-muted">
                                <input
                                    v-model="form.full_day"
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-border text-accent-600 focus:ring-accent-600"
                                />
                                <span>{{ $t('Full day') }}</span>
                            </label>
                        </div>

                        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <label class="text-[11px] font-medium uppercase tracking-wide text-text-subtle">
                                    {{ $t('Start') }}
                                </label>
                                <BaseInput
                                    id="series_start_time"
                                    v-model="form.start_time"
                                    type="time"
                                    :is-small="true"
                                    :disabled="form.full_day"
                                />
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[11px] font-medium uppercase tracking-wide text-text-subtle">
                                    {{ $t('End') }}
                                </label>
                                <BaseInput
                                    id="series_end_time"
                                    v-model="form.end_time"
                                    type="time"
                                    :is-small="true"
                                    :disabled="form.full_day"
                                />
                            </div>
                        </div>

                        <!-- Break Minutes -->
                        <div v-if="!form.full_day" class="space-y-1.5 pt-2 border-t border-border-subtle">
                            <BaseInput
                                id="series_break_minutes"
                                v-model.number="form.break_minutes"
                                type="number"
                                :label="$t('Break (minutes)')"
                                :is-small="true"
                                :min="0"
                                :step="1"
                                @input="autoBreak.markManual()"
                            />
                            <LegalBreakHint
                                :break-minutes="form.break_minutes"
                                :legal-minutes="autoBreak.legalMinutes.value"
                                :has-times="autoBreak.hasTimes.value"
                                @reset="autoBreak.resetToLegal()"
                            />
                            <p class="text-[11px] text-text-subtle leading-snug">
                                {{ infoText }}
                            </p>
                        </div>
                    </div>

                    <!-- Recurrence -->
                    <div class="space-y-3 rounded-xl border border-border-subtle bg-white/80 p-4 shadow-sm">
                        <div class="flex items-center gap-2 text-xs font-medium text-text-muted">
                            <PropertyIcon name="IconRepeat" class="h-4 w-4" />
                            <span>{{ $t('Recurrence') }}</span>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="space-y-2">
                                <label class="text-[11px] font-medium uppercase tracking-wide text-text-subtle">
                                    {{ $t('Frequency') }}
                                </label>
                                <select
                                    v-model="form.frequency"
                                    class="w-full rounded-lg border border-border-subtle bg-white px-3 py-3 shadow-sm text-sm outline-none focus:border-accent-600 focus:ring-1 focus:ring-accent-600"
                                >
                                    <option value="weekly">{{ $t('Weekly') }}</option>
                                </select>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-[11px] font-medium uppercase tracking-wide text-text-subtle">
                                    {{ $t('Interval') }}
                                </label>
                                <div class="flex items-center gap-2">
                                    <BaseInput
                                        id="series_interval"
                                        v-model="form.interval"
                                        type="number"
                                        :is-small="true"
                                        :step="1"
                                    />
                                    <span class="text-xs text-text-subtle">
                                        {{ $t('e.g. 1 = every week, 2 = every 2 weeks') }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Weekdays -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-medium uppercase tracking-wide text-text-subtle">
                                    {{ $t('Weekdays') }}
                                </span>
                                <button
                                    type="button"
                                    class="text-[11px] font-medium text-accent-600 hover:text-accent-700"
                                    @click="selectAllWeekdays"
                                >
                                    {{ $t('Select all') }}
                                </button>
                            </div>
                            <div class="grid grid-cols-7 gap-1.5">
                                <button
                                    v-for="day in weekdayOptions"
                                    :key="day.value"
                                    type="button"
                                    class="flex h-8 items-center justify-center rounded-lg border text-xs font-medium transition hover:border-accent-200 hover:text-accent-600"
                                    :class="form.weekdays.includes(day.value) ? 'border-accent-600 bg-accent-50 text-accent-700 shadow-[0_0_0_1px_rgba(79,70,229,0.25)]'
                                        : 'border-border-subtle bg-white text-text-muted'"
                                    @click="toggleWeekday(day.value)"
                                >
                                    {{ $t(day.label) }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- RIGHT: Subjects / Search -->
                <div class="space-y-5">
                    <!-- Search (entfällt, wenn die Person fest vorgegeben ist, z. B. im eigenen Einsatzplan) -->
                    <div v-if="!lockedSubject" class="space-y-2 rounded-xl border border-border-subtle bg-white/80 p-4 shadow-sm">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-xs font-medium text-text-muted">
                                <PropertyIcon name="IconUserSearch" class="h-4 w-4" />
                                <span>{{ $t('Search people') }}</span>
                            </div>
                            <span class="text-[11px] text-text-subtle">
                                {{ $t('Users, freelancers or service providers') }}
                            </span>
                        </div>

                        <div class="mt-2">
                            <BaseInput
                                id="series_subject_search"
                                v-model="search"
                                :placeholder="$t('Type a name to search...')"
                                :is-small="true"
                                :show-loading="isSearching"
                            />
                        </div>

                        <!-- Search results -->
                        <div class="mt-3 max-h-56 space-y-1 overflow-y-auto rounded-lg bg-surface-sunken/60 p-2">
                            <div
                                v-if="isSearching"
                                class="flex items-center gap-2 rounded-md bg-white/80 px-3 py-2 text-xs text-text-subtle"
                            >
                                <span class="h-2 w-2 animate-pulse rounded-full bg-accent-600"></span>
                                <span>{{ $t('Searching...') }}</span>
                            </div>
                            <div
                                v-else-if="searchResults.length === 0 && search.length > 0"
                                class="rounded-md bg-white/80 px-3 py-2 text-xs text-text-subtle"
                            >
                                {{ $t('No results found for your search.') }}
                            </div>
                            <template v-else>
                                <button
                                    v-for="result in searchResults"
                                    :key="`${result.type}-${result.id}`"
                                    type="button"
                                    class="group flex w-full items-center justify-between gap-3 rounded-md bg-white/80 px-3 py-2 text-left text-xs text-text-muted shadow-sm transition hover:-translate-y-[1px] hover:bg-accent-50/80 hover:shadow-md"
                                    @click="addSubject(result)"
                                >
                                    <div class="flex items-center gap-2">
                                        <img
                                            :src="result.profile_photo_url"
                                            class="h-6 w-6 rounded-full object-cover ring-1 ring-border-subtle"
                                            alt=""
                                        />
                                        <div>
                                            <div class="font-medium text-text">
                                                {{ result.display_name }}
                                            </div>
                                            <div class="text-[11px] text-text-subtle">
                                                {{ subjectTypeLabel(result.type) }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <span
                                            v-if="isSelected(result)"
                                            class="inline-flex items-center gap-1 rounded-full bg-success-surface px-2 py-0.5 text-[10px] font-medium text-success"
                                        >
                                            <PropertyIcon name="IconCheck" class="h-3 w-3" />
                                            {{ $t('Added') }}
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 rounded-full bg-accent-50 px-2 py-0.5 text-[10px] font-medium text-accent-700 group-hover:bg-accent-100"
                                        >
                                            <PropertyIcon name="IconCirclePlus" class="h-3 w-3" />
                                            {{ $t('Add') }}
                                        </span>
                                    </div>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Selection -->
                    <div class="space-y-2 rounded-xl border border-border-subtle bg-white/80 p-4 shadow-sm">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-xs font-medium text-text-muted">
                                <PropertyIcon name="IconUsers" class="h-4 w-4" />
                                <span>{{ $t('Selected people') }}</span>
                            </div>
                            <span class="text-[11px] text-text-subtle">
                                {{ $t('{count} selected', { count: subjects.length }) }}
                            </span>
                        </div>

                        <div
                            v-if="seriesUuid && subjects.length > 1"
                            class="mt-2 flex items-start gap-2 rounded-lg bg-warning-surface border border-warning-border px-3 py-2 text-[11px] text-warning"
                        >
                            <PropertyIcon name="IconAlertTriangle" class="h-3.5 w-3.5 mt-0.5 shrink-0" stroke-width="2" />
                            <span>{{ $t('This series includes several people. Changes apply to all people listed here. Removed people keep their previously created times.') }}</span>
                        </div>

                        <div
                            v-if="subjects.length === 0"
                            class="mt-2 rounded-lg border border-dashed border-border-subtle bg-surface-sunken/80 px-3 py-2 text-xs text-text-subtle"
                        >
                            {{ $t('No people selected yet. Use the search above to find users, freelancers or service providers.') }}
                        </div>

                        <div
                            v-else
                            class="mt-2 flex flex-wrap gap-1.5"
                        >
                            <div
                                v-for="subject in subjects"
                                :key="`${subject.type}-${subject.id}`"
                                class="inline-flex items-center rounded-full bg-surface-sunken text-[11px] text-text-muted shadow-sm"
                            >
                                <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-border-subtle text-[10px] font-semibold text-text-muted">
                                    {{ subjectInitials(subject.display_name) }}
                                </span>
                                <div class="inline-flex items-center gap-1.5 py-1 px-2">
                                    <span class="font-medium">
                                        {{ subject.display_name }}
                                    </span>
                                    <span class="rounded-full bg-white/80 px-1.5 py-0.5 text-[9px] uppercase tracking-wide text-text-subtle">
                                        {{ subjectTypeLabel(subject.type) }}
                                    </span>
                                    <button
                                        v-if="!lockedSubject"
                                        type="button"
                                        class="ml-0.5 rounded-full p-0.5 text-text-subtle hover:bg-border-subtle/80 hover:text-text-muted"
                                        @click="removeSubject(subject)"
                                    >
                                        <PropertyIcon name="IconX" class="h-3 w-3" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="grid grid-cols-2 border-t border-border-subtle pt-4 gap-3">
                <div class="flex items-center gap-2 text-[11px] text-text-subtle">
                    <PropertyIcon name="IconInfoCircle" class="h-3.5 w-3.5 min-h-3.5 min-w-3.5" />
                    <span>
                        {{ $t('All times will be stored as individual times per selected person and date. They can later be found via the series (UUID).') }}
                    </span>
                </div>
                <BaseAlertComponent
                    v-if="deleteError"
                    message="The series could not be deleted. Please try again or check your permissions."
                    use-translation
                    type="error"
                />
                <div class="flex justify-end gap-2">
                    <BaseUIButton
                        :label="$t('Cancel')"
                        is-cancel-button
                        type="button"
                        @click="handleClose"
                    />
                    <BaseUIButton
                        :disabled="isSubmitting || !canSubmit"
                        type="button"
                        :is-add-button="true"
                        @click="submit"
                    >
                        <span v-if="isSubmitting" class="mr-2 h-3 w-3 animate-spin rounded-full border border-white border-b-transparent"></span>
                        {{ seriesUuid ? $t('Update series') : $t('Create series') }}
                    </BaseUIButton>
                    <BaseUIButton
                        v-if="seriesUuid"
                        is-delete-button
                        type="button"
                        @click="showDeleteModal = true"
                        :label="$t('Delete series')"
                    />
                </div>
            </div>
        </div>
        <ArtworkBaseDeleteModal
            v-if="showDeleteModal"
            :title="$t('Delete series')"
            :description="$t('When deleted, all associated individual times are irrevocably removed.')"
            @close="showDeleteModal = false"
            @delete="deleteSeries"
        />
    </ArtworkBaseModal>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { useI18n } from 'vue-i18n';

import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue';
import BaseInput from '@/Artwork/Inputs/BaseInput.vue';
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue';
import ArtworkBaseDeleteModal from '@/Artwork/Modals/ArtworkBaseDeleteModal.vue';
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue';
import { useLegalBreak } from '@/Composeables/useLegalBreak';
import { useAutoBreak } from '@/Composeables/useAutoBreak';
import LegalBreakHint from '@/Components/Inputs/LegalBreakHint.vue';
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";

type SubjectType = 'user' | 'freelancer' | 'service_provider';

interface Subject {
    id: number;
    type: SubjectType;
    display_name: string;
}

const props = defineProps<{
    isInShiftPlan?: boolean;
    seriesUuid?: string | null;
    initialSubject?: Subject | null;
    // Person fest vorgegeben (eigener Einsatzplan): keine Suche, nicht entfernbar
    lockedSubject?: boolean;
    // Vorbelegung für neue Serien (Y-m-d), z. B. der angeklickte Tag
    initialStartDate?: string | null;
    // frühester erlaubter Tag (Y-m-d), z. B. heute ohne Verwaltungsrecht
    minDate?: string | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'created'): void;
    (e: 'updated'): void;
}>();

const { t } = useI18n();

const form = useForm({
    title: '',
    start_date: '',
    end_date: '',
    start_time: '',
    end_time: '',
    full_day: false,
    break_minutes: 0,
    frequency: 'weekly',
    interval: 1 as number | string,
    weekdays: [1, 2, 3, 4, 5] as number[], // default Mon–Fri
    subjects: [] as Subject[],
});

const search = ref('');
const searchResults = ref<any[]>([]);
const isSearching = ref(false);
const searchTimeout = ref<number | null>(null);
const isSubmitting = ref(false);
const showDeleteModal = ref(false);
const deleteError = ref(false);
// Auto-Pause nach ArbZG (leeres Feld befüllen, nicht-manuelle Werte anheben,
// manuelle Werte nie still überschreiben); nicht bei "ganztägig".
const startTimeRef = computed(() => form.start_time);
const endTimeRef = computed(() => form.end_time);
const { infoText } = useLegalBreak(startTimeRef, endTimeRef);
const autoBreak = useAutoBreak(
    startTimeRef,
    endTimeRef,
    computed({
        get: () => form.break_minutes,
        set: (v) => { form.break_minutes = (v ?? 0) as number; },
    }),
    { enabled: computed(() => !form.full_day) }
);

const weekdayOptions = [
    { value: 1, label: 'Mo' },
    { value: 2, label: 'Tu' },
    { value: 3, label: 'We' },
    { value: 4, label: 'Th' },
    { value: 5, label: 'Fr' },
    { value: 6, label: 'Sa' },
    { value: 7, label: 'Su' },
];

const subjects = computed<Subject[]>({
    get: () => form.subjects,
    set: (val) => {
        form.subjects = val;
    },
});

const startsBeforeMinDate = computed(() => !!props.minDate && !!form.start_date && form.start_date < props.minDate);

const canSubmit = computed(() => {
    return (
        !!form.start_date &&
        !startsBeforeMinDate.value &&
        !!form.end_date &&
        form.weekdays.length > 0 &&
        subjects.value.length > 0 &&
        (!form.full_day ? !!form.start_time && !!form.end_time : true)
    );
});

function handleClose() {
    emit('close');
}

function toggleWeekday(value: number) {
    const index = form.weekdays.indexOf(value);
    if (index === -1) {
        form.weekdays.push(value);
    } else {
        form.weekdays.splice(index, 1);
    }
}

function selectAllWeekdays() {
    form.weekdays = weekdayOptions.map((d) => d.value);
}

function subjectTypeLabel(type: SubjectType) {
    switch (type) {
        case 'user':
            return t('Employee');
        case 'freelancer':
            return t('Freelancer');
        case 'service_provider':
            return t('Service provider');
        default:
            return type;
    }
}

function subjectInitials(name: string) {
    if (!name) return '';
    const parts = name.trim().split(' ');
    if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
    return (parts[0][0] + parts[1][0]).toUpperCase();
}

function isSelected(result: any) {
    return subjects.value.some((s) => s.id === result.id && s.type === result.type);
}

function addSubject(result: any) {
    if (isSelected(result)) return;
    subjects.value = [
        ...subjects.value,
        {
            id: result.id,
            type: result.type,
            display_name: result.display_name,
        },
    ];
}

function removeSubject(subject: { id: number; type: string }) {
    subjects.value = subjects.value.filter(
        (s) => !(s.id === subject.id && s.type === subject.type),
    );
}

async function fetchSearchResults(query: string) {
    if (!query || query.length < 2) {
        searchResults.value = [];
        return;
    }

    isSearching.value = true;
    try {
        const response = await axios.get(route('api.individual-times.subjects'), {
            params: {
                q: query,
                limit: 15,
            },
        });
        searchResults.value = response.data?.data ?? [];
    } catch {
        searchResults.value = [];
    } finally {
        isSearching.value = false;
    }
}

watch(
    () => search.value,
    (value) => {
        if (searchTimeout.value !== null) {
            clearTimeout(searchTimeout.value);
        }
        if (!value || value.length < 2) {
            searchResults.value = [];
            return;
        }
        // simple debounce
        searchTimeout.value = window.setTimeout(() => {
            fetchSearchResults(value);
        }, 250) as unknown as number;
    },
);

/**
 * Optional: vorhandene Serie laden, wenn seriesUuid gesetzt ist.
 * Passe Route & Mapping an deine API an.
 */
async function loadSeries(uuid: string) {
    try {
        const response = await axios.get(route('individual-time-series.show', {
            series: uuid,
            subject_type: props.initialSubject?.type,
            subject_id: props.initialSubject?.id,
        }));

        const data = response.data?.data ?? response.data;

        if (!data) return;

        form.title = data.title ?? '';
        form.start_date = data.start_date ?? '';
        form.end_date = data.end_date ?? '';
        form.start_time = data.start_time ?? '';
        form.end_time = data.end_time ?? '';
        form.full_day = Boolean(data.full_day);
        autoBreak.applyExternalValue(data.break_minutes ?? 0);
        form.frequency = data.frequency ?? 'weekly';
        form.interval = data.interval ?? 1;
        form.weekdays = Array.isArray(data.weekdays) ? data.weekdays : [1, 2, 3, 4, 5];

        // Alle Personen der Serie vorbelegen, damit ein Update die gesamte Serie
        // betrifft und nicht nur die Person, über die das Modal geöffnet wurde.
        if (Array.isArray(data.subjects) && data.subjects.length > 0 && !props.lockedSubject) {
            form.subjects = data.subjects;
        }
    } catch (e) {
        console.error('Failed to load series', e);
    }
}

onMounted(() => {
    // initialen Subject setzen (z. B. der aktuelle User/Freelancer/Provider)
    if (props.initialSubject) {
        form.subjects = [props.initialSubject];
    }

    if (!props.seriesUuid && props.initialStartDate) {
        form.start_date = props.initialStartDate;
        form.end_date = props.initialStartDate;
        // ISO-Wochentag des angeklickten Tags vorwählen (1 = Mo … 7 = So)
        const weekday = new Date(`${props.initialStartDate}T12:00:00`).getDay();
        form.weekdays = [weekday === 0 ? 7 : weekday];
    }

    // existierende Serie laden (Edit-Modus)
    if (props.seriesUuid) {
        loadSeries(props.seriesUuid);
    }
});

function submit() {
    if (!canSubmit.value || isSubmitting.value) return;

    isSubmitting.value = true;

    const isEdit = Boolean(props.seriesUuid);

    // Payload vorbereiten
    const payload = {
        ...form.data(),
        interval: typeof form.interval === 'string' ? Number(form.interval) : form.interval,
        subjects: subjects.value.map((s) => ({
            id: s.id,
            type: s.type,
        })),
        series_uuid: props.seriesUuid ?? null,
    };

    // isSubmitting erst in onFinish zurücksetzen: Inertias post/put geben kein
    // Promise zurück, ein try/finally würde den Guard sofort wieder freigeben
    // und Doppelklicks legen dann zwei Serien an.
    if (isEdit) {
        form
            .transform(() => payload)
            .put(
                route('individual-time-series.update', { series: props.seriesUuid }),
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        emit('updated');
                        handleClose();
                    },
                    onFinish: () => {
                        isSubmitting.value = false;
                    },
                }
            );
    } else {
        form
            .transform(() => payload)
            .post(
                route('individual-time-series.store'),
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        emit('created');
                        handleClose();
                    },
                    onFinish: () => {
                        isSubmitting.value = false;
                    },
                }
            );
    }
}

async function deleteSeries() {
    if (!props.seriesUuid ) return;
    isSubmitting.value = true;
    deleteError.value = false;
    try {
        await axios.delete(route('individual-time-series.destroy', { series: props.seriesUuid  }));
        emit('updated');
        showDeleteModal.value = false;
        handleClose();
    } catch {
        showDeleteModal.value = false;
        deleteError.value = true;
    } finally {
        isSubmitting.value = false;
    }
}

</script>
