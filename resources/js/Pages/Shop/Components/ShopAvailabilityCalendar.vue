<template>
    <div>
        <div class="flex items-center justify-between gap-2">
            <button
                type="button"
                class="inline-flex size-11 items-center justify-center rounded-md text-text hover:bg-surface-sunken disabled:opacity-30 sm:size-8"
                :disabled="!canGoBack || loading"
                :aria-label="$t('Previous month')"
                @click="load(shiftMonth(month, -1))"
            >
                <IconChevronLeft class="size-5" stroke-width="1.5" aria-hidden="true" />
            </button>
            <p class="font-lexend text-sm font-semibold capitalize text-text" aria-live="polite">{{ monthLabel }}</p>
            <button
                type="button"
                class="inline-flex size-11 items-center justify-center rounded-md text-text hover:bg-surface-sunken disabled:opacity-30 sm:size-8"
                :disabled="!canGoForward || loading"
                :aria-label="$t('Next month')"
                @click="load(shiftMonth(month, 1))"
            >
                <IconChevronRight class="size-5" stroke-width="1.5" aria-hidden="true" />
            </button>
        </div>

        <p v-if="failed" class="mt-2 text-xs text-danger" role="alert">
            {{ $t('The availability could not be loaded.') }}
            <button type="button" class="shop-link" @click="load(month)">{{ $t('Try again') }}</button>
        </p>

        <table v-else class="mt-1 w-full table-fixed border-separate border-spacing-0.5 text-center" :aria-busy="loading">
            <caption class="sr-only">{{ $t('Availability in {month}', { month: monthLabel }) }}</caption>
            <thead>
                <tr>
                    <th v-for="weekday in weekdays" :key="weekday.long" scope="col" class="pb-1 text-[11px] font-medium text-text-muted">
                        <abbr :title="weekday.long" class="no-underline">{{ weekday.short }}</abbr>
                    </th>
                </tr>
            </thead>
            <tbody class="transition-opacity duration-150 motion-reduce:transition-none" :class="loading ? 'opacity-40' : ''">
                <tr v-for="(week, index) in weeks" :key="index">
                    <td v-for="(day, column) in week" :key="column" class="p-0">
                        <button
                            v-if="day"
                            type="button"
                            class="flex h-10 w-full items-center justify-center rounded-md border text-[13px] tabular-nums sm:h-9"
                            :class="dayClasses(day)"
                            :disabled="day.available === null"
                            :aria-label="dayLabel(day)"
                            :aria-pressed="isInRange(day.date, startDate, endDate)"
                            @click="choose(day.date)"
                        >
                            {{ Number(day.date.slice(8)) }}
                        </button>
                    </td>
                </tr>
                <!-- Platzhalter beim ersten Laden, damit die Seite nicht springt -->
                <tr v-for="row in (weeks.length ? 0 : 5)" :key="'placeholder-' + row" aria-hidden="true">
                    <td v-for="column in 7" :key="column" class="p-0"><div class="h-10 rounded-md bg-surface-sunken sm:h-9"></div></td>
                </tr>
            </tbody>
        </table>

        <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[11.5px] text-text-muted">
            <li class="flex items-center gap-1.5"><span class="size-3 rounded-sm border border-success-border bg-success-surface"></span>{{ $t('available') }}</li>
            <li v-if="total > 1" class="flex items-center gap-1.5"><span class="size-3 rounded-sm border border-warning-border bg-warning-surface"></span>{{ $t('partly booked') }}</li>
            <li class="flex items-center gap-1.5"><span class="size-3 rounded-sm border border-danger-border bg-danger-surface"></span>{{ $t('booked') }}</li>
        </ul>
        <p class="mt-1 text-xs text-text-muted">
            {{ selection.awaitingEnd
                ? $t('Now tap the last day of the rental, or leave it at one day.')
                : $t('Tap the first and then the last day to choose the rental period.') }}
        </p>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { IconChevronLeft, IconChevronRight } from '@tabler/icons-vue'
import { calendarWeeks, dayState, isInRange, monthOf, selectDay, shiftMonth } from '../Composables/shopCalendar.js'
import { localToday } from '../Composables/shopUi.js'

defineOptions({ name: 'ShopAvailabilityCalendar' })

const props = defineProps({
    articleId: { type: Number, required: true },
    /** gewählter Zeitraum (Y-m-d) oder leer */
    startDate: { type: String, default: '' },
    endDate: { type: String, default: '' },
})

