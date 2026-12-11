<template>
    <InventorySettingsHeader
        :title="$t('Status Settings')"
        :description="$t('Manage your article status settings here.')"
    >
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.inventory.status"
            title="How does this area work?"
            :paragraphs="[
                'The status catalog is fixed: you can adjust the name, color and order of the statuses, but you cannot create or delete statuses.',
                'The statuses appear in the status overview of the inventory overview and on the detailed articles.',
            ]"
        />

        <SettingsCard
            :title="$t('Article status')"
            :description="$t('The order of this list is the order of the statuses in the inventory. Stock in the default status counts as ready for use.')"
            :count="localStatuses.length"
        >
            <draggable
                v-if="localStatuses.length > 0"
                v-model="localStatuses"
                item-key="id"
                handle=".drag-handle"
                ghost-class="opacity-50"
                tag="ul"
                class="divide-y divide-border-subtle border-y border-border-subtle"
                :disabled="reordering"
                @end="persistOrder"
            >
                <template #item="{ element: status }">
                    <SettingsRow
                        :name="status.name"
                        :color="status.color || '#000000'"
                        :sortable="true"
                        :data-article-status-row="status.id"
                        @open="editing = status"
                    >
                        <template v-if="status.default" #chips>
                            <BaseChip
                                v-tooltip.top="{ value: $t('Stock in this status counts as ready for use.'), class: 'aw-tooltip' }"
                                variant="accent"
                            >
                                {{ $t('Default') }}
                            </BaseChip>
                        </template>
                        <template #meta>
                            <span v-if="(status.articles_count ?? 0) > 0">
                                {{ $t('{count} articles with stock in this status', {count: status.articles_count}, status.articles_count) }}
                            </span>
                            <span v-else>{{ $t('No article has stock in this status') }}</span>
                        </template>
                        <template #actions>
                            <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="status.name" @click="editing = status" />
                        </template>
                    </SettingsRow>
                </template>
            </draggable>

            <SettingsListEmpty v-else :text="$t('No article statuses available.')" />
        </SettingsCard>

        <SettingsNameModal
            v-if="editing"
            :key="editing.id"
            title="Edit Article Status"
            description="Edit the details of the article status."
            :initial-name="editing.name"
            with-color
            :initial-color="editing.color || '#3073AE'"
            :other-names="namesExcept(localStatuses, editing.id)"
            :error="form.errors.name ?? form.errors.color ?? ''"
            :processing="form.processing"
            @save="save"
            @close="closeEditing"
        />
    </InventorySettingsHeader>
</template>

<script setup>
import {ref, watch} from 'vue'
import {router, useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import draggable from 'vuedraggable'
import InventorySettingsHeader from '@/Pages/InventorySetting/Components/InventorySettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsNameModal from '@/Artwork/Settings/SettingsNameModal.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import {namesExcept} from '@/Artwork/Settings/settingsList.js'
import {showAppToast} from '@/Helper/appToast.js'

const props = defineProps({
    /** Status in ihrer Reihenfolge, jeweils mit articles_count */
    statuses: {
        type: [Array, Object],
        required: true
    }
})

const {t} = useI18n()

const toArray = (value) => Array.isArray(value) ? [...value] : Object.values(value ?? {})

// Lokale Kopie für das Sortieren per Ziehen, nach jeder Server-Antwort neu aufgebaut
const localStatuses = ref(toArray(props.statuses))
watch(() => props.statuses, (value) => {
    localStatuses.value = toArray(value)
})

// --- Reihenfolge -----------------------------------------------------------------------
const reordering = ref(false)

function persistOrder(event) {
    if (event?.oldIndex === event?.newIndex) {
        return
    }
    let saved = false
    router.post(route('inventory.article-status.reorder'), {
        ids: localStatuses.value.map((status) => status.id),
    }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            reordering.value = true
        },
        onSuccess: () => {
            saved = true
        },
        // Abgelehnt oder nicht angekommen: die Liste zeigt wieder die Reihenfolge des Servers
        onFinish: () => {
            reordering.value = false
            if (!saved) {
                localStatuses.value = toArray(props.statuses)
                showAppToast('error', t('The order could not be saved.'))
            }
        },
    })
}

// --- Bearbeiten ------------------------------------------------------------------------
const editing = ref(null)
const form = useForm({name: '', color: ''})

function closeEditing() {
    editing.value = null
    form.clearErrors()
}

function save({name, color}) {
    form.name = name
    form.color = color
    form.put(route('inventory.article-status.update', {inventoryArticleStatus: editing.value.id}), {
        preserveScroll: true,
        onSuccess: closeEditing,
    })
}
</script>
