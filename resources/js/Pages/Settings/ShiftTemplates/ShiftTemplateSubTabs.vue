<template>
    <SettingsSegmented :model-value="active" :options="options" @update:model-value="select" />
</template>

<script setup>
import {computed} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import SettingsSegmented from '@/Artwork/Settings/SettingsSegmented.vue'
import {SHIFT_TEMPLATE_VIEWS, templateViewTarget} from '@/Pages/Settings/Components/shiftSettingTabs.js'

/**
 * Unterreiter des Reiters „Vorlagen“: Schichtvorlagen, Vorlagengruppen, Zeitvorlagen.
 * Ansichten auf derselben Route wechseln ohne Seitenaufruf (die Adresse wird angepasst),
 * sonst führt der Unterreiter auf die andere Route.
 */
defineOptions({name: 'ShiftTemplateSubTabs'})

const props = defineProps({
    /** 'templates' | 'groups' | 'time-presets' */
    active: {type: String, required: true},
})

const emit = defineEmits(['select'])
const {t} = useI18n()

const options = computed(() => SHIFT_TEMPLATE_VIEWS.map((view) => ({value: view.key, label: t(view.label)})))

function select(key) {
    if (key === props.active) return
    const target = templateViewTarget(key)
    const url = route(target.routeName, target.query)
    if (route().current(target.routeName)) {
        emit('select', key)
        router.replace({url, preserveState: true, preserveScroll: true})
        return
    }
    router.visit(url)
}
</script>
