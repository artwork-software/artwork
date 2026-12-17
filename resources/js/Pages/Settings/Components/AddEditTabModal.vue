<!-- resources/js/Components/Modals/AddEditTabModal.vue -->
<script>
import axios from "axios"
import { useForm } from "@inertiajs/vue3"

import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue"
import BaseInput from "@/Artwork/Inputs/BaseInput.vue"
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue"
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue"
import { showAppToast } from "@/Helper/appToast.js"
import { firstError, isNewDuplicateName } from "@/Pages/Settings/ComponentManagement/componentSettingsList.js"

export default {
    name: "AddEditTabModal",
    components: {
        ArtworkBaseModal,
        BaseInput,
        BaseUIButton,
        BaseCheckbox,
    },
    emits: ["close"],
    props: {
        tabToEdit: { type: Object, default: null },
        /** Namen der übrigen Tabs für die Dublettenprüfung */
        otherNames: { type: Array, default: () => [] },
    },

    data() {
        return {
            userAndTeamsQuery: "",
            userAndTeamsSearchResult: {
                users: [],
                departments: [],
            },
            // Kopien: die Auswahl darf die Liste der Seite erst nach dem Speichern ändern
            selectedVisibleUsers: [...(this.tabToEdit?.visible_users ?? [])],
            selectedVisibleDepartments: [...(this.tabToEdit?.visible_departments ?? [])],
            _searchTimer: null,
            // Bearbeiten-Recht am Reiter
            editorsQuery: "",
            editorsSearchResult: { users: [], departments: [] },
            selectedEditingUsers: [...(this.tabToEdit?.editing_users ?? [])],
            selectedEditingDepartments: [...(this.tabToEdit?.editing_departments ?? [])],
            _editorsSearchTimer: null,

            tabForm: useForm({
                name: this.tabToEdit ? this.tabToEdit.name : "",
                visible_for_all: this.tabToEdit ? !!this.tabToEdit.visible_for_all : true,
                visible_user_ids: (this.tabToEdit?.visible_users ?? []).map((u) => u.id),
                visible_department_ids: (this.tabToEdit?.visible_departments ?? []).map((d) => d.id),
                editing_user_ids: (this.tabToEdit?.editing_users ?? []).map((u) => u.id),
                editing_department_ids: (this.tabToEdit?.editing_departments ?? []).map((d) => d.id),
            }),
        }
    },

    computed: {
        duplicateName() {
            return isNewDuplicateName(this.otherNames, this.tabForm.name, this.tabToEdit?.name ?? "")
        },
        nameError() {
            if (this.duplicateName) return this.$t("A tab with this name already exists.")
            if ((this.tabForm.name ?? "").length > 255) return this.$t("The name is too long.")
            return this.tabForm.errors?.name ?? ""
        },
        canSave() {
            const name = (this.tabForm.name ?? "").trim()
            return name !== "" && name.length <= 255 && !this.duplicateName
        },
    },

    watch: {
        "tabForm.visible_for_all"(v) {
            if (v) {
                this.selectedVisibleUsers = []
                this.selectedVisibleDepartments = []
                this.syncIdsToForm()
                this.resetSearch()
            }
        },
        userAndTeamsQuery() {
            if (this._searchTimer) clearTimeout(this._searchTimer)
            this._searchTimer = setTimeout(() => this.searchUsersAndTeams(), 250)
        },
        editorsQuery() {
            if (this._editorsSearchTimer) clearTimeout(this._editorsSearchTimer)
            this._editorsSearchTimer = setTimeout(() => this.searchEditors(), 250)
        },
    },

    methods: {
        closeModal(bool = false) {
            this.$emit("close", bool)
        },

        resetSearch() {
            this.userAndTeamsQuery = ""
            this.userAndTeamsSearchResult.users = []
            this.userAndTeamsSearchResult.departments = []
        },

        async searchUsersAndTeams() {
            const q = this.userAndTeamsQuery?.trim()
            if (!q) {
                this.resetSearch()
                return
            }

            try {
                const { data } = await axios.get(route("users_departments.search"), {
                    params: { query: q },
                })

                this.userAndTeamsSearchResult.users = data.users ?? []
                this.userAndTeamsSearchResult.departments = data.departments ?? []
            } catch (e) {
                this.userAndTeamsSearchResult.users = []
                this.userAndTeamsSearchResult.departments = []
            }
        },

        async searchEditors() {
            const q = this.editorsQuery?.trim()
            if (!q) {
                this.editorsSearchResult = { users: [], departments: [] }
                return
            }

            try {
                const { data } = await axios.get(route("users_departments.search"), { params: { query: q } })
                this.editorsSearchResult = { users: data.users ?? [], departments: data.departments ?? [] }
            } catch (e) {
                this.editorsSearchResult = { users: [], departments: [] }
            }
        },

        addEditingUser(u) {
            if (!u?.id || this.selectedEditingUsers.some((x) => x.id === u.id)) return
            this.selectedEditingUsers.push(u)
            this.syncIdsToForm()
        },

        removeEditingUser(id) {
            this.selectedEditingUsers = this.selectedEditingUsers.filter((x) => x.id !== id)
            this.syncIdsToForm()
        },

        addEditingDepartment(d) {
            if (!d?.id || this.selectedEditingDepartments.some((x) => x.id === d.id)) return
            this.selectedEditingDepartments.push(d)
            this.syncIdsToForm()
        },

        removeEditingDepartment(id) {
            this.selectedEditingDepartments = this.selectedEditingDepartments.filter((x) => x.id !== id)
            this.syncIdsToForm()
        },

        // provider_name gibt es nicht
        displayUserName(u) {
            const fn = (u?.first_name ?? "").trim()
            const ln = (u?.last_name ?? "").trim()
            const full = `${fn} ${ln}`.trim()
            return full || `User #${u?.id ?? "?"}`
        },

        addVisibleUser(u) {
            if (!u?.id) return
            if (this.selectedVisibleUsers.some((x) => x.id === u.id)) return
            this.selectedVisibleUsers.push(u)
            this.syncIdsToForm()
        },

        removeVisibleUser(id) {
            this.selectedVisibleUsers = this.selectedVisibleUsers.filter((x) => x.id !== id)
            this.syncIdsToForm()
        },

        addVisibleDepartment(d) {
            if (!d?.id) return
            if (this.selectedVisibleDepartments.some((x) => x.id === d.id)) return
            this.selectedVisibleDepartments.push(d)
            this.syncIdsToForm()
        },

        removeVisibleDepartment(id) {
            this.selectedVisibleDepartments = this.selectedVisibleDepartments.filter((x) => x.id !== id)
            this.syncIdsToForm()
        },

        syncIdsToForm() {
            this.tabForm.editing_user_ids = this.selectedEditingUsers.map((u) => u.id)
            this.tabForm.editing_department_ids = this.selectedEditingDepartments.map((d) => d.id)

            if (this.tabForm.visible_for_all) {
                this.tabForm.visible_user_ids = []
                this.tabForm.visible_department_ids = []
                return
            }

            this.tabForm.visible_user_ids = this.selectedVisibleUsers.map((u) => u.id)
            this.tabForm.visible_department_ids = this.selectedVisibleDepartments.map((d) => d.id)
        },

        saveTab() {
            if (!this.canSave || this.tabForm.processing) return
            this.syncIdsToForm()

            const options = {
                preserveState: true,
                preserveScroll: true,
                onSuccess: () => {
                    showAppToast("success", this.$t(this.tabToEdit ? "Tab saved" : "Tab created"))
                    this.closeModal(false)
                },
                onError: (errors) => {
                    // Meldungen ohne sichtbares Feld (z. B. abgelaufene Sitzung) nicht verschlucken
                    if (!errors?.name && !errors?.visible_user_ids && !errors?.visible_department_ids) {
                        showAppToast("error", firstError(errors) || this.$t("Saving failed. Please try again."))
                    }
                },
            }
            const form = this.tabForm.transform((data) => ({ ...data, name: (data.name ?? "").trim() }))

            if (this.tabToEdit) {
                form.patch(route("tab.update", { projectTab: this.tabToEdit.id }), options)
            } else {
                form.post(route("tab.store"), options)
            }
        },
    },
}
</script>

