<template>
    <section class="mt-16">
        <h3 class="text-xl font-semibold tracking-tight text-text">{{ $t('Permissions of the team') }}</h3>
        <p class="mt-1 text-sm text-text-muted">
            {{ $t('All members inherit these permissions in addition to their own. A change applies to all members immediately. Whoever leaves the team loses them again.') }}
        </p>
        <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
            <span v-if="saveState === 'saving'" class="inline-flex items-center gap-1.5 text-text-muted">
                <PropertyIcon name="IconLoader2" class="size-3.5 animate-spin" /> {{ $t('Saving…') }}
            </span>
            <span v-else-if="saveState === 'saved'" class="inline-flex items-center gap-1.5 text-success">
                <PropertyIcon name="IconCheck" class="size-3.5" /> {{ $t('Saved at {time}', { time: savedAt }) }}
            </span>
            <span v-else-if="saveState === 'error'" class="inline-flex items-center gap-1.5 text-danger">
                <PropertyIcon name="IconAlertTriangle" class="size-3.5" /> {{ $t('Saving failed – please reload the page and try again.') }}
            </span>
            <span v-if="!canEdit" class="text-text-subtle">{{ $t('Only artwork admins can change the permissions of a team.') }}</span>
            <span v-if="canEdit && lastChange" class="text-text-subtle">
                {{ $t('Last changed by {name} on {date}', { name: lastChange.causer?.name ?? $t('System'), date: formatDate(lastChange.at) }) }}
            </span>
            <button
                v-if="canEdit"
                type="button"
                class="text-text-subtle underline underline-offset-2 hover:text-text"
                @click="historyOpen = !historyOpen"
            >
                {{ historyOpen ? $t('Hide history') : $t('Show history') }}
            </button>
        </p>

        <!-- Änderungsverlauf: wer hat wann welche Rechte des Teams hinzugefügt oder entfernt -->
        <div v-if="historyOpen" class="mt-4 rounded-2xl border border-border-subtle bg-white">
            <div class="flex items-center justify-between px-5 py-3">
                <h4 class="text-sm font-semibold text-text">{{ $t('Change history') }}</h4>
                <span class="text-xs text-text-subtle">{{ $t('{count} entries', { count: history.length }) }}</span>
            </div>
            <ul class="divide-y divide-border-subtle border-t border-border-subtle">
                <li v-for="entry in history" :key="entry.id" class="grid gap-1 px-5 py-3 text-sm sm:grid-cols-[180px_1fr]">
                    <div class="text-xs text-text-muted">
                        <span class="block text-text">{{ entry.causer?.name ?? $t('System') }}</span>
                        <span>{{ formatDate(entry.at) }}</span>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <span v-for="name in entry.added" :key="'a' + name" class="rounded-md bg-success-surface px-2 py-0.5 text-xs text-success">+ {{ $t(titleOf(name)) }}</span>
                        <span v-for="name in entry.removed" :key="'r' + name" class="rounded-md bg-danger-surface px-2 py-0.5 text-xs text-danger">− {{ $t(titleOf(name)) }}</span>
                    </div>
                </li>
                <li v-if="!history.length" class="px-5 py-4 text-sm text-text-subtle">{{ $t('No changes recorded yet.') }}</li>
            </ul>
        </div>

        <div class="mt-6">
            <PermissionCatalogEditor
                v-model="permissions"
                :catalog="catalog"
                :presets="canEdit ? presets : []"
                :readonly="!canEdit"
                :show-explainer="false"
                compact
                @change="save"
            />
        </div>

        <!-- Besondere Zugriffe außerhalb des Rechtekatalogs -->
        <h3 class="mt-12 text-xl font-semibold tracking-tight text-text">{{ $t('Special access of the team') }}</h3>
        <p class="mt-1 text-sm text-text-muted">
            {{ $t('Where this team has access that not everyone has: restricted components, project tabs, rooms and inventory tags. These are set at the respective place and listed here for overview.') }}
        </p>
        <p v-if="!hasAccess" class="mt-4 rounded-2xl border border-dashed border-border px-4 py-5 text-sm text-text-subtle">
            {{ $t('This team has no special access.') }}
        </p>
        <div v-else class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
            <div v-if="access.components?.length" class="rounded-2xl border border-border-subtle bg-white p-4">
                <h4 class="text-sm font-semibold text-text">{{ $t('Components') }}</h4>
                <ul class="mt-2 space-y-1.5">
                    <li v-for="component in access.components" :key="component.id" class="flex items-center justify-between gap-3 text-sm">
                        <span class="text-text">{{ component.name }}</span>
                        <span class="shrink-0 rounded-md bg-surface-sunken px-2 py-0.5 text-[11px] font-medium text-text-muted">
                            {{ component.access === 'edit' ? $t('View and edit') : $t('View only') }}
                        </span>
                    </li>
                </ul>
            </div>
            <div v-if="access.project_tabs?.length" class="rounded-2xl border border-border-subtle bg-white p-4">
                <h4 class="text-sm font-semibold text-text">{{ $t('Project tabs') }}</h4>
                <ul class="mt-2 space-y-1.5">
                    <li v-for="tab in access.project_tabs" :key="tab.id" class="flex items-center justify-between gap-3 text-sm">
                        <span class="text-text">{{ tab.name }}</span>
                        <span class="shrink-0 rounded-md bg-surface-sunken px-2 py-0.5 text-[11px] font-medium text-text-muted">
                            {{ tab.access === 'edit' ? $t('May edit the whole tab') : $t('Visible') }}
                        </span>
                    </li>
                </ul>
            </div>
            <div v-if="access.rooms?.length" class="rounded-2xl border border-border-subtle bg-white p-4">
                <h4 class="text-sm font-semibold text-text">{{ $t('Rooms') }}</h4>
                <ul class="mt-2 space-y-1.5">
                    <li v-for="room in access.rooms" :key="room.id" class="flex items-center justify-between gap-3 text-sm">
                        <span class="text-text">{{ room.name }}</span>
                        <span class="shrink-0 rounded-md bg-surface-sunken px-2 py-0.5 text-[11px] font-medium text-text-muted">
                            {{ room.is_admin ? $t('Room administration') : $t('May request') }}
                        </span>
                    </li>
                </ul>
            </div>
            <div v-if="access.inventory_tags?.length" class="rounded-2xl border border-border-subtle bg-white p-4">
                <h4 class="text-sm font-semibold text-text">{{ $t('Inventory tags') }}</h4>
                <ul class="mt-2 space-y-1.5">
                    <li v-for="tag in access.inventory_tags" :key="tag.id" class="text-sm text-text">{{ tag.name }}</li>
                </ul>
            </div>
        </div>
    </section>
