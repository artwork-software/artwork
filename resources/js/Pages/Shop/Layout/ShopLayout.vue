<template>
    <div class="flex min-h-screen flex-col bg-surface-canvas font-sans text-text" :style="brandStyle">
        <Head :title="title ? title + ' · ' + shop.title : shop.title" />

        <a
            href="#shop-main"
            class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50 focus:rounded-md focus:bg-surface focus:px-3 focus:py-2 focus:shadow-overlay"
        >
            {{ $t('Skip to content') }}
        </a>

        <!-- Kopfzeile: helle Fläche mit Logo, darunter trägt jede Seite ihr dunkles Band (wie die Hauptseiten von artwork) -->
        <header class="sticky top-0 z-30 border-b border-border-subtle bg-surface">
            <div class="mx-auto flex h-14 max-w-7xl items-center justify-between gap-3 px-4 sm:px-6">
                <Link :href="route('shop.index')" class="flex min-w-0 items-center gap-3" :aria-label="shop.title">
                    <img v-if="shop.big_logo" :src="shop.big_logo" alt="" class="h-7 w-auto max-w-32 shrink-0 object-contain sm:h-8 sm:max-w-40" />
                    <span class="truncate font-lexend text-[15px] font-semibold text-text" :class="shop.big_logo ? 'hidden sm:inline' : ''">
                        {{ shop.title }}
                    </span>
                </Link>
                <div class="flex shrink-0 items-center gap-2">
                <ShopLanguageSwitch />
                <!-- Vor Ort im Fundus: Code am Stück mit der Kamera scannen und in den Warenkorb legen -->
                <button
                    v-if="scanTypes.length"
                    type="button"
                    class="shop-button shop-button-accent px-2.5!"
                    :aria-label="$t('Scan code')"
                    @click="scanOpen = true"
                >
                    <IconScan class="size-[18px]" stroke-width="1.5" aria-hidden="true" />
                    <span class="hidden sm:inline">{{ $t('Scan code') }}</span>
                </button>
                <Link
                    :href="route('shop.cart')"
                    class="shop-button shop-button-primary shrink-0"
                    :aria-label="count > 0 ? $t('Cart, {count} articles', { count }) : $t('Cart')"
                >
                    <IconShoppingBag class="size-[18px]" stroke-width="1.5" aria-hidden="true" />
                    <span class="hidden sm:inline">{{ $t('Cart') }}</span>
                    <span v-if="count > 0" class="shop-counter" aria-hidden="true">{{ count }}</span>
                </Link>
                </div>
            </div>
        </header>

        <main id="shop-main" class="mx-auto w-full max-w-7xl grow px-4 pb-10 pt-4 sm:px-6 sm:pt-5">
            <slot />
        </main>

        <ShopScanModal v-if="scanOpen" :types="scanTypes" @close="scanOpen = false" />

        <footer class="border-t border-border-subtle bg-surface">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-4 text-xs text-text-muted sm:px-6">
                <span class="font-lexend font-medium text-text">{{ shop.title }}</span>
                <span v-if="shop.impressum_link || shop.privacy_link || shop.staff_login_url" class="flex flex-wrap gap-x-5 gap-y-1">
                    <a v-if="shop.impressum_link" :href="shop.impressum_link" class="shop-link" rel="noopener">{{ $t('Imprint') }}</a>
                    <a v-if="shop.privacy_link" :href="shop.privacy_link" class="shop-link" rel="noopener">{{ $t('Privacy Policy') }}</a>
                    <a v-if="shop.staff_login_url" :href="shop.staff_login_url" class="shop-link">{{ $t('Staff sign-in') }}</a>
                </span>
            </div>
        </footer>
    </div>
</template>

<script setup>
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import { IconScan, IconShoppingBag } from '@tabler/icons-vue'
import ShopLanguageSwitch from '../Components/ShopLanguageSwitch.vue'
import { useShopCart } from '../Composables/useShopCart.js'
import { readableTextColor } from '../Composables/shopUi.js'

defineOptions({ name: 'ShopLayout' })

defineProps({
    title: { type: String, default: '' },
})

const shop = computed(() => usePage().props.shop)
const { count } = useShopCart()

// Scanner erst laden, wenn er gebraucht wird (Kamera und Code-Erkennung sind groß)
const ShopScanModal = defineAsyncComponent(() => import('../Components/ShopScanModal.vue'))
const scanTypes = computed(() => shop.value.scan_types ?? [])
const scanOpen = ref(false)
// andere Seiten (Artikelseite nach dem Hinzufügen) können den Scanner über ein Ereignis öffnen
const openScan = () => { scanOpen.value = true }
onMounted(() => window.addEventListener('shop:open-scan', openScan))
onBeforeUnmount(() => window.removeEventListener('shop:open-scan', openScan))

