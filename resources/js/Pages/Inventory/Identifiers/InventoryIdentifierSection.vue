<template>
    <section v-if="scanningEnabled" class="mt-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-lexend text-sm font-bold text-text">{{ $t('Codes') }}</h3>
            <BaseUIButton
                v-if="canEdit && hasAnyIdentifier"
                type="button"
                icon="IconPrinter"
                label="Print all labels"
                use-translation
                is-small
                :processing="printing"
                @click="print({ identifier_ids: allIdentifierIds })"
            />
        </div>

        <div v-if="loading" class="mt-3 space-y-2 animate-pulse" aria-hidden="true">
            <div class="h-12 rounded-lg bg-surface-sunken"></div>
            <div class="h-12 rounded-lg bg-surface-sunken"></div>
        </div>

        <div v-else class="mt-3 space-y-3">
            <div
                v-for="owner in owners"
                :key="owner.key"
                class="rounded-lg border border-border-subtle bg-surface p-3"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="truncate text-sm font-semibold text-text">{{ owner.label }}</div>
                        <div v-if="owner.inventoryNumber" class="font-mono text-xs text-text-subtle">
                            {{ owner.inventoryNumber }}
                        </div>
                    </div>
                    <div v-if="canEdit" class="flex flex-wrap items-center gap-2">
                        <BaseUIButton
                            type="button"
                            icon="IconLink"
                            label="Create code with link"
                            use-translation
                            is-small
                            :disabled="busy"
                            v-tooltip.bottom="{ value: $t('The code contains the address of the article. A phone camera opens it directly.'), class: 'aw-tooltip', appendTo: 'body' }"
                            @click="generate(owner, 'url')"
                        />
                        <BaseUIButton
                            type="button"
                            icon="IconHash"
                            label="Create code with ID only"
                            use-translation
                            is-small
                            :disabled="busy"
                            v-tooltip.bottom="{ value: $t('The code only contains the ID. It is read with the scanner in artwork.'), class: 'aw-tooltip', appendTo: 'body' }"
                            @click="generate(owner, 'plain')"
                        />
                        <BaseUIButton
                            type="button"
                            icon="IconScan"
                            label="Assign existing code"
                            use-translation
                            is-small
                            :disabled="busy"
                            @click="adoptingOwnerKey = adoptingOwnerKey === owner.key ? null : owner.key"
                        />
                    </div>
                </div>

                <div v-if="adoptingOwnerKey === owner.key" class="mt-3 rounded-md bg-surface-sunken p-3">
                    <p class="mb-2 text-xs text-text-muted">
                        {{ $t('Scan the code that is already attached to the item, or type its content.') }}
                    </p>
                    <InventoryScanField
                        :id="'adoptCode-' + owner.key"
                        :show-label="false"
                        width-class="w-64"
                        raw
                        @raw="adopt(owner, $event)"
                    />
                </div>

                <ul v-if="owner.identifiers.length" class="mt-3 divide-y divide-border-subtle">
                    <li
                        v-for="identifier in owner.identifiers"
                        :key="identifier.id"
                        class="flex items-center gap-3 py-2"
                    >
                        <img
                            v-if="identifier.image"
                            :src="identifier.image"
                            :alt="$t('Code')"
                            class="size-12 shrink-0 bg-white p-0.5"
                        />
                        <div class="min-w-0 grow">
                            <div class="truncate font-mono text-sm text-text">{{ identifier.value }}</div>
                            <div class="text-xs text-text-subtle">
                                {{ typeLabel(identifier.type) }} ·
                                {{ originLabel(identifier) }}
                            </div>
                        </div>
                        <template v-if="canEdit">
                            <button
                                type="button"
                                :class="ROW_BUTTON_CLASSES"
                                :aria-label="$t('Print label')"
                                v-tooltip.bottom="{ value: $t('Print label'), class: 'aw-tooltip', appendTo: 'body' }"
                                :disabled="printing"
                                @click="print({ identifier_ids: [identifier.id], mode: 'single' })"
                            >
                                <IconPrinter class="size-4" stroke-width="1.5" aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                :class="[ROW_BUTTON_CLASSES, 'text-danger']"
                                :aria-label="$t('Remove code')"
                                v-tooltip.bottom="{ value: $t('Remove code'), class: 'aw-tooltip', appendTo: 'body' }"
                                :disabled="busy"
                                @click="identifierToDelete = identifier"
                            >
                                <IconTrash class="size-4" stroke-width="1.5" aria-hidden="true" />
                            </button>
                        </template>
                    </li>
                </ul>
                <p v-else class="mt-2 text-xs text-text-subtle">{{ $t('No code assigned yet.') }}</p>
            </div>
        </div>

        <ConfirmDeleteModal
            v-if="identifierToDelete"
            :title="$t('Remove code')"
            :description="$t('The code {value} will no longer find this item. A printed label becomes useless.', { value: identifierToDelete.value })"
            z-index="999999"
            @closed="identifierToDelete = null"
            @delete="remove"
        />
    </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import { can } from 'laravel-permission-to-vuejs'
