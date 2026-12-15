<template>
    <div class="block w-full text-left font-normal"
         :id="'budget-main-' + mainPosition.id"
         :class="pendingDeleteKeys['main:' + mainPosition.id] ? 'opacity-40 pointer-events-none' : ''">
        <!-- Kopf der Hauptposition: Name links (bleibt beim Querscrollen stehen), Summen in den Wertspalten -->
        <div class="flex h-10 items-center justify-between rounded-t-lg text-sm font-semibold text-white"
             :class="[headerBackgroundClass, isNewEntry ? 'outline-2 outline-offset-1 outline-accent-600' : '']">
            <div class="flex h-full items-center">
                <div class="sticky left-0 lg:left-20 z-10 flex h-full w-72 shrink-0 items-center gap-x-1 rounded-tl-lg px-2"
                     :class="headerBackgroundClass">
                    <button type="button" class="shrink-0 rounded hover:bg-white/15"
                            :title="isClosed ? $t('Expand') : $t('Collapse')"
                            :aria-expanded="!isClosed"
                            @click="openCloseMainPosition">
                        <PropertyIcon :name="isClosed ? 'IconChevronRight' : 'IconChevronDown'" class="h-5 w-5 text-white" stroke-width="1.5"/>
                    </button>
                    <input v-if="isEditingName"
                           ref="nameInput"
                           class="h-7 min-w-0 flex-1 rounded-md border border-border bg-white px-1 text-sm font-normal text-text focus:border-accent-600 focus:ring-1 focus:ring-accent-600 focus:outline-none"
                           type="text" v-model="editedName"
                           :placeholder="$t('Main position')"
                           @keydown.enter.prevent="$event.target.blur()"
                           @keydown.esc.prevent="cancelNameEdit"
                           @blur="saveName">
                    <div v-else-if="canEditStructure"
                         class="min-w-0 cursor-text truncate rounded px-1 hover:bg-white/15"
                         :class="[mainPosition.name ? '' : 'italic font-normal opacity-70', searchHighlightClass]"
                         :title="mainPosition.name || $t('Rename')"
                         @click="startNameEdit">
                        {{ mainPosition.name || $t('No name') }}
                    </div>
                    <div v-else class="min-w-0 truncate rounded px-1" :class="searchHighlightClass" :title="mainPosition.name">
                        {{ mainPosition.name }}
                    </div>
                    <span v-if="!isEditingName" class="shrink-0 text-xs font-normal tabular-nums text-white/60">{{ subPositions.length }}</span>
                </div>
                <div class="w-64 shrink-0"></div>
                <template v-if="subPositions.length > 0">
                    <BudgetSumCell v-for="column in valueColumns"
                                   :key="column.id"
                                   v-show="!isColumnHidden(column)"
                                   inverse
                                   :value="sumDisplay(column)"
                                   :negative="sumIsNegative(column)"
                                   :has-comments="!!mainPosition.columnSums?.[column.id]?.hasComments"
                                   :has-money-source="!!mainPosition.columnSums?.[column.id]?.hasMoneySource"
                                   :can-open-detail="!!hasBudgetAccess"
                                   @open="openMainPositionSumDetailModal(mainPosition, column, $event ?? 'comment')"/>
                </template>
            </div>
            <div class="flex shrink-0 items-center justify-end">
                <div class="flex items-center justify-end whitespace-nowrap text-xs font-medium text-white mr-2" v-if="mainPosition.is_verified === 'BUDGET_VERIFIED_TYPE_REQUESTED' && mainPosition.verified?.requested !== this.$page.props.auth.user.id">
                    <PropertyIcon name="IconLockCog" class="w-5 h-5" stroke-width="1.5"/>
                    <p class="ml-2">{{ $t('requested to be verified') }}</p>
                </div>
                <div v-show="this.$can('can add and remove verified states') || this.hasAdminRole()" class="flex items-center justify-end whitespace-nowrap cursor-pointer text-white mr-2" @click="verifiedMainPosition(mainPosition.verified?.main_position_id)" v-if="mainPosition.verified?.requested === this.$page.props.auth.user.id && mainPosition.is_verified !== 'BUDGET_VERIFIED_TYPE_CLOSED'">
                    <p class="text-xs font-medium text-white">{{ $t('Mark as verified') }}</p>
                    <PropertyIcon name="IconCircleCheck" class="ml-1 h-5 w-5" stroke-width="1.5"/>
                </div>
                <div class="flex items-center justify-end whitespace-nowrap text-white mr-2" v-if="mainPosition.is_verified === 'BUDGET_VERIFIED_TYPE_CLOSED' && !mainPosition.columnVerifiedChanges">
                    <p class="text-xs font-medium text-white mr-1">{{ $t('verified') }}</p>
                    <PropertyIcon name="IconLock" class="w-5 h-5" stroke-width="1.5"/>
                </div>
                <div class="flex items-center justify-end whitespace-nowrap text-white mr-2" v-if="mainPosition.is_verified === 'BUDGET_VERIFIED_TYPE_CLOSED' && mainPosition.columnVerifiedChanges">
                    <PropertyIcon name="IconLockExclamation"  class="w-5 h-5" stroke-width="1.5" />
                </div>
                <div class="flex w-8 justify-center">
                    <BaseMenu
                        v-if="hasBudgetAccess || $can('edit budget templates')"
                        dots-color="text-border-subtle"
                        white-menu-background
                    >
                        <BaseMenuItem
                            :title="$t('Add sub position')"
                            icon="IconPlus"
                            white-menu-background
                            @click="addSubPositionAtEnd"
                        />

                        <BaseMenuItem
                            :title="$t('Insert main position below')"
                            icon="IconRowInsertBottom"
                            white-menu-background
                            @click="addMainPosition(mainPosition)"
                        />

                            <!-- Get verified by user -->
                            <BaseMenuItem
                                v-show="$can('can add and remove verified states') || hasAdminRole()"
                                v-if="mainPosition.is_verified === 'BUDGET_VERIFIED_TYPE_NOT_VERIFIED'"
                                :title="$t('Get verified by user')"
                                icon="IconLock"
                                white-menu-background
                                @click="openVerifiedModal(true, false, mainPosition.id, mainPosition)"
                            />

                            <!-- Cancel verification -->
                            <BaseMenuItem
                                v-show="$can('can add and remove verified states') || hasAdminRole()"
                                v-if="mainPosition.is_verified === 'BUDGET_VERIFIED_TYPE_CLOSED'
                                        && (mainPosition.verified?.requested === $page.props.auth.user.id
                                        || projectManagers.includes($page.props.auth.user.id))"
                                :title="$t('Cancel verification')"
                                icon="IconLockOpen"
                                white-menu-background
                                @click="removeVerification(mainPosition, 'main')"
                            />

                            <!-- Withdraw verification request -->
                            <BaseMenuItem
                                v-show="$can('can add and remove verified states') || hasAdminRole()"
                                v-if="mainPosition.is_verified === 'BUDGET_VERIFIED_TYPE_REQUESTED'
                                        && (mainPosition.verified?.requested_by === $page.props.auth.user.id
                                        || projectManagers.includes($page.props.auth.user.id))"
                                :title="$t('Withdraw verification request')"
                                icon="IconLockOpen"
                                white-menu-background
                                @click="requestRemove(mainPosition, 'main')"
                            />

                            <!-- Commitment (fix) -->
                            <BaseMenuItem
                                v-show="$can('can add and remove verified states') || hasAdminRole()"
                                v-if="mainPosition.is_verified === 'BUDGET_VERIFIED_TYPE_NOT_VERIFIED' && !mainPosition.is_fixed"
                                :title="$t('Commitment')"
                                icon="IconLock"
                                white-menu-background
                                @click="fixMainPosition(mainPosition.id)"
                            />

                            <!-- Canceling a fixed term (unfix) -->
                            <BaseMenuItem
                                v-show="$can('can add and remove verified states') || hasAdminRole()"
                                v-if="mainPosition.is_verified === 'BUDGET_VERIFIED_TYPE_NOT_VERIFIED' && mainPosition.is_fixed"
                                :title="$t('Canceling a fixed term')"
                                icon="IconLockOpen"
                                white-menu-background
                                @click="unfixMainPosition(mainPosition.id)"
                            />

                            <!-- Duplicate -->
                            <BaseMenuItem
                                :title="$t('Duplicate')"
                                icon="IconCopy"
                                white-menu-background
                                @click="duplicateMainPosition(mainPosition.id)"
                            />

                            <!-- Delete -->
                            <BaseMenuItem
                                :title="$t('Delete')"
                                icon="IconTrash"
                                white-menu-background
                                @click="openDeleteMainPositionModal(mainPosition)"
                            />
                    </BaseMenu>
                </div>
            </div>
        </div>
        <div v-if="!isClosed" class="w-full rounded-b-lg border-x border-b border-border-subtle bg-surface">
            <BudgetInsertStrip v-if="canEditStructure && subPositions.length > 0"
                               label="Sub position"
                               level="sub"
                               @insert="addSubPosition(mainPosition.id)"/>
            <draggable
                v-model="localSubPositions"
                item-key="id"
                handle=".sub-position-drag-handle"
                ghost-class="opacity-50"
                :group="{ name: 'sub-positions-' + type, pull: true, put: true }"
                :disabled="!canReorderSubPositions"
                @change="persistSubPositionOrder($event)"
            >
                <template #item="{ element: subPosition }">
                    <div class="relative">
                        <div v-if="canReorderSubPositions"
                             class="sub-position-drag-handle absolute left-1 top-2.5 z-20 cursor-grab text-text-subtle hover:text-text">
                            <PropertyIcon name="IconGripVertical" class="h-4 w-4" aria-hidden="true" />
                        </div>
                            <SubPositionComponent @openSubPositionSumDetailModal="openSubPositionSumDetailModal"
                                                  @openVerifiedModal="openVerifiedModal"
                                                  @openCellDetailModal="openCellDetailModal"
                                                  @open-error-modal="openErrorModal"
                                                  @openDeleteModal="openDeleteModal"
                                                  @openSageAssignedDataModal="openSageAssignedDataModal"
                                                  @budget-updated="handleBudgetUpdated"
                                                  @order-saved="$emit('order-saved')"
                                                  @budget-patched="$emit('budget-patched', $event)"
                                                  :main-position="mainPosition"
                                                  :all-main-positions="table.main_positions"
                                                  :sub-position="subPosition"
                                                  :columns="table.columns"
                                                  :project="project"
                                                  :table="table"
                                                  :project-managers="projectManagers"
                                                  :hasBudgetAccess="this.hasBudgetAccess"
                            />
                    </div>
                </template>
            </draggable>
            <!-- Feste Aktion der Ebene: neue Unterposition ans Ende -->
            <div v-if="canEditStructure" class="flex border-t border-border-subtle">
                <div class="sticky left-0 lg:left-20 flex items-center gap-x-3 py-1 pl-5">
                    <button type="button"
                            class="inline-flex items-center gap-x-1 rounded-md px-2 py-0.5 text-xs font-medium text-accent-600 hover:bg-accent-50"
                            @click="addSubPositionAtEnd">
                        <PropertyIcon name="IconPlus" class="h-3.5 w-3.5" stroke-width="2" aria-hidden="true"/>
                        {{ $t('Sub position') }}
                    </button>
                    <span v-if="subPositions.length === 0" class="text-xs text-text-subtle">{{ $t('No sub positions in this main position yet.') }}</span>
                </div>
            </div>
        </div>
        <BudgetInsertStrip v-if="canEditStructure && !isLastMainPosition"
                           label="Main position"
                           level="main"
                           @insert="addMainPosition(mainPosition)"/>
    </div>
    <sage-assigned-data-modal v-if="this.showSageAssignedDataModal"
                              :show="this.showSageAssignedDataModal"
                              :cell="this.showSageAssignedDataModalCell"
                              :project-id="this.project?.id"
                              @close="this.closeSageAssignedDataModal"
                              @budget-updated="this.handleBudgetUpdated"
    />
