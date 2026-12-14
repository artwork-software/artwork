<template>
    <section class="w-full rounded-lg border border-border-subtle bg-surface p-5 shadow-raised">
        <header v-if="title || $slots.actions" class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 v-if="title" class="font-lexend text-[15px] font-semibold text-text">
                    {{ title }}
                    <span v-if="count !== null" class="ml-1 text-xs font-normal tabular-nums text-text-subtle">{{ count }}</span>
                </h2>
                <p v-if="description" class="mt-0.5 max-w-3xl text-xs text-text-subtle">{{ description }}</p>
            </div>
            <div v-if="$slots.actions" class="flex shrink-0 flex-wrap items-center gap-2">
                <slot name="actions" />
            </div>
        </header>
        <slot />
    </section>
</template>

<script setup>
/**
 * Karte der Einstellungsseiten: Titel, Beschreibung und Aktionen oben, Inhalt darunter.
 * Titel und Beschreibung kommen bereits übersetzt.
 */
defineOptions({name: 'SettingsCard'})

defineProps({
    title: {type: String, default: ''},
    description: {type: String, default: ''},
    /** Zahl der Einträge hinter dem Titel */
    count: {type: [Number, String], default: null},
})
</script>
