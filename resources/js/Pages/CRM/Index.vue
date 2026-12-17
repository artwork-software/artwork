<template>
    <AppLayout :title="$t('CRM')">
        <div class="mt-5 mx-auto container pb-20">
            <ToolbarHeader
                band
                :icon="IconAddressBook"
                :title="$t('CRM')"
                v-model="searchInput"
                :search-enabled="true"
                :search-label="$t('Search contacts')"
                :search-tooltip="$t('Search')"
            >
                <template #subtitle>
                    <span v-if="contacts?.total">{{ contacts.total }} {{ $t('Contacts') }}</span>
                    <span v-if="contacts?.total && typeHint"> · </span>
                    <span v-if="typeHint" :class="ticketingSync?.error ? 'text-danger-border' : ''">{{ typeHint }}</span>
                </template>
                <template #actions>
                    <button
                        v-if="canInviteExternal"
                        class="inline-flex items-center gap-1.5 h-[30px] px-3 rounded-md bg-white/8 hover:bg-white/16 text-text-inverse text-[13px] font-medium"
                        @click="showInviteModal = true"
                    >
                        <component :is="IconUserPlus" stroke-width="1" class="size-5" />
                        {{ $t('Invite external') }}
                    </button>
                    <Link
                        v-if="canInviteExternal"
                        :href="route('crm.external-access.index')"
                        class="inline-flex items-center gap-1.5 h-[30px] px-3 rounded-md bg-white/8 hover:bg-white/16 text-text-inverse text-[13px] font-medium"
                    >
                        <component :is="IconUserShield" stroke-width="1" class="size-5" />
                        {{ $t('External access') }}
                    </Link>
                    <Link v-if="canImport" :href="route('crm.duplicates')" class="inline-flex items-center gap-1.5 h-[30px] px-3 rounded-md bg-white/8 hover:bg-white/16 text-text-inverse text-[13px] font-medium">
                        <component :is="IconUsers" stroke-width="1" class="size-5" />
                        {{ $t('Find duplicates') }}
                    </Link>
                    <div v-if="hasFilterableProperties" class="relative inline-flex">
                        <ToolTipComponent
                            direction="bottom"
                            :tooltip-text="$t('Filter')"
                            icon="IconFilter"
                            icon-size="h-5 w-5"
                            white-icon
                            @click="showFilterModal = true"
                            classes-button="select-none size-[30px] min-h-0 p-0 inline-flex items-center justify-center rounded-md bg-white/8 hover:bg-white/16 cursor-pointer transition-[background-color] duration-150 ease-out"
                        />
                        <span
                            v-if="activeFilterCount > 0"
                            class="absolute -top-1 -right-1 flex items-center justify-center size-4 rounded-full bg-accent-600 text-white text-[10px] font-bold pointer-events-none"
                        >
                            {{ activeFilterCount }}
                        </span>
                    </div>
                    <button
                        v-if="ticketingSync?.connected && !ticketingSync.test_mode && canImport"
                        class="inline-flex items-center gap-1.5 h-[30px] px-3 rounded-md bg-white/8 hover:bg-white/16 text-text-inverse text-[13px] font-medium disabled:opacity-50"
                        :disabled="syncRequested || ticketingSync.running"
                        @click="syncTicketingCustomers"
                    >
                        <component :is="IconRefresh" stroke-width="1" class="size-5" />
                        {{ $t('Sync now') }}
                    </button>
                    <button
                        v-if="canImport"
                        type="button"
                        class="inline-flex items-center gap-1.5 h-[30px] px-3 rounded-md bg-white/8 hover:bg-white/16 text-text-inverse text-[13px] font-medium"
                        @click="showExportModal = true"
                    >
                        <component :is="IconDownload" stroke-width="1" class="size-5" />
                        {{ $t('Export') }}
                    </button>
                    <template v-if="!isMirroredType">
                        <Link v-if="canImport" :href="route('crm.import')" class="inline-flex items-center gap-1.5 h-[30px] px-3 rounded-md bg-white/8 hover:bg-white/16 text-text-inverse text-[13px] font-medium">
                            <component :is="IconUpload" stroke-width="1" class="size-5" />
                            {{ $t('Import') }}
                        </Link>
                        <BaseUIButton variant="primary" on-band hide-icon @click="showCreateModal = true">
                            <component :is="IconCirclePlus" stroke-width="1" class="size-5" />
                            {{ $t('New contact') }}
                        </BaseUIButton>
                    </template>
                </template>
            </ToolbarHeader>

            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0 -translate-y-1"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition ease-in duration-150"
                leave-from-class="opacity-100 translate-y-0"
                leave-to-class="opacity-0 -translate-y-1"
            >
                <div v-if="successMessage" class="mt-4 rounded-md bg-success-surface p-3">
                    <p class="text-sm font-medium text-success">{{ successMessage }}</p>
                </div>
            </Transition>

            <!-- Import Error Banner (z.B. abgelaufene Import-Session) -->
            <div v-if="importError" class="mt-4 rounded-md bg-danger-surface p-3">
                <p class="text-sm font-medium text-danger">{{ importError }}</p>
            </div>

            <!-- Import Result Banner -->
            <div v-if="importResult" class="mt-4 space-y-2">
                <div
                    v-if="!importResult.created && !importResult.updated && !importResult.duplicates && !importResult.skipped?.length"
                    class="rounded-md bg-warning-surface border border-warning-border p-3"
                >
                    <p class="text-sm font-medium text-warning">
                        {{ $t('No contacts were imported. Please restart the import.') }}
                    </p>
                </div>
                <div v-if="importResult.created > 0" class="rounded-md bg-success-surface p-3">
                    <p class="text-sm font-medium text-success">
                        {{ $t('{count} contacts created', { count: importResult.created }) }}
                    </p>
                </div>
                <div v-if="importResult.updated > 0" class="rounded-md bg-accent-50 p-3">
                    <p class="text-sm font-medium text-accent-700">
                        {{ $t('{count} existing contacts updated', { count: importResult.updated }) }}
                    </p>
                </div>
                <div v-if="importResult.duplicates > 0" class="rounded-md bg-surface-sunken border border-border-subtle p-3">
                    <p class="text-sm font-medium text-text-muted">
                        {{ $t('{count} rows skipped as duplicates', { count: importResult.duplicates }) }}
                    </p>
                </div>
                <div v-if="importResult.skipped?.length > 0" class="rounded-md bg-warning-surface border border-warning-border p-3">
                    <button
                        class="flex items-center gap-2 text-sm font-medium text-warning w-full text-left"
                        @click="showSkipped = !showSkipped"
                    >
                        {{ $t('{count} rows skipped', { count: importResult.skipped.length }) }}
                        <svg class="size-4 transition-transform" :class="showSkipped ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                        </svg>
                    </button>
                    <ul v-if="showSkipped" class="mt-2 space-y-1">
                        <li v-for="(skip, i) in importResult.skipped" :key="i" class="text-xs text-warning">
                            {{ $t('Row') }} {{ skip.row }}: {{ skip.reason }}
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Import: Hinweise zu Organisationen und weiteren Typen, die sich nicht zuordnen ließen -->
            <div v-if="importResult?.notes?.length" class="mt-2 rounded-md border border-border-subtle bg-surface-sunken p-3">
                <p class="text-sm font-medium text-text-muted">
                    {{ $t('{count} organizations or contact types could not be assigned', { count: importResult.notes.length }) }}
                </p>
                <ul class="mt-2 space-y-1">
                    <li v-for="(note, i) in importResult.notes" :key="i" class="text-xs text-text-muted">
                        {{ $t('Row') }} {{ note.row }}: {{ note.reason }}
                    </li>
                </ul>
            </div>

            <!-- Contact Type Tabs -->
            <div class="mt-4 border-b border-border-subtle">
                <nav class="-mb-px flex space-x-8 overflow-x-auto" :aria-label="$t('Contact types')">
                    <button
                        v-for="type in contactTypes"
                        :key="type.id"
                        @click="switchType(type.slug)"
                        class="group inline-flex items-center border-b-2 py-4 px-1 text-sm font-medium whitespace-nowrap"
                        :class="type.id === activeType?.id
                            ? 'border-current'
                            : 'border-transparent text-text-subtle hover:border-border hover:text-text-muted'"
                        :style="type.id === activeType?.id && type.color ? { color: type.color } : {}"
                    >
                        <PropertyIcon v-if="type.icon" :name="type.icon" class="mr-2 h-5 w-5" :style="type.color ? { color: type.color } : {}" />
                        {{ $t(type.name) }}
                        <span
                            v-if="type.id === activeType?.id && contacts?.total"
                            class="ml-2 rounded-full px-2.5 py-0.5 text-xs font-medium"
                            :style="type.color ? { backgroundColor: type.color + '15', color: type.color } : {}"
                        >
                            {{ contacts.total }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- Bulk action bar -->
            <div v-if="selectedIds.size > 0" class="mt-4 flex items-center gap-4 rounded-lg border border-accent-200 bg-accent-50 px-4 py-2.5">
                <span class="text-sm font-medium text-accent-700">{{ $t('{count} selected', { count: selectedIds.size }) }}</span>
                <button type="button" class="text-sm text-accent-600 hover:text-accent-600" @click="toggleSelectPage">
                    {{ allOnPageSelected ? $t('Deselect all') : $t('Select all on this page') }}
                </button>
                <button type="button" class="text-sm text-text-subtle hover:text-text-muted" @click="selectedIds = new Set()">
                    {{ $t('Clear selection') }}
                </button>
                <button v-if="canDeleteContacts" type="button" class="ml-auto flex items-center gap-1 text-sm font-medium text-danger hover:text-danger" @click="showBulkDeleteModal = true">
                    <component :is="IconTrash" class="size-4" />
                    {{ $t('Delete selection') }}
                </button>
            </div>

            <!-- Contacts Table -->
            <div class="mt-6">
                <BaseTable
                    v-if="contacts?.data?.length"
                    :rows="contacts.data"
                    :columns="columns"
                    row-key="id"
                    :total="contacts.total"
                    :page-size="contacts.per_page"
                    v-model:page="page"
                    :sort-key="sortState.key"
                    :sort-direction="sortState.direction"
                    @page-change="onPageChange"
                    @sort-change="onSortChange"
                    :empty-title="$t('No contacts')"
                    :empty-message="$t('No contacts found for this type.')"
                >
                    <template #cell-_select="{ row }">
                        <input
                            type="checkbox"
                            class="rounded border-border text-accent-600"
                            :checked="selectedIds.has(row.id)"
                            @click.stop
                            @change="toggleSelect(row.id)"
                        />
                    </template>

                    <template #cell-display_name="{ row }">
                        <Link :href="route('crm.contacts.show', row.id)" class="flex items-center hover:text-accent-600">
                            <div class="size-10 shrink-0">
                                <img :src="row.profile_photo_url" alt="" class="size-10 rounded-full object-cover" />
                            </div>
                            <div class="ml-3">
                                <div class="font-medium text-text">{{ row.display_name }}</div>
                                <!-- Weitere Kontakttypen des Kontakts (sein Haupttyp, wenn er hier als weiterer Typ steht) -->
                                <div v-if="otherTypesOf(row).length" class="mt-0.5 flex flex-wrap gap-1">
                                    <span
                                        v-for="type in otherTypesOf(row)"
                                        :key="type.id"
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                                        :style="type.color
                                            ? { backgroundColor: type.color + '15', color: type.color }
                                            : { backgroundColor: '#eef2ff', color: '#3730a3' }"
                                    >
                                        {{ $t(type.name) }}
                                    </span>
                                </div>
                            </div>
                        </Link>
                    </template>

                    <template #row-actions="{ row }">
                        <BaseMenu has-no-offset white-menu-background>
                            <BaseMenuItem :icon="IconEye" :title="$t('View')" white-menu-background @click="$inertia.visit(route('crm.contacts.show', row.id))" />
                            <BaseMenuItem v-if="!isMirroredType && canDeleteContacts" :icon="IconTrash" :title="$t('Delete')" white-menu-background @click="openDeleteModal(row)" />
                        </BaseMenu>
                    </template>
                </BaseTable>

                <div v-else class="text-center py-12">
                    <component :is="IconAddressBook" class="mx-auto h-12 w-12 text-text-subtle" />
                    <h3 class="mt-2 text-sm font-medium text-text">{{ $t('No contacts') }}</h3>
                    <p v-if="isMirroredType" class="mt-1 text-sm text-text-subtle">
                        <template v-if="activeType?.slug === 'user'">{{ $t('Creation only possible in user management') }}</template>
                        <template v-else-if="activeType?.slug === 'freelancer'">{{ $t('Creation only possible in freelancer management') }}</template>
                        <template v-else-if="activeType?.slug === 'service_provider'">{{ $t('Creation only possible in service provider management') }}</template>
                    </p>
                    <template v-else>
                        <p class="mt-1 text-sm text-text-subtle">{{ $t('Get started by creating a new contact.') }}</p>
                        <div class="mt-6">
                            <BaseUIButton variant="primary" hide-icon @click="showCreateModal = true">
                                <component :is="IconCirclePlus" stroke-width="1" class="size-5" />
                                {{ $t('New contact') }}
                            </BaseUIButton>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <!-- Create Contact Modal -->
        <CreateContactModal
            v-if="showCreateModal"
            :contact-types="contactTypes"
            :active-type="activeType"
            @close="showCreateModal = false"
        />

        <!-- Delete Confirmation -->
        <ConfirmDeleteModal
            v-if="showDeleteModal"
            @close="showDeleteModal = false"
            :title="$t('Delete contact')"
            :description="$t('Are you sure you want to delete this contact? This action cannot be undone.')"
            @delete="deleteContact"
        />

        <!-- Bulk Delete Confirmation -->
        <ConfirmDeleteModal
            v-if="showBulkDeleteModal"
            @close="showBulkDeleteModal = false"
            :title="$t('Delete selection')"
            :description="$t('Are you sure you want to delete {count} contacts?', { count: selectedIds.size })"
            @delete="bulkDelete"
        />

        <!-- Filter Modal -->
        <CrmFilterModal
            v-if="showFilterModal"
            :filterable-properties="filterableProperties"
            :current-filters="activeFilters"
            @close="showFilterModal = false"
            @apply="applyFilters"
        />

        <!-- Export Modal -->
        <CrmExportModal
            v-if="showExportModal"
            :contact-types="contactTypes"
            :active-type="activeType"
            :current-search="searchInput"
            :current-filters="activeFilters"
            @close="showExportModal = false"
        />

        <InviteExternalModal
            v-if="showInviteModal"
            source="crm_index"
            :contact-types="contactTypes"
            @close="showInviteModal = false"
            @success="showSuccess($t('Invitation sent.'))"
        />
    </AppLayout>
</template>

<script setup>
import { crmPropertyDisplayText } from '@/Helper/CrmPropertyValue.js'
import { ref, watch, computed } from 'vue'
import { router, Link, usePage } from '@inertiajs/vue3'
import { useTranslation } from '@/Composeables/Translation.js'
import { usePermission } from '@/Composeables/Permission.js'
import InviteExternalModal from '@/Pages/CRM/Components/InviteExternalModal.vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import ToolbarHeader from '@/Artwork/Toolbar/ToolbarHeader.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseTable from '@/Artwork/Table/BaseTable.vue'
import BaseMenu from '@/Components/Menu/BaseMenu.vue'
import BaseMenuItem from '@/Components/Menu/BaseMenuItem.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import CreateContactModal from '@/Pages/CRM/Components/CreateContactModal.vue'
import CrmFilterModal from '@/Pages/CRM/Components/CrmFilterModal.vue'
import CrmExportModal from '@/Pages/CRM/Components/CrmExportModal.vue'
import ToolTipComponent from '@/Components/ToolTips/ToolTipComponent.vue'
import { isMirroredContactType } from '@/Pages/CRM/mirroredContactTypes.js'
import { IconAddressBook, IconCirclePlus, IconEye, IconTrash, IconUpload, IconDownload, IconUserPlus, IconUserShield, IconUsers, IconRefresh } from '@tabler/icons-vue'
import debounce from 'lodash.debounce'

const props = defineProps({
    contactTypes: { type: Array, required: true },
    activeType: { type: Object, default: null },
    contacts: { type: Object, default: null },
    canImport: { type: Boolean, default: false },
    importResult: { type: Object, default: null },
    importError: { type: String, default: null },
    ticketingSync: { type: Object, default: null },
})

// Alle Typen des Kontakts außer dem, dessen Liste gerade offen ist
const otherTypesOf = (contact) => [contact.contact_type, ...(contact.additional_types ?? [])]
    .filter((type) => type && type.id !== props.activeType?.id)

const $t = useTranslation()
const { can, hasAdminRole } = usePermission(usePage().props)
const canDeleteContacts = computed(() => hasAdminRole() || can('crm manager'))

const isMirroredType = computed(() => isMirroredContactType(props.activeType?.slug))

// Unter dem Titel: woher die Kontakte gespiegelter Typen kommen, beim Ticketing-Typ der Stand des Abgleichs
const typeHint = computed(() => {
    switch (props.activeType?.slug) {
        case 'user': return $t('Creation only possible in user management')
        case 'freelancer': return $t('Creation only possible in freelancer management')
        case 'service_provider': return $t('Creation only possible in service provider management')
    }
    const sync = props.ticketingSync
    if (!sync) return ''
    if (sync.test_mode) return $t('Artwork-Tickets is in test mode; buyers are synced once it goes live.')
    if (sync.error) return $t('Last sync with Artwork-Tickets failed: {message}', { message: sync.error })
    if (sync.running) return $t('Syncing with Artwork-Tickets …')
    if (sync.synced_at) return $t('Synced with Artwork-Tickets on {date}', { date: formatDateTime(sync.synced_at) })
    return $t('Not yet synced with Artwork-Tickets')
})

const successMessage = ref('')
const showSuccess = (msg) => {
    successMessage.value = msg
    setTimeout(() => { successMessage.value = '' }, 3000)
}

const syncRequested = ref(false)
const syncTicketingCustomers = () => {
    syncRequested.value = true
    router.post(route('crm.ticketing-customers.sync'), {}, {
        preserveScroll: true,
        onSuccess: () => showSuccess($t('Sync started. New buyers appear here within a few minutes.')),
        onFinish: () => { syncRequested.value = false },
    })
}

const formatDateTime = (iso) => new Date(iso).toLocaleString('de-DE', {
    day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
})

const searchInput = ref('')
const page = ref(props.contacts?.current_page ?? 1)
const showCreateModal = ref(false)
const showDeleteModal = ref(false)
const showFilterModal = ref(false)
const showExportModal = ref(false)
const showInviteModal = ref(false)
// Nur mit Recht UND instanzweit freigeschaltetem Feature (Einstellungen → Externe Zugänge)
const canInviteExternal = computed(() => usePage().props.externalAccessEnabled === true && can('can invite externals'))
const showSkipped = ref(false)
const contactToDelete = ref(null)
const activeFilters = ref({})

const filterableProperties = computed(() =>
    (props.activeType?.properties ?? []).filter(p => p.pivot?.is_filterable && p.type !== 'upload')
)
const activeFilterCount = computed(() =>
    Object.values(activeFilters.value).filter(v =>
        Array.isArray(v) ? v.length > 0 : v !== null && v !== '' && v !== undefined
    ).length
)
const hasFilterableProperties = computed(() => filterableProperties.value.length > 0)

watch(() => props.contacts?.current_page, (v) => { if (v) page.value = v })

// Build dynamic columns from properties that have show_in_list
const columns = computed(() => {
    const cols = []

    if (!isMirroredType.value) {
        cols.push({ key: '_select', label: '', sortable: false, width: '40px' })
    }

    cols.push({ key: 'display_name', label: 'Name', sortable: true })

    if (props.activeType?.properties) {
        props.activeType.properties
            .filter(p => p.pivot?.show_in_list)
            .forEach(p => {
                cols.push({
                    key: `prop_${p.id}`,
                    label: p.name,
                    sortable: true,
                    type: p.type,
                    accessor: (row) => {
                        const pv = (row.property_values ?? []).find(v => v.crm_property_id === p.id)
                        return formatCellValue(p.type, pv?.value, pv?.file_name)
                    },
                })
            })
    }

    return cols
})

// Datum immer DD.MM.YYYY, Checkboxen lesbar statt "1"/"0"
const formatCellValue = (type, raw, fileName = null) => {
    if (raw === null || raw === undefined || raw === '') return '-'
    if (type === 'date') {
        // Ohne Date-Objekt: "YYYY-MM-DD" würde als UTC gelesen und westlich davon einen Tag zurückspringen
        const [year, month, day] = String(raw).slice(0, 10).split('-')
        return year && month && day ? `${day}.${month}.${year}` : raw
    }
    if (type === 'upload') {
        // Dateiname statt des internen Speicherpfads
        return fileName || String(raw).split('/').pop()
    }
    if (type === 'checkbox') {
        return raw === '1' ? '✓' : '—'
    }
    if (type === 'multiselect') {
        return crmPropertyDisplayText(raw, type) || '-'
    }
    return raw
}

const sortState = ref({ key: null, direction: null })

const switchType = (slug) => {
    activeFilters.value = {}
    sortState.value = { key: null, direction: null }
    selectedIds.value = new Set()
    // Die Suche bleibt im Feld stehen, also gilt sie auch für die neue Art
    const data = { type: slug }
    if (searchInput.value) data.search = searchInput.value
    router.get(route('crm.index'), data, {
        preserveState: true,
        preserveScroll: true,
    })
}

// One place that assembles the full query state so page changes and sorting
// never drop the active search/filters again.
const buildQueryData = () => {
    const data = { type: props.activeType?.slug, search: searchInput.value || '' }
    const nonEmpty = Object.fromEntries(
        Object.entries(activeFilters.value).filter(([, v]) =>
            Array.isArray(v) ? v.length > 0 : v !== null && v !== '' && v !== undefined
        )
    )
    if (Object.keys(nonEmpty).length > 0) data.filters = JSON.stringify(nonEmpty)
    if (sortState.value.key && sortState.value.direction) {
        data.sort = sortState.value.key
        data.direction = sortState.value.direction
    }
    if (props.contacts?.per_page) data.per_page = props.contacts.per_page
    return data
}

const reloadContacts = (extra = {}) => {
    selectedIds.value = new Set()
    router.reload({
        data: { ...buildQueryData(), page: 1, ...extra },
        preserveScroll: true,
        only: ['contacts'],
    })
}

const debouncedReload = debounce(() => reloadContacts(), 500)

watch(searchInput, (val) => {
    if (!val) {
        debouncedReload.cancel()
        reloadContacts()
    } else {
        debouncedReload()
    }
})

const applyFilters = (filters) => {
    activeFilters.value = filters
    reloadContacts()
}

function onPageChange({ page: newPage, pageSize }) {
    selectedIds.value = new Set()
    router.reload({
        only: ['contacts'],
        data: { ...buildQueryData(), page: newPage, per_page: pageSize ?? props.contacts?.per_page },
    })
}

function onSortChange({ key, direction }) {
    sortState.value = direction ? { key, direction } : { key: null, direction: null }
    reloadContacts()
}

// -- Bulk selection / delete --
const selectedIds = ref(new Set())
const showBulkDeleteModal = ref(false)

const allOnPageSelected = computed(() =>
    (props.contacts?.data?.length ?? 0) > 0 && props.contacts.data.every(c => selectedIds.value.has(c.id))
)

const toggleSelect = (id) => {
    if (selectedIds.value.has(id)) {
        selectedIds.value.delete(id)
    } else {
        selectedIds.value.add(id)
    }
}

const toggleSelectPage = () => {
    if (allOnPageSelected.value) {
        selectedIds.value = new Set()
    } else {
        selectedIds.value = new Set((props.contacts?.data ?? []).map(c => c.id))
    }
}

const bulkDelete = () => {
    const count = selectedIds.value.size
    router.post(route('crm.contacts.bulk-destroy'), { ids: [...selectedIds.value] }, {
        preserveScroll: true,
        onSuccess: () => {
            showBulkDeleteModal.value = false
            selectedIds.value = new Set()
            showSuccess($t('{count} contacts deleted', { count }))
        },
    })
}

const openDeleteModal = (contact) => {
    contactToDelete.value = contact
    showDeleteModal.value = true
}

const deleteContact = () => {
    router.delete(route('crm.contacts.destroy', contactToDelete.value.id), {
        preserveState: true,
        onSuccess: () => {
            showDeleteModal.value = false
            contactToDelete.value = null
            showSuccess($t('Contact deleted successfully'))
        },
    })
}
</script>
