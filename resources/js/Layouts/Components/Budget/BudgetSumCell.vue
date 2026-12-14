<template>
    <div class="group/sum relative flex h-full w-44 shrink-0 items-center justify-end gap-x-1 pl-6 pr-2 tabular-nums"
         :class="negative ? (inverse ? 'text-danger-border' : 'text-danger') : ''">
        <button v-if="canOpenDetail"
                type="button"
                class="group/detail absolute left-1 top-1/2 hidden -translate-y-1/2 cursor-pointer rounded-full group-hover/sum:block"
                :class="inverse ? 'text-white hover:bg-white/25' : 'bg-surface text-accent-600 hover:bg-accent-600 hover:text-white'"
                :aria-label="$t(detailLabel)"
                @click="$emit('open')">
            <PropertyIcon name="IconCirclePlus" class="h-[18px] w-[18px]" stroke-width="1.75"/>
            <span class="pointer-events-none absolute bottom-full left-0 z-30 mb-1 hidden whitespace-nowrap rounded border border-white/20 bg-surface-inverse px-1.5 py-0.5 text-[11px] font-normal not-italic text-white shadow-md group-hover/detail:block">{{ $t(detailLabel) }}</span>
        </button>
        <button v-if="hasComments"
                type="button"
                :class="markerClass"
                :title="$t('Comments')"
                :aria-label="$t('Comments')"
                @click="$emit('open', 'comment')">
            <PropertyIcon name="IconMessageDots" class="h-4 w-4" stroke-width="1.5"/>
        </button>
        <button v-if="hasMoneySource"
                type="button"
                :class="markerClass"
                :title="$t('Funding source')"
                :aria-label="$t('Funding source')"
                @click="$emit('open', 'moneySource')">
            <PropertyIcon name="IconLink" class="h-4 w-4" stroke-width="1.5"/>
        </button>
        <span class="truncate">{{ value }}</span>
    </div>
</template>

<script setup>
import {computed} from "vue";
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";

const props = defineProps({
    value: {type: [String, Number], default: ''},
    negative: {type: Boolean, default: false},
    hasComments: {type: Boolean, default: false},
    hasMoneySource: {type: Boolean, default: false},
    canOpenDetail: {type: Boolean, default: false},
    // Text des Tooltips am Plus-Symbol
    detailLabel: {type: String, default: 'Sum details'},
    // helle Schrift für den dunklen Kopf der Hauptposition
    inverse: {type: Boolean, default: false},
});

defineEmits(['open']);

const markerClass = computed(() => props.inverse ? 'shrink-0 text-white' : 'shrink-0 text-accent-600');
</script>
