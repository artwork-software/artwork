<template>
    <span v-if="property.type === 'file'" class="text-xs text-text-subtle">{{ $t('No default value possible') }}</span>
    <BaseCheckbox
        v-else-if="property.type === 'checkbox'"
        :id="inputId"
        v-model="model"
        :label="$t('Checked by default')"
    />
    <div v-else-if="property.type === 'room' || property.type === 'manufacturer'" class="flex items-center gap-1">
        <div class="min-w-0 flex-1">
            <BaseCombobox
                v-model="model"
                :items="property.type === 'room' ? rooms : manufacturers"
                coerce="number"
                :placeholder="$t('No default value')"
                :empty-text="$t('No results')"
            />
        </div>
        <!-- Die Auswahl kennt keinen leeren Eintrag: so lässt sich ein Standardwert wieder entfernen -->
        <button
            v-if="model !== '' && model != null"
            type="button"
            class="shrink-0 rounded p-1 text-text-subtle hover:bg-surface-sunken hover:text-text"
            :title="$t('Remove default value')"
            :aria-label="$t('Remove default value') + ': ' + property.name"
            @click="model = ''"
        >
            <PropertyIcon name="IconX" class="size-4" aria-hidden="true" />
        </button>
    </div>
    <SearchableSelect
        v-else-if="property.type === 'selection'"
        v-model="model"
        :options="property.select_values ?? []"
        :empty-option="{label: 'No default value', value: ''}"
        placeholder="No default value"
    />
    <BaseInput
        v-else
        :id="inputId"
        v-model="model"
        :type="property.type === 'year' ? 'number' : property.type"
        label="Default Value"
        :show-label="false"
        :placeholder="$t('No default value')"
        :enable-time-autofill="false"
        is-small
    />
</template>

<script setup>
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseCombobox from '@/Artwork/Inputs/BaseCombobox.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import SearchableSelect from '@/Artwork/Listbox/SearchableSelect.vue'

defineOptions({name: 'PropertyDefaultInput'})

/** Standardwert einer Zuordnung, passend zum Typ der Eigenschaft */
const model = defineModel({type: [String, Number, Boolean, Object, null], default: ''})

defineProps({
    /** Eigenschaft aus dem Katalog (type, select_values) */
    property: {type: Object, required: true},
    inputId: {type: String, required: true},
    rooms: {type: Array, default: () => []},
    manufacturers: {type: Array, default: () => []},
})
</script>
