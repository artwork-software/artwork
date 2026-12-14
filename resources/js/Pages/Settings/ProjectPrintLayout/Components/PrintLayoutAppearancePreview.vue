<template>
    <!-- Verkleinertes A4-Blatt mit Beispielinhalt im echten Druck-Stylesheet -->
    <div ref="frameRef" class="relative w-full overflow-hidden rounded-md border border-border bg-white shadow-raised" :style="{height: frameHeight + 'px'}">
        <div class="absolute left-0 top-0 origin-top-left" :style="{width: SHEET_WIDTH_PX + 'px', transform: `scale(${scale})`}">
            <div class="pl-doc" v-bind="rootAttributes">
                <div v-if="indentMm > 0" class="absolute inset-y-0 left-0 border-r border-dashed border-accent-300 bg-accent-50/60" :style="{width: `calc(${marginMm}mm + ${indentMm}mm)`}" />
                <div class="relative" :style="{marginLeft: indentMm + 'mm'}">
                    <div class="pl-header" style="margin-bottom: var(--pl-gap)">
                        <div class="pl-section-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr))">
                            <div class="pl-project-title"><span class="pl-title-text">{{ $t('Sample production') }}</span></div>
                            <div class="pl-field">
                                <div class="pl-label">{{ $t('Status') }}</div>
                                <span class="pl-chip"><span class="pl-chip__dot" style="background: #22a06b"></span>{{ $t('Confirmed') }}</span>
                            </div>
                        </div>
                    </div>

                    <section v-if="appearance.title_block !== 'none'" class="pl-title-block">
                        <div v-if="appearance.show_key_visual" class="pl-title-block__visual" :style="{background: `linear-gradient(135deg, ${appearance.accent_color}, #f59e0b)`}" />
                        <div class="pl-title-block__text">
                            <div class="pl-title-block__eyebrow">{{ layoutName || $t('Print layout') }}</div>
                            <h1 class="pl-title-block__name">{{ $t('Sample production') }}</h1>
                            <div class="pl-title-block__meta">{{ $t('Printed on {0}', ['08.12.2026']) }}</div>
                        </div>
                        <div v-if="appearance.show_logo" class="pl-title-block__logo" style="width: 26mm; height: 9mm; border-radius: 1mm; background: #e5e7eb" />
                    </section>

                    <div class="pl-body">
                        <div class="pl-row pl-row--heading">
                            <div class="pl-block pl-block--bare">
                                <div class="pl-section-title"><h2 class="pl-title-text">{{ $t('Production') }}</h2></div>
                            </div>
                        </div>
                        <div class="pl-row" style="grid-template-columns: repeat(2, minmax(0, 1fr))">
                            <div class="pl-block">
                                <div class="pl-field"><div class="pl-label">{{ $t('Stage direction') }}</div><div class="pl-value">Maria Beispiel</div></div>
                            </div>
                            <div class="pl-block">
                                <div class="pl-field"><div class="pl-label">{{ $t('Venue') }}</div><div class="pl-value">{{ $t('Main stage') }}</div></div>
                            </div>
                        </div>
                        <div class="pl-row">
                            <div class="pl-block">
                                <div class="pl-label">{{ $t('Project properties') }}</div>
                                <div class="pl-chips">
                                    <span class="pl-chip"><span class="pl-chip__dot" style="background: #6366f1"></span>{{ $t('Dance') }}</span>
                                    <span class="pl-chip"><span class="pl-chip__dot" style="background: #f97316"></span>{{ $t('Guest performance') }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="pl-row">
                            <div class="pl-block">
                                <div class="pl-label">{{ $t('Events') }}</div>
                                <table class="pl-table">
                                    <thead><tr><th>{{ $t('Day') }}</th><th>{{ $t('Period') }}</th><th>{{ $t('Event type') }}</th><th>{{ $t('Room') }}</th></tr></thead>
                                    <tbody>
                                        <tr v-for="row in sampleEvents" :key="row[0] + row[2]"><td class="pl-strong">{{ row[0] }}</td><td>{{ row[1] }}</td><td>{{ $t(row[2]) }}</td><td>{{ $t('Main stage') }}</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="pl-row">
                            <div class="pl-block">
                                <div class="pl-label">{{ $t('Project team') }}</div>
                                <div class="pl-people">
                                    <div v-for="person in samplePeople" :key="person" class="pl-person">
                                        <span class="pl-person__avatar" :style="{background: tint(appearance.accent_color, 0.6)}" />
                                        <span class="pl-strong">{{ person }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="pl-footer" style="margin-top: var(--pl-gap)">
                        <p class="pl-note">{{ $t('Footer') }}</p>
                    </div>
                </div>
            </div>
        </div>
        <div v-if="appearance.show_page_numbers" class="absolute bottom-1.5 right-2 text-[9px] text-text-muted">{{ $t('Page {0} of {1}', [1, 2]) }}</div>
    </div>
</template>

<script setup>
import "../../../../../css/print-layout.css";
import {computed, onBeforeUnmount, onMounted, ref} from "vue";
import {appearanceRootAttributes, PAGE_MARGINS_MM, resolveAppearance, tint} from "@/Helper/printLayoutAppearance.js";

const props = defineProps({
    appearance: {type: Object, required: true},
    layoutName: {type: String, default: ''},
    indentMm: {type: Number, default: 0},
})

// 210 mm bei 96 dpi
const SHEET_WIDTH_PX = 794;
const SHEET_HEIGHT_PX = 1123;

const frameRef = ref(null);
const frameWidth = ref(320);
const scale = computed(() => frameWidth.value / SHEET_WIDTH_PX);
// Nur der obere Teil der Seite; der Rest wäre leer
const frameHeight = computed(() => Math.round(SHEET_HEIGHT_PX * 0.72 * scale.value));

const marginMm = computed(() => PAGE_MARGINS_MM[resolveAppearance(props.appearance).page_margin]);

const rootAttributes = computed(() => {
    const attributes = appearanceRootAttributes(props.appearance);
    return {...attributes, style: {...attributes.style, padding: `${marginMm.value}mm`, position: 'relative', minHeight: SHEET_HEIGHT_PX + 'px'}};
});

const sampleEvents = [
    ['12.03.2027', '10:00 – 14:00', 'Rehearsal'],
    ['14.03.2027', '19:30 – 21:30', 'Premiere'],
    ['15.03.2027', '19:30 – 21:30', 'Performance'],
];
const samplePeople = ['Maria Beispiel', 'Jonas Muster', 'Lea Probe'];

let observer = null;
onMounted(() => {
    observer = new ResizeObserver(([entry]) => {
        frameWidth.value = entry.contentRect.width || frameWidth.value;
    });
    if (frameRef.value) {
        observer.observe(frameRef.value);
    }
});
onBeforeUnmount(() => observer?.disconnect());
</script>