</template>

<script setup>
/**
 * Berechtigungs-Gruppe auf der Team-Seite: Rechte, die alle Mitglieder erben (Admins ändern sie, alle anderen
 * sehen sie), der Änderungsverlauf und die besonderen Zugriffe des Teams außerhalb des Rechtekatalogs.
 */
import { computed, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import PermissionCatalogEditor from '@/Artwork/Permissions/PermissionCatalogEditor.vue'

const props = defineProps({
    departmentId: { type: Number, required: true },
    /** Rechtenamen des Teams */
    teamPermissions: { type: Array, default: () => [] },
    /** Payload von PermissionCatalogPresenter::present() */
    catalog: { type: Object, required: true },
    canEdit: { type: Boolean, default: false },
    history: { type: Array, default: () => [] },
    presets: { type: Array, default: () => [] },
    /** { components, project_tabs, rooms, inventory_tags } */
    access: { type: Object, default: () => ({}) },
})

const permissions = ref([...props.teamPermissions])
const historyOpen = ref(false)
const saveState = ref('idle')
const savedAt = ref('')

watch(() => props.teamPermissions, (names) => { permissions.value = [...names] })

const lastChange = computed(() => props.history[0] ?? null)
const hasAccess = computed(() => ['components', 'project_tabs', 'rooms', 'inventory_tags']
    .some((key) => (props.access?.[key] ?? []).length > 0))

const titles = computed(() => {
    const map = {}
    for (const module of props.catalog?.modules ?? []) {
        for (const list of ['tiers', 'extras', 'advanced']) {
            for (const def of module[list] ?? []) map[def.name] = def.title
        }
    }
    return map
})
const titleOf = (name) => titles.value[name] ?? name

const formatDate = (iso) => {
    if (!iso) return ''
    const date = new Date(iso)
    const pad = (n) => String(n).padStart(2, '0')
    return `${pad(date.getDate())}.${pad(date.getMonth() + 1)}.${date.getFullYear()} ${pad(date.getHours())}:${pad(date.getMinutes())}`
}

function save() {
    if (!props.canEdit) return
    saveState.value = 'saving'
    router.patch(
        route('departments.permissions.update', { department: props.departmentId }),
        { permissions: permissions.value },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['team_permissions', 'permission_history', 'flash'],
            onSuccess: (page) => {
                if (page.props.flash?.error) {
                    saveState.value = 'error'
                    return
                }
                const now = new Date()
                savedAt.value = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`
                saveState.value = 'saved'
            },
            onError: () => { saveState.value = 'error' },
        }
    )
}
</script>
