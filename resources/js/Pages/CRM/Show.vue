<template>
    <AppLayout :title="contact.display_name">
        <div class="mt-5 mx-auto container pb-20">
            <!-- Back link -->
            <div class="mb-4">
                <Link :href="route('crm.index', { type: contact.contact_type?.slug })" class="inline-flex items-center text-sm font-medium text-accent-700 hover:text-accent-700/80">
                    <component :is="IconArrowLeft" class="h-4 w-4 mr-2" />
                    {{ $t('Back to CRM') }}
                </Link>
            </div>

            <!-- Externe Zugänge dieses Kontakts (Feature-Schalter + Recht "Externe einladen") -->
            <div v-if="externalAccessStatus || canInviteExternal" class="mb-6 rounded-xl border border-border-subtle bg-white p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold text-text">{{ $t('External access') }}</h2>
                        <p class="text-xs text-text-subtle">{{ $t('This contact can maintain their own data and fill in shared project tabs via a link sent by email.') }}</p>
                    </div>
                    <BaseUIButton v-if="canInviteExternal" hide-icon @click="showInviteModal = true">
                        <component :is="IconUserPlus" stroke-width="1" class="size-5" />
                        {{ externalAccessStatus ? $t('Invite again / extend') : $t('Invite contact for external access') }}
                    </BaseUIButton>
                </div>
                <ul v-if="externalAccessStatus" class="mt-3 divide-y divide-border-subtle">
                    <li v-for="access in externalAccessStatus.accesses" :key="access.id" class="py-3 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">{{ access.email }}</span>
                            <span
                                v-if="access.crm_access_active"
                                class="inline-flex items-center rounded-full bg-accent-50 px-2.5 py-0.5 text-xs font-medium text-accent-700"
                            >
                                {{ $t('CRM access until {date}', { date: formatIsoDate(access.crm_access_expires_at) }) }}
                            </span>
                            <span v-else class="inline-flex items-center rounded-full bg-surface-sunken px-2.5 py-0.5 text-xs text-text-muted">
                                {{ $t('CRM access expired') }}
                            </span>
                            <Link
                                v-if="access.has_pending_submission"
                                :href="route('crm.contacts.external-submissions.show', [contact.id, access.pending_submission_id])"
                                class="inline-flex items-center rounded-full bg-warning-surface px-2.5 py-0.5 text-xs font-medium text-warning"
                            >
                                {{ $t('There is a data update request to review') }}
                            </Link>
                            <Link
                                :href="route('crm.external-access.show', access.id)"
                                class="ml-auto text-xs text-accent-600 hover:underline"
                            >
                                {{ $t('Manage external access') }}
                            </Link>
                        </div>
                        <ul v-if="access.scopes.length" class="mt-2 space-y-1 text-xs text-text-muted">
                            <li v-for="scope in access.scopes" :key="scope.id" class="flex flex-wrap items-center gap-x-2">
                                <span class="font-medium text-text">{{ scope.project }}</span>
                                <span>· {{ $t('Tab') }} „{{ scope.tab }}“</span>
                                <span>· {{ scope.access_type === 'write' ? $t('Read and write') : $t('Read only') }}</span>
                                <span>· {{ $t('until') }} {{ formatIsoDate(scope.valid_to) }}</span>
                                <span v-if="scope.last_submitted_at" class="text-success">· {{ $t('submitted') }} {{ formatIsoDateTime(scope.last_submitted_at) }}</span>
                                <span v-else class="text-text-subtle">· {{ $t('Not submitted yet') }}</span>
                            </li>
                        </ul>
                        <p v-else class="mt-1 text-xs text-text-subtle">{{ $t('No tab access granted.') }}</p>
                    </li>
                </ul>
            </div>

            <InviteExternalModal
                v-if="showInviteModal"
                source="crm_contact"
                :contact="{ id: contact.id, display_name: contact.display_name }"
                @close="showInviteModal = false"
                @success="onInvited"
            />

            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0 -translate-y-1"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition ease-in duration-150"
                leave-from-class="opacity-100 translate-y-0"
                leave-to-class="opacity-0 -translate-y-1"
            >
                <div v-if="successMessage" class="mb-4 rounded-md bg-success-surface p-3">
                    <p class="text-sm font-medium text-success">{{ successMessage }}</p>
                </div>
            </Transition>

            <div v-if="saveError" class="mb-4 rounded-md bg-danger-surface p-3" role="alert">
                <p class="text-sm font-medium text-danger">{{ saveError }}</p>
            </div>

            <!-- Header -->
            <div class="flex items-center gap-6 mb-8">
                <div class="size-20 shrink-0 relative group/avatar">
                    <img :src="contact.profile_photo_url" alt="" class="size-20 rounded-full object-cover" />
                    <label
                        v-if="!isReadOnly"
                        class="absolute inset-0 flex items-center justify-center rounded-full bg-black/40 opacity-0 group-hover/avatar:opacity-100 transition-opacity cursor-pointer"
                        :title="$t('Upload profile image')"
                    >
                        <component :is="IconCamera" class="h-6 w-6 text-white" />
                        <input type="file" accept="image/*" class="sr-only" @change="onProfileImageChange" />
                    </label>
                </div>
                <div>
                    <h1 v-if="!editing" class="text-2xl font-bold text-text">{{ contact.display_name }}</h1>
                    <input
                        v-else
                        v-model="editableDisplayName"
                        type="text"
                        class="text-2xl font-bold text-text border-b-2 bg-transparent outline-none px-0 py-0.5 w-full max-w-md"
                        :class="displayNameError ? 'border-danger' : 'border-accent-600'"
                        :placeholder="$t('Name')"
                        :aria-label="$t('Name')"
                        @input="displayNameError = ''"
                    />
                    <p v-if="editing && displayNameError" class="mt-1 text-sm text-danger">{{ displayNameError }}</p>
                    <span class="inline-flex items-center rounded-full px-3 py-0.5 text-sm font-medium mt-1"
                          :style="contact.contact_type?.color
                              ? { backgroundColor: contact.contact_type.color + '15', color: contact.contact_type.color }
                              : { backgroundColor: '#eef2ff', color: '#3730a3' }">
                        <PropertyIcon v-if="contact.contact_type?.icon" :name="contact.contact_type?.icon" class="mr-1.5 h-4 w-4" />
                        {{ $t(contact.contact_type?.name) }}
                    </span>
                    <!-- Weitere Kontakttypen neben dem Haupttyp -->
                    <ContactAdditionalTypes
                        class="ml-1.5 mt-1 align-middle"
                        :contact="contact"
                        :type-options="additionalTypeOptions"
                        :can-manage="canManageTypes && !editing"
                    />
                    <p v-if="profileImageError" class="mt-1 text-sm text-danger">{{ profileImageError }}</p>
                </div>
                <div class="ml-auto flex items-center gap-2" v-if="!isReadOnly && activeTab === 'info'">
                    <BaseUIButton v-if="canChangeType && !editing" hide-icon @click="showChangeTypeModal = true">
                        <component :is="IconSwitchHorizontal" stroke-width="1" class="size-5" />
                        {{ $t('Change type') }}
                    </BaseUIButton>
                    <BaseUIButton variant="primary" hide-icon @click="toggleEditing">
                        <component :is="editing ? IconCheck : IconEdit" stroke-width="1" class="size-5" />
                        {{ editing ? $t('Save changes') : $t('Edit') }}
                    </BaseUIButton>
                </div>
            </div>

            <!-- Tabs (Projekte-Reiter nur, wenn Verknüpfungen existieren) -->
            <div class="border-b border-border-subtle mb-6">
                <nav class="-mb-px flex gap-x-6">
                    <button
                        type="button"
                        class="whitespace-nowrap border-b-2 px-1 py-3 text-sm font-medium transition-colors"
                        :class="activeTab === 'info' ? 'border-accent-600 text-accent-600'
                            : 'border-transparent text-text-subtle hover:text-text-muted hover:border-border'"
                        @click="activeTab = 'info'"
                    >
                        {{ $t('Information') }}
                    </button>
                    <button
                        v-if="linkedProjects.length > 0"
                        type="button"
                        class="whitespace-nowrap border-b-2 px-1 py-3 text-sm font-medium transition-colors"
                        :class="activeTab === 'projects' ? 'border-accent-600 text-accent-600'
                            : 'border-transparent text-text-subtle hover:text-text-muted hover:border-border'"
                        @click="activeTab = 'projects'"
                    >
                        {{ $t('Projects') }}
                        <span class="ml-1 rounded-full bg-surface-sunken px-2 py-0.5 text-xs text-text-muted">
                            {{ linkedProjects.length }}
                        </span>
                    </button>
                    <!-- Organisationen des Kontakts bzw. Kontakte der Organisation -->
                    <button
                        type="button"
                        class="whitespace-nowrap border-b-2 px-1 py-3 text-sm font-medium transition-colors"
                        :class="activeTab === 'links' ? 'border-accent-600 text-accent-600'
                            : 'border-transparent text-text-subtle hover:text-text-muted hover:border-border'"
                        @click="activeTab = 'links'"
                    >
                        {{ $t(currentLinks.is_organization ? 'Contacts and organizations' : 'Organizations') }}
                        <span v-if="linkCount > 0" class="ml-1 rounded-full bg-surface-sunken px-2 py-0.5 text-xs text-text-muted">
                            {{ linkCount }}
                        </span>
                    </button>
                    <!-- Ausleihen aus dem Fundus (nur mit Verleih-Arbeitsplatz und Inventar-Disposition) -->
                    <button
                        v-if="showRentals"
                        type="button"
                        class="whitespace-nowrap border-b-2 px-1 py-3 text-sm font-medium transition-colors"
                        :class="activeTab === 'rentals' ? 'border-accent-600 text-accent-600'
                            : 'border-transparent text-text-subtle hover:text-text-muted hover:border-border'"
                        @click="activeTab = 'rentals'"
                    >
                        {{ $t('Rentals') }}
                    </button>
                </nav>
            </div>

            <ContactRentals v-if="activeTab === 'rentals' && showRentals" :contact-id="contact.id" />

            <ContactLinks
                v-if="activeTab === 'links'"
                :contact-id="contact.id"
                :links="currentLinks"
                @changed="(data) => currentLinks = data"
            />

            <!-- Projects tab -->
            <div v-if="activeTab === 'projects'" class="overflow-hidden shadow ring-1 ring-black ring-opacity-5 md:rounded-lg">
                <table class="min-w-full divide-y divide-border">
                    <thead class="bg-surface-sunken">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-text-subtle uppercase">{{ $t('Project') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-text-subtle uppercase">{{ $t('Linked via') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-text-subtle uppercase">{{ $t('Period') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-text-subtle uppercase">{{ $t('Linked on') }}</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-border-subtle">
                        <tr v-for="project in linkedProjects" :key="project.id" class="hover:bg-surface-sunken">
                            <td class="px-6 py-4 text-sm">
                                <Link
                                    v-if="firstProjectTabId"
                                    :href="route('projects.tab', { project: project.id, projectTab: firstProjectTabId })"
                                    class="font-medium text-accent-600 hover:underline"
                                >
                                    {{ project.name }}
                                </Link>
                                <span v-else class="font-medium text-text">{{ project.name }}</span>
                            </td>
                            <td class="px-6 py-4 text-sm text-text-subtle">
                                <div class="flex flex-col gap-1.5">
                                    <span v-if="(project.sources ?? []).includes('artist')" class="inline-flex w-fit items-center rounded-full bg-special-violet-surface px-2.5 py-0.5 text-xs font-medium text-special-violet">
                                        {{ $t('Artist linking') }}
                                    </span>
                                    <span v-if="(project.sources ?? []).includes('team')" class="inline-flex w-fit items-center rounded-full bg-accent-50 px-2.5 py-0.5 text-xs font-medium text-accent-700">
                                        {{ $t('Project team') }}<template v-if="project.team_roles?.length">:&nbsp;{{ project.team_roles.join(', ') }}</template>
                                    </span>
                                    <span
                                        v-for="(listLink, index) in project.list_links ?? []"
                                        :key="`list-${index}`"
                                        class="inline-flex w-fit items-center rounded-full bg-surface-sunken px-2.5 py-0.5 text-xs font-medium text-text-muted"
                                    >
                                        {{ listLink.component || $t('CRM contact list') }}<template v-if="listLink.is_artist || listLink.roles?.length">:&nbsp;{{ [listLink.is_artist ? $t('Artist') : null, ...(listLink.roles ?? [])].filter(Boolean).join(', ') }}</template>
                                    </span>
                                    <span v-if="(project.sources ?? []).includes('residency')" class="inline-flex w-fit items-center rounded-full bg-success-surface px-2.5 py-0.5 text-xs font-medium text-success">
                                        {{ $t('Artist residency') }}<template v-if="project.residency_summary">:&nbsp;{{ residencySummaryText(project.residency_summary) }}</template>
                                    </span>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-sm text-text-subtle">
                                <template v-if="project.first_event_date">
                                    {{ dateOnly(project.first_event_date) }} – {{ dateOnly(project.last_event_date) }}
                                </template>
                                <template v-else>-</template>
                            </td>
                            <td class="px-6 py-4 text-sm text-text-subtle">
                                {{ project.linked_at ?? '-' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Property Groups -->
            <div v-show="activeTab === 'info'" class="space-y-6">
                <CrmPropertyGroupSection
                    v-for="group in visibleGroups"
                    :key="group.id"
                    :group="group"
                    :contact="contact"
                    :editing="editing && !isReadOnly && group.can_edit"
                    :errors="validationErrors"
                    :pending-values="pendingPropertyValues"
                    @update-value="updatePropertyValue"
                    @clear-error="(id) => delete validationErrors[id]"
                />
            </div>

            <TicketingCustomerPanel
                v-if="contact.contact_type?.slug === 'ticketing' && activeTab === 'info' && $page.props.ticketing?.active"
                :contact-id="contact.id"
            />

            <!-- Room Types (for Accommodation type) -->
            <div v-if="contact.contact_type?.slug === 'accommodation' && activeTab === 'info'" class="mt-8">
                <p v-if="accommodationUrl" class="mb-6 text-sm text-text-muted">
                    {{ $t('Defaults such as daily allowance and deduction per breakfast are maintained on the accommodation page.') }}
                    <Link :href="accommodationUrl" class="font-medium text-accent-700 underline hover:text-accent-700/80">
                        {{ $t('Open accommodation page') }}
                    </Link>
                </p>
                <h2 class="text-lg font-semibold mb-4">{{ $t('Room types') }}</h2>

                <div class="overflow-hidden shadow ring-1 ring-black ring-opacity-5 md:rounded-lg">
                    <table class="min-w-full divide-y divide-border">
                        <thead class="bg-surface-sunken">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-text-subtle uppercase">{{ $t('Room type') }}</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-text-subtle uppercase">{{ $t('Cost per night') }}</th>
                                <th v-if="!isReadOnly" class="relative px-6 py-3">
                                    <span class="sr-only">{{ $t('Actions') }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-border-subtle">
                            <!-- Existing room types -->
                            <tr v-for="rt in selectedRoomTypes" :key="rt.id" class="hover:bg-surface-sunken">
                                <td class="px-6 py-4 text-sm text-text">
                                    <BaseInput
                                        v-if="!isReadOnly"
                                        :id="`name_${rt.id}`"
                                        type="text"
                                        v-model="rt.name"
                                        no-margin-top
                                        @focusout="updateRoomTypeName(rt)"
                                    />
                                    <span v-else>{{ $t(rt.name) }}</span>
                                </td>
                                <td class="px-6 py-4 text-sm text-text-subtle">
                                    <div v-if="!isReadOnly" class="w-32">
                                        <BaseInput
                                            :id="`cost_${rt.id}`"
                                            type="number"
                                            :step="0.01"
                                            :max="50000"
                                            v-model="roomTypeCosts[rt.id]"
                                            placeholder="0.00"
                                            no-margin-top
                                            @focusout="saveRoomTypes"
                                        />
                                    </div>
                                    <span v-else>{{ rt.pivot?.cost_per_night ?? '-' }}</span>
                                </td>
                                <td v-if="!isReadOnly" class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <button
                                        type="button"
                                        class="text-danger hover:text-danger"
                                        @click="removeRoomType(rt.id)"
                                    >
                                        <component :is="IconTrash" class="h-4 w-4" />
                                    </button>
                                </td>
                            </tr>

                            <!-- New row for adding -->
                            <tr v-if="!isReadOnly && showNewRow" class="bg-surface-sunken">
                                <td class="px-6 py-4">
                                    <BaseInput
                                        id="new_room_type_name"
                                        type="text"
                                        v-model="newRoomTypeName"
                                        :placeholder="$t('Name')"
                                        no-margin-top
                                        @keyup.enter="createRoomType"
                                    />
                                </td>
                                <td class="px-6 py-4">
                                    <div class="w-32">
                                        <BaseInput
                                            id="new_room_type_cost"
                                            type="number"
                                            :step="0.01"
                                            v-model="newRoomTypeCost"
                                            placeholder="0.00"
                                            no-margin-top
                                            @keyup.enter="createRoomType"
                                        />
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <div class="flex items-center justify-end gap-2">
                                        <button type="button" class="text-success hover:text-success" @click="createRoomType" :disabled="!newRoomTypeName.trim()">
                                            <component :is="IconCheck" class="h-5 w-5" />
                                        </button>
                                        <button type="button" class="text-text-subtle hover:text-text-muted" @click="showNewRow = false; newRoomTypeName = ''; newRoomTypeCost = 0">
                                            <component :is="IconX" class="h-5 w-5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="!isReadOnly && !showNewRow" class="mt-3">
                    <BaseUIButton type="button" variant="primary" hide-icon @click="showNewRow = true">
                        <component :is="IconCirclePlus" class="h-4 w-4 mr-1" />
                        {{ $t('Add room type') }}
                    </BaseUIButton>
                </div>
            </div>

            <!-- Read-only notice for User-type contacts -->
            <div v-if="isReadOnly && activeTab === 'info'" class="mt-6 rounded-md bg-accent-50 p-4">
                <div class="flex">
                    <component :is="IconInfoCircle" class="h-5 w-5 text-accent-500" />
                    <div class="ml-3">
                        <p class="text-sm text-accent-700">
                            <template v-if="contact.contact_type?.slug === 'ticketing'">
                                {{ $t('This contact is synced from Artwork-Tickets and cannot be edited here.') }}
                            </template>
                            <template v-else>
                                {{ $t('This contact is linked to a user account. Changes must be made in the user profile.') }}
                            </template>
                            <Link v-if="sourceProfileUrl" :href="sourceProfileUrl" class="font-medium underline hover:text-accent-700">
                                {{ $t('Open profile') }}
                            </Link>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Change Contact Type Modal -->
        <ChangeContactTypeModal
            v-if="showChangeTypeModal"
            :contact="contact"
            :contact-types="contactTypes"
            @close="showChangeTypeModal = false"
        />
    </AppLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { router, Link, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import CrmPropertyGroupSection from '@/Pages/CRM/Components/CrmPropertyGroupSection.vue'
import ChangeContactTypeModal from '@/Pages/CRM/Components/ChangeContactTypeModal.vue'
import InviteExternalModal from '@/Pages/CRM/Components/InviteExternalModal.vue'
import TicketingCustomerPanel from '@/Pages/CRM/Components/TicketingCustomerPanel.vue'
import ContactRentals from '@/Pages/CRM/Components/ContactRentals.vue'
import ContactLinks from '@/Pages/CRM/Components/ContactLinks.vue'
import ContactAdditionalTypes from '@/Pages/CRM/Components/ContactAdditionalTypes.vue'
import { contactTypesOf, mergedTypeProperties } from '@/Pages/CRM/contactTypeProperties.js'
import { usePermission } from '@/Composeables/Permission.js'
import {
    IconArrowLeft, IconEdit, IconCheck, IconInfoCircle, IconTrash, IconCirclePlus, IconX,
    IconCamera, IconSwitchHorizontal, IconUserPlus,
} from '@tabler/icons-vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import { useTranslation } from '@/Composeables/Translation.js'
import { isMirroredContactType } from '@/Pages/CRM/mirroredContactTypes.js'
import debounce from 'lodash.debounce'

const props = defineProps({
    contact: { type: Object, required: true },
    propertyGroups: { type: Array, required: true },
    externalAccessStatus: { type: Object, default: null },
    linkedProjects: { type: Array, default: () => [] },
    firstProjectTabId: { type: Number, default: null },
    sourceProfileUrl: { type: String, default: null },
    accommodationUrl: { type: String, default: null },
    contactTypes: { type: Array, default: () => [] },
    canChangeType: { type: Boolean, default: false },
    canManageTypes: { type: Boolean, default: false },
    additionalTypeOptions: { type: Array, default: () => [] },
    contactLinks: { type: Object, default: () => ({ is_organization: false, organizations: [], members: [], label_suggestions: [] }) },
})

const $t = useTranslation()

const activeTab = ref('info')

// Verknüpfungen mit Organisationen: der Reiter ändert sie ohne Seitenwechsel
const currentLinks = ref(props.contactLinks)
watch(() => props.contactLinks, (value) => { currentLinks.value = value })
const linkCount = computed(() => (currentLinks.value.organizations?.length ?? 0) + (currentLinks.value.members?.length ?? 0))

// Externe Zugänge: Einladen nur mit Recht UND instanzweit freigeschaltetem Feature
const { can: canPermission, hasAdminRole: isAdminForRentals } = usePermission(usePage().props)
// Reiter "Ausleihen": Verleih mit CRM eingeschaltet und Recht auf die Materialdisposition
const showRentals = computed(() => !!usePage().props.inventoryRentalCrm
    && (isAdminForRentals() || canPermission('inventory.disposition | inventory.rental')))
const canInviteExternal = computed(() => usePage().props.externalAccessEnabled === true && canPermission('can invite externals'))
const showInviteModal = ref(false)
const formatIsoDate = (iso) => (iso ? new Date(iso).toLocaleDateString() : '')
const formatIsoDateTime = (iso) => (iso ? new Date(iso).toLocaleString() : '')
function onInvited() {
    showInviteModal.value = false
    router.reload({ only: ['externalAccessStatus'] })
}

// Backend liefert "d.m.Y H:i" – im Projektprotokoll nur das Datum anzeigen
const dateOnly = (value) => (value ? String(value).split(' ')[0] : '-')

// Zusammenfassung der Aufenthalte: Zeitraum + Anzahl (bei mehr als einem Aufenthalt)
const residencySummaryText = (summary) => {
    const period = summary.from && summary.to ? `${summary.from} – ${summary.to}` : (summary.from ?? summary.to ?? '')
    return summary.count > 1 ? `${period} (${summary.count})` : period
}

const editing = ref(false)
const editableDisplayName = ref(props.contact.display_name ?? '')
const validationErrors = ref({})
const successMessage = ref('')
const showSuccess = (msg) => {
    successMessage.value = msg
    setTimeout(() => { successMessage.value = '' }, 3000)
}

const getPropertyValue = (propertyId) => {
    // Noch nicht gespeicherte (debounced) Eingaben haben Vorrang vor dem Serverstand
    if (propertyId in pendingPropertyValues.value) {
        return pendingPropertyValues.value[propertyId] ?? ''
    }
    const pv = props.contact.property_values?.find(v => v.crm_property_id === propertyId)
    return pv?.value ?? ''
}

const validateRequiredFields = () => {
    const errors = {}
    for (const group of visibleGroups.value) {
        if (group.is_confidential && !group.can_edit) continue

        for (const prop of group.properties) {
            if (!prop.pivot?.is_required) continue
            const value = getPropertyValue(prop.id)
            // Checkbox: '0' (Haken wieder entfernt) ist wie ein leeres Feld
            const isEmpty = prop.type === 'checkbox'
                ? value !== '1'
                : (!value || (typeof value === 'string' && value.trim() === ''))
            if (isEmpty) {
                errors[prop.id] = $t('This is a mandatory field.')
            }
        }
    }
    return errors
}

const displayNameError = ref('')
const saveError = ref('')

const toggleEditing = () => {
    if (!editing.value) {
        editableDisplayName.value = props.contact.display_name ?? ''
        validationErrors.value = {}
        displayNameError.value = ''
        saveError.value = ''
        editing.value = true
        return
    }

    const errors = validateRequiredFields()
    const trimmedName = editableDisplayName.value.trim()
    displayNameError.value = trimmedName === '' ? $t('Please enter a name.') : ''
    if (Object.keys(errors).length > 0 || displayNameError.value) {
        validationErrors.value = errors
        return
    }
    validationErrors.value = {}

    // Name und ausstehende Werte in EINEM Request: zwei parallele Inertia-Aufrufe brechen sich gegenseitig ab
    debouncedFlush.cancel()
    saveContact(
        trimmedName !== props.contact.display_name ? { display_name: trimmedName } : {},
        () => {
            editing.value = false
            showSuccess($t('Changes saved'))
        }
    )
}

const isReadOnly = computed(() => isMirroredContactType(props.contact.contact_type?.slug))

// Eigenschaften des Haupttyps und aller weiteren Typen des Kontakts
const allTypeProperties = computed(() => mergedTypeProperties(contactTypesOf(props.contact)))

// Build pivot map from contact type properties (contains is_required etc.)
const contactTypePivotMap = computed(() => {
    const map = {}
    for (const p of allTypeProperties.value) {
        map[p.id] = p.pivot ?? {}
    }
    return map
})

// Filter groups to only show those that have properties assigned to this contact type,
// ordered by the type's own group order (pivot sort_order via contact_type.properties)
const visibleGroups = computed(() => {
    const typeProperties = allTypeProperties.value
    const typePropertyIds = new Set(typeProperties.map(p => p.id))

    const groupOrder = new Map()
    typeProperties.forEach((p, index) => {
        if (!groupOrder.has(p.crm_property_group_id)) {
            groupOrder.set(p.crm_property_group_id, index)
        }
    })

    return props.propertyGroups
        .map(group => ({
            ...group,
            properties: group.properties
                .filter(p => typePropertyIds.has(p.id))
                .map(p => ({ ...p, pivot: contactTypePivotMap.value[p.id] ?? {} })),
        }))
        .filter(group => group.properties.length > 0)
        .sort((a, b) =>
            (groupOrder.get(a.id) ?? Number.MAX_SAFE_INTEGER) - (groupOrder.get(b.id) ?? Number.MAX_SAFE_INTEGER)
        )
})

// Eingaben werden gesammelt und gebündelt gespeichert statt pro Tastendruck
// einen PATCH zu feuern (Request-Flut + Race-Conditions).
const pendingPropertyValues = ref({})

// Ausstehende Werte bleiben bis zur Bestätigung des Servers erhalten: Schlägt das Speichern fehl oder wird
// der Request von einem neueren abgelöst, gehen sie mit dem nächsten Versuch erneut mit.
const saveContact = (extra = {}, onSaved = null) => {
    const values = { ...pendingPropertyValues.value }
    const payload = { ...extra }
    if (Object.keys(values).length > 0) {
        payload.property_values = values
    }
    if (Object.keys(payload).length === 0) {
        onSaved?.()
        return
    }

    router.patch(route('crm.contacts.update', props.contact.id), payload, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            saveError.value = ''
            for (const [propertyId, value] of Object.entries(values)) {
                // Inzwischen weitergetippt? Dann bleibt der neuere Wert ausstehend.
                if (pendingPropertyValues.value[propertyId] === value) {
                    delete pendingPropertyValues.value[propertyId]
                }
            }
            onSaved?.()
        },
        onError: (errors) => {
            const fieldErrors = {}
            for (const [key, message] of Object.entries(errors ?? {})) {
                const match = key.match(/^property_values\.(\d+)$/)
                if (match) fieldErrors[match[1]] = message
            }
            validationErrors.value = { ...validationErrors.value, ...fieldErrors }
            displayNameError.value = errors?.display_name ?? ''
            saveError.value = $t('Changes could not be saved. Please check your entries.')
        },
    })
}

const flushPropertyUpdates = () => saveContact()

const debouncedFlush = debounce(flushPropertyUpdates, 600)

const updatePropertyValue = ({ propertyId, value }) => {
    pendingPropertyValues.value[propertyId] = value
    debouncedFlush()
}

const showChangeTypeModal = ref(false)

const profileImageError = ref('')

const onProfileImageChange = (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return

    profileImageError.value = ''
    router.post(route('crm.contacts.profile-image', props.contact.id), {
        profile_image: file,
    }, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => showSuccess($t('Profile image updated')),
        onError: (errors) => {
            profileImageError.value = errors.profile_image ?? $t('Upload failed')
        },
    })
}

/* ----- Room Types (Accommodation) ----- */
const selectedRoomTypes = ref(
    (props.contact.room_types ?? []).map(rt => ({
        id: rt.id,
        name: rt.name,
    }))
)

const roomTypeCosts = ref(
    Object.fromEntries(
        (props.contact.room_types ?? []).map(rt => [rt.id, rt.pivot?.cost_per_night ?? 0])
    )
)

const showNewRow = ref(false)
const newRoomTypeName = ref('')
const newRoomTypeCost = ref(0)

const saveRoomTypes = () => {
    router.patch(route('crm.contacts.room-types.update', props.contact.id), {
        room_types: selectedRoomTypes.value.map(rt => rt.id),
        room_type_costs: roomTypeCosts.value,
    }, {
        preserveState: true,
        preserveScroll: true,
    })
}

const createRoomType = () => {
    const name = newRoomTypeName.value.trim()
    if (!name) return

    router.post(route('crm.contacts.room-types.store', props.contact.id), {
        name: name,
        cost_per_night: newRoomTypeCost.value || 0,
    }, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: (page) => {
            // Refresh from server data
            const updatedContact = page.props.contact
            selectedRoomTypes.value = (updatedContact.room_types ?? []).map(rt => ({
                id: rt.id,
                name: rt.name,
            }))
            roomTypeCosts.value = Object.fromEntries(
                (updatedContact.room_types ?? []).map(rt => [rt.id, rt.pivot?.cost_per_night ?? 0])
            )
            newRoomTypeName.value = ''
            newRoomTypeCost.value = 0
            showNewRow.value = false
        },
    })
}

const updateRoomTypeName = (rt) => {
    if (!rt.name.trim()) return
    router.patch(route('crm.contacts.room-types.update-name', {
        crmContact: props.contact.id,
        roomType: rt.id,
    }), {
        name: rt.name.trim(),
    }, {
        preserveState: true,
        preserveScroll: true,
    })
}

const removeRoomType = (roomTypeId) => {
    router.delete(route('crm.contacts.room-types.destroy', {
        crmContact: props.contact.id,
        roomType: roomTypeId,
    }), {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            selectedRoomTypes.value = selectedRoomTypes.value.filter(rt => rt.id !== roomTypeId)
            delete roomTypeCosts.value[roomTypeId]
        },
    })
}
</script>
