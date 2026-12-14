<template>
    <div class="w-full">
        <!-- Contracts Section -->
        <div class="mb-8">
            <ToolbarHeader
                :icon="IconFileText"
                :title="$t('Contracts')"
                icon-bg-class="bg-success-surface text-success"
                :description="contracts.length ? `${contracts.length} ${$t('Contracts')}` : ''"
            >
                <template #actions>
                    <BaseUIButton variant="primary" hide-icon @click="openContractUploadModal">
                        <component :is="IconCirclePlus" stroke-width="1" class="size-5" />
                        {{ $t('New contract') }}
                    </BaseUIButton>
                </template>
            </ToolbarHeader>

            <!-- Contracts Table -->
            <BaseTable
                :rows="contracts"
                :columns="contractCols"
                row-key="id"
                v-model:page="contractPage"
                :empty-title="$t('No contracts available')"
                :empty-message="$t('No contracts have been uploaded yet.')"
            >
                <!-- Contract Partner -->
                <template #cell-partner="{ row }">
                    <div class="font-medium text-text">{{ row.partner || '-' }}</div>
                </template>

                <!-- Access Users & Departments -->
                <template #cell-accessUsers="{ row }">
                    <div class="flex items-center">
                        <div class="flex -space-x-2">
                            <img
                                v-for="user in row.accessibleUsers?.slice(0, 3)"
                                :key="'user-' + user.id"
                                :src="user.profile_photo_url"
                                :alt="user.first_name + ' ' + user.last_name"
                                class="size-8 rounded-full ring-2 ring-white object-cover"
                                v-tooltip.top="{ value: user.first_name + ' ' + user.last_name, appendTo: 'body', class: 'aw-tooltip' }"
                            />
                            <div
                                v-for="department in row.accessibleDepartments?.slice(0, Math.max(0, 3 - (row.accessibleUsers?.length || 0)))"
                                :key="'dept-' + department.id"
                                class="size-8 rounded-full ring-2 ring-white bg-surface-sunken flex items-center justify-center"
                                v-tooltip.top="{ value: department.name, appendTo: 'body', class: 'aw-tooltip' }"
                            >
                                <TeamIconCollection :iconName="department.svg_name" class="size-6" />
                            </div>
                        </div>
                        <BaseMenu
                            v-if="(row.accessibleUsers?.length || 0) + (row.accessibleDepartments?.length || 0) > 3"
                            :show-icon="false"
                            :show-menu-button-text="true"
                            :menu-button-text="'+' + ((row.accessibleUsers?.length || 0) + (row.accessibleDepartments?.length || 0) - 3)"
                            classes="ml-2 cursor-pointer"
                            classes-button="text-xs text-text-subtle hover:text-text-muted cursor-pointer"
                            white-menu-background
                        >
                            <div class="p-2 min-w-48">
                                <div v-for="user in row.accessibleUsers" :key="'menu-user-' + user.id" class="flex items-center py-1.5 px-2 hover:bg-surface-sunken rounded">
                                    <img :src="user.profile_photo_url" :alt="user.first_name + ' ' + user.last_name" class="size-6 rounded-full object-cover mr-2" />
                                    <span class="text-sm text-text-muted">{{ user.first_name }} {{ user.last_name }}</span>
                                </div>
                                <div v-for="department in row.accessibleDepartments" :key="'menu-dept-' + department.id" class="flex items-center py-1.5 px-2 hover:bg-surface-sunken rounded">
                                    <TeamIconCollection :iconName="department.svg_name" class="size-6 mr-2" />
                                    <span class="text-sm text-text-muted">{{ department.name }}</span>
                                </div>
                            </div>
                        </BaseMenu>
                    </div>
                </template>

                <!-- File Name (Download) -->
                <template #cell-filename="{ row }">
                    <a v-if="row.has_file !== false" :href="route('contracts.download', row.id)" class="text-accent-600 hover:text-accent-700 flex items-center">
                        <IconDownload class="size-4 mr-2" />
                        {{ row.name }}
                    </a>
                    <span v-else class="inline-flex items-center gap-2 text-text-muted" :title="$t('Upload the file via “Edit”.')">
                        <span class="rounded border border-border-subtle px-1.5 py-0.5 text-[10px]">{{ $t('No file yet') }}</span>
                        {{ row.name }}
                    </span>
                </template>

                <!-- Actions -->
                <template #row-actions="{ row }">
                    <BaseMenu has-no-offset white-menu-background>
                        <BaseMenuItem :icon="IconEdit" :title="$t('Edit')" white-menu-background @click="openContractEditModal(row)" />
                        <BaseMenuItem :icon="IconCopy" :title="$t('Duplicate')" white-menu-background @click="duplicateContract(row)" />
                        <BaseMenuItem :icon="IconTrash" :title="$t('Delete')" white-menu-background @click="openContractDeleteModal(row)" />
                    </BaseMenu>
                </template>
            </BaseTable>
        </div>

        <!-- Document Requests Section -->
        <div>
            <ToolbarHeader
                :icon="IconFileDescription"
                :title="$t('Document Requests')"
                icon-bg-class="bg-accent-50 text-accent-700"
                :description="totalRequests ? `${totalRequests} ${$t('Requests')}` : ''"
            >
                <template #actions>
                    <BaseUIButton v-if="can('can create document requests') || hasAdminRole()" variant="primary" hide-icon @click="showCreateRequestModal = true">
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
                        :class="[ activeTab === 'assigned'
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
                        :class="[ activeTab === 'created'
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
                        v-if="canSeeUnassignedRequests"
                        @click="activeTab = 'unassigned'"
                        :class="[ activeTab === 'unassigned'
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
                        v-if="canSeeUnassignedRequests"
                        @click="activeTab = 'assignedToOthers'"
                        :class="[ activeTab === 'assignedToOthers'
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
                        :class="[ activeTab === 'completed'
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
                    :columns="requestCols"
                    row-key="id"
                    v-model:page="requestPage"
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
                            <BaseMenuItem :icon="IconEye" :title="$t('View details')" white-menu-background @click="openDetailModal(row)" />
                        </BaseMenu>
                    </template>
                </BaseTable>
            </div>

            <!-- Created Requests Table -->
            <div v-if="activeTab === 'created'">
                <BaseTable
                    :rows="openCreatedRequests"
                    :columns="requestColsCreated"
                    row-key="id"
                    v-model:page="requestPage"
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
                            <BaseMenuItem :icon="IconEdit" :title="$t('Edit')" white-menu-background @click="openEditRequestModal(row)" />
                            <BaseMenuItem :icon="IconTrash" :title="$t('Delete')" white-menu-background @click="openDeleteRequestModal(row)" />
                        </BaseMenu>
                    </template>
                </BaseTable>
            </div>

            <!-- Unassigned Requests Table -->
            <div v-if="activeTab === 'unassigned'">
                <BaseTable
                    :rows="openUnassignedRequests"
                    :columns="requestColsUnassigned"
                    row-key="id"
                    v-model:page="requestPage"
                    :empty-title="$t('No document requests')"
                    :empty-message="$t('No unassigned document requests for this project.')"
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

                    <template #cell-status="{ row }">
                        <span :class="getStatusClass(row.status)" class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium">
                            {{ $t(getStatusLabel(row.status)) }}
                        </span>
                    </template>

                    <!-- Stichtag des Projekts (mit Stichtag-Termintyp: Datum der ersten Vorstellung) -->
                    <template #cell-projectDeadline="{ row }">
                        <span v-if="row.project?.budget_deadline" class="text-sm text-text">{{ formatDate(row.project.budget_deadline) }}</span>
                        <span v-else class="text-sm text-text-subtle">-</span>
                    </template>

                    <template #row-actions="{ row }">
                        <BaseMenu has-no-offset white-menu-background>
                            <BaseMenuItem :icon="IconUpload" :title="$t('Upload document')" white-menu-background @click="openUploadModal(row)" />
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconEdit" :title="$t('Edit')" white-menu-background @click="openEditRequestModal(row)" />
                            <BaseMenuItem :icon="IconEye" :title="$t('View details')" white-menu-background @click="openDetailModal(row)" />
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconTrash" :title="$t('Delete')" white-menu-background @click="openDeleteRequestModal(row)" />
                        </BaseMenu>
                    </template>
                </BaseTable>
            </div>

            <!-- Assigned To Others Requests Table -->
            <div v-if="activeTab === 'assignedToOthers'">
                <BaseTable
                    :rows="openAssignedToOthersRequests"
                    :columns="requestColsAssignedToOthers"
                    row-key="id"
                    v-model:page="requestPage"
                    :empty-title="$t('No document requests')"
                    :empty-message="$t('No open document requests assigned to others for this project.')"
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
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconEdit" :title="$t('Edit')" white-menu-background @click="openEditRequestModal(row)" />
                            <BaseMenuItem v-if="can('can edit document requests') || hasAdminRole()" :icon="IconTrash" :title="$t('Delete')" white-menu-background @click="openDeleteRequestModal(row)" />
                        </BaseMenu>
                    </template>
                </BaseTable>
            </div>

            <!-- Completed Requests Table -->
            <div v-if="activeTab === 'completed'">
                <BaseTable
                    :rows="completedRequests"
                    :columns="requestColsCompleted"
                    row-key="id"
                    v-model:page="requestPage"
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

        <!-- Contract Upload Modal -->
        <ContractUploadModal
            :show="showContractUploadModal"
            @close-modal="closeContractUploadModal"
            :project-id="project.id"
            :company-types="companyTypes"
            :contract-types="contractTypes"
            :currencies="currencies"
            :first_project_calendar_tab_id="first_project_calendar_tab_id"
            :crm-contact-types="crmContactTypes"
        />

        <!-- Contract Edit Modal -->
        <ContractEditModal
            v-if="showContractEditModal"
            :contract-types="contractTypes"
            :currencies="currencies"
            :company-types="companyTypes"
            :show="showContractEditModal !== null"
            @closeModal="closeContractEditModal"
            :contract="selectedContract"
        />

        <!-- Contract Delete Modal -->
        <ContractDeleteModal
            v-if="showContractDeleteModal"
            :show="showContractDeleteModal !== null"
            :close-modal="closeContractDeleteModal"
            :contract="selectedContract"
        />

        <!-- Create Document Request Modal -->
        <DocumentRequestCreateModal
            v-if="showCreateRequestModal"
            :show="showCreateRequestModal"
            :contract-types="contractTypes"
            :company-types="companyTypes"
            :preselected-project="project"
            :crm-contact-types="crmContactTypes"
            @close="showCreateRequestModal = false"
        />

        <!-- Edit Document Request Modal -->
        <DocumentRequestEditModal
            v-if="showEditRequestModal"
            :show="showEditRequestModal"
            :document-request="selectedRequest"
            :contract-types="contractTypes"
            :company-types="companyTypes"
            :crm-contact-types="crmContactTypes"
            @close="closeEditRequestModal"
        />

        <!-- Detail Modal -->
        <DocumentRequestDetailModal
            v-if="showDetailModal"
            :show="showDetailModal"
            :document-request="selectedRequest"
            @close="showDetailModal = false"
        />

        <!-- Contract Upload Modal for Document Request -->
        <ContractUploadModal
            v-if="showUploadModal"
            :show="showUploadModal"
            :company-types="companyTypes"
            :contract-types="contractTypes"
            :currencies="currencies"
            :document-request="selectedRequest"
            :project-id="project.id"
            :first_project_calendar_tab_id="first_project_calendar_tab_id"
            :crm-contact-types="crmContactTypes"
            @close-modal="closeUploadModal"
        />

        <!-- Delete Request Modal -->
        <ArtworkBaseModal
            v-if="showDeleteRequestModal"
            title="Delete document request"
            modal-size="sm:max-w-lg"
            @close="closeDeleteRequestModal"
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
                    @click="closeDeleteRequestModal"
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
    </div>
