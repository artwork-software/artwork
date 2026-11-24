<template>
    <ArtworkBaseModal
        :title="$t('Assign existing codes')"
        :description="$t('Scan the code that is already on each item. After every scan the next item without a code follows automatically.')"
        modal-size="sm:max-w-2xl"
        @close="close"
    >
        <!-- Abschluss: Übersicht, was zugeordnet wurde -->
        <div v-if="finished" class="space-y-3">
            <BaseAlertComponent
                type="success"
                class="!mb-0"
                :message="assignedCount === 1 ? $t('1 code assigned.') : $t('{count} codes assigned.', { count: assignedCount })"
            />
            <p v-if="alreadyCodedCount > 0" class="text-sm text-text-muted">
                {{ $t('{count} items already had a code and were left unchanged.', { count: alreadyCodedCount }) }}
            </p>
            <p v-if="skippedCount > 0" class="text-sm text-text-muted">
                {{ $t('{count} items were skipped and still have no code.', { count: skippedCount }) }}
            </p>
        </div>

        <div v-else-if="loading" class="space-y-3 animate-pulse" aria-hidden="true">
            <div class="h-20 rounded-lg bg-surface-sunken"></div>
            <div class="h-10 rounded-lg bg-surface-sunken"></div>
        </div>

        <div v-else-if="current" class="space-y-4">
            <div class="flex items-center justify-between gap-3 text-xs text-text-muted">
                <span class="tabular-nums">{{ $t('Article {current} of {total}', { current: articleIndex + 1, total: articleIds.length }) }}</span>
                <span class="tabular-nums">{{ $t('{count} codes assigned', { count: assignedCount }) }}</span>
            </div>
            <div class="h-1.5 overflow-hidden rounded-full bg-surface-sunken" role="progressbar" :aria-valuenow="articleIndex" aria-valuemin="0" :aria-valuemax="articleIds.length">
                <div class="h-full rounded-full bg-accent-600 transition-[width] duration-150 motion-reduce:transition-none" :style="{ width: (articleIndex / articleIds.length * 100) + '%' }"></div>
            </div>

            <div class="flex items-center gap-3 rounded-lg border border-border-subtle bg-surface p-3">
                <img
                    v-if="current.image"
                    :src="'/storage/' + current.image"
                    alt=""
                    class="size-16 shrink-0 rounded-md bg-surface-sunken object-cover"
                />
                <div class="min-w-0">
                    <p class="truncate font-semibold text-text">{{ current.article.name }}</p>
                    <p v-if="current.article.inventory_number" class="font-mono text-xs text-text-subtle">{{ current.article.inventory_number }}</p>
                </div>
            </div>

            <!-- Einzelstücke: jedes Stück bekommt seinen eigenen Code -->
            <ul v-if="current.owners.length > 1" class="max-h-48 divide-y divide-border-subtle overflow-y-auto rounded-lg border border-border-subtle text-sm">
                <li
                    v-for="(owner, index) in current.owners"
                    :key="owner.key"
                    class="flex items-center justify-between gap-3 px-3 py-1.5"
                    :class="index === ownerIndex ? 'bg-accent-50 font-semibold text-accent-700' : ''"
                    :aria-current="index === ownerIndex ? 'true' : undefined"
                >
                    <span class="min-w-0 truncate">
                        {{ owner.label }}
                        <span v-if="owner.inventoryNumber" class="ml-1 font-mono text-xs font-normal text-text-subtle">{{ owner.inventoryNumber }}</span>
                    </span>
                    <span class="shrink-0 font-mono text-xs font-normal" :class="owner.identifiers.length ? 'text-success' : 'text-text-subtle'">
                        {{ owner.identifiers.length ? owner.identifiers[0].value : $t('no code') }}
                    </span>
                </li>
            </ul>

            <div>
                <InventoryScanField
                    id="bulk-assign-code-scan"
                    ref="scanField"
                    raw
                    width-class="w-full"
                    @raw="assign"
                />
                <p v-if="errorMessage" class="mt-1.5 text-sm text-danger" role="alert">{{ errorMessage }}</p>
                <p v-else-if="lastAssigned" class="mt-1.5 text-sm text-success" aria-live="polite">
                    {{ $t('Assigned: {code} to {name}', { code: lastAssigned.code, name: lastAssigned.name }) }}
                </p>
                <p v-else class="mt-1.5 text-xs text-text-muted">
                    {{ $t('A hand scanner types the code into the field and confirms it. The camera button reads it with the device camera.') }}
                </p>
            </div>
        </div>

        <template #footer>
            <BaseUIButton v-if="finished" type="button" variant="primary" hide-icon label="Close" use-translation @click="close" />
            <template v-else>
                <BaseUIButton type="button" is-cancel-button hide-icon label="Finish assigning" use-translation :disabled="busy" @click="finished = true" />
                <BaseUIButton
                    type="button"
                    variant="secondary"
                    icon="IconPlayerSkipForward"
                    label="Skip"
                    use-translation
                    :disabled="busy || loading || !current"
                    @click="skip"
                />
            </template>
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { nextTick, onMounted, ref } from 'vue'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import InventoryScanField from './InventoryScanField.vue'
import { identifierOwners, nextOwnerWithoutCode } from './identifierOwners.js'
import { failedRequestMessage, showAppToast } from '@/Helper/appToast'