</template>

<script>
import SubPositionComponent from "@/Layouts/Components/SubPositionComponent.vue";
import {useForm} from "@inertiajs/vue3";
import ConfirmationComponent from "@/Layouts/Components/ConfirmationComponent.vue";
import Permissions from "@/Mixins/Permissions.vue";
import SageAssignedDataModal from "@/Layouts/Components/SageAssignedDataModal.vue";
import CurrencyFloatToStringFormatter from "@/Mixins/CurrencyFloatToStringFormatter.vue";
import BaseMenu from "@/Components/Menu/BaseMenu.vue";
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";
import BaseMenuItem from "@/Components/Menu/BaseMenuItem.vue";
import draggable from 'vuedraggable';
import {nextTick} from 'vue';
import {
    isBudgetEntryClosed,
    setBudgetEntryClosed,
    toggleBudgetEntryClosed
} from "@/Layouts/Components/Budget/budgetCollapseState.js";
import {
    budgetNewEntry,
    budgetPendingDeletes,
    budgetSearchState,
    claimNewBudgetEntry,
    expectBudgetEntry
} from "@/Layouts/Components/Budget/budgetTableState.js";
import {scrollBudgetElementIntoView} from "@/Layouts/Components/Budget/budgetTableTools.js";
import BudgetInsertStrip from "@/Layouts/Components/Budget/BudgetInsertStrip.vue";
import BudgetSumCell from "@/Layouts/Components/Budget/BudgetSumCell.vue";