</template>

<script setup>
import { stopListeningOnPrivateChannel } from "@/Composeables/Listener/echoChannel.js"
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { IconCirclePlus, IconFileText, IconFileDescription, IconEdit, IconTrash, IconDownload, IconUpload, IconEye, IconCopy } from '@tabler/icons-vue'
import ToolbarHeader from '@/Artwork/Toolbar/ToolbarHeader.vue'
import BaseTable from '@/Artwork/Table/BaseTable.vue'
import BaseMenu from '@/Components/Menu/BaseMenu.vue'
import BaseMenuItem from '@/Components/Menu/BaseMenuItem.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import TeamIconCollection from '@/Layouts/Components/TeamIconCollection.vue'
import ContractUploadModal from '@/Layouts/Components/ContractUploadModal.vue'
import ContractEditModal from '@/Layouts/Components/ContractEditModal.vue'
import ContractDeleteModal from '@/Layouts/Components/ContractDeleteModal.vue'
import DocumentRequestCreateModal from '@/Pages/DocumentRequests/Components/DocumentRequestCreateModal.vue'
import DocumentRequestEditModal from '@/Pages/DocumentRequests/Components/DocumentRequestEditModal.vue'
import DocumentRequestDetailModal from '@/Pages/DocumentRequests/Components/DocumentRequestDetailModal.vue'
import {can} from "laravel-permission-to-vuejs";
import {usePermission} from "@/Composeables/Permission.js";

