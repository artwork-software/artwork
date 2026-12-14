<template>
    <div>
        <EmptyState
            v-if="days.length === 0"
            icon="IconHistory"
            :title="$t('No entries found')"
            :description="$t('Nothing has been changed here yet.')"
        />

        <div v-else class="max-h-[60vh] overflow-y-auto pr-1" data-testid="history-timeline">
            <section v-for="day in days" :key="day.key" :aria-label="day.at ? dayLabel(day.at) : $t('History')">
                <h3 v-if="day.at" class="sticky top-0 z-10 bg-surface py-1.5 text-xs font-semibold uppercase tracking-wide text-text-muted">
                    <template v-if="relativeDay(day.at)">{{ $t(relativeDay(day.at)) }} · </template>{{ dayLabel(day.at) }}
                </h3>

                <ol class="mb-3 divide-y divide-border-subtle rounded-lg border border-border-subtle">
                    <li v-for="row in day.rows" :key="row.id" class="px-3 py-2">
                        <div class="flex items-start gap-x-3">
                            <UserPopoverTooltip
                                v-if="row.changer"
                                :user="row.changer"
                                :id="`history-${uid}-${row.id}`"
                                height="7"
                                width="7"
                                lazy-load
                            />
                            <span v-else class="flex size-7 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-text-muted" :title="$t(missingChangerLabel)">
                                <PropertyIcon name="IconUserOff" class="size-4" aria-hidden="true"/>
                            </span>

                            <!-- Einzelne Änderung -->
                            <div v-if="row.type === 'entry'" class="min-w-0 flex-1">
                                <p class="text-sm text-text wrap-break-word">
                                    <span class="font-semibold">{{ changerName(row.changer) ?? $t(missingChangerLabel) }}</span>
                                    <span class="text-text-muted"> · </span>
                                    {{ $t(row.entry.key, row.entry.values) }}
                                </p>
                                <!-- Herkunft: "via Assistent" / "via API (Name)"; bei ui und system leer -->
                                <ActivityOriginHint v-if="row.entry.via" :via="row.entry.via" :via-detail="row.entry.viaDetail"/>
                            </div>

                            <!-- Viele Änderungen derselben Person in kurzer Zeit -->
                            <div v-else class="min-w-0 flex-1">
                                <button
                                    type="button"
                                    class="group flex w-full items-center gap-x-1.5 rounded text-left text-sm text-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-600"
                                    :aria-expanded="isOpen(row.id)"
                                    :aria-controls="`history-bundle-${uid}-${row.id}`"
                                    :title="isOpen(row.id) ? $t('Hide the changes') : $t('Show the {0} changes', [row.entries.length])"
                                    @click="toggle(row.id)"
                                >
                                    <span class="min-w-0 font-semibold wrap-break-word">
                                        {{ $t('{0} made {1} changes', [changerName(row.changer) ?? $t(missingChangerLabel), row.entries.length]) }}
                                    </span>
                                    <PropertyIcon
                                        name="IconChevronDown"
                                        class="size-4 shrink-0 text-text-muted transition-transform group-hover:text-text motion-reduce:transition-none"
                                        :class="isOpen(row.id) ? 'rotate-180' : ''"
                                        aria-hidden="true"
                                    />
                                </button>

                                <ol
                                    v-if="isOpen(row.id)"
                                    :id="`history-bundle-${uid}-${row.id}`"
                                    class="mt-2 space-y-1.5 border-l-2 border-border-subtle pl-3"
                                >
                                    <li v-for="entry in row.entries" :key="entry.id" class="flex items-start gap-x-3 text-sm">
                                        <span class="min-w-0 flex-1 text-text wrap-break-word">{{ $t(entry.key, entry.values) }}</span>
                                        <time class="shrink-0 text-xs text-text-muted tabular-nums" :datetime="entry.at">{{ timeLabel(entry.at) }}</time>
                                    </li>
                                </ol>
                            </div>

                            <time v-if="row.at" class="shrink-0 pt-0.5 text-xs text-text-muted tabular-nums" :datetime="row.at">
                                {{ row.type === 'bundle' ? timeRangeLabel(row.entries) : timeLabel(row.at) }}
                            </time>
                            <span v-else class="shrink-0 pt-0.5 text-xs text-text-muted tabular-nums">{{ row.entry?.label }}</span>
                        </div>
                    </li>
                </ol>
            </section>

            <slot name="footer"/>
        </div>
    </div>
</template>

<script setup>
import { computed, ref, useId } from 'vue'
import UserPopoverTooltip from '@/Layouts/Components/UserPopoverTooltip.vue'
import EmptyState from '@/Artwork/Feedback/EmptyState.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ActivityOriginHint from '@/Components/Activity/ActivityOriginHint.vue'
import { buildHistoryDays } from '@/Layouts/Components/projectHistoryRows.js'

/**
 * Gemeinsame Darstellung aller Verläufe (Projekt, Termin, Raum, Finanzierungsquelle, Verfügbarkeit):
 * nach Tagen gegliedert, viele Änderungen derselben Person in kurzer Zeit als aufklappbares Bündel.
 * Der Schichtverlauf ist bewusst eigenständig (ShiftHistoryModal).
 */
defineOptions({ name: 'HistoryTimeline' })

const props = defineProps({
    /** Gruppen: [{ id, changer, at, entries: [{ id, key, values, at }] }], neueste zuerst */
    groups: { type: Array, default: () => [] },
    /** Übersetzungsschlüssel für Einträge ohne Urheber */
    missingChangerLabel: { type: String, default: 'Automatic change' },
})

const uid = useId()
const days = computed(() => buildHistoryDays(props.groups))
const openBundles = ref(new Set())

function isOpen(id) {
    return openBundles.value.has(id)
}

function toggle(id) {
    const next = new Set(openBundles.value)
    next.has(id) ? next.delete(id) : next.add(id)
    openBundles.value = next
}

function changerName(changer) {
    if (!changer) return null
    return changer.full_name || [changer.first_name, changer.last_name].filter(Boolean).join(' ') || null
}

const locale = document.documentElement.lang || undefined

function timeLabel(iso) {
    return iso ? new Date(iso).toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' }) : ''
}

// Einträge kommen neueste zuerst: die Spanne reicht vom letzten zum ersten
function timeRangeLabel(entries) {
    const from = timeLabel(entries[entries.length - 1].at)
    const to = timeLabel(entries[0].at)
    return from === to ? to : `${from}–${to}`
}

function dayLabel(iso) {
    return new Date(iso).toLocaleDateString(locale, { weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric' })
}

function relativeDay(iso) {
    const startOfDay = (date) => new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime()
    const daysAgo = Math.round((startOfDay(new Date()) - startOfDay(new Date(iso))) / 86400000)
    return daysAgo === 0 ? 'Today' : daysAgo === 1 ? 'Yesterday' : null
}
</script>
