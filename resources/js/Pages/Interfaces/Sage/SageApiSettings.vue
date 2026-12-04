<template>
    <div>
        <h2 class="font-lexend font-semibold text-[clamp(18px,2.5vw,20px)]/[25px] text-text">{{ $t('Sage interface') }}</h2>
        <div class="grid grid-cols-12">
            <div class="text-sm/5 font-bold text-text-subtle mt-4 col-span-9">
                {{
                    $t('Would you like to have the bookings from Sage automatically imported into the respective project budgets? Then simply enter your API key here and say when the daily API query should take place.')
                }}
            </div>
            <div class="flex items-center justify-end col-span-3">
                <div class="flex items-center mr-2">
                    <span class="ml-1 my-auto ">{{ $t('Execute data retrieval from Sage again') }}&nbsp;</span>
                    <component :is="IconArrowCurveRight" class="h-6 w-6 ml-1 mr-1 rotate-90 " stroke-width="1.7"/>
                </div>
                <div class="flex flex-row gap-1">
                    <IconRefresh :class="[
                        !sageInterfaceIsConfigured() || importProcessing
                            ? 'bg-text-subtle cursor-not-allowed'
                            : 'bg-accent-600 cursor-pointer',
                        'w-10 h-10 rounded-full text-white p-2'
                    ]" @click="initializeSageImport()" />
                    <IconTrash :class="[
                        !sageInterfaceIsConfigured() || importProcessing
                            ? 'bg-text-subtle cursor-not-allowed'
                            : 'bg-accent-600 cursor-pointer',
                        'w-10 h-10 rounded-full text-white p-2'
                    ]" @click="openDeleteSageDataConfirmation()" />
                </div>
            </div>
        </div>

        <div class="w-1/2 mt-4 grid grid-cols-1 gap-4">
            <BaseInput v-model="sageForm.host" :label="$t('Host')" id="host"/>
            <div class="text-danger text-xs mt-1" v-if="showHostErrorText">
                {{ $t('The host must be specified.') }}
            </div>
            <div class="text-danger text-xs mt-1" v-else-if="$page.props.errors?.host">
                {{ $page.props.errors.host }}
            </div>
            <BaseInput v-model="sageForm.endpoint" id="endpoint" :label="$t('Endpoint')"/>
            <div class="text-danger text-xs mt-1" v-if="showEndpointErrorText">
                {{ $t('The end point must be specified.') }}
            </div>
            <div class="text-danger text-xs mt-1" v-else-if="$page.props.errors?.endpoint">
                {{ $page.props.errors.endpoint }}
            </div>
            <BaseInput v-model="sageForm.user" id="user" :label="$t('User')"/>
            <div class="text-danger text-xs mt-1" v-if="showUserErrorText">
                {{ $t('The user must be specified.') }}
            </div>
            <BaseInput type="password" v-model="sageForm.password" :label="$t('Password')" id="password"
                       autocomplete="new-password"
                       :placeholder="sageSettings?.has_password ? '••••••••' : ''"/>
            <div class="text-xs text-text-subtle -mt-3" v-if="sageSettings?.has_password">
                {{ $t('A password is stored. Leave blank to keep it, or enter a new one to replace it.') }}
            </div>
            <div class="text-sm/5 text-danger" v-if="showPasswordErrorText">
                {{ sageSettings?.has_password
                    ? $t('Enter the password again when changing the Sage host.')
                    : $t('The password must be entered.') }}
            </div>
            <div class="text-sm/5 text-danger" v-else-if="$page.props.errors?.password">
                {{ $page.props.errors.password }}
            </div>

            <div class="grid grid-cols-1 gap-4 text-sm/5 font-bold text-text-subtle">
                <div class="flex items-center justify-end w-full h-full">
                    <div class="group relative">
                        <IconInfoCircle class="w-5 h-5 mr-1"/>
                        <div class="hidden group-hover:flex absolute z-10 top-5 left-5 w-96 h-auto bg-text-subtle text-white p-2">
                            {{
                                $t('Is automatically adjusted to the last posting date of the data already imported after the data has been imported.')
                            }}
                        </div>
                    </div>
                    <span>{{ $t('Query data from this booking date') }}&nbsp;</span>
                    <div class="w-72 ml-2">
                        <BaseInput type="date" v-model="sageForm.bookingDate" id="bookingDate"/>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-x-3">
                    <span>{{ $t('Query daily at') }}&nbsp;</span>
                    <div class="w-28">
                        <BaseInput type="time" v-model="sageForm.fetchTime" id=""/>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-x-3">
                    <label for="sageEnabled">{{ $t('Interface enabled') }}&nbsp;</label>
                    <input type="checkbox" id="sageEnabled" class="input-checklist" v-model="sageForm.enabled"/>
                </div>
                <div class="flex items-center justify-end">
                    <BaseCheckbox id="sageVerifySsl" v-model="sageForm.verify_ssl"
                                  :label="$t('Verify TLS certificate of the Sage server')"
                                  :description="$t('Recommended. Only disable for Sage servers with a self-signed certificate on an internal network.')"/>
                </div>
            </div>

            <FormButton class="text-center justify-center" :text="$t('Save interface settings')" @click="showConfirmationComponent = true;" />
        </div>

        <div class="flex flex-col space-y-4">
            <hr class="mt-5"/>
            <h2 class="font-lexend font-semibold text-[clamp(18px,2.5vw,20px)]/[25px] text-text">{{ $t('Import a specific booking date') }}</h2>
            <div class="text-sm/5 font-bold text-text-subtle col-span-9">
                {{ $t('Import specific bookings by KTR (cost center), date range, or both. Existing data is overwritten with new data.') }}
            </div>
            <div v-if="!sageInterfaceIsConfigured()" class="text-sm/5 text-danger">
                {{ $t('Please configure the Sage interface first.') }}
            </div>
            <div class="flex flex-row items-center space-x-4 flex-wrap gap-y-2">
                <div class="flex flex-row items-center gap-x-2">
                    <span class="text-sm/5 font-bold text-text-subtle">{{ $t('KTR') }}</span>
                    <div class="w-48">
                        <BaseInput type="text" id="specificDayImportKtr"
                                   v-model="specificDayImportKtr"
                                   :disabled="!sageInterfaceIsConfigured()"
                                   :class="[!sageInterfaceIsConfigured() ? 'cursor-not-allowed' : 'cursor-pointer']"
                                   :placeholder="$t('e.g. R12364')"/>
                    </div>
                </div>
                <div class="flex flex-row items-center gap-x-2">
                    <span class="text-sm/5 font-bold text-text-subtle">{{ $t('From') }}</span>
                    <div class="w-48">
                        <BaseInput type="date" id="specificDayImportDateFrom"
                                   v-model="specificDayImportDateFrom"
                                   :disabled="!sageInterfaceIsConfigured()"
                                   :class="[!sageInterfaceIsConfigured() ? 'cursor-not-allowed' : 'cursor-pointer']"/>
                    </div>
                </div>
                <div class="flex flex-row items-center gap-x-2">
                    <span class="text-sm/5 font-bold text-text-subtle">{{ $t('Until') }}</span>
                    <div class="w-48">
                        <BaseInput type="date" id="specificDayImportDateTo"
                                   v-model="specificDayImportDateTo"
                                   :disabled="!sageInterfaceIsConfigured()"
                                   :class="[!sageInterfaceIsConfigured() ? 'cursor-not-allowed' : 'cursor-pointer']"/>
                    </div>
                </div>
                <IconRefresh :class="[
                    !sageInterfaceIsConfigured() ||
                    importProcessing ||
                    ((specificDayImportDateFrom === null || specificDayImportDateFrom === '') &&
                    (!specificDayImportKtr || specificDayImportKtr.trim() === ''))
                        ? 'bg-text-subtle cursor-not-allowed'
                        : 'bg-accent-600 cursor-pointer',
                    'w-10 h-10 rounded-full text-white p-2'
                ]" @click="initializeSageImportForSpecificDay()" />
            </div>
        </div>

        <hr class="my-5"/>

        <h2 class="font-lexend font-semibold text-[clamp(18px,2.5vw,20px)]/[25px] text-text">{{ $t('Delete bookings') }}</h2>
        <div class="text-sm/5 font-bold text-text-subtle col-span-9 mb-2">
            {{ $t('Delete Sage booking data by KTR (cost center), date range, or both. Unassigned data is always deleted, optionally also assigned data can be removed.') }}
        </div>
        <div class="flex flex-row items-center space-x-4 flex-wrap gap-y-2">
            <div class="flex flex-row items-center gap-x-2">
                <span class="text-sm/5 font-bold text-text-subtle">{{ $t('KTR') }}</span>
                <div class="w-48">
                    <BaseInput type="text" id="deleteBookingDaysKtr"
                               v-model="deleteBookingDaysKtr"
                               :class="'cursor-pointer'"
                               :placeholder="$t('e.g. R12364')"/>
                </div>
            </div>
            <div class="flex flex-row items-center gap-x-2">
                <span class="text-sm/5 font-bold text-text-subtle">{{ $t('From') }}</span>
                <div class="w-48">
                    <BaseInput type="date" id="deleteBookingDaysDateFrom"
                               v-model="deleteBookingDaysDateFrom"
                               :class="'cursor-pointer'"/>
                </div>
            </div>
            <div class="flex flex-row items-center gap-x-2">
                <span class="text-sm/5 font-bold text-text-subtle">{{ $t('Until') }}</span>
                <div class="w-48">
                    <BaseInput type="date" id="deleteBookingDaysDateTo"
                               v-model="deleteBookingDaysDateTo"
                               :class="'cursor-pointer'"/>
                </div>
            </div>
            <div class="flex flex-row items-center gap-x-2">
                <label for="deleteAssignedData" class="text-sm/5 font-bold text-text-subtle">{{ $t('Also delete already assigned records') }}</label>
                <input type="checkbox" id="deleteAssignedData" class="input-checklist" v-model="deleteAssignedData"/>
            </div>
            <IconTrash :class="[
                importProcessing ||
                ((deleteBookingDaysDateFrom === null || deleteBookingDaysDateFrom === '') &&
                (!deleteBookingDaysKtr || deleteBookingDaysKtr.trim() === ''))
                    ? 'bg-text-subtle cursor-not-allowed'
                    : 'bg-accent-600 cursor-pointer',
                'w-10 h-10 rounded-full text-white p-2'
            ]" @click="showDeleteBookingDaysConfirmation = true" />
        </div>

        <hr class="my-5"/>

        <div class="flex flex-col space-y-3">
            <h2 class="font-lexend font-semibold text-[clamp(18px,2.5vw,20px)]/[25px] text-text">{{ $t('Sage protocol') }}</h2>
            <div class="text-sm/5 font-bold text-text-subtle col-span-9">
                {{ $t('Log of imported and deleted Sage bookings') }}
            </div>
            <div>
                <FormButton :text="$t('Open protocol')" @click="showLogModal = true"/>
            </div>
        </div>

        <hr class="my-5"/>

        <div class="flex flex-col">
            <div class="font-lexend font-semibold text-[clamp(18px,2.5vw,20px)]/[25px] text-text">
                {{ $t('Column Order') }}
            </div>
            <div class="text-sm mb-5">
                {{
                    $t("Configure the order of the first two columns in the budget. This sorting is only used when displaying columns. The first column is always considered the 'Debit account' and the second the 'Cost center'.")
                }}
            </div>
            <draggable class="flex flex-col gap-2" ghost-class="opacity-50" key="draggableKey" item-key="id"
                       :list="tableColumnOrder" @start="dragging=true" @end="dragging=false"
                       @change="updateTableColumnOrders()">
                <template #item="{element}" :key="element.id">
                    <div class="text-sm flex flex-row gap-x-1 w-full p-4 group bg-surface-sunken rounded-lg cursor-grab"
                         :key="element.id"
                         :class="dragging ? 'cursor-grabbing' : 'cursor-grab'">
                        <IconDragDrop class="h-5 w-5 hidden group-hover:block"/>
                        <span class="ml-2 group-hover:font-bold">
                            {{ $t(element.display_text, [element.position === 0 ? $t('Debit account') : $t('Cost center')]) }}
                        </span>
                    </div>
                </template>
            </draggable>
        </div>

        <confirmation-component v-if="showConfirmationComponent"
                                :titel="$t('Interface changes')"
                                :confirm="$t('Apply changes')"
                                :description="$t('Are you sure you want to change the interface settings')"
                                @closed="saveSageInterface" />
        <confirmation-component v-if="showDeleteBookingDaysConfirmation"
                                :titel="$t('Delete bookings')"
                                :description="$t('Are you sure you want to delete the selected booking data?')"
                                @closed="onDeleteBookingDaysConfirmationClosed" />
        <confirmation-component v-if="showDeleteSageDataConfirmation"
                                :titel="$t('Delete all Sage data')"
                                :description="$t('Are you sure you want to delete all imported Sage data? All bookings, including those already assigned to budgets and their comments, will be permanently deleted. This cannot be undone.')"
                                @closed="onDeleteSageDataConfirmationClosed" />
        <SageBookingLogModal v-if="showLogModal" @closed="showLogModal = false"/>
        <success-modal v-if="$page.props.flash.success"
                       :title="$t('Sage interface')"
                       :description="$page.props.flash.success"
                       :button="$t('Close message')"
                       @closed="$page.props.flash.success = null;" />
        <error-component v-if="$page.props.flash.error"
                         :titel="$t('An error has occurred')"
                         :description="$page.props.flash.error"
                         :confirm="$t('Close message')"
                         @closed="$page.props.flash.error = null;" />
    </div>
