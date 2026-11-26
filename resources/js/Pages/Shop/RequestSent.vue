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
            <!-- Nummer der Anfrage: an der Kasse genügt es, sie zu nennen oder zu zeigen -->
            <div v-if="sent" class="mx-auto mt-4 max-w-xs rounded-lg border border-border-subtle bg-surface-sunken px-4 py-3">
                <p class="shop-overline">{{ $t('Your request number') }}</p>
                <p class="font-lexend text-3xl font-semibold tabular-nums text-text">{{ sent.number }}</p>
                <p class="text-xs text-text-muted">{{ sent.name }}</p>
            </div>
            <p class="mt-3 text-sm text-text-muted">
                {{ sent
                    ? $t('Show this number at the desk if you are on site. We check the availability and prepare your rental.')
                    : $t('We will check the availability and get back to you by email.') }}
            </p>
            <p v-if="!sent || sent.has_email" class="mt-2 text-sm text-text-muted">{{ $t('A confirmation with your articles is on its way to your email address. Please also check the spam folder.') }}</p>
            <p v-if="sent?.status_url" class="mt-3 text-sm">
                <a :href="sent.status_url" class="shop-link">{{ $t('See the status of this request') }}</a>
                <span class="block text-xs text-text-muted">{{ $t('Keep this link: it shows at any time whether the request was accepted.') }}</span>
            </p>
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

defineProps({
    /** { number, name, has_email } direkt nach dem Absenden, sonst null */
    sent: { type: Object, default: null },
})
</script>
