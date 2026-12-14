<template>
    <div class="rounded-lg border border-border-subtle bg-surface select-none">
        <div class="flex items-start justify-between gap-4 bg-surface-sunken px-4 py-4" :class="!layoutClosed ? 'rounded-t-lg border-b border-border-subtle' : 'rounded-lg'">
            <button type="button" class="flex min-w-0 flex-1 items-start gap-3 text-left" :aria-expanded="!layoutClosed" @click="layoutClosed = !layoutClosed">
                <component :is="IconChevronDown" :class="layoutClosed ? '-rotate-90' : ''" class="mt-0.5 size-5 shrink-0 text-text-muted transition-transform duration-200 ease-in-out" />
                <span class="min-w-0">
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="font-lexend text-[clamp(15px,1.6vw,17px)]/[21px] font-semibold text-text">{{ layout.name }}</span>
                        <span
                            class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold"
                            :class="layout.is_active ? 'border-success-border bg-success-surface text-success' : 'border-border-subtle bg-surface text-text-muted'"
                        >
                            {{ layout.is_active ? $t('Active') : $t('Inactive') }}
                        </span>
                    </span>
                    <span v-if="layout.description" class="mt-0.5 block text-[13px] text-text-muted">{{ layout.description }}</span>
                    <span class="mt-2 flex flex-wrap gap-1.5 text-[11px] text-text-muted">
                        <span class="rounded-md border border-border-subtle bg-surface px-1.5 py-0.5 tabular-nums">{{ $t('Header') }}: {{ layout.columns_header }}</span>
                        <span class="rounded-md border border-border-subtle bg-surface px-1.5 py-0.5 tabular-nums">{{ $t('Body') }}: {{ layout.columns_body }}</span>
                        <span class="rounded-md border border-border-subtle bg-surface px-1.5 py-0.5 tabular-nums">{{ $t('Footer') }}: {{ layout.columns_footer }}</span>
                        <span v-if="layout.page_margin_left_mm > 0" class="rounded-md border border-border-subtle bg-surface px-1.5 py-0.5 tabular-nums">{{ $t('Indent') }}: {{ layout.page_margin_left_mm }} mm</span>
                        <span class="rounded-md border border-border-subtle bg-surface px-1.5 py-0.5 tabular-nums">{{ $t('{0} components', [placedCount]) }}</span>
                        <span class="inline-flex items-center gap-1 rounded-md border border-border-subtle bg-surface px-1.5 py-0.5">
                            <span class="size-2.5 rounded-full" :style="{backgroundColor: appearance.accent_color}" aria-hidden="true" />
                            {{ $t('Appearance') }}: {{ appearancePreset ? $t(APPEARANCE_PRESETS[appearancePreset].label) : $t('Custom settings') }}
                        </span>
                    </span>
                </span>
            </button>
            <BaseMenu has-no-offset>
                <BaseMenuItem title="Edit" icon="IconEdit" white-menu-background  @click="showCreateOrUpdateModal = true"/>
                <BaseMenuItem title="Appearance" icon="IconPalette" white-menu-background @click="showAppearanceModal = true"/>
                <BaseMenuItem title="Delete" :icon="IconTrash" @click="showDeleteModal = true"/>
            </BaseMenu>
        </div>
        <div v-if="!layoutClosed" class="space-y-3 p-2 sm:space-y-4 sm:p-4">
            <!-- Kopfbereich -->
            <section class="rounded-lg border border-border-hairline bg-surface-sunken/50 p-2 sm:p-3">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <div>
                        <h4 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Header') }}</h4>
                        <p class="text-[11px] text-text-muted">{{ $t('Appears at the top of the document.') }}</p>
                    </div>
                    <button type="button" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-[12px] font-semibold text-text-muted transition hover:bg-surface hover:text-accent-600" :aria-pressed="!!layout.open_header_notes" @click="layout.open_header_notes = !layout.open_header_notes">
                        <component :is="IconNote" class="size-4" stroke-width="1.5" />
                        {{ layout.open_header_notes ? $t('Close notes') : $t('Notes') }}
                    </button>
                </div>
                <div class="grid gap-3" :class="'grid-cols-' + layout['columns_header']">
                    <div v-for="index in layout['columns_header']" v-if="layout.open_header_notes">
                        <TextareaComponent
                            :id="'headerNote' + index"
                            v-model="layout.notes.header[index - 1]"
                            :label="$t('Header') + ' ' + index"
                            @focusout="saveNotes('header')"
                        />
                    </div>
                    <template v-else v-for="index in layout['columns_header']">
                        <p v-if="layout.notes?.header?.[index - 1]" class="text-xs/[18px] text-text-subtle whitespace-pre-line">{{ layout.notes.header[index - 1] }}</p>
                        <span v-else />
                    </template>
                    <template v-for="col in layout['columns_header']" :key="col">
                        <div v-if="getComponent(layout, 'header', 1, col)" :key="getComponent(layout, 'header', 1, col).id">
                            <SingleComponentInPrintLayout :component="getComponent(layout, 'header', 1, col)" :layout="layout" />
                        </div>
                        <div v-else>
                            <EmptyProjectPrintComponentDropElement has-no-offset :row="1" :col="col" type="header" :column-size="layout['columns_header']" :project-print-layout="layout" :components="components" />
                        </div>
                    </template>
                </div>
            </section>

            <!-- Hauptteil -->
            <section class="rounded-lg border border-border-hairline p-2 sm:p-3">
                <div class="mb-2">
                    <h4 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Body') }}</h4>
                    <p class="text-[11px] text-text-muted">{{ $t('Row by row from top to bottom. Use the line between two rows to insert something there, the arrows change the order. Empty components are left out of the PDF.') }}</p>
                </div>
                <div class="grid">
                    <template v-for="row in bodyRows" :key="'row-' + row">
                        <!-- Einfügestelle vor jeder Zeile: neue Zeile hier, der Rest rutscht nach unten -->
                        <PrintLayoutInsertRow :layout="layout" :components="components" :row="row" />
                        <div class="grid grid-cols-1 gap-3" :class="'grid-cols-' + layout['columns_body']">
                            <template v-for="col in layout['columns_body']" :key="col">
                                <div v-if="getComponent(layout, 'body', row, col)" :key="getComponent(layout, 'body', row, col).id">
                                    <SingleComponentInPrintLayout :component="getComponent(layout, 'body', row, col)" :layout="layout" :row-count="bodyRows" />
                                </div>
                                <div v-else>
                                    <EmptyProjectPrintComponentDropElement :row="row" :col="col" type="body" :column-size="layout['columns_body']" :project-print-layout="layout" :components="components" has-no-offset />
                                </div>
                            </template>
                        </div>
                    </template>
                    <!-- Freie Zeile am Ende -->
                    <div class="grid grid-cols-1 gap-3" :class="['grid-cols-' + layout['columns_body'], bodyRows > 0 ? 'mt-5' : '']">
                        <div v-for="col in layout['columns_body']" :key="'new-' + col">
                            <EmptyProjectPrintComponentDropElement :row="bodyRows + 1" :col="col" type="body" :column-size="layout['columns_body']" :project-print-layout="layout" :components="components" has-no-offset />
                        </div>
                    </div>
                </div>
            </section>

            <!-- Fußbereich -->
            <section class="rounded-lg border border-border-hairline bg-surface-sunken/50 p-2 sm:p-3">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <div>
                        <h4 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Footer') }}</h4>
                        <p class="text-[11px] text-text-muted">{{ $t('Appears at the end of the document.') }}</p>
                    </div>
                    <button type="button" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-[12px] font-semibold text-text-muted transition hover:bg-surface hover:text-accent-600" :aria-pressed="!!layout.open_footer_notes" @click="layout.open_footer_notes = !layout.open_footer_notes">
                        <component :is="IconNote" class="size-4" stroke-width="1.5" />
                        {{ layout.open_footer_notes ? $t('Close notes') : $t('Notes') }}
                    </button>
                </div>
                <div class="grid gap-3" :class="'grid-cols-' + layout['columns_footer']">
                    <div v-for="index in layout['columns_footer']" v-if="layout.open_footer_notes">
                        <TextareaComponent
                            :id="'footerNote' + index"
                            v-model="layout.notes.footer[index - 1]"
                            :label="$t('Footer') + ' ' + index"
                            @focusout="saveNotes('footer')"
                        />
                    </div>
                    <template v-else v-for="index in layout['columns_footer']">
                        <p v-if="layout.notes?.footer?.[index - 1]" class="text-xs/[18px] text-text-subtle whitespace-pre-line">{{ layout.notes.footer[index - 1] }}</p>
                        <span v-else />
                    </template>
                    <template v-for="col in layout['columns_footer']" :key="col">
                        <div v-if="getComponent(layout, 'footer', 1, col)" :key="getComponent(layout, 'footer', 1, col).id">
                            <SingleComponentInPrintLayout :component="getComponent(layout, 'footer', 1, col)" :layout="layout" />
                        </div>
                        <div v-else>
                            <EmptyProjectPrintComponentDropElement
                                :row="1"
                                :col="col"
                                type="footer"
                                :column-size="layout['columns_footer']"
                                :project-print-layout="layout"
                                :components="components"
                                has-no-offset
                            />
                        </div>
                    </template>
                </div>
            </section>
        </div>
    </div>

    <PrintLayoutAppearanceModal
        v-if="showAppearanceModal"
        :layout="layout"
        @close="showAppearanceModal = false"
    />

    <CreateOrUpdateProjectPrintLayoutModal
        :project-print-layout="layout"
        v-if="showCreateOrUpdateModal"
        @close="showCreateOrUpdateModal = false"
    />

    <ConfirmDeleteModal
        :title="$t('Delete print layout')"
        :description="$t('Are you sure you want to delete the selected print layout?')"
        v-if="showDeleteModal"
        @close="showDeleteModal = false"
        @delete="deleteLayout"
    />
