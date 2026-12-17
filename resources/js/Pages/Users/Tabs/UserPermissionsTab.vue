<template>
    <div>
        <!-- Kopf -->
        <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <h2 class="text-2xl font-semibold tracking-tight text-text">{{ $t('User rights') }}</h2>
                <p class="mt-1 text-sm text-text-muted">
                    {{ $t('Permissions are grouped by module in the order of the main menu. Click a permission to see what it unlocks.') }}
                </p>
                <!-- Speicherstatus + letzte Änderung -->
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
                    <span v-if="lastChange" class="text-text-subtle">
                        {{ $t('Last changed by {name} on {date}', { name: lastChange.causer?.name ?? $t('System'), date: formatDate(lastChange.at) }) }}
                        <button type="button" class="ml-1 underline underline-offset-2 hover:text-text" @click="historyOpen = !historyOpen">
                            {{ historyOpen ? $t('Hide history') : $t('Show history') }}
                        </button>
                    </span>
                </p>
            </div>

            <!-- artwork-Admin -->
            <div class="rounded-2xl border px-4 py-3" :class="isAdmin ? 'border-accent-200 bg-accent-50' : 'border-border-subtle bg-white'">
                <label class="flex cursor-pointer items-start gap-3">
                    <input
                        type="checkbox"
                        class="mt-1 h-4 w-4 rounded border-border text-accent-600 focus:ring-accent-600"
                        :checked="isAdmin"
                        @change="onAdminToggle($event)"
                    />
                    <span>
                        <span class="block text-sm font-semibold text-text">{{ $t('artwork admin') }}</span>
                        <span class="block text-xs text-text-muted">
                            {{ $t('Has every permission in every module, including disabled modules and all settings. Use sparingly.') }}
                        </span>
                    </span>
                </label>
            </div>
        </div>

        <!-- Änderungsverlauf -->
        <div v-if="historyOpen" class="mb-6 rounded-2xl border border-border-subtle bg-white">
            <div class="flex items-center justify-between px-5 py-3">
                <h3 class="text-sm font-semibold text-text">{{ $t('Change history') }}</h3>
                <span class="text-xs text-text-subtle">{{ $t('{count} entries', { count: permission_history.length }) }}</span>
            </div>
            <ul class="divide-y divide-border-subtle border-t border-border-subtle">
                <li v-for="entry in permission_history" :key="entry.id" class="grid gap-1 px-5 py-3 text-sm sm:grid-cols-[180px_1fr]">
                    <div class="text-xs text-text-muted">
                        <span class="block text-text">{{ entry.causer?.name ?? $t('System') }}</span>
                        <span>{{ formatDate(entry.at) }}</span>
                        <span v-if="entry.source" class="block text-text-subtle">{{ $t(sourceLabel(entry.source)) }}</span>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <span v-for="role in entry.roles_added" :key="'ra' + role" class="rounded-md bg-accent-50 px-2 py-0.5 text-xs font-medium text-accent-700">+ {{ $t(role) }}</span>
                        <span v-for="role in entry.roles_removed" :key="'rr' + role" class="rounded-md bg-danger-surface px-2 py-0.5 text-xs font-medium text-danger">− {{ $t(role) }}</span>
                        <span v-for="name in entry.added" :key="'a' + name" class="rounded-md bg-success-surface px-2 py-0.5 text-xs text-success">+ {{ $t(titleOf(name)) }}</span>
                        <span v-for="name in entry.removed" :key="'r' + name" class="rounded-md bg-danger-surface px-2 py-0.5 text-xs text-danger">− {{ $t(titleOf(name)) }}</span>
                    </div>
                </li>
                <li v-if="!permission_history.length" class="px-5 py-4 text-sm text-text-subtle">{{ $t('No changes recorded yet.') }}</li>
            </ul>
        </div>

        <div v-if="isAdmin" class="mb-6 rounded-2xl border border-dashed border-border px-4 py-3 text-sm text-text-muted">
            {{ $t('This person is an artwork admin. Individual permissions below are stored but not needed – they take effect again if the admin role is removed.') }}
        </div>

        <!-- Berechtigungs-Gruppen: Rechte aus Teams kommen zu den eigenen hinzu -->
        <div v-if="inheritingTeams.length" class="mb-6 rounded-2xl border border-accent-200 bg-accent-50 px-4 py-3 text-sm text-text-muted">
            <p>
                {{ $t('This person also inherits permissions from these teams. They are marked at each permission and can only be changed in the team.') }}
            </p>
            <div class="mt-2 flex flex-wrap gap-1.5">
                <Link
                    v-for="team in inheritingTeams"
                    :key="team.id"
                    :href="route('departments.show', { department: team.id })"
                    class="inline-flex items-center gap-1 rounded-md bg-white px-2 py-0.5 text-xs font-medium text-accent-700 ring-1 ring-accent-200 hover:bg-accent-50"
                >
                    <PropertyIcon name="IconUsersGroup" class="size-3.5" />
                    {{ team.name }}
                </Link>
            </div>
        </div>

        <PermissionCatalogEditor
            v-model="permissions"
            :catalog="catalog"
            :presets="permission_presets"
            :people="colleagues"
            :module-settings-url="moduleSettingsUrl"
            :inherited="inheritedPermissions"
            show-sources
            @change="savePermissions"
        />

        <!-- Gefahrenzone -->
        <div class="mt-10 rounded-3xl border border-danger-border bg-danger-surface p-5">
            <div class="flex items-center justify-between">
                <div>
                    <h4 class="text-sm font-semibold text-danger">{{ $t('Permanently delete user') }}</h4>
                    <p class="mt-0.5 text-xs text-danger">{{ $t('This action cannot be undone.') }}</p>
                </div>
                <button
                    type="button"
                    class="rounded-full border border-danger-border bg-white px-4 py-2 text-sm font-medium text-danger transition hover:bg-danger-surface"
                    @click="deletingUser = true"
                >
                    {{ $t('Delete user') }}
                </button>
            </div>
        </div>

        <!-- Rückfrage: Admin-Rolle vergeben -->
        <ArtworkBaseModal v-if="confirmAdmin" title="Grant artwork admin role?" modal-size="sm:max-w-lg" @close="confirmAdmin = false">
            <p class="text-sm text-text-muted">
                {{ $t('{name} will be able to do everything in artwork: every module, every setting, every person – including granting rights to others. Individual permissions no longer matter.', { name: fullName }) }}
            </p>
            <template #footer>
                <BaseUIButton label="Cancel" is-cancel-button hide-icon @click="confirmAdmin = false" />
                <BaseUIButton variant="primary" hide-icon label="Grant admin role" @click="isAdmin = true; confirmAdmin = false; persist('admin')" />
            </template>
        </ArtworkBaseModal>

        <!-- Rückfrage: Admin-Rolle entziehen (beim eigenen Konto deutlicher, man sperrt sich aus) -->
        <ArtworkBaseModal
            v-if="confirmRevokeAdmin"
            :title="revokingOwnAdminRole ? 'Remove your own admin role?' : 'Remove artwork admin role?'"
            modal-size="sm:max-w-lg"
            @close="confirmRevokeAdmin = false"
        >
            <p v-if="revokingOwnAdminRole" class="text-sm text-text">
                {{ $t('You are removing your own admin role. You will immediately lose access to the permission settings and cannot undo this yourself. Only another artwork admin can give the role back to you.') }}
            </p>
            <p v-else class="text-sm text-text-muted">
                {{ $t('{name} will then only have the individual permissions set below. Access to settings and other areas that require admin rights will be lost.', { name: fullName }) }}
            </p>
            <template #footer>
                <BaseUIButton label="Cancel" is-cancel-button hide-icon @click="confirmRevokeAdmin = false" />
                <BaseUIButton variant="danger" hide-icon label="Remove admin role" @click="revokeAdmin" />
            </template>
        </ArtworkBaseModal>

        <ArtworkBaseModal v-if="deletingUser" title="Delete user" modal-size="sm:max-w-lg" @close="closeDeleteUserModal">
            <p class="text-sm text-text">
                {{ $t('Are you sure you want to delete {last_name}, {first_name} from the system?', { last_name: user_to_edit.last_name, first_name: user_to_edit.first_name }) }}
            </p>
            <template #footer>
                <BaseUIButton
                    label="No, not really"
                    is-cancel-button
                    hide-icon
                    :disabled="deletingUserProcessing"
                    @click="closeDeleteUserModal"
                />
                <BaseUIButton
                    label="Delete"
                    variant="danger"
                    icon="IconTrash"
                    :processing="deletingUserProcessing"
                    @click="deleteUser"
                />
            </template>
        </ArtworkBaseModal>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import PermissionCatalogEditor from '@/Artwork/Permissions/PermissionCatalogEditor.vue'
