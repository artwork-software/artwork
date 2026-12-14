<template>
    <!-- Verkleinerte Ansicht des Shops mit den gerade eingestellten Farben, der Schrift und den Texten -->
    <figure>
        <figcaption class="mb-1 font-lexend text-xs font-medium text-text-muted">{{ $t('Preview') }}</figcaption>
        <div
            class="overflow-hidden rounded-lg border border-border-subtle bg-surface-canvas text-text"
            :style="previewStyle"
            aria-hidden="true"
        >
            <div class="flex items-center justify-between gap-3 border-b border-border-subtle bg-surface px-3 py-2">
                <span class="truncate font-lexend text-[13px] font-semibold">{{ title }}</span>
                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium" :style="primaryStyle">
                    <IconShoppingBag class="size-3.5" stroke-width="1.5" />
                    {{ $t('Cart') }}
                    <span class="inline-flex size-4 items-center justify-center rounded-full text-[10px] font-semibold" :style="secondaryStyle">2</span>
                </span>
            </div>
            <div class="p-3">
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg px-3 py-2.5" :style="primaryStyle">
                    <div class="min-w-0">
                        <p class="truncate font-lexend text-sm font-semibold">{{ title }}</p>
                        <p class="line-clamp-1 text-xs opacity-70">
                            {{ introText || $t('Browse the articles, collect them in the cart and send a request.') }}
                        </p>
                    </div>
                    <span class="inline-flex shrink-0 items-center rounded-md px-2.5 py-1 text-xs font-medium" :style="secondaryStyle">
                        {{ $t('Search') }}
                    </span>
                </div>
                <div class="mt-3 grid grid-cols-3 gap-2">
                    <div v-for="index in 3" :key="index" class="rounded-lg border border-border-subtle bg-surface p-2 shadow-raised">
                        <div class="flex aspect-[4/3] items-center justify-center rounded-md bg-surface-sunken text-border">
                            <IconHanger class="size-6" stroke-width="1" />
                        </div>
                        <p class="mt-1.5 font-lexend text-[10px] font-semibold uppercase tracking-wider" :style="{ color: secondaryColor }">
                            {{ $t('Category') }}
                        </p>
                        <p class="truncate text-xs font-medium">{{ $t('Article') }} {{ index }}</p>
                        <span
                            v-if="index === 1"
                            class="mt-1.5 inline-flex rounded-full border px-2 py-0.5 text-[10px] font-medium"
                            :style="selectedStyle"
                        >
                            {{ $t('Selected filter') }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
        <p v-if="lowContrast" class="mt-1 text-xs text-warning">
            {{ $t('The secondary colour is light. Links and marked filters may be hard to read on the white page.') }}
        </p>
    </figure>
</template>

<script setup>
import { computed } from 'vue'
import { IconHanger, IconShoppingBag } from '@tabler/icons-vue'
import { readableTextColor } from '@/Pages/Shop/Composables/shopUi.js'

defineOptions({ name: 'ShopPreview' })

const props = defineProps({
    title: { type: String, default: '' },
    introText: { type: String, default: '' },
    primaryColor: { type: String, default: '#222831' },
    secondaryColor: { type: String, default: '#276293' },
    /** CSS-Schriftfamilie der gewählten Schrift; leer = Standardschrift von artwork */
    fontFamily: { type: String, default: '' },
})

const previewStyle = computed(() => (props.fontFamily ? { fontFamily: props.fontFamily } : {}))
const primaryStyle = computed(() => ({
    backgroundColor: props.primaryColor,
    color: readableTextColor(props.primaryColor),
}))
const secondaryStyle = computed(() => ({
    backgroundColor: props.secondaryColor,
    color: readableTextColor(props.secondaryColor),
}))
// wie .shop-selected im Shop: helle Tönung der Sekundärfarbe
const selectedStyle = computed(() => ({
    borderColor: `color-mix(in srgb, ${props.secondaryColor} 35%, white)`,
    backgroundColor: `color-mix(in srgb, ${props.secondaryColor} 10%, white)`,
    color: `color-mix(in srgb, ${props.secondaryColor} 85%, black)`,
}))
// Die Sekundärfarbe färbt Links und Overlines auf weißem Grund: eine helle Farbe ist dort kaum lesbar
const lowContrast = computed(() => readableTextColor(props.secondaryColor) !== '#FFFFFF')
</script>