</template>

<script setup>

import BaseMenu from "@/Components/Menu/BaseMenu.vue";
import BaseMenuItem from "@/Components/Menu/BaseMenuItem.vue";
import EmptyProjectPrintComponentDropElement from "@/Pages/Settings/ProjectPrintLayout/Components/EmptyProjectPrintComponentDropElement.vue";
import SingleComponentInPrintLayout
    from "@/Pages/Settings/ProjectPrintLayout/Components/SingleComponentInPrintLayout.vue";
import CreateOrUpdateProjectPrintLayoutModal
    from "@/Pages/Settings/ProjectPrintLayout/Components/CreateOrUpdateProjectPrintLayoutModal.vue";
import {computed, ref, watch} from "vue";
import PrintLayoutInsertRow from "@/Pages/Settings/ProjectPrintLayout/Components/PrintLayoutInsertRow.vue";
import {bodyRowCount} from "@/Helper/printLayoutPlacement.js";
import PrintLayoutAppearanceModal from "@/Pages/Settings/ProjectPrintLayout/Components/PrintLayoutAppearanceModal.vue";
import {APPEARANCE_PRESETS, matchingPreset, resolveAppearance} from "@/Helper/printLayoutAppearance.js";
import TextareaComponent from "@/Components/Inputs/TextareaComponent.vue";
import {router} from "@inertiajs/vue3";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import {IconChevronDown, IconNote, IconTrash} from "@tabler/icons-vue";

