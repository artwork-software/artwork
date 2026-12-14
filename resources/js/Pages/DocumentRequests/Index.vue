<template>
    <app-layout :title="$t('Document Requests')">
        <div class="artwork-container">
            <ToolbarHeader
                band
                :icon="IconFileDescription"
                :title="$t('Document Requests')"
                :description="totalRequests ? `${totalRequests} ${$t('Requests')}` : ''"
            >
                <template #actions>
                    <BaseUIButton v-if="can('can create document requests') || hasAdminRole()" variant="primary" on-band hide-icon @click="showCreateModal = true">
                        <component :is="IconCirclePlus" stroke-width="1" class="size-5" />
                        {{ $t('Create document request') }}
                    </BaseUIButton>
                </template>
            </ToolbarHeader>

            <!-- Tab Navigation -->
            <div class="border-b border-border-subtle mb-6">
                <nav class="-mb-px flex space-x-8">
                    <button
                        @click="activeTab = 'assigned'"
                        :class="[
                            activeTab === 'assigned'
                                ? 'border-accent-600 text-accent-600'
                                : 'border-transparent text-text-subtle hover:border-border hover:text-text-muted',
                            'whitespace-nowrap border-b-2 py-4 px-1 text-sm font-medium'
                        ]"
                    >
                        {{ $t('Assigned to me') }}
                        <span class="ml-2 rounded-full bg-surface-sunken px-2.5 py-0.5 text-xs font-medium text-text-muted">
                            {{ openAssignedRequests.length }}
                        </span>
                    </button>
                    <button
                        @click="activeTab = 'created'"
                        :class="[
                            activeTab === 'created'
                                ? 'border-accent-600 text-accent-600'
                                : 'border-transparent text-text-subtle hover:border-border hover:text-text-muted',
                            'whitespace-nowrap border-b-2 py-4 px-1 text-sm font-medium'
                        ]"
                    >
                        {{ $t('Created by me') }}
                        <span class="ml-2 rounded-full bg-surface-sunken px-2.5 py-0.5 text-xs font-medium text-text-muted">
                            {{ openCreatedRequests.length }}
                        </span>
                    </button>
                    <button
                        v-if="canSeeForeignRequests"
                        @click="activeTab = 'unassigned'"
                        :class="[
                            activeTab === 'unassigned'
                                ? 'border-special-orange text-special-orange'
                                : 'border-transparent text-text-subtle hover:border-border hover:text-text-muted',
                            'whitespace-nowrap border-b-2 py-4 px-1 text-sm font-medium'
                        ]"
                    >
                        {{ $t('Unassigned') }}
                        <span class="ml-2 rounded-full bg-special-orange-surface px-2.5 py-0.5 text-xs font-medium text-special-orange">
                            {{ openUnassignedRequests.length }}
                        </span>
                    </button>
                    <button
                        v-if="canSeeForeignRequests"
                        @click="activeTab = 'assignedToOthers'"
                        :class="[
                            activeTab === 'assignedToOthers'
                                ? 'border-accent-600 text-accent-600'
                                : 'border-transparent text-text-subtle hover:border-border hover:text-text-muted',
                            'whitespace-nowrap border-b-2 py-4 px-1 text-sm font-medium'
                        ]"
                    >
                        {{ $t('Assigned to others') }}
                        <span class="ml-2 rounded-full bg-surface-sunken px-2.5 py-0.5 text-xs font-medium text-text-muted">
                            {{ openAssignedToOthersRequests.length }}
                        </span>
                    </button>
                    <button
                        @click="activeTab = 'completed'"
                        :class="[
                            activeTab === 'completed'
                                ? 'border-success text-success'
                                : 'border-transparent text-text-subtle hover:border-border hover:text-text-muted',
                            'whitespace-nowrap border-b-2 py-4 px-1 text-sm font-medium'
                        ]"
                    >
                        {{ $t('Completed requests') }}
                        <span class="ml-2 rounded-full bg-success-surface px-2.5 py-0.5 text-xs font-medium text-success">
                            {{ completedRequests.length }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- Assigned Requests Table -->
            <div v-if="activeTab === 'assigned'">
                <BaseTable
                    :rows="openAssignedRequests"
                    :columns="cols"
                    row-key="id"
                    v-model:page="page"
                    :empty-title="$t('No document requests')"
                    :empty-message="$t('No document requests assigned to you.')"
                >
                    <template #cell-requester="{ row }">
                        <div v-if="row.requester" class="flex items-center">
                            <img :src="row.requester.profile_photo_url" alt="" class="size-8 rounded-full object-cover" />
                            <div class="ml-3">
                                <div class="text-sm font-medium text-text">
                                    {{ row.requester.first_name }} {{ row.requester.last_name }}
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #cell-project="{ row }">
                        <span v-if="row.project" class="text-sm text-text">{{ row.project.name }}</span>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #cell-status="{ row }">
                        <span :class="getStatusClass(row.status)" class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium">
                            {{ $t(getStatusLabel(row.status)) }}
                        </span>
                    </template>

                    <template #cell-deadline="{ row }">
                        <span v-if="row.deadline_date" class="text-sm text-text">{{ formatDate(row.deadline_date) }}</span>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #row-actions="{ row }">
                        <BaseMenu has-no-offset white-menu-background>
                            <BaseMenuItem :icon="IconUpload" :title="$t('Upload document')" white-menu-background @click="openUploadModal(row)" />
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconEdit" :title="$t('Edit')" white-menu-background @click="openEditModal(row)" />
                            <BaseMenuItem :icon="IconEye" :title="$t('View details')" white-menu-background @click="openDetailModal(row)" />
                        </BaseMenu>
                    </template>
                </BaseTable>
            </div>

            <!-- Created Requests Table -->
            <div v-if="activeTab === 'created'">
                <BaseTable
                    :rows="openCreatedRequests"
                    :columns="colsCreated"
                    row-key="id"
                    v-model:page="page"
                    :empty-title="$t('No document requests')"
                    :empty-message="$t('You have not created any document requests yet.')"
                >

                    <template #cell-requested="{ row }">
                        <div v-if="row.requested" class="flex items-center">
                            <img :src="row.requested.profile_photo_url" alt="" class="size-8 rounded-full object-cover" />
                            <div class="ml-3">
                                <div class="text-sm font-medium text-text">
                                    {{ row.requested.first_name }} {{ row.requested.last_name }}
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #cell-project="{ row }">
                        <span v-if="row.project" class="text-sm text-text">{{ row.project.name }}</span>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #cell-status="{ row }">
                        <span :class="getStatusClass(row.status)" class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium">
                            {{ $t(getStatusLabel(row.status)) }}
                        </span>
                    </template>

                    <template #cell-contract="{ row }">
                        <a v-if="row.contract" :href="route('contracts.download', row.contract.id)" class="text-accent-600 hover:text-accent-700 text-sm">
                            {{ row.contract.name }}
                        </a>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #row-actions="{ row }">
                        <BaseMenu has-no-offset white-menu-background>
                            <BaseMenuItem :icon="IconEye" :title="$t('View details')" white-menu-background @click="openDetailModal(row)" />
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconEdit" :title="$t('Edit')" white-menu-background @click="openEditModal(row)" />
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconTrash" :title="$t('Delete')" white-menu-background @click="openDeleteModal(row)" />
                        </BaseMenu>
                    </template>
                </BaseTable>
            </div>

            <!-- Unassigned Requests Table -->
            <div v-if="activeTab === 'unassigned'">
                <BaseTable
                    :rows="openUnassignedRequests"
                    :columns="colsUnassigned"
                    row-key="id"
                    v-model:page="page"
                    :empty-title="$t('No document requests')"
                    :empty-message="$t('No unassigned document requests.')"
                >
                    <template #cell-requester="{ row }">
                        <div v-if="row.requester" class="flex items-center">
                            <img :src="row.requester.profile_photo_url" alt="" class="size-8 rounded-full object-cover" />
                            <div class="ml-3">
                                <div class="text-sm font-medium text-text">
                                    {{ row.requester.first_name }} {{ row.requester.last_name }}
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #cell-project="{ row }">
                        <span v-if="row.project" class="text-sm text-text">{{ row.project.name }}</span>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #cell-status="{ row }">
                        <span :class="getStatusClass(row.status)" class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium">
                            {{ $t(getStatusLabel(row.status)) }}
                        </span>
                    </template>

                    <template #cell-projectDeadline="{ row }">
                        <span v-if="row.project?.budget_deadline" class="text-sm text-text">{{ formatDate(row.project.budget_deadline) }}</span>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #row-actions="{ row }">
                        <BaseMenu has-no-offset white-menu-background>
                            <BaseMenuItem :icon="IconUpload" :title="$t('Upload document')" white-menu-background @click="openUploadModal(row)" />
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconEdit" :title="$t('Edit')" white-menu-background @click="openEditModal(row)" />
                            <BaseMenuItem :icon="IconEye" :title="$t('View details')" white-menu-background @click="openDetailModal(row)" />
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconTrash" :title="$t('Delete')" white-menu-background @click="openDeleteModal(row)" />
                        </BaseMenu>
                    </template>
                </BaseTable>
            </div>

            <!-- Assigned To Others Requests Table -->
            <div v-if="activeTab === 'assignedToOthers'">
                <BaseTable
                    :rows="openAssignedToOthersRequests"
                    :columns="colsAssignedToOthers"
                    row-key="id"
                    v-model:page="page"
                    :empty-title="$t('No document requests')"
                    :empty-message="$t('No open document requests assigned to others.')"
                >
                    <template #cell-requester="{ row }">
                        <div v-if="row.requester" class="flex items-center">
                            <img :src="row.requester.profile_photo_url" alt="" class="size-8 rounded-full object-cover" />
                            <div class="ml-3">
                                <div class="text-sm font-medium text-text">
                                    {{ row.requester.first_name }} {{ row.requester.last_name }}
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #cell-requested="{ row }">
                        <div v-if="row.requested" class="flex items-center">
                            <img :src="row.requested.profile_photo_url" alt="" class="size-8 rounded-full object-cover" />
                            <div class="ml-3">
                                <div class="text-sm font-medium text-text">
                                    {{ row.requested.first_name }} {{ row.requested.last_name }}
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #cell-project="{ row }">
                        <span v-if="row.project" class="text-sm text-text">{{ row.project.name }}</span>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #cell-status="{ row }">
                        <span :class="getStatusClass(row.status)" class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium">
                            {{ $t(getStatusLabel(row.status)) }}
                        </span>
                    </template>

                    <template #cell-deadline="{ row }">
                        <span v-if="row.deadline_date" class="text-sm text-text">{{ formatDate(row.deadline_date) }}</span>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #row-actions="{ row }">
                        <BaseMenu has-no-offset white-menu-background>
                            <BaseMenuItem :icon="IconEye" :title="$t('View details')" white-menu-background @click="openDetailModal(row)" />
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconEdit" :title="$t('Edit')" white-menu-background @click="openEditModal(row)" />
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconTrash" :title="$t('Delete')" white-menu-background @click="openDeleteModal(row)" />
                        </BaseMenu>
                    </template>
                </BaseTable>
            </div>

            <!-- Completed Requests Table -->
            <div v-if="activeTab === 'completed'">
                <BaseTable
                    :rows="completedRequests"
                    :columns="colsCompleted"
                    row-key="id"
                    v-model:page="page"
                    :empty-title="$t('No document requests')"
                    :empty-message="$t('No completed document requests yet.')"
                >
                    <template #cell-requester="{ row }">
                        <div v-if="row.requester" class="flex items-center">
                            <img :src="row.requester.profile_photo_url" alt="" class="size-8 rounded-full object-cover" />
                            <div class="ml-3">
                                <div class="text-sm font-medium text-text">
                                    {{ row.requester.first_name }} {{ row.requester.last_name }}
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #cell-requested="{ row }">
                        <div v-if="row.requested" class="flex items-center">
                            <img :src="row.requested.profile_photo_url" alt="" class="size-8 rounded-full object-cover" />
                            <div class="ml-3">
                                <div class="text-sm font-medium text-text">
                                    {{ row.requested.first_name }} {{ row.requested.last_name }}
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #cell-project="{ row }">
                        <span v-if="row.project" class="text-sm text-text">{{ row.project.name }}</span>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #cell-file="{ row }">
                        <a v-if="row.contract" :href="route('contracts.download', row.contract.id)" class="text-accent-600 hover:text-accent-700 text-sm flex items-center">
                            <IconDownload class="size-4 mr-1" />
                            {{ row.contract.name }}
                        </a>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #row-actions="{ row }">
                        <BaseMenu has-no-offset white-menu-background>
                            <BaseMenuItem :icon="IconEye" :title="$t('View details')" white-menu-background @click="openDetailModal(row)" />
                        </BaseMenu>
                    </template>
                </BaseTable>
            </div>
        </div>

        <!-- Create Document Request Modal -->
        <DocumentRequestCreateModal
            v-if="showCreateModal"
            :show="showCreateModal"
            :contract-types="contract_types"
            :company-types="company_types"
            :crm-contact-types="crmContactTypes"
            @close="showCreateModal = false"
        />

        <!-- Edit Document Request Modal -->
        <DocumentRequestEditModal
            v-if="showEditModal"
            :show="showEditModal"
            :document-request="selectedRequest"
            :contract-types="contract_types"
            :company-types="company_types"
            :crm-contact-types="crmContactTypes"
            @close="closeEditModal"
        />

        <!-- Detail Modal -->
        <DocumentRequestDetailModal
            v-if="showDetailModal"
            :show="showDetailModal"
            :document-request="selectedRequest"
            @close="showDetailModal = false"
        />

        <!-- Contract Upload Modal -->
        <ContractUploadModal
            v-if="showUploadModal"
            :show="showUploadModal"
            :company-types="company_types"
            :contract-types="contract_types"
            :currencies="currencies"
            :document-request="selectedRequest"
            :first_project_calendar_tab_id="first_project_calendar_tab_id"
            :crm-contact-types="crmContactTypes"
            @close-modal="closeUploadModal"
        />

        <!-- Delete Modal -->
        <ArtworkBaseModal
            v-if="showDeleteModal"
            title="Delete document request"
            modal-size="sm:max-w-lg"
            @close="closeDeleteModal"
        >
            <p class="text-sm text-text">
                {{ $t('Are you sure you want to delete this document request?') }}
            </p>
            <template #footer>
                <BaseUIButton
                    label="No, not really"
                    is-cancel-button
                    hide-icon
                    :disabled="deletingRequest"
                    @click="closeDeleteModal"
                />
                <BaseUIButton
                    label="Delete"
                    variant="danger"
                    icon="IconTrash"
                    :processing="deletingRequest"
                    :disabled="!selectedRequest?.id"
                    @click="deleteRequest"
                />
            </template>
        </ArtworkBaseModal>
    </app-layout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { IconCirclePlus, IconFileDescription, IconUpload, IconEye, IconEdit, IconTrash, IconDownload } from '@tabler/icons-vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import ToolbarHeader from '@/Artwork/Toolbar/ToolbarHeader.vue'
import BaseTable from '@/Artwork/Table/BaseTable.vue'
import BaseMenu from '@/Components/Menu/BaseMenu.vue'
import BaseMenuItem from '@/Components/Menu/BaseMenuItem.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import DocumentRequestCreateModal from './Components/DocumentRequestCreateModal.vue'
import DocumentRequestEditModal from './Components/DocumentRequestEditModal.vue'
import DocumentRequestDetailModal from './Components/DocumentRequestDetailModal.vue'
import ContractUploadModal from '@/Layouts/Components/ContractUploadModal.vue'
import {can} from "laravel-permission-to-vuejs";
import {usePermission} from "@/Composeables/Permission.js";

const { hasAdminRole } = usePermission(usePage().props);

const props = defineProps({
    createdRequests: {
        type: Array,
        default: () => []
    },
    assignedRequests: {
        type: Array,
        default: () => []
    },
    unassignedRequests: {
        type: Array,
        default: () => []
    },
    assignedToOthersRequests: {
        type: Array,
        default: () => []
    },
    contract_types: {
        type: Array,
        default: () => []
    },
    company_types: {
        type: Array,
        default: () => []
    },
    currencies: {
        type: Array,
        default: () => []
    },
    first_project_calendar_tab_id: {
        type: Number,
        default: null
    },
    budgetDeadlineFollowsEvents: {
        type: Boolean,
        default: false
    },
    crmContactTypes: {
        type: Array,
        default: () => []
    }
})

const activeTab = ref('assigned')
const page = ref(1)

// Check URL query parameter for tab
onMounted(() => {
    const urlParams = new URLSearchParams(window.location.search)
    const tabParam = urlParams.get('tab')
    if (tabParam === 'completed') {
        activeTab.value = 'completed'
    } else if (tabParam === 'created') {
        activeTab.value = 'created'
    } else if (tabParam === 'unassigned') {
        activeTab.value = 'unassigned'
    } else if (tabParam === 'assignedToOthers') {
        activeTab.value = 'assignedToOthers'
    }
})
const showCreateModal = ref(false)
const showEditModal = ref(false)
const showDetailModal = ref(false)
const showDeleteModal = ref(false)
const selectedRequest = ref(null)

const totalRequests = computed(() => props.createdRequests.length + props.assignedRequests.length)

// Filter for open/in_progress requests (not completed)
const openAssignedRequests = computed(() =>
    props.assignedRequests.filter(r => r.status !== 'completed')
)

const openCreatedRequests = computed(() =>
    props.createdRequests.filter(r => r.status !== 'completed')
)

// Filter for open/in_progress unassigned requests (not completed)
const openUnassignedRequests = computed(() =>
    props.unassignedRequests.filter(r => r.status !== 'completed')
)

// Sichtbarkeit der fremden Anfragen (nicht zugewiesen / an andere zugewiesen)
const canSeeForeignRequests = computed(() =>
    can('can create document requests') || can('can edit document requests') || hasAdminRole()
)

// Offene Anfragen, die anderen Personen zugewiesen sind (Backend liefert bereits nur offene)
const openAssignedToOthersRequests = computed(() =>
    props.assignedToOthersRequests.filter(r => r.status !== 'completed')
)

// Completed requests from both created and assigned
const completedRequests = computed(() => {
    const completed = [
        ...props.createdRequests.filter(r => r.status === 'completed'),
        ...props.assignedRequests.filter(r => r.status === 'completed')
    ]
    // Remove duplicates by id
    return completed.filter((r, index, self) =>
        index === self.findIndex(t => t.id === r.id)
    )
})

const cols = ref([
    { key: 'requester', label: 'Requested by', sortable: false },
    { key: 'project', label: 'Project', sortable: false },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'deadline', label: 'Deadline', sortable: false },
])

