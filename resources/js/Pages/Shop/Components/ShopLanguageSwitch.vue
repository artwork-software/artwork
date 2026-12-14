<template>
    <div v-if="locales.length > 1" ref="root" class="relative" @keydown.esc="close(true)">
        <button
            ref="trigger"
            type="button"
            class="shop-button shop-button-secondary gap-1! px-2.5!"
            aria-haspopup="true"
            :aria-expanded="open"
            :aria-label="$t('Language: {language}', { language: currentName })"
            @click="open = !open"
        >
            <IconLanguage class="size-[18px]" stroke-width="1.5" aria-hidden="true" />
            <span class="text-xs font-semibold uppercase" aria-hidden="true">{{ locale }}</span>
        </button>
        <ul
            v-if="open"
            class="absolute right-0 z-40 mt-1 min-w-40 rounded-lg border border-border-subtle bg-surface p-1 shadow-overlay"
        >
            <li v-for="option in locales" :key="option.code">
                <button
                    type="button"
                    class="flex min-h-11 w-full items-center justify-between gap-3 rounded-md px-3 text-left text-sm sm:min-h-8"
                    :class="option.code === locale ? 'shop-selected font-medium' : 'text-text hover:bg-surface-hover'"
                    :lang="option.code"
                    :aria-current="option.code === locale ? 'true' : undefined"
                    @click="choose(option.code)"
                >
                    {{ option.name }}
                    <IconCheck v-if="option.code === locale" class="size-4" stroke-width="2" aria-hidden="true" />
                </button>
            </li>
        </ul>
    </div>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { IconCheck, IconLanguage } from '@tabler/icons-vue'

defineOptions({ name: 'ShopLanguageSwitch' })

const { locale } = useI18n()
// von app-shop.js bereitgestellt: lädt die Texte der Sprache nach, schaltet um und merkt die Wahl am Server
const switchLocale = inject('shopSwitchLocale', async () => {})

const locales = computed(() => usePage().props.supportedLocales ?? [])
const currentName = computed(() => locales.value.find((option) => option.code === locale.value)?.name ?? locale.value)

const open = ref(false)
const root = ref(null)
const trigger = ref(null)

const close = (focusTrigger = false) => {
    open.value = false
    if (focusTrigger) {
        trigger.value?.focus()
    }
}

const choose = async (code) => {
    close(true)
    if (code !== locale.value) {
        await switchLocale(code)
    }
}

const onOutsideClick = (event) => {
    if (open.value && root.value && !root.value.contains(event.target)) {
        close()
    }
}

onMounted(() => document.addEventListener('click', onOutsideClick))
onBeforeUnmount(() => document.removeEventListener('click', onOutsideClick))
</script>
