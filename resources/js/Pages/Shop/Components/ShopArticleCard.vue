<template>
    <article class="shop-card group flex min-w-0 flex-col overflow-hidden transition-shadow duration-150 hover:shadow-card motion-reduce:transition-none">
        <Link :href="articleUrl" class="block aspect-[4/5] overflow-hidden border-b border-border-hairline bg-surface-sunken" tabindex="-1" aria-hidden="true">
            <img
                v-if="article.images.length"
                :src="'/storage/' + article.images[0].thumbnail"
                alt=""
                loading="lazy"
                decoding="async"
                class="size-full object-cover transition-transform duration-300 group-hover:scale-[1.03] motion-reduce:transition-none"
            />
            <div v-else class="flex size-full items-center justify-center text-border">
                <IconHanger class="size-10" stroke-width="1" />
            </div>
        </Link>
        <div class="flex min-w-0 grow flex-col gap-1.5 p-3 sm:p-3.5">
            <p v-if="article.category" class="shop-overline truncate">
                {{ [article.category, article.sub_category].filter(Boolean).join(' · ') }}
            </p>
            <component :is="heading" class="break-words font-lexend text-sm font-semibold leading-snug text-text sm:text-[15px]">
                <Link :href="articleUrl" class="hover:underline">{{ article.name }}</Link>
            </component>
            <ShopPrice :price="article.price" />
            <div><ShopAvailability :availability="article.availability" /></div>
            <div class="mt-auto pt-2">
                <button
                    type="button"
                    class="shop-button w-full px-2!"
                    :class="inCart > 0 ? 'shop-button-accent' : 'shop-button-secondary'"
                    :aria-label="inCart > 0
                        ? $t('{name}: {count} in cart, add one more', { name: article.name, count: inCart })
                        : $t('Add {name} to cart', { name: article.name })"
                    @click="add(article.id)"
                >
                    <component :is="inCart > 0 ? IconCheck : IconShoppingBagPlus" class="size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
                    <!-- schmale Kacheln auf dem Smartphone: kurze Beschriftung, die nicht abgeschnitten wird -->
                    <span class="truncate sm:hidden">{{ inCart > 0 ? $t('{count} selected', { count: inCart }) : $t('Add') }}</span>
                    <span class="hidden truncate sm:inline">{{ inCart > 0 ? $t('In cart ({count})', { count: inCart }) : $t('Add to cart') }}</span>
                </button>
            </div>
        </div>
    </article>
</template>

<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { IconCheck, IconHanger, IconShoppingBagPlus } from '@tabler/icons-vue'
import ShopAvailability from './ShopAvailability.vue'
import ShopPrice from './ShopPrice.vue'
import { useShopCart } from '../Composables/useShopCart.js'

defineOptions({ name: 'ShopArticleCard' })

const props = defineProps({
    /** Überschriftenebene des Artikelnamens (h3 unter einer eigenen Abschnittsüberschrift) */
    heading: { type: String, default: 'h2' },
    article: { type: Object, required: true },
    /** { start_date, end_date } des aktuell gewählten Zeitraums, falls gesetzt */
    period: { type: Object, default: () => ({}) },
})

const { add, quantityOf } = useShopCart()
const inCart = computed(() => quantityOf(props.article.id))

const articleUrl = computed(() => route('shop.articles.show', {
    article: props.article.id,
    ...(props.period?.start_date ? { start_date: props.period.start_date, end_date: props.period.end_date } : {}),
}))
</script>