const props = defineProps({
    layout: {
        type: Object,
        required: true
    },
    components: {
        type: Object,
        required: true
    }
})

const showCreateOrUpdateModal = ref(false);
const showAppearanceModal = ref(false);
const appearance = computed(() => resolveAppearance(props.layout.appearance));
const appearancePreset = computed(() => matchingPreset(props.layout.appearance));
const placedCount = computed(() => (props.layout.components ?? [
    ...(props.layout.header_components ?? []),
    ...(props.layout.body_components ?? []),
    ...(props.layout.footer_components ?? []),
]).length);
const showDeleteModal = ref(false);
// Auf- und Zugeklappt bleibt pro Layout gespeichert, damit bei mehreren Layouts nur das offene stört
const collapsedStorageKey = `print-layout.collapsed.${props.layout.id}`;
const layoutClosed = ref(readCollapsed());
watch(layoutClosed, (closed) => {
    try {
        window.localStorage.setItem(collapsedStorageKey, closed ? '1' : '0');
    } catch (e) {
        // Speicher nicht verfügbar: Zustand gilt nur bis zum Neuladen
    }
});

function readCollapsed() {
    try {
        return window.localStorage.getItem(collapsedStorageKey) === '1';
    } catch (e) {
        return false;
    }
}
const getComponent = (layout, section, row, col) => {
    return layout[section + '_components'].find(comp => comp.row === row && comp.position === col) || null;
};

// Zeilen sind serverseitig lückenlos ab 1 nummeriert
const bodyRows = computed(() => bodyRowCount(props.layout));

const saveNotes = (type) => {
    router.patch(route('project-print-layout.update.header.note', props.layout.id), {
        header_note: props.layout.notes.header,
        footer_note: props.layout.notes.footer,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            if (type === 'header') {
                props.layout.open_header_notes = true;
            } else {
                props.layout.open_footer_notes = true;
            }
        }
    });
}

const deleteLayout = () => {
    router.delete(route('project-print-layout.destroy', props.layout.id), {
        preserveScroll: true,
    });
}
</script>

<style scoped>

</style>
