<template>
    <Head :title="documentTitle" />
    <div class="pl-screen">
        <div class="pl-doc pl-sheet" v-bind="rootAttributes">
            <component :is="'style'">{{ pageStyles }}</component>

            <!-- thead/tfoot wiederholt der Browser beim Drucken auf jeder Seite -->
            <table class="pl-page" :style="indentStyle">
                <thead v-if="repeatHeaderFooter && hasHeaderContent">
                    <tr><td><PrintLayoutSection :layout="layout" :project="project" section="header" /></td></tr>
                </thead>
                <tfoot v-if="repeatHeaderFooter && hasFooterContent">
                    <tr><td><PrintLayoutSection :layout="layout" :project="project" section="footer" /></td></tr>
                </tfoot>
                <tbody>
                    <tr>
                        <td>
                            <div v-if="!repeatHeaderFooter && hasHeaderContent" :style="{marginBottom: 'var(--pl-gap)'}">
                                <PrintLayoutSection :layout="layout" :project="project" section="header" />
                            </div>

                            <PrintLayoutTitleBlock
                                v-if="resolvedAppearance.title_block !== 'none'"
                                :title="project.title ?? ''"
                                :eyebrow="layout.name"
                                :meta="titleMeta"
                                :key-visual-path="project.key_visual_path ?? null"
                                :logo-src="logoSrc"
                                :show-key-visual="resolvedAppearance.show_key_visual"
                                :show-logo="resolvedAppearance.show_logo"
                            />

                            <!-- Nur Zeilen mit Inhalt; leere Komponenten hinterlassen keine Lücke -->
                            <div class="pl-body">
                                <div
                                    v-for="row in bodyRows"
                                    :key="row"
                                    class="pl-row"
                                    :class="rowClass(row)"
                                    :style="bodyGridStyle"
                                >
                                    <template v-for="col in bodyColumns" :key="col">
                                        <div
                                            v-if="getVisibleComponent('body', row, col)"
                                            class="pl-block"
                                            :class="{'pl-block--bare': isBare(getVisibleComponent('body', row, col))}"
                                        >
                                            <component
                                                :is="rendererFor(getVisibleComponent('body', row, col).component.type)"
                                                :project="project"
                                                :component="getVisibleComponent('body', row, col).component"
                                                :eventsInProject="project.events"
                                                :eventTypes="project.event_types"
                                                :eventStatuses="project.event_statuses"
                                                :rooms="project.rooms"
                                            />
                                        </div>
                                        <div v-else aria-hidden="true" />
                                    </template>
                                </div>
                            </div>

                            <div v-if="!repeatHeaderFooter && hasFooterContent" :style="{marginTop: 'var(--pl-gap)'}">
                                <PrintLayoutSection :layout="layout" :project="project" section="footer" />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script setup>
import "../../../css/print-layout.css";
import {computed} from 'vue';
import {Head, usePage} from "@inertiajs/vue3";
import {useI18n} from "vue-i18n";
import {isPlacedComponentVisible, visibleBodyRows} from "@/Helper/printLayoutEmptiness.js";
import {appearanceRootAttributes, pageCss, PAGE_MARGINS_MM, resolveAppearance} from "@/Helper/printLayoutAppearance.js";
import {BARE_COMPONENT_TYPES, rendererFor} from "@/Pages/Projects/PrintComponents/printLayoutComponentMapping.js";
import PrintLayoutSection from "@/Pages/Projects/PrintComponents/PrintLayoutSection.vue";
import PrintLayoutTitleBlock from "@/Pages/Projects/PrintComponents/PrintLayoutTitleBlock.vue";

const props = defineProps({
    layout: {type: Object, required: true},
    components: {type: Object, required: true},
    project: {type: Object, required: true},
    // Vom Server normalisiert; fehlt es (alte Clients), gelten die Standardwerte
    appearance: {type: Object, default: null},
});

const {t} = useI18n();
const page = usePage();

const resolvedAppearance = computed(() => resolveAppearance(props.appearance ?? props.layout?.appearance));
const repeatHeaderFooter = computed(() => resolvedAppearance.value.repeat_header_footer);

const printDate = new Date().toLocaleDateString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric'});

const documentTitle = computed(() => [props.project.title, props.layout.name, printDate].filter(Boolean).join(' – '));

const titleMeta = computed(() => [page.props.businessName, t('Printed on {0}', [printDate])].filter(Boolean).join(' · '));

const logoSrc = computed(() => page.props.big_logo || null);

// Auf dem Bildschirm steht das Blatt mit Seitenrand wie gedruckt; im Druck übernimmt @page den Rand
const rootAttributes = computed(() => {
    const attributes = appearanceRootAttributes(resolvedAppearance.value);
    const margin = PAGE_MARGINS_MM[resolvedAppearance.value.page_margin];
    return {...attributes, style: {...attributes.style, padding: `${margin}mm`}};
});

const pageStyles = computed(() => pageCss(resolvedAppearance.value, {
    pageNumberTemplate: t('Page {0} of {1}'),
    footerNote: [props.project.title, t('Printed on {0}', [printDate])].filter(Boolean).join(' · '),
}));

// Einrückung vom linken Seitenrand (Layout-Einstellung, mm) zusätzlich zum Seitenrand
const indentStyle = computed(() => {
    const indent = Number(props.layout?.page_margin_left_mm) || 0;
    return indent > 0 ? {marginLeft: `${indent}mm`, width: `calc(100% - ${indent}mm)`} : {};
});

const bodyColumns = computed(() => Math.max(1, Number(props.layout?.columns_body) || 1));
const bodyGridStyle = computed(() => ({gridTemplateColumns: `repeat(${bodyColumns.value}, minmax(0, 1fr))`}));

const hasNotes = (section) => (props.layout?.notes?.[section] ?? []).some((note) => note && String(note).trim() !== '');

const hasVisibleComponents = (section) => (props.layout?.[section + '_components'] ?? [])
    .some((placed) => rendererFor(placed.component?.type) && isPlacedComponentVisible(placed, props.project));

const hasHeaderContent = computed(() => hasNotes('header') || hasVisibleComponents('header'));
const hasFooterContent = computed(() => hasNotes('footer') || hasVisibleComponents('footer'));

const getComponent = (section, row, col) => (props.layout[section + '_components'] ?? [])
    .find((placed) => placed.row === row && placed.position === col) || null;

// Platzierte Komponente nur, wenn sie einen Renderer und Inhalt hat
const getVisibleComponent = (section, row, col) => {
    const placed = getComponent(section, row, col);
    return placed && rendererFor(placed.component?.type) && isPlacedComponentVisible(placed, props.project) ? placed : null;
};

const isBare = (placed) => BARE_COMPONENT_TYPES.includes(placed?.component?.type);

// Überschriften und reine Trenner-Zeilen bekommen keinen Trennstrich davor
const rowClass = (row) => {
    const placedInRow = Array.from({length: bodyColumns.value}, (_, index) => getVisibleComponent('body', row, index + 1))
        .filter(Boolean);
    if (placedInRow.some((placed) => placed.component.type === 'Title')) {
        return 'pl-row--heading';
    }
    return placedInRow.length > 0 && placedInRow.every(isBare) ? 'pl-row--bare' : '';
};

const bodyRows = computed(() => visibleBodyRows(props.layout?.body_components, props.project));
</script>
