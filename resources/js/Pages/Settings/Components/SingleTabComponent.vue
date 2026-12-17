<script setup>
import draggable from "vuedraggable";
import DropNewComponent from "@/Pages/Settings/Components/DropNewComponent.vue";
import AddEditTabModal from "@/Pages/Settings/Components/AddEditTabModal.vue";
import SidebarConfigElement from "@/Pages/Settings/Components/Sidebar/SidebarConfigElement.vue";
import SingleComponent from "@/Pages/Settings/Components/SingleComponent.vue";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import SettingsRowAction from "@/Artwork/Settings/SettingsRowAction.vue";
import BaseChip from "@/Artwork/Chips/BaseChip.vue";
import { useTranslation } from "@/Composeables/Translation.js";
import { showAppToast } from "@/Helper/appToast.js";
import {
    firstError,
    namesExcept,
    tabComponentCount,
} from "@/Pages/Settings/ComponentManagement/componentSettingsList.js";

import { router } from "@inertiajs/vue3";
import { ref, computed } from "vue";
import {
    IconChevronDown,
    IconChevronUp,
    IconEye,
    IconUsers,
    IconBuildingCommunity,
    IconLock,
    IconPencil,
    IconWorld,
} from "@tabler/icons-vue";

const props = defineProps({
    tab: { type: Object, required: true },
    allTabs: { type: Array, required: true },
});

const dragging = ref(false);
const showAddEditModal = ref(false);
const tabClosed = ref(true);
const showDeleteTabModal = ref(false);
const deletingTab = ref(false);
const $t = useTranslation();

const lastComponentOrder = computed(() => (props.tab?.components?.length || 0) + 1);
// Hauptbereich, Ordner-Inhalte und Seitenleisten zusammen
const componentCount = computed(() => tabComponentCount(props.tab));

const visibleUsers = computed(() => props.tab?.visible_users ?? []);
const visibleDepartments = computed(() => props.tab?.visible_departments ?? []);

const isRestricted = computed(() => !props.tab?.visible_for_all);
const editingUsers = computed(() => props.tab?.editing_users ?? []);
const editingDepartments = computed(() => props.tab?.editing_departments ?? []);
const editorCount = computed(() => editingUsers.value.length + editingDepartments.value.length);
const editorNames = computed(() => [
    ...editingDepartments.value.map((d) => d.name),
    ...editingUsers.value.map((u) => userLabel(u)),
].join(", "));
const accessUserCount = computed(() => visibleUsers.value.length);
const accessDeptCount = computed(() => visibleDepartments.value.length);

const hasAccessList = computed(() => accessUserCount.value > 0 || accessDeptCount.value > 0);

// Schöne Namen (provider_name existiert nicht)
function userLabel(u) {
    const fn = (u?.first_name ?? "").trim();
    const ln = (u?.last_name ?? "").trim();
    const full = `${fn} ${ln}`.trim();
    return full || `#${u?.id ?? "?"}`;
}

function updateComponentOrder(components) {
    components.forEach((component, index) => {
        component.order = index + 1;
    });
    const minimalComponents = components.map((c) => ({ id: c.id, order: c.order }));
    router.post(
        route("tab.update.component.order", { projectTab: props.tab.id }),
        { components: minimalComponents },
        {
            preserveScroll: true,
            // Abgelehnt: die Liste zeigt wieder die Reihenfolge des Servers
            onError: () => {
                showAppToast("error", $t("The order could not be saved."));
                router.reload({ only: ["tabs"] });
            },
        }
    );
}

/**
 * Inhalte eines eingeschränkten Tabs behalten nach dem Löschen ihre Tab-Zuordnung und sind nur noch
 * für Admins sichtbar (ProjectTabController::destroy) – darauf weist die Bestätigung hin.
 */
const deleteTabDescription = computed(() => {
    const count = componentCount.value;
    const contents = count === 0
        ? $t("It contains no components.")
        : $t("It contains {count} components. They are removed from the tab and stay available in the component settings.", { count }, count);
    const question = `${$t("Are you sure you want to delete the tab {0}?", [props.tab?.name ?? ""])} ${contents}`;
    if (!isRestricted.value) {
        return question;
    }

    return `${question} ${$t("Comments, checklists and documents from this tab will then only be visible to admins.")}`;
});

/** Der Standard-Tab ist geschützt: der Server lehnt das Löschen ebenfalls ab. */
function removeTab() {
    if (props.tab.default) {
        return;
    }
    showDeleteTabModal.value = true;
}

function closeDeleteTab() {
    if (!deletingTab.value) {
        showDeleteTabModal.value = false;
    }
}

function confirmRemoveTab() {
    if (deletingTab.value) {
        return;
    }
    deletingTab.value = true;
    router.delete(route("tab.destroy", { projectTab: props.tab.id }), {
        preserveScroll: true,
        onSuccess: () => {
            showAppToast("success", $t("Tab deleted"));
        },
        onError: (errors) => {
            showAppToast("error", firstError(errors) || $t("The tab could not be deleted."));
        },
        onFinish: () => {
            deletingTab.value = false;
            showDeleteTabModal.value = false;
        },
    });
}

