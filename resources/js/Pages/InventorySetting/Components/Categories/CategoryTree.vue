<template>
    <nav class="rounded-lg border border-border-subtle bg-surface shadow-raised" :aria-label="$t('Categories')">
        <div class="border-b border-border-subtle p-3">
            <BaseInput
                id="category-tree-search"
                v-model="query"
                label="Search categories"
                :show-label="false"
                :placeholder="$t('Search categories')"
            />
        </div>

        <ul class="max-h-64 overflow-y-auto p-1.5 lg:max-h-[70vh]">
            <li v-for="node in visibleNodes" :key="node.key">
                <div
                    class="group flex items-center rounded-md"
                    :class="isCategorySelected(node) && !selectedSubUid ? 'bg-accent-50' : 'hover:bg-surface-sunken'"
                >
                    <button
                        type="button"
                        class="shrink-0 rounded p-1 text-text-subtle hover:text-text"
                        :class="node.subs.length === 0 ? 'invisible' : ''"
                        :aria-label="isExpanded(node) ? $t('Collapse') : $t('Expand')"
                        :aria-expanded="isExpanded(node)"
                        @click="toggle(node)"
                    >
                        <PropertyIcon
                            name="IconChevronRight"
                            class="size-4 transition-transform duration-150"
                            :class="isExpanded(node) ? 'rotate-90' : ''"
                            aria-hidden="true"
                        />
                    </button>
                    <button
                        type="button"
                        class="flex min-w-0 flex-1 items-center gap-2 py-1.5 pr-2 text-left text-sm"
                        :class="isCategorySelected(node) ? 'font-semibold text-text' : 'text-text'"
                        :aria-current="isCategorySelected(node) && !selectedSubUid ? 'true' : undefined"
                        @click="$emit('select', {categoryKey: node.key})"
                    >
                        <span class="min-w-0 flex-1 truncate" :class="node.name ? '' : 'italic text-text-subtle'" :title="node.name">
                            {{ node.name || $t('New category') }}
                        </span>
                        <span
                            v-if="isCategorySelected(node) && dirty"
                            class="size-2 shrink-0 rounded-full bg-warning"
                            :title="$t('You have unsaved changes')"
                        ></span>
                        <span class="shrink-0 rounded bg-surface-sunken px-1.5 text-xs text-text-subtle tabular-nums" :title="$t('Articles')">
                            {{ node.articles }}
                        </span>
                    </button>
                </div>

                <ul v-if="isExpanded(node)" class="mb-1 ml-5 border-l border-border-subtle pl-1.5">
                    <li v-for="sub in node.subs" :key="sub.key">
                        <button
                            type="button"
                            class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm"
                            :class="isSubSelected(node, sub) ? 'bg-accent-50 font-semibold text-text' : 'text-text hover:bg-surface-sunken'"
                            :aria-current="isSubSelected(node, sub) ? 'true' : undefined"
                            @click="$emit('select', {categoryKey: node.key, subUid: sub.uid, subId: sub.id})"
                        >
                            <span class="min-w-0 flex-1 truncate" :class="sub.name ? '' : 'italic text-text-subtle'" :title="sub.name">
                                {{ sub.name || $t('New sub-category') }}
                            </span>
                            <span class="shrink-0 rounded bg-surface-sunken px-1.5 text-xs text-text-subtle tabular-nums" :title="$t('Articles')">
                                {{ sub.articles }}
                            </span>
                        </button>
                    </li>
                    <li v-if="isCategorySelected(node)">
                        <button
                            type="button"
                            class="flex w-full items-center gap-1.5 rounded-md px-2 py-1.5 text-left text-xs font-medium text-text-subtle hover:bg-surface-sunken hover:text-text"
                            @click="$emit('add-sub')"
                        >
                            <PropertyIcon name="IconPlus" class="size-3.5" aria-hidden="true" />
                            {{ $t('Add sub-category') }}
                        </button>
                    </li>
                </ul>
            </li>

            <li v-if="visibleNodes.length === 0" class="px-2.5 py-3 text-sm text-text-subtle">
                {{ query ? $t('No category matches your search.') : $t('No categories yet.') }}
            </li>
        </ul>
    </nav>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'

defineOptions({name: 'CategoryTree'})

const props = defineProps({
    /** Kategorien vom Server */
    categories: {type: Array, default: () => []},
    /** Entwurf der gewählten Kategorie: der Baum zeigt für sie den Stand des Entwurfs */
    draft: {type: Object, default: null},
    /** ID der gewählten Kategorie oder 'new' */
    selectedKey: {type: [Number, String, null], default: null},
    selectedSubUid: {type: [String, null], default: null},
    dirty: {type: Boolean, default: false},
})

defineEmits(['select', 'add-sub'])

const query = ref('')
const expandedKeys = ref(new Set())

const nodes = computed(() => {
    const fromServer = props.categories.map((category) => {
        const isSelected = category.id === props.selectedKey && props.draft
        const serverSubs = category.subcategories ?? []
        return {
            key: category.id,
            name: isSelected ? props.draft.name : category.name,
            articles: category.articles_count ?? 0,
            subs: isSelected
                ? props.draft.subcategories.map((sub) => ({
                    key: sub.uid,
                    uid: sub.uid,
                    id: sub.id,
                    name: sub.name,
                    articles: serverSubs.find((serverSub) => serverSub.id === sub.id)?.articles_count ?? 0,
                }))
                : serverSubs.map((sub) => ({
                    key: 'id-' + sub.id,
                    uid: null,
                    id: sub.id,
                    name: sub.name,
                    articles: sub.articles_count ?? 0,
                })),
        }
    })

    if (props.selectedKey === 'new' && props.draft) {
        fromServer.unshift({
            key: 'new',
            name: props.draft.name,
            articles: 0,
            subs: props.draft.subcategories.map((sub) => ({
                key: sub.uid, uid: sub.uid, id: null, name: sub.name, articles: 0,
            })),
        })
    }

    return fromServer
})

const needle = computed(() => query.value.trim().toLowerCase())

const visibleNodes = computed(() => {
    if (!needle.value) {
        return nodes.value
    }
    return nodes.value
        .map((node) => {
            const nameHit = String(node.name ?? '').toLowerCase().includes(needle.value)
            const subHits = node.subs.filter((sub) => String(sub.name ?? '').toLowerCase().includes(needle.value))
            if (!nameHit && subHits.length === 0) {
                return null
            }
            // Treffer im Kategorienamen zeigt alle Unterkategorien, sonst nur die passenden
            return {...node, subs: nameHit ? node.subs : subHits}
        })
        .filter(Boolean)
})

const isCategorySelected = (node) => node.key === props.selectedKey
const isSubSelected = (node, sub) => isCategorySelected(node) && sub.uid !== null && sub.uid === props.selectedSubUid

// Beim Suchen sind alle Treffer aufgeklappt; die gewählte Kategorie immer
const isExpanded = (node) => !!needle.value || isCategorySelected(node) || expandedKeys.value.has(node.key)

const toggle = (node) => {
    if (isCategorySelected(node)) {
        return
    }
    const next = new Set(expandedKeys.value)
    next.has(node.key) ? next.delete(node.key) : next.add(node.key)
    expandedKeys.value = next
}

// Eine einmal gewählte Kategorie bleibt aufgeklappt, wenn man zur nächsten wechselt
watch(() => props.selectedKey, (key, previous) => {
    if (previous !== null && previous !== undefined && previous !== 'new') {
        expandedKeys.value = new Set(expandedKeys.value).add(previous)
    }
})
</script>