const { hasAdminRole } = usePermission(usePage().props);

const props = defineProps({
    project: {
        type: Object,
        required: true
    },
    data: {
        type: Object,
        default: () => ({})
    },
    canEditComponent: {
        type: Boolean,
        default: false
    },
    first_project_calendar_tab_id: {
        type: Number,
        default: null
    }
})

// Use usePage().props directly for reactivity with Inertia partial reloads
const page = usePage()

// Contracts data from page props (reactive)
const contracts = computed(() => page.props.projectContracts || [])
const contractTypes = computed(() => page.props.contractTypes || [])
const companyTypes = computed(() => page.props.companyTypes || [])
const currencies = computed(() => page.props.currencies || [])
const crmContactTypes = computed(() => page.props.crmContactTypes || [])

// Document requests data from page props (reactive)
const createdRequests = computed(() => page.props.projectCreatedRequests || [])
const assignedRequests = computed(() => page.props.projectAssignedRequests || [])
const unassignedRequests = computed(() => page.props.projectUnassignedRequests || [])
const assignedToOthersRequests = computed(() => page.props.projectAssignedToOthersRequests || [])

// Contract state
const contractPage = ref(1)
const showContractUploadModal = ref(false)
const showContractEditModal = ref(null)
const showContractDeleteModal = ref(null)
const selectedContract = ref(null)

