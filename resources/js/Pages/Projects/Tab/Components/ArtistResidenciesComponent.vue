<template>
    <div class="print:break-before-auto">
        <div v-if="loadResidenciesError" class="mb-2 text-xs text-danger">
            {{ $t(loadResidenciesError) }}
        </div>
        <div v-else-if="isLoadingResidencies" class="mb-2 text-xs text-text-subtle">
            {{ $t('Loading data...') }}
        </div>
        <div class="sm:flex sm:items-center ">
            <div class="sm:flex-auto">
                <span class="componentLabel">{{ $t('artist management') }}</span>
            </div>
            <div class="mt-4 sm:ml-16 sm:mt-0 sm:flex-none flex items-center gap-x-4 print:hidden">
                <ToolTipComponent
                    :icon="IconFileExport"
                    :tooltip-text="$t('Export artist management')"
                    direction="bottom"
                    @click="openExportArtistResidenciesModal = true"
                />
                <BaseUIButton
                    variant="secondary"
                    icon="IconUserPlus"
                    :label="$t('Add contract partner')"
                    @click="showContractPartnerSearch = true"
                />
                <BaseUIButton @click="addResidencyFor(null)" :label="$t('Add artist residency')" is-add-button/>
            </div>
        </div>
        <div class="max-w-lg">
            <VisualFeedback
                :show-save-success="showSaveSuccess"
                text="Saved. The Artist Residency has been successfully applied."
            />
        </div>
        <!-- Je Vertragspartner*in eine eigene Tabelle, danach die Aufenthalte ohne Vertragspartner*in -->
        <div v-for="group in residencyGroups" :key="group.key" class="mt-8">
            <div v-if="contractPartners.length > 0" class="flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-xs text-text-subtle">{{ $t('Contract partner') }}</div>
                    <div class="truncate text-sm font-semibold text-text">
                        {{ group.partner ? group.partner.display_name : $t('Without contract partner') }}
                    </div>
                </div>
                <div v-if="group.partner" class="flex items-center gap-x-3 print:hidden">
                    <BaseUIButton
                        :label="$t('Add artist residency')"
                        is-add-button
                        is-small
                        @click="addResidencyFor(group.partner)"
                    />
                    <ToolTipComponent
                        :icon="IconTrash"
                        :tooltip-text="$t('Remove contract partner')"
                        direction="bottom"
                        @click="contractPartnerToRemove = group.partner"
                    />
                </div>
            </div>
            <div class="mt-3 flow-root border-b border-dashed border-border-strong">
                <div class="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
                    <div class="inline-block min-w-full py-2 align-middle sm:px-6 lg:px-8">
                        <table class="min-w-full divide-y divide-border">
                            <thead>
                            <tr>
                                <th v-for="(column, columnIndex) in enabledNameColumns" :key="column.key" scope="col"
                                    :class="columnIndex === 0 ? 'py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-text sm:pl-0'
                                        : 'px-3 py-3.5 text-left text-sm font-semibold text-text'">
                                    {{ $t(nameColumnLabels[column.key] ?? column.key) }}
                                </th>
                                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text">{{ $t('Position') }}</th>
                                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text">{{ $t('phone number') }}</th>
                                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text">{{ $t('Arrival date') }}</th>
                                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text">{{ $t('Date departure') }}</th>
                                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text">{{ $t('Accommodation') }}</th>
                                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text">{{ $t('Room type') }}</th>
                                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text">{{ $t('Total cost') }}</th>
                                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text">{{ $t('Description') }}</th>
                                <th scope="col" class="relative py-3.5 pl-3 pr-4 sm:pr-0"></th>
                            </tr>
                            </thead>
                            <tbody class="divide-y divide-border-subtle">
                                <SingleArtistResidency :project="project" v-for="artist_residency in group.residencies" :artist_residency="artist_residency" :name-columns="enabledNameColumns" @edit-residency="editResidency" @deleted="fetchArtistResidencies" @duplicated="fetchArtistResidencies" :key="artist_residency.id"/>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="flex items-center justify-end mt-3 gap-x-3">
            <div class="flex items-center gap-x-1">
                <component :is="IconBuildingSkyscraper" class="h-4 w-4"/>
                <span class="text-xs">{{ $t('Costs for overnight stays') }}: <span class="underline decoration-double decoration-text-subtle underline-offset-2">{{ totalCostOfArtistResidencies }} {{ $currencySymbol() }}</span></span>
            </div>
            <div class="flex items-center gap-x-1">
                <component :is="IconMoneybag" class="h-4 w-4"/>
                <span class="text-xs">{{ $t('Costs of daily allowances') }}: <span class="underline decoration-double decoration-text-subtle underline-offset-2">{{ totalAllowanceOfArtistResidencies }} {{ $currencySymbol() }}</span></span>
            </div>
            <div class="flex items-center gap-x-1 font-semibold">
                <span class="text-xs">{{ $t('Total cost') }}: <span class="underline decoration-double decoration-text-subtle underline-offset-2">{{ totalCostAll }} {{ $currencySymbol() }}</span></span>
            </div>
        </div>
    </div>

    <AddEditArtistResidenciesModal
        v-if="showAddEditArtistResidenciesModal"
        @close="closeAddEditArtistResidenciesModal"
        :project="project"
        :artist_residency="artistResidencyToEdit"
        :accommodations="localAccommodations"
        :artists="localArtists"
        :crm-artists="localCrmArtists"
        :crm-accommodations="localCrmAccommodations"
        :artist-contact-type-properties="localArtistContactTypeProperties"
        :additional-contact-types="localAdditionalContactTypes"
        :default-breakfast-deduction="defaultBreakfastDeduction"
        :default-do-not-save-artist="defaultDoNotSaveArtist"
        :default-daily-allowance="defaultDailyAllowance"
        :can-view-accommodations="canViewAccommodations"
        :contract-partners="contractPartners"
        :default-contract-partner-id="contractPartnerForNewResidency"
    />

    <!-- Vertragspartner*in aus dem CRM hinzufügen: legt eine eigene Tabelle an -->
    <CrmContactSearchModal
        v-if="showContractPartnerSearch"
        :contact-types="crmContactTypes"
        @close="showContractPartnerSearch = false"
        @contact-selected="addContractPartner"
    />

    <ConfirmDeleteModal
        v-if="contractPartnerToRemove"
        :title="$t('Remove contract partner')"
        :description="$t('The table of “{name}” is removed. Its residencies are kept and listed without contract partner.', {name: contractPartnerToRemove.display_name})"
        @close="contractPartnerToRemove = null"
        @closed="contractPartnerToRemove = null"
        @delete="removeContractPartner"
    />

    <ExportArtistResidenciesModal
        :project="project"
        v-if="openExportArtistResidenciesModal"
        @close="openExportArtistResidenciesModal = false"
    />