// Farben und Schrift aus den Shop-Einstellungen als CSS-Variablen für alle Shop-Seiten.
// Die Textfarbe auf den Markenfarben wird berechnet, damit auch helle Farben lesbar bleiben.
const brandStyle = computed(() => ({
    '--shop-primary': shop.value.primary_color,
    '--shop-secondary': shop.value.secondary_color,
    '--shop-on-primary': readableTextColor(shop.value.primary_color),
    '--shop-on-secondary': readableTextColor(shop.value.secondary_color),
    ...(shop.value.font_family ? { fontFamily: shop.value.font_family } : {}),
}))
</script>

<style>
/* Bausteine des Shops im CI von artwork (»Bühnenlicht«): Band, Karten, Overlines, Knöpfe.
   In der Ebene components, damit Tailwind-Klassen wie lg:hidden oder px-3! weiter Vorrang haben.
   Die zwei Markenfarben aus den Einstellungen ersetzen Band (--shop-primary) und Akzent (--shop-secondary). */
@layer components {
    .shop-band {
        border-radius: var(--radius-lg);
        background-color: var(--shop-primary);
        color: var(--shop-on-primary);
        box-shadow: inset 0 1px 0 rgb(255 255 255 / 0.06);
    }
    .shop-band-tile {
        display: inline-flex;
        width: 2.25rem;
        height: 2.25rem;
        flex-shrink: 0;
        align-items: center;
        justify-content: center;
        border-radius: var(--radius-md);
        background-color: color-mix(in srgb, var(--shop-on-primary) 10%, transparent);
    }
    .shop-band-muted { color: color-mix(in srgb, var(--shop-on-primary) 68%, transparent); }

    .shop-card {
        border: 1px solid var(--color-border-subtle);
        border-radius: var(--radius-lg);
        background-color: var(--color-surface);
        box-shadow: var(--shadow-raised);
    }
    .shop-card-header {
        border-bottom: 1px solid var(--color-border-subtle);
        border-radius: var(--radius-lg) var(--radius-lg) 0 0;
        background-color: var(--color-surface-header);
        padding: 0.75rem 1rem;
    }
    .shop-overline {
        font-family: var(--font-lexend);
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--shop-secondary);
    }
    .shop-link {
        color: var(--shop-secondary);
        text-decoration: underline;
        text-underline-offset: 2px;
    }
    .shop-link:hover { filter: brightness(0.85); }

    /* Knöpfe wie BaseUIButton: 6px-Radius, 13px, auf dem Smartphone 44px hoch (Fingerbedienung) */
    .shop-button {
        display: inline-flex;
        min-height: 2.75rem;
        cursor: pointer;
        user-select: none;
        align-items: center;
        justify-content: center;
        gap: 0.375rem;
        border: 1px solid transparent;
        border-radius: var(--radius-md);
        padding: 0 0.875rem;
        font-size: 14px;
        font-weight: 500;
        line-height: 1.25rem;
        transition: background-color 150ms ease-out, border-color 150ms ease-out, filter 150ms ease-out;
    }
    .shop-button:disabled { cursor: not-allowed; opacity: 0.55; }
    .shop-button:focus-visible { outline: 2px solid var(--shop-secondary); outline-offset: 2px; }
    .shop-button-primary { background-color: var(--shop-primary); color: var(--shop-on-primary); }
    .shop-button-accent { background-color: var(--shop-secondary); color: var(--shop-on-secondary); }
    .shop-button-primary:hover:not(:disabled),
    .shop-button-accent:hover:not(:disabled) { filter: brightness(1.12); }
    .shop-button-secondary {
        border-color: var(--color-border);
        background-color: var(--color-surface);
        color: var(--color-text);
    }
    .shop-button-secondary:hover:not(:disabled) { background-color: var(--color-surface-sunken); }
    /* auf dem Band: transluzent wie die Band-Knöpfe der Hauptseiten */
    .shop-button-band {
        background-color: color-mix(in srgb, var(--shop-on-primary) 10%, transparent);
        color: var(--shop-on-primary);
    }
    .shop-button-band:hover:not(:disabled) { background-color: color-mix(in srgb, var(--shop-on-primary) 18%, transparent); }

    .shop-counter {
        display: inline-flex;
        min-width: 1.25rem;
        height: 1.25rem;
        align-items: center;
        justify-content: center;
        border-radius: var(--radius-pill);
        background-color: var(--shop-secondary);
        padding: 0 0.375rem;
        font-size: 11px;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        color: var(--shop-on-secondary);
    }

    /* gewählter Zustand (Kategorie, Filter): helle Tönung der Akzentfarbe wie accent-50/accent-700 */
    .shop-selected {
        border-color: color-mix(in srgb, var(--shop-secondary) 35%, white);
        background-color: color-mix(in srgb, var(--shop-secondary) 10%, white);
        color: color-mix(in srgb, var(--shop-secondary) 85%, black);
    }

    @media (min-width: 640px) {
        .shop-button { min-height: 2rem; font-size: 13px; padding: 0 0.75rem; }
    }
    @media (prefers-reduced-motion: reduce) {
        .shop-button { transition: none; }
    }
}
</style>