// Kopie mit allen Feldern, ohne Datei: die Datei wird über „Bearbeiten“ nachgereicht
const duplicateContract = (contract) => {
    router.post(route('contracts.duplicate', contract.id), {}, {
        preserveScroll: true,
        onSuccess: () => router.reload({ only: ['projectContracts'] }),
    })
}

const contractCols = ref([
    { key: 'partner', label: 'Contract partner', sortable: false },
    { key: 'accessUsers', label: 'Access users', sortable: false },
    { key: 'filename', label: 'File name', sortable: false },
])

// Document request state
const activeTab = ref('assigned')
const requestPage = ref(1)
const showCreateRequestModal = ref(false)
const showEditRequestModal = ref(false)
const showDetailModal = ref(false)
const showDeleteRequestModal = ref(false)
const showUploadModal = ref(false)
const selectedRequest = ref(null)

const totalRequests = computed(() => createdRequests.value.length + assignedRequests.value.length)

const openAssignedRequests = computed(() =>
    assignedRequests.value.filter(r => r.status !== 'completed')
)

const openCreatedRequests = computed(() =>
    createdRequests.value.filter(r => r.status !== 'completed')
)

// Sichtbarkeit wie der Tab "Nicht zugewiesen" in der Dokumentenanfragen-Übersicht
const canSeeUnassignedRequests = computed(() =>
    can('can create document requests') || can('can edit document requests') || hasAdminRole()
)

const openUnassignedRequests = computed(() =>
    unassignedRequests.value.filter(r => r.status !== 'completed')
)