</template>

<script setup>

import TinyPageHeadline from "@/Components/Headlines/TinyPageHeadline.vue";
import AddButtonSmall from "@/Layouts/Components/General/Buttons/AddButtonSmall.vue";
import BaseMenu from "@/Components/Menu/BaseMenu.vue";
import {IconBuildingSkyscraper, IconEdit, IconFileExport, IconMoneybag, IconTrash} from "@tabler/icons-vue";
import {MenuItem} from "@headlessui/vue";
import AddEditArtistResidenciesModal
    from "@/Pages/Projects/Components/ArtistResidenciesComponents/AddEditArtistResidenciesModal.vue";
import {computed, ref, watch} from "vue";
import axios from "axios";
import {usePage} from "@inertiajs/vue3";
import SingleArtistResidency from "@/Pages/Projects/Components/ArtistResidenciesComponents/SingleArtistResidency.vue";
import VisualFeedback from "@/Components/Feedback/VisualFeedback.vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import ExportArtistResidenciesModal
    from "@/Pages/Projects/Components/ArtistResidenciesComponents/ExportArtistResidenciesModal.vue";
import BasePageTitle from "@/Artwork/Titles/BasePageTitle.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import CrmContactSearchModal from "@/Pages/DocumentRequests/Components/CrmContactSearchModal.vue";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import {
    groupResidenciesByContractPartner,
    residencyAllowanceTotal,
} from "@/Pages/Projects/Components/ArtistResidenciesComponents/residencyContractPartners.js";

const props = defineProps({
    loadedProjectInformation: {
        type: Object,
        required: true
    },
    project: {
        type: Object,
        required: true
    },
    inSidebar: {
        type: Boolean,
        required: false,
        default: false
    }
})

const showAddEditArtistResidenciesModal = ref(false);
const showSaveSuccess = ref(false);
const artistResidencyToEdit = ref(null);
const showDeleteConfirmation = ref(false);
const openExportArtistResidenciesModal = ref(false);

const isLoadingResidencies = ref(false);
const loadResidenciesError = ref('');
const localArtistResidencies = ref([]);
const localArtists = ref([]);
const localAccommodations = ref([]);
const localCrmArtists = ref([]);
const localCrmAccommodations = ref([]);
const localArtistContactTypeProperties = ref([]);
const localAdditionalContactTypes = ref([]);
const defaultBreakfastDeduction = ref(5.60);
const defaultDoNotSaveArtist = ref(false);
const defaultDailyAllowance = ref(0.00);
const canViewAccommodations = ref(false);

