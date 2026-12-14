<template>
    <!-- Dunkles Band als Seitenkopf, wie die Toolbar der Hauptseiten von artwork -->
    <div class="shop-band px-4 py-3 sm:px-5 sm:py-3.5">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
            <div class="flex min-w-0 items-center gap-3">
                <span v-if="$slots.icon" class="shop-band-tile" aria-hidden="true"><slot name="icon" /></span>
                <div class="min-w-0">
                    <component :is="headingTag" class="break-words font-lexend text-[17px] font-bold leading-tight sm:text-lg">{{ title }}</component>
                    <p v-if="description" class="shop-band-muted mt-0.5 break-words text-[13px]">{{ description }}</p>
                </div>
            </div>
            <div v-if="$slots.actions" class="flex shrink-0 items-center gap-2"><slot name="actions" /></div>
        </div>
        <div v-if="$slots.default" class="mt-3"><slot /></div>
    </div>
</template>

<script setup>
defineOptions({ name: 'ShopBand' })

defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    headingTag: { type: String, default: 'h1' },
})
</script>