const emit = defineEmits(['change'])
const { t: $t, locale } = useI18n()

const month = ref(monthOf(props.startDate || localToday()))
const firstMonth = ref(month.value)
const lastMonth = ref(month.value)
const days = ref([])
const total = ref(0)
const loading = ref(true)
const failed = ref(false)
const selection = reactive({ start: props.startDate, end: props.endDate, awaitingEnd: false })

const weeks = computed(() => calendarWeeks(days.value))
const canGoBack = computed(() => month.value > firstMonth.value)
const canGoForward = computed(() => month.value < lastMonth.value)

// Monats- und Wochentagsnamen in der Sprache des Shops
const monthLabel = computed(() => {
    const [year, monthNumber] = month.value.split('-').map(Number)
    return new Intl.DateTimeFormat(locale.value, { month: 'long', year: 'numeric', timeZone: 'UTC' })
        .format(new Date(Date.UTC(year, monthNumber - 1, 1)))
})
const weekdays = computed(() => Array.from({ length: 7 }, (_, index) => {
    // der 5. Januar 2026 ist ein Montag
    const date = new Date(Date.UTC(2026, 0, 5 + index))
    return {
        short: new Intl.DateTimeFormat(locale.value, { weekday: 'short', timeZone: 'UTC' }).format(date),
        long: new Intl.DateTimeFormat(locale.value, { weekday: 'long', timeZone: 'UTC' }).format(date),
    }
}))

const STATE_CLASSES = {
    past: 'border-transparent text-text-subtle opacity-50 cursor-not-allowed',
    free: 'border-success-border bg-success-surface text-success hover:brightness-95',
    partial: 'border-warning-border bg-warning-surface text-warning hover:brightness-95',
    none: 'border-danger-border bg-danger-surface text-danger hover:brightness-95',
}
const dayClasses = (day) => [
    STATE_CLASSES[dayState(day.available, total.value)],
    isInRange(day.date, props.startDate, props.endDate)
        ? 'font-semibold outline-2 outline-offset-[-2px] outline-[var(--shop-secondary)]'
        : '',
]

const dayLabel = (day) => {
    const [year, monthNumber, dayNumber] = day.date.split('-').map(Number)
    const date = new Intl.DateTimeFormat(locale.value, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })
        .format(new Date(Date.UTC(year, monthNumber - 1, dayNumber)))
    const state = dayState(day.available, total.value)
    if (state === 'past') {
        return date
    }
    return date + ': ' + (state === 'none'
        ? $t('booked')
        : (total.value > 1 ? $t('{count} of {total} available', { count: day.available, total: total.value }) : $t('available')))
}

let sequence = 0
const load = async (targetMonth) => {
    const current = ++sequence
    loading.value = true
    failed.value = false
    try {
        const { data } = await axios.get(route('shop.articles.availability', { article: props.articleId, month: targetMonth }))
        // eine ältere Antwort darf eine neuere nicht überschreiben (schnelles Blättern)
        if (current !== sequence) {
            return
        }
        month.value = data.month
        firstMonth.value = data.first_month
        lastMonth.value = data.last_month
        total.value = data.total
        days.value = data.days
    } catch (error) {
        if (current === sequence) {
            failed.value = true
        }
    } finally {
        if (current === sequence) {
            loading.value = false
        }
    }
}

// der Zeitraum, den der Kalender zuletzt selbst gemeldet hat
let reported = null

const choose = (date) => {
    Object.assign(selection, selectDay(selection, date))
    reported = `${selection.start}|${selection.end}`
    emit('change', { start_date: selection.start, end_date: selection.end })
}

// Zeitraum von außen geändert (Datumsfelder, Entfernen): Auswahl nachführen und den Monat des Beginns zeigen
watch(() => [props.startDate, props.endDate], ([start, end]) => {
    if (start !== selection.start || end !== selection.end) {
        Object.assign(selection, { start, end, awaitingEnd: false })
        if (start && monthOf(start) !== month.value) {
            load(monthOf(start))
            return
        }
    }
    // ein Klick im Kalender selbst ändert an den gezeigten Tagen nichts: kein zweiter Abruf
    if (reported === `${start}|${end}`) {
        reported = null
        return
    }
    // die Verfügbarkeit kann sich seit dem Laden geändert haben: mit dem Zeitraum neu holen
    load(month.value)
})

onMounted(() => load(month.value))
</script>