const colsCreated = ref([
    { key: 'requested', label: 'Assigned to', sortable: false },
    { key: 'project', label: 'Project', sortable: false },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'contract', label: 'Document', sortable: false },
])

const colsCompleted = ref([
    { key: 'requester', label: 'Requested by', sortable: false },
    { key: 'requested', label: 'Assigned to', sortable: false },
    { key: 'project', label: 'Project', sortable: false },
    { key: 'file', label: 'File', sortable: false },
])

// „Nicht zugewiesen“ zeigt den Stichtag des Projekts; folgt er einem Stichtag-Termintyp, ist das die erste Vorstellung
const colsUnassigned = computed(() => [
    { key: 'requester', label: 'Requested by', sortable: false },
    { key: 'project', label: 'Project', sortable: false },
    { key: 'status', label: 'Status', sortable: false },
    {
        key: 'projectDeadline',
        label: props.budgetDeadlineFollowsEvents ? 'First performance' : 'Deadline',
        sortable: false,
    },
])

const colsAssignedToOthers = ref([
    { key: 'requester', label: 'Requested by', sortable: false },
    { key: 'requested', label: 'Assigned to', sortable: false },
    { key: 'project', label: 'Project', sortable: false },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'deadline', label: 'Deadline', sortable: false },
])

const getStatusClass = (status) => {
    switch (status) {
        case 'open':
            return 'bg-warning-surface text-warning'
        case 'in_progress':
            return 'bg-accent-100 text-accent-700'
        case 'completed':
            return 'bg-success-surface text-success'
        default:
            return 'bg-surface-sunken text-text'
    }
}

