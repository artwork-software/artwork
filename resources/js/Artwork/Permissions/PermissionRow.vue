<template>
    <div
        :id="`permission-row-${definition.name}`"
        class="relative"
        :style="tierIndex ? { marginLeft: `${tierIndex * 1.75}rem` } : undefined"
    >
        <!-- Stufen-Verbindung: die vorherige Stufe ist in dieser enthalten -->
        <span
            v-if="tierIndex && showConnector"
            aria-hidden="true"
            class="pointer-events-none absolute -left-4 -top-3 h-[calc(50%+0.75rem)] w-4 rounded-bl-lg border-b-2 border-l-2"
            :class="checked || implied ? 'border-accent-300' : 'border-border-subtle'"
        ></span>
        <div
            class="group grid items-start gap-x-3 rounded-xl px-2.5 py-2 transition"
            :class="[
                readonly
                    ? (tierIndex !== null ? 'grid-cols-[22px_1fr]' : 'grid-cols-[1fr]')
                    : (tierIndex !== null ? 'grid-cols-[18px_22px_1fr]' : 'grid-cols-[18px_1fr]'),
                highlighted
                    ? 'ring-2 ring-accent-300 bg-accent-50/60'
                    : (held ? 'bg-accent-50/70 ring-1 ring-accent-100' : 'hover:bg-surface-sunken'),
            ]"
        >
            <div v-if="!readonly" class="pt-[3px]">
                <input
                    type="checkbox"
                    class="h-4 w-4 rounded border-border text-accent-600 focus:ring-accent-600 disabled:opacity-60"
                    :checked="checked || implied"
                    :disabled="readonly || implied"
                    :aria-label="$t(definition.title)"
                    :title="showSources ? $t('Ticked = granted to this person individually') : undefined"
                    @change="$emit('toggle')"
                />
            </div>
            <span
                v-if="tierIndex !== null"
                class="mt-0.5 inline-flex size-5 items-center justify-center rounded-full text-[11px] font-semibold"
                :class="checked || implied
                    ? 'bg-accent-600 text-white'
                    : (held ? 'bg-accent-100 text-accent-700 ring-1 ring-accent-300' : 'bg-surface-sunken text-text-muted ring-1 ring-border-subtle')"
            >{{ tierIndex + 1 }}</span>
            <div class="min-w-0">
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        class="text-left text-sm font-medium underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-300 rounded"
                        :class="checked || implied || teams.length ? 'text-text' : 'text-text-muted'"
                        @click="$emit('open')"
                    >
                        {{ $t(definition.title) }}
                    </button>
                    <!-- Hinweis (Nebenwirkung, Abgrenzung): wie früher als Info-Icon mit Tooltip -->
                    <ToolTipDefault v-if="definition.note" top :tooltip-text="$t(definition.note)" />
                </div>
                <p class="mt-0.5 text-xs text-text-subtle">
                    <template v-if="tierIndex">{{ $t('Includes level {level}', { level: tierIndex }) }} · </template>{{ $t(definition.effect) }}
                </p>
                <!-- Berechtigungs-Gruppen: woher die Person das Recht hat -->
                <div v-if="showSources && (teams.length || checked)" class="mt-1 flex flex-wrap items-center gap-1.5">
                    <span v-if="checked" class="inline-flex items-center gap-1 rounded-md bg-surface-sunken px-2 py-0.5 text-[11px] font-medium text-text-muted ring-1 ring-border-subtle">
                        <PropertyIcon name="IconUser" class="size-3.5" />
                        {{ $t('Individual') }}
                    </span>
                    <span
                        v-if="teams.length"
                        data-testid="permission-inherited-tag"
                        class="inline-flex items-center gap-1 rounded-md bg-accent-100 px-2 py-0.5 text-[11px] font-medium text-accent-700"
                    >
                        <PropertyIcon name="IconUsersGroup" class="size-3.5 shrink-0" />
                        {{ $t('Permission inherited from {teams}', { teams: teams.map((team) => team.name).join(', ') }) }}
                    </span>
                </div>
                <div v-if="implied && supersets.length" class="mt-1 inline-flex items-center gap-1.5 rounded-md bg-accent-50 px-2 py-0.5 text-[11px] font-medium text-accent-700">
                    <PropertyIcon name="IconArrowMerge" class="size-3.5" />
                    {{ $t('Included in {permission}', { permission: supersets.map((n) => $t(titles[n] ?? n)).join(', ') }) }}
                </div>
                <div v-else-if="status === 'blocked_by_module'" class="mt-1 inline-flex items-center gap-1.5 rounded-md bg-surface-sunken px-2 py-0.5 text-[11px] font-medium text-text-muted">
                    <PropertyIcon name="IconPower" class="size-3.5" />
                    {{ $t('Module disabled – the permission is stored but has no effect') }}
                </div>
                <div v-else-if="missing.length" class="mt-1 flex flex-wrap items-center gap-1.5 rounded-md bg-warning-surface px-2 py-0.5 text-[11px] font-medium text-warning">
                    <PropertyIcon name="IconAlertTriangle" class="size-3.5" />
                    <span>{{ $t('Takes effect only with') }}</span>
                    <button
                        v-for="req in missing"
                        :key="req.type + req.value"
                        type="button"
                        class="underline underline-offset-2"
                        :disabled="req.type !== 'permission'"
                        @click="req.type === 'permission' ? $emit('jump', req.value) : null"
                    >{{ req.type === 'permission' ? $t(titles[req.value] ?? req.value) : $t(req.label) }}</button>
                </div>
                <!-- Instanz-Einstellung setzt das Recht außer Kraft (bleibt gespeichert, wirkt nicht) -->
                <div v-if="superseded" class="mt-1 flex flex-wrap items-center gap-1.5 rounded-md bg-warning-surface px-2 py-0.5 text-[11px] font-medium text-warning">
                    <PropertyIcon name="IconSettingsOff" class="size-3.5" />
                    <span>{{ definition.superseded_effect ? $t('Partly without effect') : $t('Without effect') }}: {{ $t(superseded.label) }}</span>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ToolTipDefault from '@/Components/ToolTips/ToolTipDefault.vue'

const props = defineProps({
    definition: { type: Object, required: true },
    /** 0-basierter Index in der Stufenleiter, null für Zusatz-/Feinrechte */
    tierIndex: { type: Number, default: null },
    checked: { type: Boolean, default: false },
    implied: { type: Boolean, default: false },
    /** gesetzte Supersets, die dieses Recht enthalten */
    supersets: { type: Array, default: () => [] },
    status: { type: String, default: 'inactive' },
    /** fehlende harte Voraussetzungen (Requirement-Objekte mit status) */
    missing: { type: Array, default: () => [] },
    /** aktive Instanz-Einstellung, die das Recht außer Kraft setzt (Requirement-Objekt) oder null */
    superseded: { type: Object, default: null },
    titles: { type: Object, default: () => ({}) },
    readonly: { type: Boolean, default: false },
    highlighted: { type: Boolean, default: false },
    /** Teams, über die die Person das Recht erbt ({ id, name }) */
    teams: { type: Array, default: () => [] },
    /** Herkunft je Recht anzeigen (Rechteseite einer Person) */
    showSources: { type: Boolean, default: false },
    /** Verbindungslinie zur vorherigen Stufe zeichnen */
    showConnector: { type: Boolean, default: true },
})
defineEmits(['toggle', 'open', 'jump'])

/** Auf der Rechteseite einer Person: das Recht wirkt, egal ob individuell, enthalten oder über ein Team */
const held = computed(() => props.showSources && (props.checked || props.implied || props.teams.length > 0))
</script>
