<template>
    <div class="my-2 flex items-start gap-x-4">
        <div class="min-w-0 grow">
            <div class="flex items-center gap-x-2">
                <span class="componentLabel" :class="{ '!text-white': inSidebar }">{{ data.data.label }}</span>
                <button
                    v-if="canEditComponent && !showEditor"
                    type="button"
                    :aria-label="$t('Edit positions')"
                    :class="inSidebar ? 'text-white/70 hover:text-white' : 'text-text-subtle hover:text-text-muted'"
                    @click="openEditor"
                >
                    <component :is="IconEdit" class="size-4" />
                </button>
            </div>

            <!-- Bearbeiten -->
            <div v-if="showEditor" class="mt-2 space-y-3">
                <div
                    v-for="(row, index) in rows"
                    :key="row.key"
                    class="grid grid-cols-12 items-start gap-2"
                >
                    <div class="col-span-12 md:col-span-5">
                        <BaseInput
                            :id="`position-${data.id}-description-${index}`"
                            v-model="row.description"
                            :label="$t('Position description')"
                            :input-classes="inputClasses"
                        />
                    </div>
                    <div class="col-span-3 md:col-span-2">
                        <BaseInput
                            :id="`position-${data.id}-quantity-${index}`"
                            v-model="row.quantity"
                            :label="$t('Quantity')"
                            :input-classes="inputClasses"
                        />
                    </div>
                    <div class="col-span-3 md:col-span-2">
                        <BaseInput
                            :id="`position-${data.id}-unit-${index}`"
                            v-model="row.unit"
                            :label="$t('Unit')"
                            :input-classes="inputClasses"
                        />
                    </div>
                    <div class="col-span-4 md:col-span-2">
                        <BaseInput
                            :id="`position-${data.id}-price-${index}`"
                            v-model="row.unit_price"
                            :label="$t('Unit price')"
                            :input-classes="inputClasses"
                        />
                    </div>
                    <div class="col-span-2 flex h-11 items-center justify-end md:col-span-1">
                        <button
                            type="button"
                            :aria-label="$t('Delete')"
                            :class="inSidebar ? 'text-white/70 hover:text-danger-border' : 'text-text-subtle hover:text-danger'"
                            @click="removeRow(index)"
                        >
                            <component :is="IconTrash" class="size-4" />
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button
                        type="button"
                        class="flex items-center gap-1 text-xs underline underline-offset-2"
                        :class="[
                            inSidebar ? 'text-white/70 hover:text-white' : 'text-accent-600 hover:text-accent-700',
                            isMaxReached ? 'cursor-not-allowed opacity-40' : '',
                        ]"
                        :disabled="isMaxReached"
                        @click="addRow"
                    >
                        <component :is="IconCirclePlus" class="size-4" />
                        {{ $t('Add position') }}
                    </button>

                    <div class="flex items-center gap-3">
                        <span class="text-sm tabular-nums" :class="inSidebar ? 'text-white/70' : 'text-text-muted'">
                            {{ totals.taxRate > 0 ? $t('Total amount') : $t('Total') }}: {{ money(totals.gross) }}
                        </span>
                        <button
                            type="button"
                            class="text-xs underline underline-offset-2"
                            :class="inSidebar ? 'text-white/70 hover:text-white' : 'text-text-subtle hover:text-text-muted'"
                            @click="showEditor = false"
                        >
                            {{ $t('Cancel') }}
                        </button>
                        <BaseUIButton :label="$t('Save')" is-add-button :disabled="saving" @click="save" />
                    </div>
                </div>

                <div v-if="error" class="text-xs" :class="inSidebar ? 'text-danger-border' : 'text-danger'">
                    {{ error }}
                </div>
            </div>

            <!-- Anzeigen -->
            <div v-else class="mt-2">
                <div v-if="positions.length > 0" class="overflow-x-auto">
                    <table class="w-full text-sm" :class="inSidebar ? 'text-white' : 'text-text'">
                        <thead>
                            <tr class="border-b text-left text-xs" :class="inSidebar ? 'border-white/20 text-white/70' : 'border-border-subtle text-text-subtle'">
                                <th scope="col" class="py-1.5 pr-3 font-medium">{{ $t('Position description') }}</th>
                                <th scope="col" class="py-1.5 pr-3 text-right font-medium">{{ $t('Quantity') }}</th>
                                <th scope="col" class="py-1.5 pr-3 text-right font-medium">{{ $t('Unit price') }}</th>
                                <th scope="col" class="py-1.5 text-right font-medium">{{ $t('Amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(position, index) in positions"
                                :key="index"
                                class="border-b"
                                :class="inSidebar ? 'border-white/10' : 'border-border-subtle'"
                            >
                                <td class="break-words py-1.5 pr-3">{{ position.description }}</td>
                                <td class="whitespace-nowrap py-1.5 pr-3 text-right tabular-nums">
                                    {{ quantity(position.quantity) }} {{ position.unit }}
                                </td>
                                <td class="whitespace-nowrap py-1.5 pr-3 text-right tabular-nums">{{ money(position.unit_price) }}</td>
                                <td class="whitespace-nowrap py-1.5 text-right tabular-nums">{{ money(lineTotal(position)) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <template v-if="totals.taxRate > 0">
                                <tr>
                                    <td colspan="3" class="py-1.5 pr-3 text-right">{{ $t('Subtotal (net)') }}</td>
                                    <td class="whitespace-nowrap py-1.5 text-right tabular-nums">{{ money(totals.net) }}</td>
                                </tr>
                                <tr>
                                    <td colspan="3" class="py-1.5 pr-3 text-right">{{ $t('VAT {0} %', [quantity(totals.taxRate)]) }}</td>
                                    <td class="whitespace-nowrap py-1.5 text-right tabular-nums">{{ money(totals.tax) }}</td>
                                </tr>
                            </template>
                            <tr class="font-semibold">
                                <td colspan="3" class="py-1.5 pr-3 text-right">
                                    {{ totals.taxRate > 0 ? $t('Total amount') : $t('Total') }}
                                </td>
                                <td class="whitespace-nowrap py-1.5 text-right tabular-nums">{{ money(totals.gross) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div v-else class="text-sm" :class="inSidebar ? 'text-white/70' : 'text-text-subtle'">—</div>
            </div>
        </div>

        <InfoButtonComponent v-if="component" :component="component" />
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import axios from 'axios';
import { useI18n } from 'vue-i18n';
import { IconCirclePlus, IconEdit, IconTrash } from '@tabler/icons-vue';
import BaseInput from '@/Artwork/Inputs/BaseInput.vue';
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue';
import InfoButtonComponent from '@/Pages/Projects/Tab/Components/InfoButtonComponent.vue';
import { useProjectDataListener } from '@/Composeables/Listener/useProjectDataListener.js';
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js';
import {
    decimalSeparatorOf,
    editableNumber,
    formatAmount,
    formatQuantity,
    lineTotal,
    normalizePositions,
    positionTotals,
    storedPositions,
    taxRateOf,
} from '@/Helper/positionTable.js';

defineOptions({
    name: 'PositionTable',
});

const props = defineProps({
    data: { type: Object, required: true },
    projectId: { type: [String, Number], required: true },
    inSidebar: { type: Boolean, default: false },
    canEditComponent: { type: Boolean, default: true },
    component: { type: Object, default: null },
});

const { t } = useI18n();
const instanceFormat = useInstanceFormat();
const decimalSeparator = decimalSeparatorOf(instanceFormat.numberLocale);

const showEditor = ref(false);
const saving = ref(false);
const error = ref(null);
const rows = ref([]);

const inputClasses = computed(() => props.inSidebar ? '!bg-surface-inverse !border-white/20 !text-text-inverse' : '');
const currency = computed(() => String(props.data.data?.currency ?? '').trim() || instanceFormat.currency);
const taxRate = computed(() => taxRateOf(props.data.data));
const maxItems = computed(() => {
    const max = Number(props.data.data?.max_items);
    return Number.isFinite(max) && max > 0 ? max : 50;
});
const isMaxReached = computed(() => rows.value.length >= maxItems.value);

const positions = computed(() => storedPositions(props.data.project_value?.data));
// Im Editor rechnet die Summe mit den gerade eingegebenen Zeilen
const totals = computed(() => positionTotals(
    showEditor.value ? normalizePositions(rows.value, decimalSeparator) : positions.value,
    taxRate.value
));

const money = (value) => formatAmount(value, { locale: instanceFormat.numberLocale, currency: currency.value });
const quantity = (value) => formatQuantity(value, instanceFormat.numberLocale);

// Getter: Inertia-Besuche mit preserveState ersetzen props.data, die Komponente bleibt gemountet
const dataListener = useProjectDataListener(() => props.data, props.projectId);
onMounted(() => dataListener.init());
onBeforeUnmount(() => dataListener.stop());

let rowCounter = 0;
const emptyRow = () => ({ key: `row-${rowCounter++}`, description: '', quantity: '', unit: '', unit_price: '' });

function openEditor() {
    error.value = null;
    // Vom gespeicherten Stand ausgehen; Zahlen mit dem Dezimaltrennzeichen der Instanz, ohne Tausenderpunkte
    rows.value = positions.value.map((position) => ({
        key: `row-${rowCounter++}`,
        description: position.description,
        quantity: editableNumber(position.quantity, instanceFormat.numberLocale, 3),
        unit: position.unit,
        unit_price: editableNumber(position.unit_price, instanceFormat.numberLocale, 2),
    }));
    if (rows.value.length === 0) {
        rows.value.push(emptyRow());
    }
    showEditor.value = true;
}

function addRow() {
    if (!isMaxReached.value) {
        rows.value.push(emptyRow());
    }
}

function removeRow(index) {
    rows.value.splice(index, 1);
}

async function save() {
    error.value = null;
    saving.value = true;
    try {
        const response = await axios.patch(
            route('project.tab.component.update', { project: props.projectId, component: props.data.id }),
            { data: { positions: normalizePositions(rows.value, decimalSeparator) } },
            // Fehler steht direkt am Editor, kein zusätzlicher globaler Toast
            { skipErrorToast: true }
        );
        dataListener.saved(response?.data?.project_value);
        showEditor.value = false;
    } catch (exception) {
        console.error('Fehler beim Speichern der Positionen:', exception);
        error.value = t('Saving failed. Please try again.');
    } finally {
        saving.value = false;
    }
}
</script>