// Offene Anfragen dieses Projekts, die anderen Personen zugewiesen sind (Backend liefert bereits nur offene)
const openAssignedToOthersRequests = computed(() =>
    assignedToOthersRequests.value.filter(r => r.status !== 'completed')
)

const completedRequests = computed(() => {
    const completed = [
        ...createdRequests.value.filter(r => r.status === 'completed'),
        ...assignedRequests.value.filter(r => r.status === 'completed')
    ]
    return completed.filter((r, index, self) =>
        index === self.findIndex(t => t.id === r.id)
    )
})

const requestCols = ref([
    { key: 'requester', label: 'Requested by', sortable: false },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'deadline', label: 'Deadline', sortable: false },
])

const requestColsCreated = ref([
    { key: 'requested', label: 'Assigned to', sortable: false },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'contract', label: 'Document', sortable: false },
])

const requestColsUnassigned = computed(() => [
    { key: 'requester', label: 'Requested by', sortable: false },
    { key: 'status', label: 'Status', sortable: false },
    {
        key: 'projectDeadline',
        label: page.props.budgetDeadlineFollowsEvents ? 'First performance' : 'Deadline',
        sortable: false,
    },
])

const requestColsAssignedToOthers = ref([
    { key: 'requester', label: 'Requested by', sortable: false },
    { key: 'requested', label: 'Assigned to', sortable: false },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'deadline', label: 'Deadline', sortable: false },
])

const requestColsCompleted = ref([
    { key: 'requester', label: 'Requested by', sortable: false },
    { key: 'requested', label: 'Assigned to', sortable: false },
    { key: 'file', label: 'File', sortable: false },
])

// Contract methods
const openContractUploadModal = () => {
    showContractUploadModal.value = true
}

const closeContractUploadModal = () => {
    showContractUploadModal.value = false
}

const openContractEditModal = (contract) => {
    selectedContract.value = contract
    showContractEditModal.value = contract.id
}

const closeContractEditModal = () => {
    showContractEditModal.value = null
    selectedContract.value = null
}

const openContractDeleteModal = (contract) => {
    selectedContract.value = contract
    showContractDeleteModal.value = contract.id
}

const closeContractDeleteModal = () => {
    showContractDeleteModal.value = null
    selectedContract.value = null
}

// Document request methods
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

const formatDate = (dateString) => {
    if (!dateString) return '-'
    const [year, month, day] = dateString.split('-')
    return `${day}.${month}.${year}`
}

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

const openEditRequestModal = (request) => {
    selectedRequest.value = request
    showEditRequestModal.value = true
}

const closeEditRequestModal = () => {
    selectedRequest.value = null
    showEditRequestModal.value = false
}

const openDeleteRequestModal = (request) => {
    selectedRequest.value = request
    showDeleteRequestModal.value = true
}

const closeDeleteRequestModal = () => {
    selectedRequest.value = null
    showDeleteRequestModal.value = false
}

const deletingRequest = ref(false)

const deleteRequest = () => {
    if (!selectedRequest.value?.id || deletingRequest.value) {
        return
    }
    deletingRequest.value = true
    router.delete(route('document-requests.destroy', selectedRequest.value.id), {
        preserveScroll: true,
        onSuccess: () => closeDeleteRequestModal(),
        onFinish: () => {
            deletingRequest.value = false
        },
    })
}

// Listen for broadcast updates
let echoChannel = null
const handleContractsDocumentsUpdated = () => {
    router.reload({ only: ['projectContracts', 'projectCreatedRequests', 'projectAssignedRequests', 'projectUnassignedRequests', 'projectAssignedToOthersRequests'] })
}

onMounted(() => {
    if (window.Echo && props.project?.id) {
        echoChannel = `project.${props.project.id}`
        window.Echo.private(echoChannel).listen('.contracts-documents.updated', handleContractsDocumentsUpdated)
    }
})

// Nur den eigenen Handler abmelden – Echo.leave entfernte alle Listener des geteilten Projektkanals
onUnmounted(() => {
    if (echoChannel) {
        stopListeningOnPrivateChannel(echoChannel, '.contracts-documents.updated', handleContractsDocumentsUpdated)
        echoChannel = null
    }
})
</script>
