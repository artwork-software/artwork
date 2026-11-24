<template>
    <ShopLayout :title="$t('Request sent')">
        <ShopBand :title="$t('Request sent')">
            <template #icon><IconSend class="size-5" stroke-width="1.5" /></template>
        </ShopBand>
        <div class="shop-card mx-auto mt-4 max-w-xl px-6 py-10 text-center">
            <span class="mx-auto flex size-12 items-center justify-center rounded-full border border-success-border bg-success-surface text-success">
                <IconCheck class="size-6" stroke-width="2" aria-hidden="true" />
            </span>
            <h2 class="mt-4 font-lexend text-lg font-semibold text-text">{{ $t('Thank you, your request has been sent.') }}</h2>
            <p class="mt-2 text-sm text-text-muted">{{ $t('We will check the availability and get back to you by email.') }}</p>
            <p class="mt-2 text-sm text-text-muted">{{ $t('A confirmation with your articles is on its way to your email address. Please also check the spam folder.') }}</p>
            <Link :href="route('shop.index')" class="shop-button shop-button-primary mt-6">{{ $t('Back to the overview') }}</Link>
        </div>
    </ShopLayout>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'
import { IconCheck, IconSend } from '@tabler/icons-vue'
import ShopLayout from './Layout/ShopLayout.vue'
import ShopBand from './Layout/ShopBand.vue'

defineOptions({ name: 'ShopRequestSent' })
</script>
