<template>
    <ProjectSettingsHeader :title="$t('Print Layout Settings')" :description="$t('Here you can manage the print layouts for your projects. You can add, edit and delete print layouts.')">
        <template #actions>
            <BaseUIButton variant="primary" hide-icon @click="showCreateOrUpdateModal = true">
                <component :is="IconCirclePlus" stroke-width="1" class="size-5" />
                {{ $t('Create print layout') }}
            </BaseUIButton>
        </template>
        <SettingsGuideBanner
            class="mb-6"
            storage-key="settings-guide.project.print-layout"
            title="How does this area work?"
            :paragraphs="[
                'Print layouts define how a project is put together as a PDF. All active layouts are offered for selection on the project detail page when generating a PDF.',
                'The builder chain: create building blocks in the component settings, build the project detail page in the tab settings, arrange the blocks for the PDF in the print layout, and turn them into columns of the project list in the overview builder. All four use the same component pool with different filters — that is why you do not see every component everywhere.',
            ]"
        />
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-10">
                <!-- Tab components -->
                <div class="w-full col-span-1">


                    <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-3 sm:p-5">
                        <SettingsGuideBanner
                            class="mb-4"
                            variant="inline"
                            storage-key="settings-guide.project.print-layout.editor"
                            title="Good to know when building layouts"
                            :paragraphs="[
                                'The number of columns in header, body and footer is fixed once the layout has been created.',
                                'The palette deliberately shows only printable components — that is why some building blocks from the tab settings are missing here.',
                                'Components without content are left out of the PDF, so no empty gaps appear. The indent from the left page edge is set per layout under “Edit”.',
                            ]"
                        />
                        <div v-if="layouts.length > 0">
                            <div v-for="layout in layouts" class="mb-4">
                                <SingleProjectPrintLayout :layout="layout" :components="allComponents" />
                            </div>
                        </div>
                        <div v-else>
                            <BaseAlertComponent message="No print layouts found. Create a new print layout to get started." type="info" use-translation />
                        </div>
                    </div>
                </div>

                <!-- Components List: bleibt beim Scrollen durch lange Layouts sichtbar -->
                <div class="col-span-1 self-start rounded-lg bg-surface border border-border-subtle shadow-raised p-5 xl:sticky xl:top-4 xl:max-h-[calc(100vh-2rem)] xl:overflow-y-auto">
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 class="font-lexend text-[15px] font-semibold text-text">{{ $t('Components') }}</h2>
                            <p class="text-[12px] text-text-muted">{{ $t('Drag a component into a layout, or click a free cell or the line between two rows to search for one.') }}</p>
                        </div>
                        <div class="w-44 md:w-56 lg:w-72">
                            <BaseInput id="search" type="text" name="search" v-model="searchComponent" :label="$t('Search')" />
                        </div>
                    </div>
                    <template v-for="componentsArray in filteredComponents" :key="componentsArray.name">
                        <div v-if="componentsArray.components.length > 0" class="mb-4">
                            <h3 class="mb-2 font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t(componentsArray.name) }}</h3>
                            <div class="grid grid-cols-1 2xl:grid-cols-3 gap-2">
                                <DragComponentElement v-for="component in componentsArray.components" :key="component.id" :component="component" />
                            </div>
                        </div>
                    </template>
                    <div v-if="filteredSpecialComponents.length > 0">
                        <h3 class="mb-1 font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Special components') }}</h3>
                        <p class="mb-2 text-[11px] text-text-muted">{{ $t('Only in the body and only with a single body column.') }}</p>
                        <div class="grid grid-cols-1 2xl:grid-cols-3 gap-2">
                            <DragComponentElement v-for="component in filteredSpecialComponents" :key="component.id" :component="component" />
                        </div>
                    </div>
                    <p v-if="!hasSearchResults" class="text-[13px] text-text-muted">{{ $t('No components match your search.') }}</p>
                </div>
            </div>
        <CreateOrUpdateProjectPrintLayoutModal
            v-if="showCreateOrUpdateModal"
            @close="showCreateOrUpdateModal = false"
        />
    </ProjectSettingsHeader>
</template>

<script setup>
import AppLayout from "@/Layouts/AppLayout.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import ProjectSettingsHeader from "@/Pages/Settings/Components/ProjectSettingsHeader.vue";
import DragComponentElement from "@/Pages/Settings/Components/DragComponentElement.vue";
import {IconCirclePlus} from "@tabler/icons-vue";
import PlusButton from "@/Layouts/Components/General/Buttons/PlusButton.vue";
import {computed, ref} from "vue";
import {useI18n} from "vue-i18n";
import CreateOrUpdateProjectPrintLayoutModal from "@/Pages/Settings/ProjectPrintLayout/Components/CreateOrUpdateProjectPrintLayoutModal.vue";
import SingleProjectPrintLayout from "@/Pages/Settings/ProjectPrintLayout/Components/SingleProjectPrintLayout.vue";
import AlertComponent from "@/Components/Alerts/AlertComponent.vue";
import BaseAlertComponent from "@/Components/Alerts/BaseAlertComponent.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import SettingsGuideBanner from "@/Artwork/Guide/SettingsGuideBanner.vue";

const props = defineProps({
    layouts: {
        type: Object,
        required: true,
        default: [],
    },
    components: {
        type: Object,
        required: true,
        default: [],
    },
    componentsSpecial: {
        type: Object,
        required: true,
        default: [],
    },
    allComponents: {
        type: Object,
        required: true,
        default: [],
    }
})

const { t } = useI18n();

const searchComponent = ref('');
const showCreateOrUpdateModal = ref(false);


const filteredComponents = computed(() => {
    return Object.keys(props.components).reduce((acc, key) => {
        const filtered = props.components[key].filter(component => {
            return component.name.toLowerCase().includes(searchComponent.value.toLowerCase());
        });

        if (filtered.length > 0) {
            acc[key] = {
                name: key,
                components: filtered,
                closed: false
            };
        } else {
            acc[key] = {
                name: key,
                components: filtered,
                closed: true
            };
        }

        return acc;
    }, {});
});

const hasSearchResults = computed(() => filteredSpecialComponents.value.length > 0
    || Object.values(filteredComponents.value).some(group => group.components.length > 0));

const filteredSpecialComponents = computed(() => {
    // Spezial-Komponenten werden mit übersetztem Namen angezeigt → auch übersetzt durchsuchen
    const search = searchComponent.value.toLowerCase().trim();
    if (!search) return props.componentsSpecial;

    return props.componentsSpecial.filter(component => {
        return t(component.name).toLowerCase().includes(search)
            || component.name.toLowerCase().includes(search);
    });
})


</script>

<style scoped>

</style>
