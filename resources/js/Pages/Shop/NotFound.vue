<template>
    <ShopLayout :title="$t('Article not found')">
        <ShopBand :title="$t('Article not found')">
            <template #icon><IconSearchOff class="size-5" stroke-width="1.5" /></template>
        </ShopBand>
        <div class="mt-4 rounded-lg border-2 border-dashed border-border px-6 py-10 text-center">
            <IconSearchOff class="mx-auto mb-3 size-6 text-text-subtle" stroke-width="1.5" aria-hidden="true" />
            <h2 class="font-lexend text-[15px] font-semibold text-text">{{ $t('This article is not available in the shop.') }}</h2>
            <p class="mx-auto mt-1 max-w-md text-xs text-text-muted">{{ $t('It may have been removed, or the link is not correct.') }}</p>
            <Link :href="route('shop.index')" class="shop-button shop-button-primary mt-4">{{ $t('Browse articles') }}</Link>
        </div>
    </ShopLayout>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'
import { IconSearchOff } from '@tabler/icons-vue'
import ShopLayout from './Layout/ShopLayout.vue'
import ShopBand from './Layout/ShopBand.vue'

defineOptions({ name: 'ShopNotFound' })
</script>