import { adminToggleConfirmation } from '@/Helper/adminRoleToggle.js'

const props = defineProps({
    user_to_edit: { type: Object, required: true },
    catalog: { type: Object, required: true },
    permission_presets: { type: Array, default: () => [] },
    permission_history: { type: Array, default: () => [] },
    colleagues: { type: Array, default: () => [] },
    available_roles: { type: Array, default: () => [] },
})

// Gesetzt und gespeichert werden nur die eigenen Rechte; über Teams geerbte zeigt der Editor als Herkunft
const ownPermissionsOf = (user) => [...(user.own_permissions ?? user.permissions ?? [])]
const permissions = ref(ownPermissionsOf(props.user_to_edit))
const inheritedPermissions = computed(() => props.user_to_edit.inherited_permissions ?? {})
const inheritingTeams = computed(() => {
    const teams = new Map()
    for (const list of Object.values(inheritedPermissions.value)) {
        for (const team of list) teams.set(team.id, team.name)
    }
    return [...teams.entries()].map(([id, name]) => ({ id, name }))
})
const isAdmin = ref((props.user_to_edit.roles || []).includes('artwork admin'))
const deletingUser = ref(false)
const deletingUserProcessing = ref(false)
const confirmAdmin = ref(false)
const confirmRevokeAdmin = ref(false)
const revokingOwnAdminRole = ref(false)
const historyOpen = ref(false)
const saveState = ref('idle')
const savedAt = ref('')

