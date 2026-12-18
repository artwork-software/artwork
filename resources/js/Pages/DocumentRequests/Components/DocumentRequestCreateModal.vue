<template>
    <ArtworkBaseModal @close="closeModal" v-if="show" :title="$t('Create document request')" :description="$t('Create a new document request.')">
        <div class="">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- Assign to user -->
                <div class="col-span-full relative">
                    <UserSearch v-model="user_query" @userSelected="selectUser" :label="$t('Assign to user')" />
                    <div v-if="selectedUser" class="mt-2 flex items-center">
                        <img class="h-8 w-8 rounded-full object-cover" :src="selectedUser.profile_photo_url" alt="" />
                        <span class="ml-3 text-sm font-medium text-text">
                            {{ selectedUser.first_name }} {{ selectedUser.last_name }}
                        </span>
                        <button type="button" @click="removeUser" class="ml-2" :aria-label="$t('Remove')">
                            <PropertyIcon name="IconX" stroke-width="1.5" class="h-4 w-4 text-text-subtle hover:text-danger" />
                        </button>
                    </div>
                    <!-- Vorschlag aus der Projektrollen-Einstellung: sagen, warum die Person hier steht -->
                    <p v-if="selectedUserIsSuggestion" class="mt-1 text-xs text-text-muted" data-testid="document-request-assignee-hint">
                        {{ $t('Suggested automatically: the only person with the project role "{role}" in this project. You can choose someone else or remove the person.', {role: suggestedAssignee.role_name ?? ''}) }}
                    </p>
                </div>

                <!-- Project -->
                <div class="col-span-full relative">
                    <div class="text-sm font-medium text-text-muted mb-2">{{ $t('Project assignment') }}</div>

                    <!-- Selected Project Chip -->
                    <div v-if="selectedProject" class="flex items-center gap-2 rounded-md border border-border-subtle bg-surface-sunken px-3 py-3 mb-2">
                        <span class="text-sm text-text-muted">{{ $t('Connected project:') }}</span>
                        <span class="font-medium text-text">{{ selectedProject.name }}</span>
                        <button type="button" class="ml-auto text-text-subtle hover:text-danger transition" @click="removeProject">
                            <PropertyIcon name="IconCircleX" stroke-width="1.5" class="h-5 w-5" aria-hidden="true"/>
                        </button>
                    </div>

                    <!-- Project Search (only when no project selected) -->
                    <template v-if="!selectedProject">
                        <ProjectSearch
                            :label="$t('Search for projects')"
                            @project-selected="selectProject"
                        />
                        <LastedProjects
                            :limit="10"
                            @select="selectProject"
                        />
                    </template>
                </div>

                <hr class="col-span-full border-border-subtle">

                <div class="col-span-full text-sm font-medium text-text-muted mb-2">
                    {{ $t('Pre-filled document metadata (optional)') }}
                </div>

                <!-- Contract Partner -->
                <div class="">
                    <BaseInput
                        v-model="form.contract_partner"
                        id="contractPartner"
                        :label="$t('Contract partner')"
                    />
                    <!-- CRM Contact Link -->
                    <div class="mt-2">
                        <div v-if="selectedCrmContact" class="rounded-md border border-border-subtle bg-surface-sunken overflow-hidden">
                            <div class="flex items-center gap-2 px-3 py-2">
                                <img v-if="selectedCrmContact.profile_photo_url" :src="selectedCrmContact.profile_photo_url" alt="" class="h-6 w-6 rounded-full object-cover" />
                                <span class="text-sm text-text truncate">{{ selectedCrmContact.display_name }}</span>
                                <span v-if="selectedCrmContact.contact_type" class="text-xs text-text-subtle">({{ selectedCrmContact.contact_type.name }})</span>
                                <button type="button" @click="toggleCrmDetails" class="ml-auto text-text-subtle hover:text-text-muted" :title="$t('Show CRM details')">
                                    <PropertyIcon :name="showCrmDetails ? 'IconChevronUp' : 'IconChevronDown'" stroke-width="1.5" class="h-4 w-4" />
                                </button>
                                <button type="button" @click="removeCrmContact" class="text-text-subtle hover:text-danger">
                                    <PropertyIcon name="IconX" stroke-width="1.5" class="h-4 w-4" />
                                </button>
                            </div>
                            <!-- Collapsible CRM Details -->
                            <div v-if="showCrmDetails" class="border-t border-border-subtle px-3 py-3">
                                <div v-if="loadingCrmDetails" class="text-center text-sm text-text-subtle py-2">
                                    {{ $t('Loading...') }}
                                </div>
                                <div v-else-if="crmContactData && crmVisibleGroups.length > 0" class="space-y-3">
                                    <CrmPropertyGroupSection
                                        v-for="group in crmVisibleGroups"
                                        :key="group.id"
                                        :group="group"
                                        :contact="crmContactData.contact"
                                        :editing="false"
                                    />
                                </div>
                                <div v-else class="text-sm text-text-subtle py-2">
                                    {{ $t('No CRM data available.') }}
                                </div>
                            </div>
                        </div>
                        <div v-else class="flex flex-wrap items-center gap-x-4 gap-y-1">
                            <button type="button" @click="showCrmSearch = true" class="text-xs text-accent-600 hover:text-accent-700 hover:underline">
                                {{ $t('Link CRM contact') }}
                            </button>
                            <button v-if="$can('can view crm')" type="button" @click="showCreateCrmArtist = true" class="text-xs text-accent-600 hover:text-accent-700 hover:underline">
                                {{ $t('Create artist directly in CRM') }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Contract Value -->
                <div class="">
                    <BaseInput
                        type="number"
                        step="0.01"
                        v-model="form.contract_value"
                        id="contractValue"
                        :label="$t('Contract value')"
                    />
                </div>

                <!-- Legal Form -->
                <div class="">
                    <div class="flex relative">
                        <Listbox as="div" class="flex-1 relative" v-model="selectedLegalForm">
                            <ListboxButton v-if="selectedLegalForm !== null" class="menu-button">
                                <div class="flex items-center justify-between w-full">
                                    <span>{{ selectedLegalForm.name }}</span>
                                    <PropertyIcon name="IconChevronDown" stroke-width="1.5" class="h-5 w-5 text-text" aria-hidden="true"/>
                                </div>
                            </ListboxButton>
                            <ListboxButton v-else class="menu-button">
                                <span>{{ $t('Legal form')}}</span>
                                <PropertyIcon name="IconChevronDown" stroke-width="1.5" class="h-5 w-5 text-text" aria-hidden="true"/>
                            </ListboxButton>
                            <transition leave-active-class="transition ease-in duration-100" leave-from-class="opacity-100" leave-to-class="opacity-0">
                                <ListboxOptions class="absolute w-full z-10 mt-16 bg-surface-inverse rounded-lg shadow-lg max-h-32 pr-2 pt-2 pb-2 text-base ring-1 ring-black ring-opacity-5 overflow-y-scroll focus:outline-none sm:text-sm">
                                    <ListboxOption as="template" class="max-h-8" v-for="legalForm in companyTypes" :key="legalForm.id" :value="legalForm" v-slot="{ active, selected }">
                                        <li :class="[active ? ' text-white' : 'text-text-subtle', 'group hover:border-l-4 hover:border-l-success cursor-pointer flex justify-between items-center py-2 pl-3 pr-9 text-sm subpixel-antialiased']">
                                            <span :class="[selected ? 'text-sm/5 font-bold text-white' : 'font-normal', 'ml-4 block truncate']">
                                                {{ legalForm.name }}
                                            </span>
                                            <PropertyIcon name="IconCheck" stroke-width="1.5" v-if="selected" class="h-5 w-5 flex text-success" aria-hidden="true"/>
                                        </li>
                                    </ListboxOption>
                                </ListboxOptions>
                            </transition>
                        </Listbox>
                        <button v-if="selectedLegalForm !== null" type="button" @click="selectedLegalForm = null" class="ml-2 text-text-subtle hover:text-danger transition self-center">
                            <PropertyIcon name="IconX" stroke-width="1.5" class="h-5 w-5" aria-hidden="true"/>
                        </button>
                    </div>
                </div>

                <!-- Contract Type -->
                <div class="">
                    <div class="flex relative">
                        <Listbox as="div" class="flex-1 relative" v-model="selectedContractType">
                            <ListboxButton v-if="selectedContractType !== null" class="menu-button">
                                <div class="flex items-center justify-between w-full">
                                    <span>{{ selectedContractType.name }}</span>
                                    <PropertyIcon name="IconChevronDown" stroke-width="1.5" class="h-5 w-5 text-text" aria-hidden="true"/>
                                </div>
                            </ListboxButton>
                            <ListboxButton v-else class="menu-button">
                                <span>{{ $t('Contract type')}}</span>
                                <PropertyIcon name="IconChevronDown" stroke-width="1.5" class="h-5 w-5 text-text" aria-hidden="true"/>
                            </ListboxButton>
                            <transition leave-active-class="transition ease-in duration-100" leave-from-class="opacity-100" leave-to-class="opacity-0">
                                <ListboxOptions class="absolute w-full z-10 mt-16 rounded-lg bg-surface-inverse shadow-lg max-h-32 pr-2 pt-2 pb-2 text-base ring-1 ring-black ring-opacity-5 overflow-y-scroll focus:outline-none sm:text-sm">
                                    <ListboxOption as="template" class="max-h-8" v-for="contractType in contractTypes" :key="contractType.id" :value="contractType" v-slot="{ active, selected }">
                                        <li :class="[active ? ' text-white' : 'text-text-subtle', 'group hover:border-l-4 hover:border-l-success cursor-pointer flex justify-between items-center py-2 pl-3 pr-9 text-sm subpixel-antialiased']">
                                            <span :class="[selected ? 'text-sm/5 font-bold text-white' : 'font-normal', 'ml-4 block truncate']">
                                                {{ contractType.name }}
                                            </span>
                                            <PropertyIcon name="IconCheck" stroke-width="1.5" v-if="selected" class="h-5 w-5 flex text-success" aria-hidden="true"/>
                                        </li>
                                    </ListboxOption>
                                </ListboxOptions>
                            </transition>
                        </Listbox>
                        <button v-if="selectedContractType !== null" type="button" @click="selectedContractType = null" class="ml-2 text-text-subtle hover:text-danger transition self-center">
                            <PropertyIcon name="IconX" stroke-width="1.5" class="h-5 w-5" aria-hidden="true"/>
                        </button>
                    </div>
                </div>

                <!-- Comment -->
                <div class="col-span-full">
                    <BaseTextarea
                        :label="$t('Comment / Note')"
                        id="comment"
                        v-model="form.comment"
                        rows="3"
                    />
                </div>

                <!-- KSK -->
                <div class="col-span-full">
                    <div class="flex items-center mb-2">
                        <input id="kskLiable" type="checkbox" v-model="form.ksk_liable" class="input-checklist"/>
                        <label for="kskLiable" :class="form.ksk_liable ? 'text-sm/5 font-semibold text-text' : 'text-sm/5 font-bold text-text-subtle subpixel-antialiased'" class="ml-2">
                            {{ $t('KSK-liable')}}
                        </label>
                    </div>
                    <div class="grid grid-cols-1 gap-4 mb-4" >
                        <BaseInput
                            type="number"
                            v-if="form.ksk_liable"
                            step="0.01"
                            id="kskAmount"
                            v-model="form.ksk_amount"
                            :label="$t('KSK Amount')"
                        />
                        <BaseTextarea
                            v-if="!form.ksk_liable"
                            :label="$t('KSK Reason')"
                            id="kskReason"
                            v-model="form.ksk_reason"
                            rows="2"
                        />
                    </div>
                </div>

                <!-- Foreign Tax -->
                <div class="col-span-full">
                    <div class="flex items-center mb-2">
                        <input id="foreignTax" type="checkbox" v-model="form.foreign_tax" class="input-checklist"/>
                        <label for="foreignTax" :class="form.foreign_tax ? 'text-sm/5 font-semibold text-text' : 'text-sm/5 font-bold text-text-subtle subpixel-antialiased'" class="ml-2">
                            {{ $t('Foreign tax')}}
                        </label>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4" v-if="form.foreign_tax">
                        <BaseInput
                            type="number"
                            step="0.01"
                            id="foreignTaxAmount"
                            v-model="form.foreign_tax_amount"
                            :label="$t('Foreign tax amount')"
                        />
                        <div></div>
                        <BaseInput
                            id="foreignTaxCity"
                            v-model="form.foreign_tax_city"
                            :label="$t('City')"
                        />
                        <BaseInput
                            id="foreignTaxCountry"
                            v-model="form.foreign_tax_country"
                            :label="$t('Country')"
                        />
                    </div>
                    <div class="grid grid-cols-1 gap-4 mb-4" v-if="!form.foreign_tax">
                        <BaseTextarea
                            :label="$t('Foreign tax reason')"
                            id="foreignTaxReason"
                            v-model="form.foreign_tax_reason"
                            rows="2"
                        />
                    </div>
                </div>

                <!-- Reverse Charge -->
                <div class="">
                    <BaseInput
                        type="number"
                        step="0.01"
                        id="reverseChargeAmount"
                        v-model="form.reverse_charge_amount"
                        :label="$t('Reverse Charge Amount')"
                    />
                </div>

                <!-- Deadline Date -->
                <div class="">
                    <BaseInput
                        type="date"
                        id="deadlineDate"
                        v-model="form.deadline_date"
                        :label="$t('Deadline date')"
                    />
                </div>

                <!-- Contract State -->
                <div class="">
                    <ContractStatusSelect v-model="form.contract_state" />
                </div>
                <div class="col-span-full">
                    <BaseTextarea
                        :label="$t('Contract status comment')"
                        id="contractStateComment"
                        v-model="form.contract_state_comment"
                        rows="3"
                    />
                </div>
            </div>

            <div class="justify-end flex w-full my-6">
                <BaseUIButton
                    :label="$t('Create document request')"
                    is-add-button
                    @click="storeRequest"
                />
            </div>
        </div>
        <!-- CRM Contact Search Modal -->
        <CrmContactSearchModal
            v-if="showCrmSearch"
            :contact-types="crmContactTypes"
            @close="showCrmSearch = false"
            @contact-selected="onCrmContactSelected"
        />
        <!-- Künstler*in direkt im CRM anlegen und als Vertragspartner*in übernehmen -->
        <CreateCrmArtistModal
            v-if="showCreateCrmArtist"
            @close="showCreateCrmArtist = false"
            @created="onCrmContactSelected"
        />
    </ArtworkBaseModal>
</template>

<script>
import { useForm } from "@inertiajs/vue3";
import { Listbox, ListboxButton, ListboxOption, ListboxOptions } from "@headlessui/vue";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseTextarea from "@/Artwork/Inputs/BaseTextarea.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import UserSearch from "@/Components/SearchBars/UserSearch.vue";
import ProjectSearch from "@/Components/SearchBars/ProjectSearch.vue";
import LastedProjects from "@/Artwork/LastedProjects.vue";
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";
import CrmContactSearchModal from "./CrmContactSearchModal.vue";
import CreateCrmArtistModal from "@/Components/Crm/CreateCrmArtistModal.vue";
import ContractStatusSelect from "@/Components/Contracts/ContractStatusSelect.vue";
import Permissions from "@/Mixins/Permissions.vue";
import CrmPropertyGroupSection from "@/Pages/CRM/Components/CrmPropertyGroupSection.vue";

export default {
    name: "DocumentRequestCreateModal",
    mixins: [Permissions],
    emits: ['close'],
    props: {
        show: Boolean,
        contractTypes: {
            type: Array,
            default: () => []
        },
        companyTypes: {
            type: Array,
            default: () => []
        },
        preselectedProject: {
            type: Object,
            default: null
        },
        crmContactTypes: {
            type: Array,
            default: () => []
        }
    },
    components: {
        CrmPropertyGroupSection,
        CrmContactSearchModal,
        CreateCrmArtistModal,
        ContractStatusSelect,
        PropertyIcon,
        BaseUIButton,
        ArtworkBaseModal,
        BaseTextarea,
        BaseInput,
        UserSearch,
        ProjectSearch,
        LastedProjects,
        Listbox,
        ListboxOption,
        ListboxOptions,
        ListboxButton,
    },
    data() {
        return {
            selectedUser: null,
            // Vorschlag für „Person zuweisen“ aus dem gewählten Projekt (Projektrollen-Einstellung)
            suggestedAssignee: null,
            // true, sobald der Vorschlag bewusst entfernt wurde: dann weist auch der Server niemanden zu
            suggestionRemoved: false,
            user_query: '',
            selectedProject: this.preselectedProject,
            selectedLegalForm: null,
            selectedContractType: null,
            showCrmSearch: false,
            showCreateCrmArtist: false,
            selectedCrmContact: null,
            showCrmDetails: false,
            loadingCrmDetails: false,
            crmContactData: null,
            form: useForm({
                requested_id: null,
                skip_auto_assign: false,
                project_id: null,
                contract_partner: '',
                contract_value: null,
                ksk_liable: false,
                ksk_amount: null,
                ksk_reason: '',
                foreign_tax: false,
                foreign_tax_amount: null,
                foreign_tax_city: '',
                foreign_tax_country: '',
                foreign_tax_reason: '',
                reverse_charge_amount: null,
                deadline_date: null,
                contract_type_id: null,
                company_type_id: null,
                comment: '',
                contract_state: '',
                contract_state_comment: '',
                crm_contact_id: null,
            }),
        }
    },
    created() {
        // Im Projekt-Tab ist das Projekt vorgegeben: Stichtag und Vorschlag wie bei der Projektwahl laden
        if (this.preselectedProject?.id) {
            this.loadProjectDefaults(this.preselectedProject);
        }
    },
    computed: {
        selectedUserIsSuggestion() {
            return !!this.suggestedAssignee && this.selectedUser?.id === this.suggestedAssignee.id;
        },
        crmVisibleGroups() {
            if (!this.crmContactData) return [];
            const typePropertyIds = new Set(
                (this.crmContactData.contact.contact_type?.properties ?? []).map(p => p.id)
            );
            const pivotMap = {};
            for (const p of (this.crmContactData.contact.contact_type?.properties ?? [])) {
                pivotMap[p.id] = p.pivot ?? {};
            }
            return (this.crmContactData.propertyGroups ?? [])
                .map(group => ({
                    ...group,
                    properties: (group.properties ?? [])
                        .filter(p => typePropertyIds.has(p.id))
                        .map(p => ({ ...p, pivot: pivotMap[p.id] ?? {} })),
                }))
                .filter(group => group.properties.length > 0);
        },
    },
    methods: {
        selectUser(user) {
            this.selectedUser = user;
            this.user_query = '';
        },
        removeUser() {
            // Wer das Feld leert, will niemanden zuweisen: auch der Vorschlag des Projekts greift dann nicht mehr
            this.suggestionRemoved = true;
            this.selectedUser = null;
        },
        selectProject(project) {
            this.selectedProject = project;
            this.loadProjectDefaults(project);
        },
        removeProject() {
            // Der Vorschlag gehört zum Projekt: mit dem Projekt verschwindet er, eine eigene Wahl bleibt
            if (this.selectedUserIsSuggestion) {
                this.selectedUser = null;
            }
            this.suggestedAssignee = null;
            this.suggestionRemoved = false;
            this.selectedProject = null;
        },
        loadProjectDefaults(project) {
            // Fetch project details to get budget_deadline and the suggested assignee
            if (!project?.id) {
                return;
            }
            axios.get(`/projects/${project.id}/basic`)
                .then(response => {
                    // Antwort eines inzwischen abgewählten Projekts nicht mehr anwenden
                    if (this.selectedProject?.id !== project.id) {
                        return;
                    }
                    if (response.data?.budget_deadline) {
                        this.form.deadline_date = response.data.budget_deadline;
                    }
                    this.applySuggestedAssignee(response.data?.document_request_default_assignee ?? null);
                })
                .catch(() => {
                    // Ignore errors, deadline and assignee can be set manually
                });
        },
        applySuggestedAssignee(suggestion) {
            const replacesOldSuggestion = this.selectedUserIsSuggestion;
            this.suggestedAssignee = suggestion;
            this.suggestionRemoved = false;
            // Nur als Vorgabe: eine bereits selbst gewählte Person bleibt stehen
            if (!this.selectedUser || replacesOldSuggestion) {
                this.selectedUser = suggestion ? {...suggestion} : null;
            }
        },
        onCrmContactSelected(contact) {
            this.selectedCrmContact = contact;
            this.form.contract_partner = contact.display_name;
            this.showCrmSearch = false;
            this.showCrmDetails = false;
            this.crmContactData = null;
        },
        removeCrmContact() {
            this.selectedCrmContact = null;
            this.showCrmDetails = false;
            this.crmContactData = null;
        },
        toggleCrmDetails() {
            this.showCrmDetails = !this.showCrmDetails;
            if (this.showCrmDetails && !this.crmContactData) {
                this.loadCrmDetails();
            }
        },
        loadCrmDetails() {
            this.loadingCrmDetails = true;
            axios.get(this.route('crm.contacts.data', this.selectedCrmContact.id))
                .then(response => { this.crmContactData = response.data; })
                .catch(() => { this.crmContactData = null; })
                .finally(() => { this.loadingCrmDetails = false; });
        },
        closeModal() {
            this.form.reset();
            this.selectedUser = null;
            this.selectedProject = null;
            this.selectedLegalForm = null;
            this.selectedContractType = null;
            this.selectedCrmContact = null;
            this.$emit('close');
        },
        storeRequest() {
            this.form.requested_id = this.selectedUser?.id;
            this.form.skip_auto_assign = !this.selectedUser && this.suggestionRemoved;
            this.form.project_id = this.selectedProject?.id;
            this.form.company_type_id = this.selectedLegalForm?.id;
            this.form.contract_type_id = this.selectedContractType?.id;
            this.form.crm_contact_id = this.selectedCrmContact?.id || null;
            // If preselectedProject prop is set, we're in a project tab context - stay there after submit
            this.form.redirect_back = !!this.preselectedProject;

            this.form.post(this.route('document-requests.store'), {
                preserveScroll: true,
                onSuccess: () => {
                    this.closeModal();
                },
            });
        }
    },
}
</script>
