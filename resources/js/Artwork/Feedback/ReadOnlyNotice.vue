<template>
    <div
        class="flex items-start gap-3 rounded-lg border border-border-subtle bg-surface-sunken px-4 py-3"
        role="note"
        data-testid="read-only-notice"
    >
        <PropertyIcon name="IconLock" class="mt-0.5 size-4 shrink-0 text-text-subtle" :stroke-width="1.5" aria-hidden="true" />
        <div class="min-w-0 text-xs leading-5 text-text-muted">
            <p class="font-medium text-text">{{ headline }}</p>
            <p>{{ contactLine }}</p>
        </div>
    </div>
</template>

<script setup>
import {computed} from 'vue'
import {usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import {readOnlyContactLine, readOnlyHeadline} from '@/Artwork/Feedback/readOnlyNotice.js'

/**
 * Hinweis über einer Seite oder einem Formular, das die Person nur lesen darf: nennt das Recht, das
 * zum Bearbeiten fehlt, und den Ansprechweg des Hauses. Ersetzt ausgegraute Felder ohne Erklärung.
 */
defineOptions({name: 'ReadOnlyNotice'})

const props = defineProps({
    /** Titel des Rechts wie im Rechte-Katalog (Sprachschlüssel, z. B. "Tool settings") */
    permission: {type: String, default: ''},
    /** Eigener Grund statt eines Rechts (Sprachschlüssel), z. B. bei einer Sperre */
    reason: {type: String, default: ''},
})

const {t} = useI18n()
const page = usePage()

const headline = computed(() => readOnlyHeadline(t, props))
const contactLine = computed(() => readOnlyContactLine(t, page.props?.permissionContactHint))
</script>
