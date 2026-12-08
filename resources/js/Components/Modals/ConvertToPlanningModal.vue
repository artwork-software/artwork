<template>
    <ArtworkBaseModal
        @close="$emit('close')"
        :title="count > 1 ? $t('Convert to planned events') : $t('Convert to planned event')"
        :description="description"
        :modal-size="isSeries ? 'sm:max-w-lg' : undefined"
    >
        <!-- Serientermin: Reichweite wählen (wie beim Löschen eines Serientermins) -->
        <div v-if="isSeries" class="mt-4 grid gap-2">
            <button
                v-for="option in scopeOptions"
                :key="option.id"
                type="button"
                class="flex w-full flex-col items-start rounded-[10px] border border-border-subtle px-4 py-3 text-left transition hover:border-accent-300 hover:bg-accent-50 disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="processing"
                @click="$emit('convert', option.id)"
            >
                <span class="text-[13px] font-semibold text-text">{{ option.label }}</span>
                <span class="text-[12px] text-text-muted">{{ option.description }}</span>
            </button>
            <div class="mt-2 flex justify-end">
                <BaseUIButton type="button" variant="secondary" hide-icon @click="$emit('close')">
                    {{ $t('No, never mind') }}
                </BaseUIButton>
            </div>
        </div>

        <div v-else class="text-center">
            <div class="flex justify-center gap-4 mt-8">
                <BaseUIButton
                    variant="primary"
                    hide-icon
                    :disabled="processing"
                    @click="$emit('convert', 'single')"
                >
                    {{ $t('Convert') }}
                </BaseUIButton>

                <BaseUIButton
                    variant="secondary"
                    hide-icon
                    @click="$emit('close')"
                >
                    {{ $t('No, never mind') }}
                </BaseUIButton>
            </div>
        </div>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";

const props = defineProps({
    // Mehrfachauswahl: Anzahl der umzuwandelnden Termine
    count: { type: Number, default: 1 },
    // Einzeltermin einer Serie: Reichweite abfragen (nur dieser, dieser und folgende, ganze Serie)
    isSeries: { type: Boolean, default: false },
    processing: { type: Boolean, default: false },
});

defineEmits(['close', 'convert']);

const { t } = useI18n();

const description = computed(() => {
    if (props.count > 1) {
        return t('Are you sure you want to convert the {0} selected events to planned events?', [props.count]);
    }
    if (props.isSeries) {
        return t('This event is part of a series. Which events should be converted to planned events?');
    }
    return t('Are you sure you want to convert this event to a planning event?');
});

const scopeOptions = computed(() => [
    { id: 'single', label: t('Only this event'), description: t('Only this event becomes a planned event.') },
    { id: 'following', label: t('This and following'), description: t('This event and all following events of the series become planned events.') },
    { id: 'all', label: t('Whole series'), description: t('All events of the series become planned events.') },
]);
</script>