<template>
    <ArtworkBaseModal
        :title="tabToEdit ? $t('Edit tab') : $t('Create tab')"
        :description="tabToEdit ? $t('Update the tab name and visibility rules.') : $t('Create a new tab and define who can see it.')"
        @close="closeModal(false)"
    >
        <form id="add-edit-tab-form" class="space-y-6" novalidate @submit.prevent="saveTab">
            <!-- Name -->
            <div class="rounded-2xl border border-border-subtle/80 bg-white/70 backdrop-blur p-4 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="text-sm font-medium text-text">{{ $t('Tab name') }}</div>
                        <div class="mt-0.5 text-xs text-text-subtle">
                            {{ $t('This name is shown in the project navigation.') }}
                        </div>
                    </div>
                </div>

                <div class="mt-4">
                    <BaseInput
                        id="tab_name"
                        v-model="tabForm.name"
                        type="text"
                        label="Name"
                        required
                        :error="nameError"
                    />
                </div>
            </div>

            <!-- Visibility -->
            <div class="rounded-2xl border border-border-subtle/80 bg-white/70 backdrop-blur p-4 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="text-sm font-medium text-text">{{ $t('Visibility') }}</div>
                        <div class="mt-0.5 text-xs text-text-subtle">
                            {{ $t('Decide who can see this tab. Restricted tabs cannot be opened via direct URL.') }}
                        </div>
                    </div>

                    <BaseCheckbox
                        id="tab_visible_for_all"
                        v-model="tabForm.visible_for_all"
                        class="shrink-0"
                        :label="$t('Visible for all')"
                    />
                </div>

                <!-- Restricted -->
                <div v-if="!tabForm.visible_for_all" class="mt-4 space-y-4">
                    <!-- Search -->
                    <div class="rounded-xl border border-border-subtle bg-white/70 p-3">
                        <BaseInput
                            type="text"
                            v-model="userAndTeamsQuery"
                            :label="$t('Visible for')"
                            id="tab_visible_for"
                            :placeholder="$t('Search users or teams…')"
                            @keydown.enter.prevent
                        />
                        <div class="text-xs text-text-subtle mt-2">
                            {{ $t('Type to search users and teams, then click to add them.') }}
                        </div>
                    </div>

                    <!-- Search results -->
                    <div v-if="userAndTeamsQuery.trim()" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Users -->
                        <div class="rounded-xl border border-border-subtle bg-white/70 overflow-hidden">
                            <div class="px-3 py-2 border-b border-border-subtle bg-surface-sunken">
                                <div class="text-xs font-medium text-text-muted uppercase tracking-wide">
                                    {{ $t('Users') }}
                                </div>
                            </div>

                            <div class="max-h-56 overflow-auto">
                                <button
                                    v-for="u in userAndTeamsSearchResult.users"
                                    :key="'u-' + u.id"
                                    type="button"
                                    class="w-full text-left px-3 py-2 hover:bg-black/5 flex items-center justify-between"
                                    @click="addVisibleUser(u)"
                                >
                                    <span class="text-sm text-text truncate">{{ displayUserName(u) }}</span>
                                    <span class="text-xs text-text-subtle">+</span>
                                </button>

                                <div
                                    v-if="!userAndTeamsSearchResult.users.length"
                                    class="px-3 py-3 text-sm text-text-subtle"
                                >
                                    {{ $t('No users found.') }}
                                </div>
                            </div>
                        </div>

                        <!-- Teams -->
                        <div class="rounded-xl border border-border-subtle bg-white/70 overflow-hidden">
                            <div class="px-3 py-2 border-b border-border-subtle bg-surface-sunken">
                                <div class="text-xs font-medium text-text-muted uppercase tracking-wide">
                                    {{ $t('Teams') }}
                                </div>
                            </div>

                            <div class="max-h-56 overflow-auto">
                                <button
                                    v-for="d in userAndTeamsSearchResult.departments"
                                    :key="'d-' + d.id"
                                    type="button"
                                    class="w-full text-left px-3 py-2 hover:bg-black/5 flex items-center justify-between"
                                    @click="addVisibleDepartment(d)"
                                >
                                    <span class="text-sm text-text truncate">{{ d.name }}</span>
                                    <span class="text-xs text-text-subtle">+</span>
                                </button>

                                <div
                                    v-if="!userAndTeamsSearchResult.departments.length"
                                    class="px-3 py-3 text-sm text-text-subtle"
                                >
                                    {{ $t('No teams found.') }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Selected -->
                    <div class="rounded-xl border border-border-subtle bg-white/70 p-3">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <div class="text-xs font-medium text-text-muted uppercase tracking-wide">
                                    {{ $t('Selected access') }}
                                </div>
                                <div class="mt-0.5 text-xs text-text-subtle">
                                    {{ $t('Only selected users and teams can see this tab.') }}
                                </div>
                            </div>

                            <div class="text-xs text-text-subtle">
                                {{ selectedVisibleUsers.length + selectedVisibleDepartments.length }} {{ $t('items') }}
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-2">
                            <span
                                v-for="u in selectedVisibleUsers"
                                :key="'su-' + u.id"
                                class="inline-flex items-center gap-2 px-3 py-1 rounded-full border border-border-subtle bg-white/70 text-sm text-text"
                            >
                                <span class="truncate max-w-[16rem]">{{ displayUserName(u) }}</span>
                                <button
                                    type="button"
                                    class="opacity-60 hover:opacity-100"
                                    @click="removeVisibleUser(u.id)"
                                    :aria-label="$t('Remove')"
                                >
                                    ✕
                                </button>
                            </span>

                            <span
                                v-for="d in selectedVisibleDepartments"
                                :key="'sd-' + d.id"
                                class="inline-flex items-center gap-2 px-3 py-1 rounded-full border border-border-subtle bg-white/70 text-sm text-text"
                            >
                                <span class="truncate max-w-[16rem]">{{ d.name }}</span>
                                <button
                                    type="button"
                                    class="opacity-60 hover:opacity-100"
                                    @click="removeVisibleDepartment(d.id)"
                                    :aria-label="$t('Remove')"
                                >
                                    ✕
                                </button>
                            </span>

                            <span
                                v-if="!selectedVisibleUsers.length && !selectedVisibleDepartments.length"
                                class="text-sm text-text-subtle"
                            >
                                {{ $t('Nothing selected yet.') }}
                            </span>
                        </div>

                        <div
                            v-if="!selectedVisibleUsers.length && !selectedVisibleDepartments.length"
                            class="mt-3 rounded-lg border border-warning-border bg-warning-surface/70 px-3 py-2 text-xs text-warning"
                        >
                            {{ $t('Warning: If nobody is selected, nobody will be able to see this tab.') }}
                        </div>

                        <div v-if="tabForm.errors?.visible_user_ids" class="text-xs text-danger mt-2">
                            {{ tabForm.errors.visible_user_ids }}
                        </div>
                        <div v-if="tabForm.errors?.visible_department_ids" class="text-xs text-danger mt-1">
                            {{ tabForm.errors.visible_department_ids }}
                        </div>
                    </div>
                </div>

                <!-- Visible for all helper -->
                <div v-else class="mt-4 rounded-xl border border-success-border bg-success-surface/50 px-3 py-2 text-xs text-success">
                    {{ $t('Everyone with access to the project can see this tab.') }}
                </div>
            </div>

            <!-- Editing -->
            <div class="rounded-2xl border border-border-subtle/80 bg-white/70 backdrop-blur p-4 shadow-sm">
                <div class="min-w-0">
                    <div class="text-sm font-medium text-text">{{ $t('Editing') }}</div>
                    <div class="mt-0.5 text-xs text-text-subtle">
                        {{ $t('The people and teams selected here may edit everything in this tab, in every project they can see. They need no write permission in the project, and editing restrictions of single components do not apply to them.') }}
                    </div>
                </div>

                <div class="mt-4 space-y-4">
                    <div class="rounded-xl border border-border-subtle bg-white/70 p-3">
                        <BaseInput
                            type="text"
                            v-model="editorsQuery"
                            :label="$t('May edit the whole tab')"
                            id="tab_editable_for"
                            :placeholder="$t('Search users or teams…')"
                            @keydown.enter.prevent
                        />
                    </div>

                    <div v-if="editorsQuery.trim()" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="rounded-xl border border-border-subtle bg-white/70 overflow-hidden">
                            <div class="px-3 py-2 border-b border-border-subtle bg-surface-sunken">
                                <div class="text-xs font-medium text-text-muted uppercase tracking-wide">{{ $t('Users') }}</div>
                            </div>
                            <div class="max-h-56 overflow-auto">
                                <button
                                    v-for="u in editorsSearchResult.users"
                                    :key="'eu-' + u.id"
                                    type="button"
                                    class="w-full text-left px-3 py-2 hover:bg-black/5 flex items-center justify-between"
                                    @click="addEditingUser(u)"
                                >
                                    <span class="text-sm text-text truncate">{{ displayUserName(u) }}</span>
                                    <span class="text-xs text-text-subtle">+</span>
                                </button>
                                <div v-if="!editorsSearchResult.users.length" class="px-3 py-3 text-sm text-text-subtle">
                                    {{ $t('No users found.') }}
                                </div>
                            </div>
                        </div>
                        <div class="rounded-xl border border-border-subtle bg-white/70 overflow-hidden">
                            <div class="px-3 py-2 border-b border-border-subtle bg-surface-sunken">
                                <div class="text-xs font-medium text-text-muted uppercase tracking-wide">{{ $t('Teams') }}</div>
                            </div>
                            <div class="max-h-56 overflow-auto">
                                <button
                                    v-for="d in editorsSearchResult.departments"
                                    :key="'ed-' + d.id"
                                    type="button"
                                    class="w-full text-left px-3 py-2 hover:bg-black/5 flex items-center justify-between"
                                    @click="addEditingDepartment(d)"
                                >
                                    <span class="text-sm text-text truncate">{{ d.name }}</span>
                                    <span class="text-xs text-text-subtle">+</span>
                                </button>
                                <div v-if="!editorsSearchResult.departments.length" class="px-3 py-3 text-sm text-text-subtle">
                                    {{ $t('No teams found.') }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <span
                            v-for="u in selectedEditingUsers"
                            :key="'seu-' + u.id"
                            class="inline-flex items-center gap-2 px-3 py-1 rounded-full border border-border-subtle bg-white/70 text-sm text-text"
                        >
                            <span class="truncate max-w-[16rem]">{{ displayUserName(u) }}</span>
                            <button type="button" class="opacity-60 hover:opacity-100" :aria-label="$t('Remove')" @click="removeEditingUser(u.id)">✕</button>
                        </span>
                        <span
                            v-for="d in selectedEditingDepartments"
                            :key="'sed-' + d.id"
                            class="inline-flex items-center gap-2 px-3 py-1 rounded-full border border-border-subtle bg-white/70 text-sm text-text"
                        >
                            <span class="truncate max-w-[16rem]">{{ d.name }}</span>
                            <button type="button" class="opacity-60 hover:opacity-100" :aria-label="$t('Remove')" @click="removeEditingDepartment(d.id)">✕</button>
                        </span>
                        <span v-if="!selectedEditingUsers.length && !selectedEditingDepartments.length" class="text-sm text-text-subtle">
                            {{ $t('Nobody selected: editing follows the write permission in the project and the component settings.') }}
                        </span>
                    </div>

                    <div
                        v-if="!tabForm.visible_for_all && (selectedEditingUsers.length || selectedEditingDepartments.length)"
                        class="rounded-lg border border-border-subtle bg-surface-sunken px-3 py-2 text-xs text-text-muted"
                    >
                        {{ $t('Whoever may edit this tab can also see it: on saving, they are added to the visibility list.') }}
                    </div>
                </div>
            </div>

        </form>
        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="tabForm.processing"
                @click="closeModal(false)"
            />
            <BaseUIButton
                variant="primary"
                type="submit"
                form="add-edit-tab-form"
                :label="tabToEdit ? 'Save' : 'Create tab'"
                icon="IconCheck"
                :disabled="!canSave"
                :processing="tabForm.processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<style scoped></style>
