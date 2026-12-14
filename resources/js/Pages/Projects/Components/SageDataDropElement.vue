<script>
import {router} from "@inertiajs/vue3";
import SageDropMultipleDataSelectModal from "@/Pages/Projects/Components/SageDropMultipleDataSelectModal.vue";
import {sageDragState} from "@/Layouts/Components/Budget/sageDragState.js";

export default {
    name: "SageDataDropElement",
    components: {SageDropMultipleDataSelectModal},
    props: ['row', 'tableId', 'subPositionId'],
    emits: ['budget-updated'],
    data(){
        return {
            sageDragState,
            isDragOver: false,
            showMultipleDataSelectModal: false,
            DataSelect: null,
            cell: null
        }
    },
    computed: {
        // Das Budget sortiert Zeilen nach `order`; `position` ist die alte Sortierspalte
        positionBefore() {
            return this.row ? (this.row.order ?? this.row.position) : -1;
        },
        zoneClasses() {
            if (!this.sageDragState.active) {
                return '';
            }
            return [
                "z-30 before:absolute before:inset-x-0 before:-inset-y-2 before:content-['']",
                this.isDragOver ? 'bg-accent-600' : 'bg-accent-200',
            ];
        },
    },
    methods: {
        onDragOver(event) {
            event.preventDefault();
            this.isDragOver = true;
        },
        onDragLeave() {
            this.isDragOver = false;
        },
        onDrop(event) {
            this.isDragOver = false;
            event.preventDefault();
            const data = JSON.parse(event.dataTransfer.getData('text/plain'));

            if(data.type === 'globaleMove'){
                router.post(this.route('project.budget.drop.sage'), {
                    table_id: this.tableId,
                    sub_position_id: this.subPositionId,
                    positionBefore: this.positionBefore,
                    sage_data_id: data.id,
                }, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => this.$emit('budget-updated'),
                });
            }

            if(data.type === 'rowMove'){
                if(data.sage_assigned_data.length > 1){
                    this.DataSelect = data;
                    this.DataSelect.table_id = this.tableId;
                    this.DataSelect.sub_position_id = this.subPositionId;
                    this.DataSelect.positionBefore = this.positionBefore;
                    this.showMultipleDataSelectModal = true;
                } else {
                    router.post(this.route('project.budget.move.sage.to.row', {
                        table_id: this.tableId,
                        sub_position_id: this.subPositionId,
                        positionBefore: this.positionBefore,
                        columnCell: data.id,
                    }), {
                        multiple: false
                    }, {
                        preserveState: true,
                        preserveScroll: true,
                        onSuccess: () => this.$emit('budget-updated'),
                    });
                }
            }
        },
    }
}
</script>

<template>
    <!--
        Im Ruhezustand eine schmale, unsichtbare Fuge. Während eine Sage-Buchung gezogen wird, liegt die Zone
        über der Klickfläche "Zeile hinzufügen" (die sie sonst verdeckt) und nimmt den Drop in einem
        breiteren Streifen an.
    -->
    <div
        class="relative w-full h-1"
        :class="zoneClasses"
        @dragover="onDragOver"
        @drop="onDrop"
        @dragleave.prevent="onDragLeave"
    ></div>
    <SageDropMultipleDataSelectModal v-if="showMultipleDataSelectModal" type="dropOnRow" :cellData="DataSelect" :cell="cell" @close="showMultipleDataSelectModal = false" @budget-updated="$emit('budget-updated')" />
</template>
