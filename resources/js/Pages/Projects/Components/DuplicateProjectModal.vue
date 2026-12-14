<template>
    <ArtworkBaseModal
        :title="$t('Duplicate project')"
        :description="$t('How should {0} be duplicated?', [projectName])"
        modal-size="sm:max-w-lg"
        @close="$emit('close')"
    >
        <div class="mt-4 grid gap-2">
            <button
                v-for="option in options"
                :key="option.id"
                type="button"
                class="flex w-full items-start gap-3 rounded-[10px] border border-border-subtle px-4 py-3 text-left transition hover:border-accent-300 hover:bg-accent-50 disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="processing"
                @click="$emit('duplicate', option.withComponentContents)"
            >
                <component :is="option.icon" class="mt-0.5 size-5 shrink-0 text-accent-600" stroke-width="1.5" />
                <span class="flex flex-col">
                    <span class="text-[13px] font-semibold text-text">{{ option.label }}</span>
                    <span class="text-[12px] text-text-muted">{{ option.description }}</span>
                </span>
            </button>
        </div>
        <div class="mt-4 flex justify-end">
            <BaseUIButton type="button" variant="secondary" hide-icon :disabled="processing" @click="$emit('close')">
                {{ $t('Cancel') }}
            </BaseUIButton>
        </div>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { IconCopy, IconFileText } from "@tabler/icons-vue";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";

defineProps({
    projectName: { type: String, default: '' },
    processing: { type: Boolean, default: false },
});

defineEmits(['close', 'duplicate']);

const { t } = useI18n();

// Spiegelt ProjectTabComponentEnum::CONTENT_COPYABLE: Spezialkomponenten und Dateien werden nie kopiert
const options = computed(() => [
    {
        id: 'basic',
        withComponentContents: false,
        icon: IconCopy,
        label: t('Master data only'),
        description: t('Copies name, team, project attributes, cost center and status. Component contents stay empty.'),
    },
    {
        id: 'with-contents',
        withComponentContents: true,
        icon: IconFileText,
        label: t('Including component contents'),
        description: t('Additionally copies the values of text fields, text areas, checkboxes, selections, links and CRM contact lists. Special components such as events, shifts, budget, checklists, comments and documents are not copied.'),
    },
]);
</script>