export default {
    mixins: [Permissions, CurrencyFloatToStringFormatter],
    name: "MainPositionComponent",
    components: {
        BudgetSumCell,
        BudgetInsertStrip,
        draggable,
        BaseMenuItem,
        PropertyIcon,
        BaseMenu,
        SageAssignedDataModal,
        SubPositionComponent,
        ConfirmationComponent,
    },
    props: [
        'mainPosition',
        'table',
        'project',
        'projectManagers',
        'type',
        'hasBudgetAccess',
    ],
    inject: {
        budgetGroupData: {default: null},
    },
    emits:[
        'openDeleteModal',
        'openErrorModal',
        'openSubPositionSumDetailModal',
        'openMainPositionSumDetailModal',
        'openCellDetailModal',
        'openVerifiedModal',
        'budget-updated',
        'budget-patched',
        'order-saved',
    ],
    data(){
        return{
            showMenu: null,
            showDeleteModal: false,
            confirmationTitle:'',
            positionToDelete:'',
            mainPositionToDelete: null,
            showSuccessModal: false,
            confirmationDescription: '',
            successHeading: '',
            successDescription: '',
            showVerifiedModal: false,
            showSageAssignedDataModal: false,
            showSageAssignedDataModalCell: null,
            positionDefault: {
              position: 0
            },
            verifiedTexts: {
                title: this.$t('Verification'),
                positionTitle: '',
                description: this.$t('Have all figures been calculated correctly? Is the calculation plausible? Have your main item verified by a user.')
            },
            submitVerifiedModalData: useForm({
              is_main: false,
              is_sub: false,
              id: null,
              user: '',
              position: [],
              project_title: this.project?.name,
              project_id: this.project?.id,
              table_id: this.table.id,
            }),
            colors: {
              whiteColumn: 'whiteColumn',
              greenColumn: 'greenColumn',
              yellowColumn: 'yellowColumn',
              redColumn: 'redColumn',
              lightGreenColumn: 'lightGreenColumn'
            },
            localSubPositions: [],
            isEditingName: false,
            editedName: '',
        }
    },
    watch: {
        // Bewusst NICHT deep: strukturelle Aenderungen kommen als neue Objekte
        // aus dem Refetch; Zell-Patches mutieren in-place und duerfen die
        // Draggable-Liste nicht neu aufbauen.
        'mainPosition.sub_positions': {
            handler(positions) {
                if (!positions) return;
                this.localSubPositions = [...positions];
                const newSubPosition = claimNewBudgetEntry('sub', this.mainPosition.id, positions);
                if (newSubPosition) {
                    // Namensfeld öffnet die neue Unterposition selbst, sobald sie eingehängt ist
                    setBudgetEntryClosed('main', this.table?.id, this.mainPosition.id, false);
                    budgetNewEntry.editKey = 'sub:' + newSubPosition.id;
                }
            },
            immediate: true,
        },
    },
    mounted() {
        if (budgetNewEntry.editKey === 'main:' + this.mainPosition.id) {
            budgetNewEntry.editKey = null;
            this.startNameEdit();
            nextTick(() => scrollBudgetElementIntoView('budget-main-' + this.mainPosition.id));
        }
    },
    computed: {
        subPositions() {
            return this.mainPosition.sub_positions ?? [];
        },
        mainPositionsOfType() {
            return (this.table?.main_positions ?? []).filter(mainPosition => mainPosition.type === this.type);
        },
        isLastMainPosition() {
            return this.mainPositionsOfType.at(-1)?.id === this.mainPosition.id;
        },
        isNewEntry() {
            return budgetNewEntry.highlightKey === 'main:' + this.mainPosition.id;
        },
        headerBackgroundClass() {
            // Akzentfarbe, solange die Verifizierung bei der angemeldeten Person liegt
            return this.mainPosition.verified?.requested === this.$page.props.auth.user.id
                && this.mainPosition.is_verified !== 'BUDGET_VERIFIED_TYPE_CLOSED'
                ? 'bg-accent-600'
                : 'bg-surface-inverse';
        },
        valueColumns() {
            return (this.table?.columns ?? []).slice(3);
        },
        isClosed() {
            return isBudgetEntryClosed('main', this.table?.id, this.mainPosition.id);
        },
        canEditStructure() {
            return this.hasBudgetAccess || this.$can('edit budget templates');
        },
        pendingDeleteKeys() {
            return budgetPendingDeletes.keys;
        },
        searchHighlightClass() {
            const key = 'main:' + this.mainPosition.id;
            if (budgetSearchState.activeKey === key) {
                return 'bg-warning text-text';
            }
            return budgetSearchState.matchedKeys[key] ? 'bg-warning/40' : '';
        },
        calculateSageColumnWithCellSageDataValue() {
            // Returniert die Summe aller buchungsbetrag in den sage_assigned_data Arrays.
            return this.mainPosition?.sub_positions?.reduce((acc, subPosition) => {
                return acc + subPosition.sub_position_rows?.reduce((acc, row) => {
                    return acc + row.cells?.reduce((acc, cell) => {
                        // Prüft, ob die Zelle die definierten Bedingungen erfüllt.
                        if (cell.column.type === 'sage' && !cell.commented && !cell.column.commented) {
                            // Addiert den buchungsbetrag, wenn alle Bedingungen erfüllt sind.
                            return acc + Number(cell.sage_assigned_data?.reduce((acc, data) => {
                                // Stellt sicher, dass buchungsbetrag eine Zahl ist und fügt sie hinzu.
                                const buchungsbetrag = Number(data.buchungsbetrag);
                                // Überprüft, ob buchungsbetrag eine gültige Zahl ist, sonst wird 0 verwendet.
                                return acc + (isNaN(buchungsbetrag) ? 0 : buchungsbetrag);
                            }, 0) ?? 0);
                        }
                        return acc;
                    }, 0) ?? 0;
                }, 0) ?? 0;
            }, 0) ?? 0;
        },
        canReorderSubPositions() {
            return (this.hasBudgetAccess || this.$can('edit budget templates'))
                && (!this.table?.is_template || this.$can('edit budget templates'));
        },
    },
    methods: {
        isColumnHidden(column) {
            return !!(column.commented && this.$page.props.auth.user.commented_budget_items_setting?.exclude === 1);
        },
        sumDisplay(column) {
            if (column.type === 'sage') {
                return this.toCurrencyString(this.calculateSageColumnWithCellSageDataValue);
            }
            if (column.type === 'subprojects_column_for_group') {
                return this.calculateRelevantBudgetDataSumFormProjectsInGroupMainPosition();
            }
            return this.toCurrencyString(this.mainPosition.columnSums?.[column.id]?.sum);
        },
        sumIsNegative(column) {
            return column.type !== 'sage'
                && column.type !== 'subprojects_column_for_group'
                && this.mainPosition.columnSums?.[column.id]?.sum < 0;
        },
        addSubPositionAtEnd() {
            setBudgetEntryClosed('main', this.table?.id, this.mainPosition.id, false);
            this.addSubPosition(this.mainPosition.id, this.subPositions.at(-1) ?? null);
        },
        persistSubPositionOrder(evt = null) {
            if (!this.canReorderSubPositions) return;

            // For cross-mainposition drag: ignore pure 'removed' events,
            // only persist on 'added' (target) or 'moved' (same list).
            if (evt?.removed && !evt?.added && !evt?.moved) return;

            window.clearTimeout(this._subPositionReorderTimeout);
            this._subPositionReorderTimeout = window.setTimeout(() => {
                nextTick(() => {
                    this.$inertia.patch(
                        route('project.budget.sub-position.reorder'),
                        {
                            main_position_id: this.mainPosition.id,
                            sub_position_ids: this.localSubPositions.map(sp => sp.id),
                        },
                        {
                            preserveScroll: true,
                            preserveState: true,
                            onSuccess: () => {
                                this.$emit('budget-updated');
                                this.$emit('order-saved');
                            },
                        }
                    );
                });
            }, 150);
        },
        calculateRelevantBudgetDataSumFormProjectsInGroupMainPosition() {
            const data = this.budgetGroupData;
            if (!data || !Array.isArray(data[this.mainPosition?.type])) return this.toCurrencyString(0);
            const relevantData = data[this.mainPosition.type].filter(item =>
                item?.mainPositionId === this.mainPosition?.id && item?.type === this.mainPosition?.type
            );
            if (!relevantData.length) return this.toCurrencyString(0);
            const sum = relevantData.reduce((acc, item) => {
                const value = parseFloat(item.value?.replace(',', '.') || '0');
                return acc + (isNaN(value) ? 0 : value);
            }, 0);
            return this.toCurrencyString(sum);
        },
        openCloseMainPosition(){
            toggleBudgetEntryClosed('main', this.table?.id, this.mainPosition.id);
        },
        startNameEdit() {
            this.editedName = this.mainPosition.name ?? '';
            this.isEditingName = true;
            nextTick(() => this.$refs.nameInput?.select());
        },
        cancelNameEdit() {
            this.isEditingName = false;
        },
        saveName() {
            if (!this.isEditingName) {
                return;
            }
            this.isEditingName = false;
            const name = this.editedName.trim();
            // Leerer oder unveraenderter Name: nichts speichern (spart Request + Neuladen)
            if (name === '' || name === this.mainPosition.name) {
                return;
            }
            this.mainPosition.name = name;
            this.updateMainPositionName(this.mainPosition);
        },
        duplicateMainPosition(mainPositionId){
            this.$inertia.post(this.route('project.budget.main-position.duplicate', mainPositionId), { }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => this.$emit('budget-updated')
            })
        },
        openDeleteModal(title, description, position, type) {
            this.$emit(
                'openDeleteModal',
                title,
                description,
                position,
                type
            );
        },
        updateMainPositionName(mainPosition) {
            this.$inertia.patch(route('project.budget.main-position.update-name'), {
                mainPosition_id: mainPosition.id,
                mainPositionName: mainPosition.name
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => this.$emit('budget-updated')
            });
        },
        verifiedMainPosition(mainPositionId) {
            this.$inertia.patch(this.route('project.budget.verified.main-position'), {
                mainPositionId: mainPositionId,
                project_id: this.project?.id,
                table_id: this.table.id,
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => this.$emit('budget-updated')
            })
        },
        openVerifiedModal(is_main,is_sub,id,position) {
            this.verifiedTexts.positionTitle = position.name;
            this.submitVerifiedModalData.is_main = is_main;
            this.submitVerifiedModalData.is_sub = is_sub;
            this.submitVerifiedModalData.id = id;
            this.submitVerifiedModalData.position = position;
            this.showVerifiedModal = true;
            this.$emit(
                'openVerifiedModal',
                this.submitVerifiedModalData.is_main,
                this.submitVerifiedModalData.is_sub,
                this.submitVerifiedModalData.id,
                this.submitVerifiedModalData.position
            );
        },
        removeVerification(position, type){
            this.$inertia.post(this.route('project.budget.remove.verification'), {
                position: position,
                type: type
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => this.$emit('budget-updated')
            })
        },
        requestRemove(position, type){
            this.$inertia.post(this.route('project.budget.take-back.verification'), {
                position: position,
                type: type
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => this.$emit('budget-updated')
            })
        },
        openDeleteMainPositionModal(mainPosition) {
            this.confirmationTitle = this.$t('Delete main position');
            this.confirmationDescription = this.$t(
                'Are you sure you want to delete the main position?',
                [mainPosition.name]
            );
            this.mainPositionToDelete = mainPosition;
            this.showDeleteModal = true;
            this.$emit('openDeleteModal', this.confirmationTitle, this.confirmationDescription, this.mainPositionToDelete, 'main')
        },
        addSubPosition(mainPositionId, subPosition = null) {
            let subPositionBefore = subPosition

            if (!subPositionBefore) {
                subPositionBefore = {
                    position: 0
                }
            }

            expectBudgetEntry('sub', mainPositionId, this.mainPosition.sub_positions);
            this.$inertia.post(route('project.budget.sub-position.add'), {
                table_id: this.table.id,
                main_position_id: mainPositionId,
                positionBefore: subPositionBefore.position
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => this.$emit('budget-updated')
            });
        },
        addMainPosition(mainPosition) {
            expectBudgetEntry('main', this.type, this.mainPositionsOfType);
            this.$inertia.post(route('project.budget.main-position.add'), {
                table_id: this.table.id,
                type: this.type,
                positionBefore: mainPosition.position
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => this.$emit('budget-updated')
            });
        },
        openSubPositionSumDetailModal(subPosition, column, type) {
            this.$emit('openSubPositionSumDetailModal', subPosition, column, type);
        },
        openMainPositionSumDetailModal(mainPosition, column, type='comment') {
            this.$emit('openMainPositionSumDetailModal', mainPosition, column, type);
        },
        openCellDetailModal(column, type) {
            this.$emit('openCellDetailModal', column, type);
        },
        fixMainPosition(mainPositionId){
            this.$inertia.patch(this.route('project.budget.fix.main-position'), {
                mainPositionId: mainPositionId,
                project_id: this.project?.id
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => this.$emit('budget-updated')
            })
        },
        unfixMainPosition(mainPositionId){
            this.$inertia.patch(this.route('project.budget.unfix.main-position'), {
                mainPositionId: mainPositionId,
                project_id: this.project?.id
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => this.$emit('budget-updated')
            })
        },
        openErrorModal(title, description) {
            this.confirmationTitle = title;
            this.confirmationDescription = description
            this.$emit('openErrorModal', this.confirmationTitle, this.confirmationDescription)
        },
        openSageAssignedDataModal(cell) {
            this.showSageAssignedDataModalCell = cell;
            this.showSageAssignedDataModal = true;
        },
        closeSageAssignedDataModal() {
            this.showSageAssignedDataModal = false;
            this.showSageAssignedDataModalCell = null;
        },
        handleBudgetUpdated() {
            this.$emit('budget-updated');
        }
    },

}
</script>
