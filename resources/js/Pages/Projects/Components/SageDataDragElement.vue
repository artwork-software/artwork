<template>
    <div>
        <!-- Draggable Element -->
        <div class="flex items-center my-1.5 cursor-grab" draggable="true" @dragstart="onDragStart">
            <div class="w-28">
                {{ sageData.sa_kto !== '' ? sageData.sa_kto : sageData.kto_soll }}
            </div>
            <div class="w-28">
                {{ sageData.kst_stelle }}
            </div>
            <div class="w-64 truncate">
                {{ sageData.buchungstext }}
            </div>
            <div class="w-52 flex justify-end items-center">
                {{ toCurrencyString(sageData.buchungsbetrag) }}
                <PropertyIcon
                    v-if="sageData.is_collective_booking"
                    name="IconAbacus"
                    class="w-5 h-5 cursor-pointer ml-2"
                    @click.stop="showChildren(sageData)"
                />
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

        <!-- Modal for Child Bookings -->
        <SageChildrenModal
            v-if="showModal"
            :children="modalChildren"
            @close="closeModal"
        />
    </div>
</template>

<script>
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";
import CurrencyFloatToStringFormatter from "@/Mixins/CurrencyFloatToStringFormatter.vue";
import SageChildrenModal from "@/Pages/Projects/Components/CollectiveBooking/SageChildrenModal.vue";
import {startSageDrag} from "@/Layouts/Components/Budget/sageDragState.js";

export default {
    name: "SageDataDragElement",
    components: {
        PropertyIcon,
        SageChildrenModal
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
            showModal: false,
            modalChildren: []
        };
    },
    methods: {
        showChildren(sageData) {
            this.modalChildren = sageData.find_children || [];
            this.showModal = true;
        },
        closeModal() {
            this.showModal = false;
        },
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


