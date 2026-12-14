<template>
    <!-- Ob der Artikel im öffentlichen Shop steht, und wenn nicht, woran es liegt -->
    <section v-if="shopEnabled" class="mt-6">
        <h3 class="font-lexend text-sm font-bold text-text">{{ $t('Public shop') }}</h3>
        <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
            <BaseChip :variant="state.visible ? 'success' : 'neutral'">
                {{ state.visible ? $t('Visible in the shop') : $t('Not visible in the shop') }}
            </BaseChip>
            <a
                v-if="state.visible"
                :href="route('shop.articles.show', article.id)"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center gap-1 text-accent-600 underline"
            >
                {{ $t('View in the shop') }}
                <IconExternalLink class="size-3.5" stroke-width="1.5" aria-hidden="true" />
            </a>
            <span v-else class="text-text-muted">{{ $t(state.reason) }}</span>
        </div>
    </section>
</template>

<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { IconExternalLink } from '@tabler/icons-vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import { shopVisibility } from '@/Pages/Inventory/Components/Article/shopVisibility.js'

defineOptions({ name: 'ArticleShopVisibility' })

const props = defineProps({
    article: { type: Object, required: true },
})

const shopEnabled = computed(() => !!usePage().props.inventoryShopEnabled)
const state = computed(() => shopVisibility(props.article))
</script>
