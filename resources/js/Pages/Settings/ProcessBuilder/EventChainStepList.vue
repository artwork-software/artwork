<template>
    <ul class="space-y-2">
        <li
            v-for="(step, index) in steps"
            :key="index"
            class="rounded-lg border border-border-subtle bg-surface p-3"
            :class="selectable && !selected[index] ? 'opacity-60' : ''"
        >
            <div class="flex items-start gap-3">
                <BaseCheckbox
                    v-if="selectable"
                    :model-value="!!selected[index]"
                    class="mt-0.5"
                    @update:model-value="(value) => $emit('toggle', index, !!value)"
                />
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-medium text-text">
                        <span>{{ index + 1 }}. {{ step.label || step.event_type_name || $t('Follow-up event {number}', { number: index + 1 }) }}</span>
                        <span v-if="step.already_exists" class="rounded-full bg-info-surface px-2 py-0.5 text-xs font-normal text-info">
                            {{ $t('already exists') }}
                        </span>
                        <span v-else-if="step.conflicts > 0" class="rounded-full bg-warning-surface px-2 py-0.5 text-xs font-normal text-warning">
                            {{ $t('{count} room conflict(s)', { count: step.conflicts }) }}
                        </span>
                    </div>
                    <!-- Schon angelegt und nicht erneut ausgewählt: so zeigen, wie der Termin gespeichert ist -->
                    <template v-if="showsExisting(step, index)">
                        <div class="mt-0.5 text-sm text-text">
                            {{ formatLocalDate(step.existing.start_local) }},
                            <template v-if="step.existing.all_day">{{ $t('all day') }}</template>
                            <template v-else>
                                {{ formatLocalTime(step.existing.start_local) }} – {{ endLabel(step.existing) }}
                            </template>
                            <span class="text-text-muted">
                                · {{ step.event_type_name ?? $t('No default') }}
                                · {{ roomName(step.existing.room_id) }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-text-muted">
                            {{ $t('This follow-up event has already been created and is shown as it is saved. Select it only if you want to create it a second time.') }}
                        </p>
                    </template>
                    <template v-else>
                    <div class="mt-0.5 text-sm text-text">
                        {{ formatLocalDate(step.start_local) }},
                        <template v-if="step.allDay">{{ $t('all day') }}</template>
                        <template v-else>
                            {{ formatLocalTime(step.start_local) }} – {{ endLabel(step) }}
                        </template>
                        <span class="text-text-muted">
                            · {{ step.event_type_name ?? $t('No default') }}
                            · {{ roomName(step.roomId) }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-text-muted">{{ describeDraftDerivation(step, $t) }}</p>
                    <p v-if="step.derivation?.adjusted" class="mt-1 text-xs text-warning">
                        {{ $t('The distances result in an end before the start. The end was set to one hour after the start.') }}
                    </p>
                    </template>
                </div>
            </div>
        </li>
    </ul>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import { describeDraftDerivation, formatLocalDate, formatLocalTime } from '@/Helper/processChain.js'

/**
 * Berechnete Folgetermine einer Terminkette mit Herleitung der Zeiten ("Regel testen", Massen-Termine).
 */
defineOptions({ name: 'EventChainStepList' })

const props = defineProps({
    steps: { type: Array, required: true },
    entities: { type: Object, default: () => ({}) },
    selectable: { type: Boolean, default: false },
    selected: { type: Array, default: () => [] },
})
defineEmits(['toggle'])

const { t } = useI18n()
const $t = t

function roomName(roomId) {
    if (!roomId) return t('No room')
    return (props.entities?.room ?? []).find((room) => Number(room.id) === Number(roomId))?.name ?? t('Room')
}

function showsExisting(step, index) {
    return !!step.existing && props.selectable && !props.selected[index]
}

function endLabel(step) {
    const sameDay = formatLocalDate(step.start_local) === formatLocalDate(step.end_local)
    return sameDay ? formatLocalTime(step.end_local) : `${formatLocalDate(step.end_local)}, ${formatLocalTime(step.end_local)}`
}
</script>