// Vertragspartner*innen (CRM-Kontakte): je eine Tabelle, je eine Seite im Per-Diem-Export
const contractPartners = ref([]);
const crmContactTypes = ref([]);
const showContractPartnerSearch = ref(false);
const contractPartnerToRemove = ref(null);
const contractPartnerForNewResidency = ref(null);

const residencyGroups = computed(() =>
    groupResidenciesByContractPartner(localArtistResidencies.value, contractPartners.value)
);

const addResidencyFor = (partner) => {
    contractPartnerForNewResidency.value = partner?.id ?? null;
    showAddEditArtistResidenciesModal.value = true;
};

async function addContractPartner(contact) {
    showContractPartnerSearch.value = false;
    await axios.post(
        route('artist-residencies.contract-partners.store', {project: props.project.id}),
        {crm_contact_id: contact.id}
    );
    await fetchArtistResidencies();
}

async function removeContractPartner() {
    const partner = contractPartnerToRemove.value;
    contractPartnerToRemove.value = null;
    if (!partner) {
        return;
    }
    await axios.delete(route('artist-residencies.contract-partners.destroy', {
        project: props.project.id,
        crmContact: partner.id,
    }));
    await fetchArtistResidencies();
}
const nameColumns = ref([
    { key: 'name', enabled: true },
    { key: 'first_name', enabled: false },
    { key: 'last_name', enabled: false },
]);

const nameColumnLabels = {
    name: 'Artist name',
    first_name: 'First name',
    last_name: 'Last name',
};

const enabledNameColumns = computed(() =>
    (nameColumns.value ?? []).filter(column => column.enabled)
);

watch(
    () => props.project?.id,
    () => {
        fetchArtistResidencies();
    },
    { immediate: true }
);

async function fetchArtistResidencies() {
    const projectId = props.project?.id;

    if (!projectId) {
        return;
    }

    isLoadingResidencies.value = true;
    loadResidenciesError.value = '';

    try {
        const { data } = await axios.get(
            route('projects.tabs.artist-residencies', { project: projectId })
        );
        localArtistResidencies.value = data?.artist_residencies ?? [];
        localArtists.value = data?.artists ?? [];
        localAccommodations.value = data?.accommodations ?? [];
        localCrmArtists.value = data?.crm_artists ?? [];
        localCrmAccommodations.value = data?.crm_accommodations ?? [];
        localArtistContactTypeProperties.value = data?.artist_contact_type_properties ?? [];
        localAdditionalContactTypes.value = data?.additional_contact_types ?? [];
        defaultBreakfastDeduction.value = data?.default_breakfast_deduction ?? 5.60;
        defaultDoNotSaveArtist.value = data?.default_do_not_save_artist ?? false;
        defaultDailyAllowance.value = data?.default_daily_allowance ?? 0.00;
        canViewAccommodations.value = data?.can_view_accommodations === true;
        contractPartners.value = data?.contract_partners ?? [];
        crmContactTypes.value = data?.crm_contact_types ?? [];
        if (Array.isArray(data?.name_columns) && data.name_columns.length > 0) {
            nameColumns.value = data.name_columns;
        }
    } catch (error) {
        console.error(error);
        loadResidenciesError.value = 'Unable to load artist residencies.';
    } finally {
        isLoadingResidencies.value = false;
    }
}

const closeAddEditArtistResidenciesModal = (boolean) => {
    showAddEditArtistResidenciesModal.value = false;

    artistResidencyToEdit.value = null;
    contractPartnerForNewResidency.value = null;
    if (boolean) {
        showSaveSuccess.value = true;
        setTimeout(() => {
            showSaveSuccess.value = false;
        }, 3000);
        fetchArtistResidencies();
    }
}

const editResidency = (artist_residency) => {
    artistResidencyToEdit.value = artist_residency;
    showAddEditArtistResidenciesModal.value = true;
}

const totalCostOfArtistResidencies = computed(() => {
    // foreach artist_residency in artist_residencies calculate cost_per_night * days
    let totalCost = 0;
    localArtistResidencies.value.forEach((artist_residency) => {
        totalCost += artist_residency.cost_per_night * artist_residency.days;
    });
    return totalCost.toFixed(2);
})

const totalAllowanceOfArtistResidencies = computed(() => {
    let totalAllowance = 0;
    localArtistResidencies.value.forEach((artist_residency) => {
        totalAllowance += residencyAllowanceTotal(artist_residency);
    });
    return totalAllowance.toFixed(2);
})

const totalCostAll = computed(() => {
    return (parseFloat(totalCostOfArtistResidencies.value) + parseFloat(totalAllowanceOfArtistResidencies.value)).toFixed(2);
})
</script>

<style scoped>

</style>