defineOptions({ name: 'InventoryBulkAssignCodesModal' })

const props = defineProps({
    articleIds: { type: Array, required: true },
})

const emit = defineEmits(['close'])

const loading = ref(true)
const busy = ref(false)
const finished = ref(false)
const articleIndex = ref(0)
const ownerIndex = ref(0)
const current = ref(null)
const assignedCount = ref(0)
const alreadyCodedCount = ref(0)
const skippedCount = ref(0)
const errorMessage = ref('')
const lastAssigned = ref(null)
const scanField = ref(null)

const focusScanField = () => nextTick(() => scanField.value?.focus?.())

/**
 * Lädt den Artikel an der Position und stellt das erste Stück ohne Code ein. Artikel, deren Stücke
 * alle schon einen Code tragen, werden übergangen.
 */
const loadArticle = async (index) => {
    loading.value = true
    current.value = null

    for (let position = index; position < props.articleIds.length; position++) {
        try {
            const articleId = props.articleIds[position]
            const [{ data: article }, { data: payload }] = await Promise.all([
                axios.get(route('inventory.articles.detail', articleId)),
                axios.get(route('inventory.identifiers.index', articleId)),
            ])
            const owners = identifierOwners(article, payload)
            const firstOpen = nextOwnerWithoutCode(owners)
            alreadyCodedCount.value += owners.filter((owner) => owner.identifiers.length).length

            if (firstOpen === -1) {
                continue
            }

            const mainImage = (article.images ?? []).find((image) => image.is_main_image) ?? article.images?.[0]
            articleIndex.value = position
            ownerIndex.value = firstOpen
            current.value = { article, owners, image: mainImage ? (mainImage.thumbnail || mainImage.image) : null }
            loading.value = false
            focusScanField()
            return
        } catch (error) {
            showAppToast('error', failedRequestMessage(error, 'The article could not be opened.'))
        }
    }

    loading.value = false
    finished.value = true
}

const advance = () => {
    const next = nextOwnerWithoutCode(current.value.owners, ownerIndex.value + 1)
    if (next !== -1) {
        ownerIndex.value = next
        focusScanField()
        return
    }
    loadArticle(articleIndex.value + 1)
}

const assign = async (code) => {
    if (busy.value || !current.value) {
        return
    }
    const owner = current.value.owners[ownerIndex.value]
    busy.value = true
    errorMessage.value = ''
    try {
        const { data } = await axios.post(route('inventory.identifiers.store'), {
            owner_type: owner.ownerType,
            owner_id: owner.ownerId,
            type: 'data_matrix',
            value: code,
        }, { skipErrorToast: true })
        owner.identifiers = [data]
        assignedCount.value += 1
        lastAssigned.value = { code: data.value, name: owner.label }
        advance()
    } catch (error) {
        lastAssigned.value = null
        errorMessage.value = failedRequestMessage(error)
        focusScanField()
    } finally {
        busy.value = false
    }
}

const skip = () => {
    skippedCount.value += 1
    errorMessage.value = ''
    advance()
}

const close = () => emit('close', assignedCount.value > 0)

onMounted(() => loadArticle(0))
</script>
