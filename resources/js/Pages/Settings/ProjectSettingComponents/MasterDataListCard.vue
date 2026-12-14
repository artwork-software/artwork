<template>
    <SettingsCard :title="$t(list.title)" :description="$t(list.description)" :count="items.length">
        <template v-if="canEdit" #actions>
            <BaseUIButton
                variant="secondary"
                size="sm"
                icon="IconCirclePlus"
                :label="$t('Create {type}', {type: $t(list.singular)})"
                :use-translation="false"
                @click="openCreate"
            />
        </template>

        <slot name="intro" />

        <div v-if="needsSearch(items)" class="max-w-md">
            <BaseInput
                :id="'master-data-search-' + list.key"
                v-model="query"
                label="Search"
                :show-label="false"
                :placeholder="$t('Search')"
                is-small
            />
        </div>

        <ul
            v-if="visibleItems.length > 0"
            class="divide-y divide-border-subtle border-y border-border-subtle"
            :class="needsSearch(items) ? 'mt-4' : ''"
        >
            <SettingsRow
                v-for="item in visibleItems"
                :key="item.id"
                :name="item.name"
                :color="item.color || ''"
                :clickable="canEdit"
                :data-master-data-row="list.key + '-' + item.id"
                @open="openEdit(item)"
            >
                <template v-if="list.planningFlag && isPlanningEntry(item)" #chips>
                    <BaseChip variant="accent">{{ $t('Counts as in planning') }}</BaseChip>
                </template>
                <template #meta>
                    <span>{{ usageText(item) }}</span>
                </template>
                <template v-if="canEdit" #actions>
                    <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="item.name" @click="openEdit(item)" />
                    <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="item.name" danger @click="deleting = item" />
                </template>
            </SettingsRow>
        </ul>

        <SettingsListEmpty
            v-else
            :class="needsSearch(items) ? 'mt-4' : ''"
            :text="$t('No entries yet.')"
            :filtered-text="$t('No entry matches your search.')"
            :filtered="filtered"
            @reset="query = ''"
        />

        <p v-if="filtered && visibleItems.length > 0" class="mt-3 text-xs text-text-subtle">
            {{ $t('{shown} of {total} entries', {shown: visibleItems.length, total: items.length}) }}
        </p>

        <SettingsNameModal
            v-if="editing"
            :key="editing.item?.id ?? 'new'"
            :title="$t(editing.item ? 'Edit {type}' : 'Create {type}', {type: $t(list.singular)})"
            :initial-name="editing.item?.name ?? ''"
            with-color
            :initial-color="editing.item?.color || DEFAULT_ENTRY_COLOR"
            :other-names="namesExcept(items, editing.item?.id ?? null)"
            :error="form.errors.name ?? ''"
            :processing="form.processing"
            @save="save"
            @close="closeEditing"
        >
            <div v-if="list.planningFlag">
                <BaseCheckbox
                    :id="'master-data-planning-' + list.key"
                    v-model="isPlanning"
                    :label="$t(PLANNING_LABEL_KEY)"
                    :description="$t(PLANNING_DESCRIPTION_KEY)"
                />
                <p v-if="form.errors.is_planning" class="mt-1 text-[11.5px] text-danger">{{ form.errors.is_planning }}</p>
            </div>
            <p v-if="form.errors.color" class="text-[11.5px] text-danger">{{ form.errors.color }}</p>
        </SettingsNameModal>

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete {type}', {type: $t(list.singular)})"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteEntry"
            @closed="closeDeleting"
        />
    </SettingsCard>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router, useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsNameModal from '@/Artwork/Settings/SettingsNameModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {showAppToast, toastValidationErrors} from '@/Helper/appToast.js'
import {matchesQuery, namesExcept, sortByName} from '@/Artwork/Settings/settingsList.js'
import {
    DEFAULT_ENTRY_COLOR,
    entryPayload,
    isPlanningEntry,
    needsSearch,
    usageMessage,
} from '@/Pages/Settings/ProjectSettingComponents/masterDataLists.js'

/**
 * Eine Stammdatenliste der Projekt-Einstellungen als Karte: Zeilen nach Name sortiert, Suche ab
 * mehr als fünf Einträgen, Anlegen und Bearbeiten im Dialog (Name, Farbe, Dublettenprüfung),
 * Löschen mit Rückfrage samt Verwendungszahl.
 */
defineOptions({name: 'MasterDataListCard'})

const props = defineProps({
    /** Eintrag aus MASTER_DATA_LISTS */
    list: {type: Object, required: true},
    /** Einträge mit id, name, color, usage_count */
    items: {type: Array, default: () => []},
    canEdit: {type: Boolean, default: false},
})

// Schlüssel enthalten Anführungszeichen, daher nicht direkt im Template-Attribut
const PLANNING_LABEL_KEY = 'Project counts as "in planning"'
const PLANNING_DESCRIPTION_KEY = 'If a project has a status where “Project counts as in planning” is enabled, the switch for planned events is preselected when events are entered in the project. Events are only created as planned while that switch is on.'

const {t} = useI18n()

// --- Liste ----------------------------------------------------------------------------------
const query = ref('')
const filtered = computed(() => query.value.trim() !== '')
const visibleItems = computed(() => sortByName(matchesQuery(props.items, query.value)))

function usageText(item) {
    const message = usageMessage(item, props.list.usage)
    return t(message.key, message.params)
}

// --- Anlegen und Bearbeiten -----------------------------------------------------------------
const editing = ref(null)
const isPlanning = ref(false)
const form = useForm({name: '', color: DEFAULT_ENTRY_COLOR, is_planning: false})

function openCreate() {
    form.clearErrors()
    isPlanning.value = false
    editing.value = {item: null}
}

function openEdit(item) {
    form.clearErrors()
    isPlanning.value = isPlanningEntry(item)
    editing.value = {item}
}

function closeEditing() {
    editing.value = null
    form.clearErrors()
}

function save(values) {
    if (form.processing || !editing.value) return
    const item = editing.value.item
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            closeEditing()
            showAppToast('success', t('Saved'))
        },
        // Fehler zum Namen stehen am Feld; alles andere (z. B. kein Recht mehr) als Meldung
        onError: (errors) => {
            if (!errors?.name && !errors?.color && !errors?.is_planning) {
                toastValidationErrors(errors)
            }
        },
    }
    form.transform(() => entryPayload(props.list, values, isPlanning.value))
    if (item) {
        form.patch(route(props.list.routes.update, item.id), options)
        return
    }
    form.post(route(props.list.routes.store), options)
}

// --- Löschen --------------------------------------------------------------------------------
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const text = props.list.noTrash
        ? t('“{name}” is removed from the selection. Contracts that carry it keep the text.', {name: deleting.value.name})
        : t('“{name}” is moved to the trash and can be restored from there.', {name: deleting.value.name})
    return text + ' ' + usageText(deleting.value)
})

function closeDeleting() {
    if (!deletingInProgress.value) {
        deleting.value = null
    }
}

function deleteEntry() {
    if (!deleting.value || deletingInProgress.value) return
    let deleted = false
    router.delete(route(props.list.routes.destroy, deleting.value.id), {
        preserveScroll: true,
        onStart: () => {
            deletingInProgress.value = true
        },
        onSuccess: () => {
            deleted = true
            showAppToast('success', t('Deleted'))
        },
        onError: (errors) => toastValidationErrors(errors, 'The entry could not be deleted.'),
        onFinish: () => {
            deletingInProgress.value = false
            // Bei einem Fehler bleibt der Dialog offen: erneut versuchen oder abbrechen
            if (deleted) {
                deleting.value = null
            }
        },
    })
}
</script>
