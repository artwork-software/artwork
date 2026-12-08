<template>
    <ArtworkBaseModal
        :title="$t('Appearance')"
        :description="$t('How {0} looks when printed.', [layout.name])"
        modal-size="sm:max-w-5xl"
        @close="emits('close')"
    >
        <form id="printLayoutAppearanceForm" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]" @submit.prevent="save">
            <div class="space-y-5">
                <!-- Vorlagen -->
                <section class="space-y-2">
                    <div class="flex items-baseline justify-between gap-2">
                        <h3 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Templates') }}</h3>
                        <span class="text-[11px] text-text-muted">{{ activePreset ? $t(APPEARANCE_PRESETS[activePreset].label) : $t('Custom settings') }}</span>
                    </div>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <button
                            v-for="(preset, key) in APPEARANCE_PRESETS"
                            :key="key"
                            type="button"
                            class="rounded-lg border px-3 py-2 text-left transition"
                            :class="activePreset === key ? 'border-accent-600 bg-accent-50 ring-1 ring-accent-600' : 'border-border-subtle hover:border-accent-300 hover:bg-accent-50/50'"
                            :aria-pressed="activePreset === key"
                            @click="applyPreset(key)"
                        >
                            <span class="block text-[13px] font-semibold text-text">{{ $t(preset.label) }}</span>
                            <span class="block text-[11px] text-text-muted">{{ $t(preset.description) }}</span>
                        </button>
                    </div>
                </section>

                <!-- Farbe und Schrift -->
                <section class="space-y-3 border-t border-border-hairline pt-4">
                    <h3 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Colour and font') }}</h3>
                    <div>
                        <span class="mb-1 block font-lexend text-xs font-medium text-text">{{ $t('Accent colour') }}</span>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-for="swatch in ACCENT_SWATCHES"
                                :key="swatch"
                                type="button"
                                class="size-7 rounded-full border-2 transition"
                                :class="form.accent_color === swatch ? 'border-text scale-110' : 'border-white shadow-raised hover:scale-105'"
                                :style="{backgroundColor: swatch}"
                                :aria-label="swatch"
                                :aria-pressed="form.accent_color === swatch"
                                @click="form.accent_color = swatch"
                            />
                            <div class="appearance-color-picker" :title="$t('Own colour')">
                                <ColorPickerComponent :color="form.accent_color" @update-color="setAccentColor" />
                            </div>
                            <span class="font-mono text-[11px] text-text-muted">{{ form.accent_color }}</span>
                        </div>
                        <p class="ui-hint mt-1">{{ $t('Used for labels, lines, the header band and table headings.') }}</p>
                    </div>
                    <div class="flex flex-wrap gap-x-6 gap-y-3">
                        <PrintLayoutSegmented v-model="form.font" label="Font" :options="options.font" />
                        <PrintLayoutSegmented v-model="form.font_size" label="Font size" :options="options.font_size" />
                        <PrintLayoutSegmented v-model="form.density" label="Spacing" :options="options.density" />
                    </div>
                </section>

                <!-- Komponenten -->
                <section class="space-y-3 border-t border-border-hairline pt-4">
                    <h3 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Components') }}</h3>
                    <div class="flex flex-wrap gap-x-6 gap-y-3">
                        <PrintLayoutSegmented v-model="form.label_style" label="Labels" :options="options.label_style" />
                        <PrintLayoutSegmented v-model="form.block_style" label="Separation" :options="options.block_style" />
                        <PrintLayoutSegmented v-model="form.table_style" label="Tables" :options="options.table_style" />
                    </div>
                    <p class="ui-hint">{{ $t('“Beside” puts the label to the left of the value for simple fields; lists and tables keep it on top.') }}</p>
                </section>

                <!-- Kopf und Titel -->
                <section class="space-y-3 border-t border-border-hairline pt-4">
                    <h3 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Header and title') }}</h3>
                    <div class="flex flex-wrap gap-x-6 gap-y-3">
                        <PrintLayoutSegmented v-model="form.header_style" label="Header and footer" :options="options.header_style" />
                        <PrintLayoutSegmented v-model="form.title_block" label="Title block" :options="options.title_block" />
                    </div>
                    <div v-if="form.title_block !== 'none'" class="grid gap-2 sm:grid-cols-2">
                        <ArtworkBaseToggle id="appearance_show_key_visual" v-model="form.show_key_visual" label="Show key visual" use-translation is-small />
                        <ArtworkBaseToggle id="appearance_show_logo" v-model="form.show_logo" label="Show logo" use-translation is-small />
                    </div>
                    <p class="ui-hint">{{ $t('The title block shows the project name, the layout and the print date at the top of the first page.') }}</p>
                </section>

                <!-- Seite -->
                <section class="space-y-3 border-t border-border-hairline pt-4">
                    <h3 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Page') }}</h3>
                    <PrintLayoutSegmented v-model="form.page_margin" label="Page margin" :options="options.page_margin" />
                    <div class="grid gap-2 sm:grid-cols-2">
                        <ArtworkBaseToggle id="appearance_repeat_header_footer" v-model="form.repeat_header_footer" label="Header and footer on every page" use-translation is-small />
                        <ArtworkBaseToggle id="appearance_show_page_numbers" v-model="form.show_page_numbers" label="Page numbers" use-translation is-small />
                        <ArtworkBaseToggle id="appearance_show_print_date" v-model="form.show_print_date" label="Project and print date at the bottom" use-translation is-small />
                    </div>
                    <p class="ui-hint">{{ $t('Page numbers and the line at the bottom are printed by Chrome and Edge from version 131.') }}</p>
                </section>
            </div>

            <aside class="space-y-2 lg:sticky lg:top-0 lg:self-start">
                <p class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-text-muted">{{ $t('Preview') }}</p>
                <PrintLayoutAppearancePreview :appearance="form.data()" :layout-name="layout.name" :indent-mm="Number(layout.page_margin_left_mm) || 0" />
                <p class="text-[11px] text-text-muted">{{ $t('Sample content. The real print shows the components of this layout.') }}</p>
            </aside>
        </form>

        <template #footer>
            <BaseUIButton label="Reset to default" variant="secondary" hide-icon :disabled="form.processing" @click="resetToDefault" />
            <div class="flex-1" />
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="form.processing" @click="emits('close')" />
            <BaseUIButton type="submit" form="printLayoutAppearanceForm" label="Save" variant="primary" icon="IconDeviceFloppy" :processing="form.processing" />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed} from "vue";