</template>

<script>
import { defineComponent } from "vue";
import { useForm, router } from "@inertiajs/vue3";
import {IconArrowCurveRight, IconDragDrop, IconInfoCircle, IconRefresh, IconTrash} from "@tabler/icons-vue";
import draggable from "vuedraggable";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue";
import FormButton from "@/Layouts/Components/General/Buttons/FormButton.vue";
import ConfirmationComponent from "@/Layouts/Components/ConfirmationComponent.vue";
import SuccessModal from "@/Layouts/Components/General/SuccessModal.vue";
import ErrorComponent from "@/Layouts/Components/ErrorComponent.vue";
import SageBookingLogModal from "@/Pages/Interfaces/Sage/SageBookingLogModal.vue";

export default defineComponent({
    components: {
        BaseInput,
        BaseCheckbox,
        FormButton,
        ConfirmationComponent,
        SuccessModal,
        ErrorComponent,
        SageBookingLogModal,
        IconInfoCircle,
        IconRefresh,
        IconTrash,
        IconDragDrop,
        draggable
    },
    props: ['sageSettings', 'tableColumnOrder'],
    data() {
        return {
            showConfirmationComponent: false,
            showHostErrorText: false,
            showEndpointErrorText: false,
            showUserErrorText: false,
            showPasswordErrorText: false,
            sageForm: useForm({
                host: this.sageSettings?.host ?? null,
                endpoint: this.sageSettings?.endpoint ?? null,
                user: this.sageSettings?.user ?? null,
                // Das gespeicherte Passwort kommt nie vom Server (nur has_password); leer = behalten.
                password: null,
                bookingDate: this.sageSettings?.bookingDate ?? null,
                fetchTime: this.sageSettings?.fetchTime ?? null,
                enabled: this.sageSettings?.enabled ?? false,
                verify_ssl: this.sageSettings?.verify_ssl ?? true
            }),
            importProcessing: false,
            specificDayImportKtr: null,
            specificDayImportDateFrom: null,
            specificDayImportDateTo: null,
            deleteBookingDaysDateFrom: null,
            deleteBookingDaysDateTo: null,
            deleteBookingDaysKtr: null,
            deleteAssignedData: false,
            showDeleteBookingDaysConfirmation: false,
            showDeleteSageDataConfirmation: false,
            showLogModal: false,
            dragging: false
        }
    },
    methods: {
        IconArrowCurveRight,
        sageInterfaceIsConfigured() {
            return this.sageSettings?.host &&
                this.sageSettings?.endpoint &&
                this.sageSettings?.user &&
                this.sageSettings?.has_password;
        },
        initializeSageImport() {
            if (!this.sageInterfaceIsConfigured() || this.importProcessing) return;
            this.importProcessing = true;
            this.$inertia.post(route('tool.interfaces.sage.initialize'), {}, {
                preserveScroll: true,
                preserveState: false,
                onFinish: () => this.importProcessing = false
            });
        },
        initializeSageImportForSpecificDay() {
            if (!this.sageInterfaceIsConfigured() || this.importProcessing) return;

            const hasKtr = this.specificDayImportKtr && this.specificDayImportKtr.trim() !== '';
            const hasDate = this.specificDayImportDateFrom && this.specificDayImportDateFrom !== '';
            if (!hasKtr && !hasDate) return;

            this.importProcessing = true;
            const specificDayTo = this.specificDayImportDateTo || this.specificDayImportDateFrom;
            this.$inertia.post(route('tool.interfaces.sage.initializeSpecificDay'), {
                ktr: hasKtr ? this.specificDayImportKtr.trim() : null,
                specificDayFrom: this.specificDayImportDateFrom || null,
                specificDayTo: specificDayTo || null
            }, {
                preserveScroll: true,
                preserveState: false,
                onFinish: () => this.importProcessing = false
            });
        },
        saveSageInterface(closedToSave) {
            this.showConfirmationComponent = false;
            if (!closedToSave) return;

            this.showHostErrorText = !this.sageForm.host;
            this.showEndpointErrorText = !this.sageForm.endpoint;
            this.showUserErrorText = !this.sageForm.user;
            // Ein neuer Host bekommt das gespeicherte Passwort nicht, es muss neu eingegeben werden.
            const hostChanged = (this.sageForm.host ?? '').trim().replace(/\/+$/, '').toLowerCase()
                !== (this.sageSettings?.host ?? '').trim().replace(/\/+$/, '').toLowerCase();
            this.showPasswordErrorText = !this.sageForm.password && (!this.sageSettings?.has_password || hostChanged);

            if (this.showHostErrorText || this.showEndpointErrorText || this.showUserErrorText || this.showPasswordErrorText) {
                return;
            }

            this.sageForm.post(route('tool.interfaces.sage.update'), {
                preserveScroll: true,
                preserveState: false
            });
        },
        openDeleteSageDataConfirmation() {
            if (!this.sageInterfaceIsConfigured() || this.importProcessing) return;
            this.showDeleteSageDataConfirmation = true;
        },
        onDeleteSageDataConfirmationClosed(confirmed) {
            this.showDeleteSageDataConfirmation = false;
            if (!confirmed || !this.sageInterfaceIsConfigured() || this.importProcessing) return;

            this.importProcessing = true;
            router.delete(route('tool.interfaces.sage.delete'), {
                preserveState: true,
                preserveScroll: true,
                onFinish: () => this.importProcessing = false
            });
        },
        onDeleteBookingDaysConfirmationClosed(confirmed) {
            this.showDeleteBookingDaysConfirmation = false;
            if (!confirmed) return;

            const hasKtr = this.deleteBookingDaysKtr && this.deleteBookingDaysKtr.trim() !== '';
            const hasDate = this.deleteBookingDaysDateFrom && this.deleteBookingDaysDateFrom !== '';
            if (!hasKtr && !hasDate) return;
            this.importProcessing = true;
            const dateTo = this.deleteBookingDaysDateTo || this.deleteBookingDaysDateFrom;
            router.post(route('tool.interfaces.sage.deleteBookingDays'), {
                ktr: hasKtr ? this.deleteBookingDaysKtr.trim() : null,
                dateFrom: this.deleteBookingDaysDateFrom || null,
                dateTo: dateTo || null,
                deleteAssignedData: this.deleteAssignedData
            }, {
                preserveScroll: true,
                preserveState: false,
                onFinish: () => this.importProcessing = false
            });
        },
        updateTableColumnOrders() {
            router.patch(route('project.budget.updateTableColumnOrders'), {
                tableColumnOrders: this.tableColumnOrder.map(col => col.id)
            }, {
                preserveState: true,
                preserveScroll: true
            });
        }
    }
});
</script>
