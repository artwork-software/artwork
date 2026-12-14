<script setup>
import AppLayout from "@/Layouts/AppLayout.vue";
import ProjectSettingsHeader from "@/Pages/Settings/Components/ProjectSettingsHeader.vue";
import draggable from "vuedraggable";
import SingleTabComponent from "@/Pages/Settings/Components/SingleTabComponent.vue";
import DragComponentElement from "@/Pages/Settings/Components/DragComponentElement.vue";
import AddEditTabModal from "@/Pages/Settings/Components/AddEditTabModal.vue";
import TabTemplatesModal from "@/Pages/Settings/Components/TabTemplatesModal.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import SettingsCard from "@/Artwork/Settings/SettingsCard.vue";
import SettingsListEmpty from "@/Artwork/Settings/SettingsListEmpty.vue";

import { computed, ref, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { useI18n } from "vue-i18n";
import { IconChevronDown } from "@tabler/icons-vue";
import SettingsGuideBanner from "@/Artwork/Guide/SettingsGuideBanner.vue";
import { showAppToast } from "@/Helper/appToast.js";
import { namesExcept, orderChanged } from "@/Pages/Settings/ComponentManagement/componentSettingsList.js";

// Props
const props = defineProps({
    tabs: { type: Array, required: true },
    components: { type: Object, required: true },
    componentsSpecial: { type: Array, required: true },
    componentUsages: { type: Object, required: false, default: () => ({}) },
    // Tab-Vorlagen (Katalog im Backend); Ergebnis sind ganz normale Tabs/Komponenten
    tabTemplates: { type: Array, required: false, default: () => [] },
});

// i18n
const { t } = useI18n();

// Lokale States
const searchComponent = ref("");
const showAddEditModal = ref(false);
const showTemplatesModal = ref(false);
const dragging = ref(false);

// Lokale Kopie der Tabs (Vermeidung von Prop-Mutation)
const tabsLocal = ref([...props.tabs]);
watch(
    () => props.tabs,
    (val) => {
        tabsLocal.value = [...val];
    }
);

// Debouncing für Search (300ms Verzögerung) - vereinheitlicht für beide Filter
const debouncedSearch = ref("");
let debounceTimeout = null;
watch(searchComponent, (newVal) => {
    if (debounceTimeout) clearTimeout(debounceTimeout);
    debounceTimeout = setTimeout(() => {
        debouncedSearch.value = newVal;
    }, 300);
});

// Eingeklappte Kategorien in der Palette (bei aktiver Suche werden alle Gruppen angezeigt)
const closedGroups = ref(new Set());
function toggleGroup(key) {
    const next = new Set(closedGroups.value);
    next.has(key) ? next.delete(key) : next.add(key);
    closedGroups.value = next;
}
function isGroupClosed(key) {
    return !debouncedSearch.value.trim() && closedGroups.value.has(key);
}

// Gefilterte normale Komponenten (in Gruppen nach Key) - optimiert mit debouncedSearch
const filteredComponents = computed(() => {
    const search = debouncedSearch.value.toLowerCase().trim();

    // Early return wenn keine Suche - Original-Struktur direkt zurückgeben
    if (!search) {
        const result = {};
        for (const key in props.components) {
            result[key] = {
                name: key,
                components: props.components[key],
                closed: false
            };
        }
        return result;
    }

    // Filter mit Suche - optimiert ohne reduce
    const result = {};
    for (const key in props.components) {
        const components = props.components[key];
        const filtered = [];

        for (let i = 0; i < components.length; i++) {
            if (String(components[i].name).toLowerCase().includes(search)) {
                filtered.push(components[i]);
            }
        }

        // Nur nicht-leere Gruppen hinzufügen
        if (filtered.length > 0) {
            result[key] = {
                name: key,
                components: filtered,
                closed: false
            };
        }
    }
    return result;
});

// Vorab-berechnete Translations für Special Components (Performance-Optimierung)
const specialComponentsWithTranslations = computed(() => {
    return props.componentsSpecial.map(component => ({
        ...component,
        translatedName: t(component.name).toLowerCase()
    }));
});

// Gefilterte Special Components (optimiert mit gecachten Translations)
const filteredSpecialComponents = computed(() => {
    const search = debouncedSearch.value.toLowerCase().trim();

    // Early return wenn keine Suche
    if (!search) return props.componentsSpecial;

    const filtered = [];
    const components = specialComponentsWithTranslations.value;

    for (let i = 0; i < components.length; i++) {
        if (components[i].translatedName.includes(search)) {
            filtered.push(props.componentsSpecial[i]);
        }
    }

    return filtered;
});

// Anleitungs-Banner: Workflow-Schritte
const guideSteps = [
    {
        title: "Create components",
        text: "Building blocks are created in the “Component settings” tab — every component in the palette comes from there.",
        actionLabel: "Go to component settings",
        href: route("component.index"),
    },
    {
        title: "Build tabs",
        text: "Create tabs here and drag components from the palette into the tab content.",
    },
    {
        title: "Arrange the layout",
        text: "Adjust the order, group components into folders and fill the sidebar.",
    },
    {
        title: "Set the default tab",
        text: "Choose which tab opens first. The result is the project detail page.",
    },
];

// Namen aller Tabs für die Dublettenprüfung beim Anlegen
const tabNames = computed(() => namesExcept(tabsLocal.value));

// Reihenfolge der Tabs: bei Ablehnung zurück auf den Stand des Servers
const reordering = ref(false);

function restoreServerOrder() {
    tabsLocal.value = [...props.tabs];
}

function persistTabOrder() {
    if (!orderChanged(props.tabs, tabsLocal.value)) {
        return;
    }

    router.post(
        route("tab.reorder"),
        { components: tabsLocal.value.map((tab, index) => ({ id: tab.id, order: index + 1 })) },
        {
            preserveScroll: true,
            onStart: () => {
                reordering.value = true;
            },
            onError: () => {
                restoreServerOrder();
                showAppToast("error", t("The order could not be saved."));
            },
            onFinish: (visit) => {
                reordering.value = false;
                if (!visit.completed) {
                    restoreServerOrder();
                }
            },
        }
    );
}
</script>

<template>
    <ProjectSettingsHeader
        :title="t('Tab Settings')"
        :description="t('Build the tabs of the project page from components and decide which tab opens first.')"
    >
        <template #actions>
            <BaseUIButton
                v-if="tabTemplates.length"
                variant="secondary"
                icon="IconTemplate"
                label="Create tab from template"
                @click="showTemplatesModal = true"
            />
            <BaseUIButton
                variant="primary"
                icon="IconCirclePlus"
                label="Create tab"
                @click="showAddEditModal = true"
            />
        </template>
        <SettingsGuideBanner
            class="mb-6"
            storage-key="settings-guide.project.tabs"
            title="How does this area work?"
            :steps="guideSteps"
            :paragraphs="[
                'The builder chain: create building blocks in the component settings, build the project detail page in the tab settings, arrange the blocks for the PDF in the print layout, and turn them into columns of the project list in the overview builder. All four use the same component pool with different filters — that is why you do not see every component everywhere.',
            ]"
        />
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            <!-- Tabs -->
            <SettingsCard
                class="col-span-1 self-start"
                :title="t('Tabs')"
                :description="t('The order here is the order of the tabs in the project. The default tab opens first.')"
                :count="tabsLocal.length"
            >
                <draggable
                    v-if="tabsLocal.length > 0"
                    v-model="tabsLocal"
                    ghost-class="opacity-50"
                    item-key="id"
                    :disabled="reordering"
                    @start="dragging = true"
                    @end="dragging = false; persistTabOrder()"
                >
                    <template #item="{ element }">
                        <div class="mb-2">
                            <div :class="dragging ? 'cursor-grabbing' : 'cursor-grab'">
                                <SingleTabComponent :all-tabs="tabsLocal" :tab="element" />
                            </div>
                        </div>
                    </template>
                </draggable>
                <SettingsListEmpty
                    v-else
                    :text="t('No tabs yet.')"
                    action-label="Create tab"
                    @action="showAddEditModal = true"
                />
            </SettingsCard>

            <!-- Palette der Komponenten -->
            <SettingsCard
                class="col-span-1 sticky top-4 max-h-[calc(100vh-12rem)] overflow-y-auto"
                :title="t('Component palette')"
                :description="t('Drag a component into a tab or use the plus button.')"
            >
                <div class="space-y-3">
                    <!-- Suche bleibt beim Scrollen der Palette sichtbar -->
                    <div class="sticky top-0 z-10 -mx-5 border-b border-border-subtle bg-surface px-5 pt-2 pb-3">
                        <div class="w-full max-w-md">
                            <BaseInput
                                id="search"
                                v-model="searchComponent"
                                type="text"
                                name="search"
                                label="Search components"
                                :show-label="false"
                                :placeholder="t('Search components')"
                                is-small
                            />
                        </div>
                    </div>

                    <SettingsGuideBanner
                        variant="inline"
                        storage-key="settings-guide.project.tabs.palette"
                        title="How to read the component palette"
                        :paragraphs="[
                            '“Used: N” means the component is placed in N tabs — in every one of them it shows the same data record per project.',
                            '“Requires configuration” means that when you drop the component you choose which tabs it collects its content from (documents, comments, checklists).',
                            'The plus button on a component is the alternative to drag & drop.',
                        ]"
                    />

                    <div v-for="componentsArray in filteredComponents" :key="componentsArray.name">
                        <div>
                            <button
                                type="button"
                                class="flex items-center gap-x-2 cursor-pointer w-full text-left"
                                @click="toggleGroup(componentsArray.name)"
                            >
                                <h2 class="text-md font-bold mb-2">
                                    {{ t(componentsArray.name) }}
                                    <span class="text-text-subtle font-normal">({{ componentsArray.components.length }})</span>
                                </h2>
                                <IconChevronDown
                                    class="size-4 text-text-subtle mb-2 transition-transform"
                                    :class="{ '-rotate-90': isGroupClosed(componentsArray.name) }"
                                />
                            </button>
                            <div v-if="!isGroupClosed(componentsArray.name)" class="grid grid-cols-1 2xl:grid-cols-2 gap-2">
                                <DragComponentElement
                                    v-for="component in componentsArray.components"
                                    :key="component.id"
                                    :component="component"
                                    :all-tabs="tabsLocal"
                                    :usages="componentUsages[component.id] ?? []"
                                />
                            </div>
                        </div>
                    </div>

                    <div>
                        <button
                            type="button"
                            class="flex items-center gap-x-2 cursor-pointer w-full text-left"
                            @click="toggleGroup('__special')"
                        >
                            <h2 class="text-md font-bold mb-2">
                                {{ t('Special components') }}
                                <span class="text-text-subtle font-normal">({{ filteredSpecialComponents.length }})</span>
                            </h2>
                            <IconChevronDown
                                class="size-4 text-text-subtle mb-2 transition-transform"
                                :class="{ '-rotate-90': isGroupClosed('__special') }"
                            />
                        </button>
                        <div v-if="!isGroupClosed('__special')" class="grid grid-cols-1 2xl:grid-cols-2 gap-2">
                            <DragComponentElement
                                v-for="component in filteredSpecialComponents"
                                :key="component.id || component.name"
                                :component="component"
                                :all-tabs="tabsLocal"
                                :usages="componentUsages[component.id] ?? []"
                            />
                        </div>
                    </div>
                </div>
            </SettingsCard>
        </div>
        <AddEditTabModal v-if="showAddEditModal" :other-names="tabNames" @close="showAddEditModal = false" />
        <TabTemplatesModal
            v-if="showTemplatesModal"
            :templates="tabTemplates"
            @close="showTemplatesModal = false"
        />
    </ProjectSettingsHeader>
</template>
