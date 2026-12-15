<template>
    <div>
        <!-- Draggable Element -->
        <div class="flex items-center my-1.5 cursor-grab" draggable="true" @dragstart="onDragStart">
            <div class="w-28">
                {{ sageData.kto }}
            </div>
            <div class="w-28">
                {{ sageData.kst_stelle }}
            </div>
            <div class="w-64 truncate">
                {{ sageData.buchungstext }}
            </div>
            <div class="w-52 flex justify-end items-center">
                <span
                    v-if="sageData.booking_type === 'credit'"
                    class="mr-2 rounded-full bg-surface-sunken px-2 py-0.5 text-[11px] font-medium text-text-muted"
                >
                    {{ $t('Credit booking') }}
                </span>
                {{ toCurrencyString(sageData.buchungsbetrag) }}
                <button
                    v-if="sageData.part_of_collective_booking"
                    type="button"
                    class="ml-2 inline-flex cursor-pointer items-center text-text-muted hover:text-text"
                    :aria-label="$t('Part of a collective booking')"
                    v-tooltip.top="{ value: $t('Part of a collective booking'), class: 'aw-tooltip' }"
                    @click.stop="showModal = true"
                >
                    <PropertyIcon name="IconAbacus" class="w-5 h-5" />
                </button>
            </div>
            <div class="w-40 text-right">
                {{ formatBookingDataDate(sageData.buchungsdatum) }}
            </div>
            <div v-if="type === 'global'" class="w-28 text-right">
                {{ sageData.kst_traeger }}
            </div>
            <div class="ml-2 flex">
                <PropertyIcon
                    name="IconTrash"
                    class="w-5 h-5 cursor-pointer hover:text-danger"
                    @click.stop="$emit('removeSageNotAssignedData', sageData)"
                />
            </div>
            <div class="w-5 ml-2">
                <PropertyIcon name="IconDragDrop" class="w-5 h-5 cursor-grab ml-2" />
            </div>
        </div>

        <!-- Die ganze Sammelbuchung, zu der diese Einzelbuchung gehört -->
        <SageCollectiveBookingModal
            v-if="showModal"
            :sage-id="sageData.sage_id"
            :highlight-key="`unassigned-${sageData.id}`"
            @close="showModal = false"
        />
    </div>
</template>

<script>
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";
import CurrencyFloatToStringFormatter from "@/Mixins/CurrencyFloatToStringFormatter.vue";
import SageCollectiveBookingModal from "@/Pages/Projects/Components/CollectiveBooking/SageCollectiveBookingModal.vue";
import {startSageDrag} from "@/Layouts/Components/Budget/sageDragState.js";

export default {
    name: "SageDataDragElement",
    components: {
        PropertyIcon,
        SageCollectiveBookingModal
    },
    mixins: [CurrencyFloatToStringFormatter],
    props: {
        sageData: {
            type: Object,
            required: true
        },
        type: {
            type: String,
            default: ''
        }
    },
    emits: ['removeSageNotAssignedData'],
    data() {
        return {
            showModal: false
        };
    },
    methods: {
        onDragStart(event) {
            this.sageData.type = 'globaleMove';
            event.dataTransfer.setData('text/plain', JSON.stringify(this.sageData));
            startSageDrag();
        },
        formatBookingDataDate(dateString) {
            let parts = dateString.split('T');
            parts = parts[0].split('-');
            return parts[2] + '.' + parts[1] + '.' + parts[0];
        }
    }
};
</script>


