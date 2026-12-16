<template>
    <ToolSettingsHeader>
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.tool.formats"
            title="How does this area work?"
            :paragraphs="[
                'Number and currency formats apply in the interface and in many PDFs and exports. The date format is currently only used in individual places of the interface (e.g. budget comments, sources of funding, document requests and BI snapshots); PDFs and exports keep their own date format.',
                'Changes are saved immediately.',
            ]"
        />
        <ReadOnlyNotice v-if="!canEdit" class="mb-4" permission="Tool settings" />

        <div class="grid grid-cols-1 gap-4 pb-8 lg:grid-cols-2">
            <SettingsCard
                :title="$t('Formats')"
                :description="$t('Every selection is saved immediately and applies to the whole instance.')"
            >
                <div class="space-y-4">
                    <div v-for="field in FIELDS" :key="field.name">
                        <ArtworkBaseListbox
                            :model-value="selected[field.name]"
                            :items="options[field.name]"
                            option-key="id"
                            by="id"
                            :label="field.label"
                            :disabled="!canEdit || savingField !== null"
                            :loading="savingField === field.name"
                            @update:model-value="saveSelection(field.name, $event)"
                        />
                        <p v-if="errors[field.name]" class="mt-1 text-[11.5px] text-danger" role="alert">
                            {{ errors[field.name] }}
                        </p>
                    </div>
                </div>
            </SettingsCard>

            <SettingsCard
                :title="$t('Preview')"
                :description="$t('This is how values are written with the current selection.')"
            >
                <dl class="grid grid-cols-2 gap-y-2 text-sm">
                    <dt class="text-text-subtle">{{ $t('Number') }}</dt>
                    <dd class="tabular-nums text-text">{{ preview.formatNumber(1234567.891) }}</dd>
                    <dt class="text-text-subtle">{{ $t('Amount') }}</dt>
                    <dd class="tabular-nums text-text">{{ preview.formatCurrency(1234.5) }}</dd>
                    <dt class="text-text-subtle">{{ $t('Date') }}</dt>
                    <dd class="tabular-nums text-text">{{ preview.formatDate('2026-12-31') }}</dd>
                </dl>
            </SettingsCard>
        </div>
    </ToolSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ToolSettingsHeader from '@/Pages/ToolSettings/ToolSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import ReadOnlyNotice from '@/Artwork/Feedback/ReadOnlyNotice.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import {createInstanceFormatter} from '@/Helper/instanceFormat.js'
import {usePermission} from '@/Composeables/Permission.js'
import {toastValidationErrors} from '@/Helper/appToast.js'
import {findOption} from '@/Pages/ToolSettings/toolSettingsUx.js'

/**
 * Tool-Einstellungen, Reiter „Regionale Formate“: Jedes Auswahlfeld speichert sofort. Lehnt der
 * Server ab oder kommt die Anfrage nicht an, springt die Auswahl auf den gespeicherten Stand zurück.
 * Die Erfolgsmeldung kommt vom Server und erscheint als Toast.
 */
defineOptions({name: 'ToolSettingsFormats'})

const props = defineProps({
    formatSettings: {type: Object, required: true},
    numberLocales: {type: Array, required: true},
    currencies: {type: Array, required: true},
    dateFormats: {type: Array, required: true},
})

const {t} = useI18n()
const {can, hasAdminRole} = usePermission(usePage().props)
const canEdit = computed(() => hasAdminRole() || can('change tool settings'))

const FIELDS = [
    {name: 'number_locale', label: 'Number format'},
    {name: 'currency', label: 'Currency'},
    {name: 'date_format', label: 'Date format'},
]

const REGION_NAMES = {
    'de-DE': 'Germany',
    'de-AT': 'Austria',
    'de-CH': 'Switzerland (German)',
    'fr-CH': 'Switzerland (French)',
    'en-GB': 'United Kingdom',
    'en-US': 'United States',
}

const options = {
    number_locale: props.numberLocales.map((locale) => ({
        id: locale,
        name: `${t(REGION_NAMES[locale] ?? locale)} · ${createInstanceFormatter({numberLocale: locale}).formatNumber(1234.56)}`,
    })),
    currency: props.currencies.map((currency) => ({id: currency, name: currency})),
    date_format: props.dateFormats.map((format) => ({
        id: format,
        name: createInstanceFormatter({dateFormat: format}).formatDate('2026-12-31'),
    })),
}

const selectionFor = (settings) => ({
    number_locale: findOption(options.number_locale, settings?.number_locale),
    currency: findOption(options.currency, settings?.currency),
    date_format: findOption(options.date_format, settings?.date_format),
})

const selected = ref(selectionFor(props.formatSettings))

const preview = computed(() => createInstanceFormatter({
    numberLocale: selected.value.number_locale?.id,
    currency: selected.value.currency?.id,
    dateFormat: selected.value.date_format?.id,
}))

const savingField = ref(null)
const errors = ref({})

function saveSelection(field, option) {
    if (savingField.value !== null || !canEdit.value || !option || option.id === selected.value[field]?.id) return
    const previous = {...selected.value}
    let saved = false
    selected.value = {...selected.value, [field]: option}
    errors.value = {}

    router.patch(route('tool.formats.update'), {
        number_locale: selected.value.number_locale?.id,
        currency: selected.value.currency?.id,
        date_format: selected.value.date_format?.id,
    }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            savingField.value = field
        },
        onSuccess: () => {
            saved = true
        },
        onError: (serverErrors) => {
            errors.value = serverErrors ?? {}
            toastValidationErrors(serverErrors, 'The setting could not be saved.')
        },
        // Abgelehnt oder nicht angekommen: die Auswahl zeigt wieder den gespeicherten Stand
        onFinish: () => {
            savingField.value = null
            if (!saved) {
                selected.value = previous
            }
        },
    })
}
</script>