import { IconPrinter, IconTrash } from '@tabler/icons-vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import InventoryScanField from './InventoryScanField.vue'
import { useInventoryIdentifiers } from './useInventoryIdentifiers.js'
import { usePermission } from '@/Composeables/Permission.js'
import { useTranslation } from '@/Composeables/Translation.js'
import { failedRequestMessage, showAppToast } from '@/Helper/appToast'
import { usePage } from '@inertiajs/vue3'

defineOptions({ name: 'InventoryIdentifierSection' })

const props = defineProps({
    article: { type: Object, required: true },
})

const $t = useTranslation()
const { hasAdminRole } = usePermission(usePage().props)
const { scanningEnabled, printLabels } = useInventoryIdentifiers()

const ROW_BUTTON_CLASSES = 'inline-flex size-7 shrink-0 items-center justify-center rounded-md hover:bg-surface-sunken disabled:opacity-50'

const loading = ref(true)
const busy = ref(false)
const printing = ref(false)
const payload = ref({ article: [], detailed_articles: [] })
const adoptingOwnerKey = ref(null)
const identifierToDelete = ref(null)

const canEdit = computed(() => can('inventory.create_edit') || hasAdminRole())

// Bei Artikeln mit Einzelstücken trägt jedes Stück seine eigenen Codes, sonst der Artikel selbst
const owners = computed(() => {
    const pieces = payload.value.detailed_articles ?? []
    if (props.article.is_detailed_quantity && pieces.length) {
        return pieces.map((piece) => ({
            key: 'detailed_article-' + piece.id,
            ownerType: 'detailed_article',
            ownerId: piece.id,
            label: piece.name || props.article.name,
            inventoryNumber: piece.inventory_number,
            identifiers: piece.identifiers,
        }))
    }
    return [{
        key: 'article-' + props.article.id,
        ownerType: 'article',
        ownerId: props.article.id,
        label: props.article.name,
        inventoryNumber: props.article.inventory_number,
        identifiers: payload.value.article ?? [],
    }]
})

const allIdentifierIds = computed(() => owners.value.flatMap((owner) => owner.identifiers.map((i) => i.id)))
const hasAnyIdentifier = computed(() => allIdentifierIds.value.length > 0)

const typeLabel = (type) => ({
    data_matrix: 'Data Matrix',
    qr_code: $t('QR code'),
    barcode: $t('Barcode'),
    rfid: 'RFID',
}[type] ?? type)

const originLabel = (identifier) => {
    if (!identifier.is_generated) {
        return $t('existing code assigned')
    }
    return identifier.content_mode === 'url' ? $t('with link') : $t('ID only')
}

const load = async () => {
    try {
        const { data } = await axios.get(route('inventory.identifiers.index', props.article.id))
        payload.value = data
    } catch (error) {
        showAppToast('error', failedRequestMessage(error, 'The codes could not be loaded.'))
    } finally {
        loading.value = false
    }
}

const store = async (owner, data) => {
    busy.value = true
    try {
        await axios.post(route('inventory.identifiers.store'), {
            owner_type: owner.ownerType,
            owner_id: owner.ownerId,
            type: 'data_matrix',
            ...data,
        }, { skipErrorToast: true })
        adoptingOwnerKey.value = null
        await load()
    } catch (error) {
        showAppToast('error', failedRequestMessage(error))
    } finally {
        busy.value = false
    }
}

const generate = (owner, contentMode) => store(owner, { content_mode: contentMode })
const adopt = (owner, value) => store(owner, { value })

const remove = async () => {
    const identifier = identifierToDelete.value
    identifierToDelete.value = null
    busy.value = true
    try {
        await axios.delete(route('inventory.identifiers.destroy', identifier.id))
        await load()
    } finally {
        busy.value = false
    }
}

const print = async (data) => {
    printing.value = true
    try {
        await printLabels(data)
    } catch (error) {
        showAppToast('error', $t('The labels could not be created.'))
    } finally {
        printing.value = false
    }
}

onMounted(() => {
    if (scanningEnabled.value) {
        load()
    }
})
</script>