function editTab() {
    showAddEditModal.value = true;
}

function openTab() {
    tabClosed.value = false;
}

// --- Standard festlegen: es gibt immer genau einen Standard-Tab, abwählen geht nicht -----------
const settingDefault = ref(false);

function setDefaultTab() {
    if (settingDefault.value || props.tab.default) {
        return;
    }
    router.patch(route("tab.update.default", { projectTab: props.tab.id }), {}, {
        preserveScroll: true,
        onStart: () => {
            settingDefault.value = true;
        },
        onSuccess: () => {
            showAppToast("success", $t("“{name}” is now the default tab", { name: props.tab.name }));
        },
        onError: () => {
            showAppToast("error", $t("The default tab could not be changed."));
        },
        onFinish: () => {
            settingDefault.value = false;
        },
    });
}

const otherTabNames = computed(() => namesExcept(props.allTabs ?? [], props.tab.id));
</script>

<template>
    <div>
        <!-- Container -->
        <div
            class="rounded-2xl border border-border-subtle/80 bg-white/70 backdrop-blur px-4 py-5 shadow-sm transition"
            :class="dragging ? 'ring-2 ring-success-border/40' : ''"
        >
            <!-- Header -->
            <div class="relative">
                <div
                    class="flex items-start justify-between gap-4 pl-3 pb-3 border-b border-dashed border-border-subtle select-none"
                    :class="dragging ? 'cursor-grabbing' : 'cursor-grab'"
                >
                    <!-- Left -->
                    <button
                        type="button"
                        class="flex items-start gap-3 outline-none w-full"
                        @click="tabClosed = !tabClosed"
                        :aria-expanded="!tabClosed"
                    >
                        <!-- Chevron -->
                        <span
                            class="grid place-items-center size-8 rounded-2xl border bg-white/70 border-border-subtle/80 transition"
                            aria-hidden="true"
                        >
                            <IconChevronDown
                                v-if="tabClosed"
                                class="h-4 w-4 text-text-muted transition-transform duration-200"
                            />
                            <IconChevronUp
                                v-else
                                class="h-4 w-4 text-text-muted transition-transform duration-200"
                            />
                        </span>

                        <div class="flex flex-col items-start min-w-0 flex-1">
                            <!-- Title row -->
                            <div class="flex items-center gap-2 min-w-0 w-full">
                                <h3 class="font-lexend font-semibold text-[clamp(16px,2vw,18px)]/[21px] text-text text-text truncate" :title="tab.name">{{ tab.name }}</h3>

                                <!-- Standard-Tab -->
                                <BaseChip v-if="tab.default" variant="accent" class="shrink-0 px-2 py-0.5 text-[11px] leading-4">
                                    {{ $t("Default") }}
                                </BaseChip>

                                <!-- Components count -->
                                <span
                                    class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] leading-4 border-border-subtle bg-white/70 text-text-muted shrink-0"
                                >
                                    {{ $t("{count} components", { count: componentCount }, componentCount) }}
                                </span>
                            </div>

                            <!-- Subtitle row -->
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <!-- Visibility pill -->
                                <span
                                    v-if="tab.visible_for_all"
                                    class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] leading-4 border-border-subtle bg-white/70 text-text-muted"
                                >
                                    <IconWorld class="h-3.5 w-3.5" />
                                    {{ $t("Visible for all") }}
                                </span>

                                <span
                                    v-else
                                    class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] leading-4 border-warning-border bg-warning-surface/70 text-warning"
                                >
                                    <IconLock class="h-3.5 w-3.5" />
                                    {{ $t("Restricted") }}
                                </span>

                                <!-- Bearbeiten-Recht am Reiter -->
                                <span
                                    v-if="editorCount"
                                    class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] leading-4 border-accent-200 bg-accent-50 text-accent-700"
                                    :title="editorNames"
                                >
                                    <IconPencil class="h-3.5 w-3.5" />
                                    {{ $t("{count} may edit the whole tab", { count: editorCount }, editorCount) }}
                                </span>

                                <!-- Access summary -->
                                <span
                                    v-if="isRestricted"
                                    class="inline-flex items-center gap-2 text-[11px] text-text-subtle"
                                >
                                    <span class="inline-flex items-center gap-1">
                                        <IconUsers class="h-3.5 w-3.5" />
                                        {{ accessUserCount }}
                                    </span>
                                    <span class="opacity-50">•</span>
                                    <span class="inline-flex items-center gap-1">
                                        <IconBuildingCommunity class="h-3.5 w-3.5" />
                                        {{ accessDeptCount }}
                                    </span>
                                </span>

                                <!-- Warning if restricted but empty -->
                                <span
                                    v-if="isRestricted && !hasAccessList"
                                    class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] leading-4 border-danger-border bg-danger-surface/70 text-danger"
                                >
                                    <IconEye class="h-3.5 w-3.5" />
                                    {{ $t("No access configured") }}
                                </span>
                            </div>

                            <!-- Access chips (clean + limited) -->
                            <div v-if="isRestricted && hasAccessList" class="mt-2 flex flex-wrap gap-1.5">
                                <!-- Users -->
                                <span
                                    v-for="u in visibleUsers.slice(0, 6)"
                                    :key="'vu-' + u.id"
                                    class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] bg-white/70 border-border-subtle text-text-muted"
                                    :title="userLabel(u)"
                                >
                                    {{ userLabel(u) }}
                                </span>

                                <!-- Depts -->
                                <span
                                    v-for="d in visibleDepartments.slice(0, 6)"
                                    :key="'vd-' + d.id"
                                    class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] bg-white/70 border-border-subtle text-text-muted"
                                    :title="d.name"
                                >
                                    {{ d.name }}
                                </span>

                                <!-- Overflow -->
                                <span
                                    v-if="accessUserCount + accessDeptCount > 12"
                                    class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] bg-surface-sunken/80 border-border-subtle text-text-muted"
                                >
                                    +{{ (accessUserCount + accessDeptCount) - 12 }}
                                </span>
                            </div>

                            <!-- Helper text -->
                            <p class="mt-2 text-[11px] text-text-subtle">
                                {{ $t("Build and order components for this tab") }}
                            </p>
                        </div>
                    </button>

                    <!-- Aktionen -->
                    <div class="flex shrink-0 items-center gap-0.5">
                        <SettingsRowAction
                            v-if="!tab.default"
                            icon="IconStar"
                            :label="$t('Set as default tab')"
                            :subject="tab.name"
                            :disabled="settingDefault"
                            @click="setDefaultTab"
                        />
                        <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="tab.name" @click="editTab" />
                        <SettingsRowAction
                            icon="IconTrash"
                            :label="$t('Delete')"
                            :subject="tab.name"
                            danger
                            :disabled="Boolean(tab.default)"
                            :disabled-hint="$t('The default tab cannot be deleted. Set another tab as default first.')"
                            @click="removeTab"
                        />
                    </div>
                </div>
            </div>

            <!-- Open -->
            <div v-if="!tabClosed" class="mt-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <div class="my-2">
                            <h3 class="text-sm font-semibold text-text-muted tracking-wide">
                                {{ $t("Main area") }}
                            </h3>
                            <p class="mt-0.5 text-[11px] text-text-subtle">
                                {{ $t("These components are displayed one below the other in the tab") }}
                            </p>
                        </div>

                        <DropNewComponent
                            :is-sidebar="false"
                            :all-tabs="allTabs"
                            :tab="tab"
                            :order="1"
                            @tab-opened="openTab"
                        />

                        <div class="transition" :class="dragging ? 'ring-2 ring-success-border/30' : ''">
                            <draggable
                                ghost-class="opacity-50"
                                key="draggableKey"
                                item-key="id"
                                :list="tab.components"
                                @start="dragging = true"
                                @end="dragging = false"
                                @change="updateComponentOrder(tab.components)"
                            >
                                <template #item="{ element }">
                                    <div
                                        v-show="!element.temporary"
                                        :key="element.id"
                                        class="rounded-lg"
                                    >
                                        <SingleComponent :element="element" :tab="tab" :all-tabs="allTabs" />
                                        <DropNewComponent
                                            :is-sidebar="false"
                                            :all-tabs="allTabs"
                                            :tab="tab"
                                            :order="element.order + 1"
                                            @tab-opened="openTab"
                                        />
                                    </div>
                                </template>
                            </draggable>

                            <div
                                v-if="!tab.components || tab.components.length === 0"
                                class="text-[12px] text-text-subtle px-2 py-4 text-center"
                            >
                                {{ $t("Drop components here to build your tab layout") }}
                            </div>
                        </div>
                    </div>

                    <SidebarConfigElement :tab="tab" />
                </div>
            </div>

            <!-- Closed -->
            <div v-else class="mt-4">
                <DropNewComponent
                    :all-tabs="allTabs"
                    :is-sidebar="false"
                    :tab="tab"
                    :order="lastComponentOrder"
                    @tab-opened="openTab"
                />
            </div>
        </div>

        <!-- Modals -->
        <AddEditTabModal
            v-if="showAddEditModal"
            :tab-to-edit="tab"
            :other-names="otherTabNames"
            @close="showAddEditModal = false"
        />

        <ConfirmDeleteModal
            v-if="showDeleteTabModal"
            :title="$t('Delete tab')"
            :description="deleteTabDescription"
            :loading="deletingTab"
            @closed="closeDeleteTab"
            @delete="confirmRemoveTab"
        />
    </div>
</template>