const getStatusLabel = (status) => {
    switch (status) {
        case 'open':
            return 'Open'
        case 'in_progress':
            return 'In Progress'
        case 'completed':
            return 'Completed'
        default:
            return status
    }
}

const showUploadModal = ref(false)

const openUploadModal = (request) => {
    selectedRequest.value = request
    showUploadModal.value = true
}

const closeUploadModal = () => {
    showUploadModal.value = false
    selectedRequest.value = null
}

const openDetailModal = (request) => {
    selectedRequest.value = request
    showDetailModal.value = true
}

const openEditModal = (request) => {
    selectedRequest.value = request
    showEditModal.value = true
}

const closeEditModal = () => {
    selectedRequest.value = null
    showEditModal.value = false
}

const openDeleteModal = (request) => {
    selectedRequest.value = request
    showDeleteModal.value = true
}

const closeDeleteModal = () => {
    selectedRequest.value = null
    showDeleteModal.value = false
}

const deletingRequest = ref(false)

const deleteRequest = () => {
    if (!selectedRequest.value?.id || deletingRequest.value) {
        return
    }
    deletingRequest.value = true
    router.delete(route('document-requests.destroy', selectedRequest.value.id), {
        preserveScroll: true,
        onSuccess: () => closeDeleteModal(),
        onFinish: () => {
            deletingRequest.value = false
        },
    })
}

const formatDate = (dateString) => {
    if (!dateString) return '-'
    const date = new Date(dateString)
    const day = String(date.getDate()).padStart(2, '0')
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const year = date.getFullYear()
    return `${day}.${month}.${year}`
}
</script>