import {useForm} from "@inertiajs/vue3";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import ArtworkBaseToggle from "@/Artwork/Toggles/ArtworkBaseToggle.vue";
import ColorPickerComponent from "@/Components/Globale/ColorPickerComponent.vue";
import PrintLayoutSegmented from "@/Pages/Settings/ProjectPrintLayout/Components/PrintLayoutSegmented.vue";
import PrintLayoutAppearancePreview from "@/Pages/Settings/ProjectPrintLayout/Components/PrintLayoutAppearancePreview.vue";
import {
    ACCENT_SWATCHES,
    APPEARANCE_PRESETS,
    defaultAppearance,
    matchingPreset,
    resolveAppearance,
} from "@/Helper/printLayoutAppearance.js";

defineOptions({name: 'PrintLayoutAppearanceModal'})

const props = defineProps({
    layout: {type: Object, required: true},
})

const emits = defineEmits(['close'])

const form = useForm(resolveAppearance(props.layout.appearance))

const options = {
    font: [{value: 'sans', label: 'Sans serif'}, {value: 'serif', label: 'Serif'}, {value: 'lexend', label: 'Lexend'}],
    font_size: [{value: 'small', label: 'Small'}, {value: 'normal', label: 'Normal'}, {value: 'large', label: 'Large'}],
    density: [{value: 'compact', label: 'Compact'}, {value: 'normal', label: 'Normal'}, {value: 'airy', label: 'Airy'}],
    label_style: [{value: 'caps', label: 'Small caps'}, {value: 'bold', label: 'Bold'}, {value: 'side', label: 'Beside'}],
    block_style: [{value: 'plain', label: 'None'}, {value: 'divider', label: 'Lines'}, {value: 'card', label: 'Cards'}, {value: 'accent', label: 'Accent bar'}],
    table_style: [{value: 'striped', label: 'Striped'}, {value: 'lines', label: 'Lines'}, {value: 'grid', label: 'Grid'}],
    header_style: [{value: 'plain', label: 'None'}, {value: 'line', label: 'Line'}, {value: 'band', label: 'Colour band'}],
    title_block: [{value: 'none', label: 'None'}, {value: 'compact', label: 'Compact'}, {value: 'large', label: 'Large'}],
    page_margin: [{value: 'narrow', label: 'Narrow'}, {value: 'normal', label: 'Normal'}, {value: 'wide', label: 'Wide'}],
}

const activePreset = computed(() => matchingPreset(form.data()))

const applyPreset = (key) => {
    Object.assign(form, APPEARANCE_PRESETS[key].values)
}

const setAccentColor = (color) => {
    if (typeof color === 'string' && /^#[0-9a-f]{6}$/i.test(color)) {
        form.accent_color = color.toLowerCase()
    }
}

const resetToDefault = () => {
    Object.assign(form, defaultAppearance())
}

const save = () => {
    if (form.processing) {
        return
    }
    form.transform((data) => ({appearance: data}))
        .patch(route('project-print-layout.appearance.update', props.layout.id), {
            preserveScroll: true,
            onSuccess: () => emits('close'),
        })
}
</script>

<style scoped>
/* Der Farbwähler ist global auf 3rem gesetzt; hier so groß wie die Farbfelder daneben */
.appearance-color-picker :deep(.vc-color-wrap) {
    height: 1.75rem !important;
    width: 1.75rem !important;
    min-width: 1.75rem !important;
    max-width: 1.75rem !important;
    margin: 0 !important;
}
</style>