const fullName = computed(() => `${props.user_to_edit.first_name ?? ''} ${props.user_to_edit.last_name ?? ''}`.trim())
const lastChange = computed(() => props.permission_history[0] ?? null)
const moduleSettingsUrl = computed(() => (typeof route === 'function' ? route('tool.module-settings.index') : null))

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
const sourceLabel = (source) => ({ admin: 'Admin role', preset: 'Role preset', person: 'Same as person' }[source] ?? source)

const formatDate = (iso) => {
    if (!iso) return ''
    const date = new Date(iso)
    const pad = (n) => String(n).padStart(2, '0')
    return `${pad(date.getDate())}.${pad(date.getMonth() + 1)}.${date.getFullYear()} ${pad(date.getHours())}:${pad(date.getMinutes())}`
}

watch(() => props.user_to_edit, (user) => {
    permissions.value = ownPermissionsOf(user)
    isAdmin.value = (user.roles || []).includes('artwork admin')
})

function persist(source = null) {
    saveState.value = 'saving'
    router.patch(
        route('user.update.permissions-and-roles', { user: props.user_to_edit.id }),
        { permissions: permissions.value, roles: isAdmin.value ? ['artwork admin'] : [], source },
        {
            preserveScroll: true,
            preserveState: true,
            // flash mitladen: lehnt der Server ab (z. B. letzter Admin), kommt die Meldung sonst nie an
            only: ['user_to_edit', 'permission_history', 'catalog', 'flash'],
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
const savePermissions = () => persist()

function onAdminToggle(event) {
    const confirmation = adminToggleConfirmation({
        checked: event.target.checked,
        targetUserId: props.user_to_edit.id,
        authUserId: usePage().props.auth?.user?.id,
    })
    // Vergeben und Entziehen brauchen eine Rückfrage; die Checkbox behält bis zur Bestätigung ihren Stand
    event.target.checked = isAdmin.value
    if (confirmation === 'grant') {
        confirmAdmin.value = true
        return
    }
    revokingOwnAdminRole.value = confirmation === 'revoke-self'
    confirmRevokeAdmin.value = true
}

function revokeAdmin() {
    isAdmin.value = false
    confirmRevokeAdmin.value = false
    persist('admin')
}

function closeDeleteUserModal() {
    deletingUser.value = false
}

function deleteUser() {
    if (deletingUserProcessing.value) {
        return
    }
    deletingUserProcessing.value = true
    router.delete(`/users/${props.user_to_edit.id}`, {
        onSuccess: () => closeDeleteUserModal(),
        onFinish: () => (deletingUserProcessing.value = false),
    })
}
</script>
