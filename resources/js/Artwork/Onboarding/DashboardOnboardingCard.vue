<template>
    <BaseCard v-if="card" elevation="flat" class="mt-4" data-testid="dashboard-onboarding">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border-subtle px-4 py-3">
            <div class="min-w-0">
                <h2 class="font-lexend text-[15px] font-semibold text-text">
                    {{ card === 'setup' ? $t('Set up your house') : $t('Your first steps in artwork') }}
                </h2>
                <p class="mt-0.5 text-xs text-text-muted">
                    {{ card === 'setup'
                        ? $t('These steps make artwork usable for your colleagues. The status is read live.')
                        : $t('A short tour of the pages you will use most. You can hide this card at any time.') }}
                </p>
            </div>
            <div class="flex shrink-0 items-center gap-3">
                <BaseChip v-if="card === 'setup'" :variant="progress.open === 0 ? 'success' : 'warning'">
                    {{ $t('{done} of {total} done', {done: progress.done, total: progress.total}) }}
                </BaseChip>
                <button
                    type="button"
                    class="text-xs font-medium text-text-muted underline-offset-2 hover:text-text hover:underline"
                    @click="hide"
                >
                    {{ $t('Hide') }}
                </button>
            </div>
        </div>

        <div
            v-if="card === 'setup'"
            class="h-1 bg-surface-sunken"
            role="progressbar"
            :aria-valuenow="progress.percent"
            aria-valuemin="0"
            aria-valuemax="100"
        >
            <div class="h-1 bg-success transition-[width] duration-300" :style="{width: progress.percent + '%'}" />
        </div>

        <ol class="divide-y divide-border-subtle">
            <li v-for="(item, index) in items" :key="item.key" class="flex items-start gap-3 px-4 py-3">
                <span
                    class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                    :class="markerClass(item)"
                >
                    <IconCheck v-if="item.done" class="size-3.5" aria-hidden="true" />
                    <template v-else>{{ index + 1 }}</template>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-text">
                        {{ item.title }}
                        <span v-if="item.optional" class="ml-1 text-xs font-normal text-text-subtle">({{ $t('optional') }})</span>
                    </p>
                    <p class="text-xs leading-5 text-text-muted">{{ item.detail }}</p>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1 sm:flex-row sm:items-center sm:gap-3">
                    <a
                        :href="manualHref(item.manual)"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center gap-1 text-xs text-text-muted underline-offset-2 hover:text-text hover:underline"
                    >
                        <IconBook2 class="size-3.5" aria-hidden="true" />
                        {{ $t('User manual') }}
                    </a>
                    <Link
                        v-if="item.href"
                        :href="item.href"
                        class="inline-flex items-center gap-1 text-xs font-medium text-accent-600 hover:underline"
                    >
                        {{ item.actionLabel }}
                        <IconArrowRight class="size-3.5" aria-hidden="true" />
                    </Link>
                </div>
            </li>
        </ol>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-border-subtle bg-surface-sunken px-4 py-2.5 text-xs text-text-muted">
            <IconBook2 class="size-4 shrink-0" aria-hidden="true" />
            <template v-if="card === 'setup'">
                <span>{{ $t('The manual explains the setup step by step:') }}</span>
                <a :href="manualHref('start/setup-guide')" target="_blank" rel="noopener" class="font-medium text-accent-600 hover:underline">
                    {{ $t('Setup guide for administrators') }}
                </a>
            </template>
            <template v-else>
                <span>{{ $t('The manual has a short introduction for every role:') }}</span>
                <a :href="manualHref('start/roles')" target="_blank" rel="noopener" class="font-medium text-accent-600 hover:underline">
                    {{ $t('Getting started by role') }}
                </a>
            </template>
        </div>
    </BaseCard>
</template>

<script setup>
import {computed, ref} from 'vue'
import {Link, usePage} from '@inertiajs/vue3'
import {IconArrowRight, IconBook2, IconCheck} from '@tabler/icons-vue'
import BaseCard from '@/Artwork/Cards/BaseCard.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import {manualUrl} from '@/Helper/manualLinks.js'
import {dismiss, setupProgress, visibleOnboardingCard} from '@/Artwork/Onboarding/onboardingCard.js'

/**
 * Einstieg auf dem Dashboard: Admins sehen die Einrichtung des Hauses mit Live-Status, neue Personen
 * ihre ersten Schritte (Daten aus DashboardOnboardingService, Texte bereits übersetzt). Jede Zeile führt
 * auf die Seite und ins Handbuch. „Ausblenden“ gilt je Konto und Gerät.
 */
defineOptions({name: 'DashboardOnboardingCard'})

const props = defineProps({
    /** {setupChecklist: Array|null, firstSteps: Array|null} */
    onboarding: {type: Object, default: null},
})

const page = usePage()
const userId = computed(() => page.props?.auth?.user?.id)
const storage = typeof window === 'undefined' ? null : window.localStorage
const hidden = ref(false)

const card = computed(() => (hidden.value ? null : visibleOnboardingCard(props.onboarding, storage, userId.value)))
const items = computed(() => (card.value === 'setup' ? props.onboarding.setupChecklist : props.onboarding?.firstSteps) ?? [])
const progress = computed(() => setupProgress(props.onboarding?.setupChecklist))

const manualHref = (path) => manualUrl(path, page.props?.locale ?? document.documentElement.lang)

// grün = erledigt, gelb = offener Pflichtpunkt, grau = freiwillig oder reiner Hinweis
const markerClass = (item) => {
    if (item.done) return 'bg-success-surface text-success'
    if (card.value === 'setup' && !item.optional) return 'bg-warning-surface text-warning'
    return 'bg-surface-sunken text-text-muted'
}

function hide() {
    dismiss(storage, card.value, userId.value)
    hidden.value = true
}
</script>
