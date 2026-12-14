<template>
    <!-- Einfügen zwischen zwei Einträgen: ohne eigene Höhe, erst beim Überfahren sichtbar -->
    <div class="group/insert relative z-20 h-0">
        <div class="absolute inset-x-0 -top-1.5 flex h-3 cursor-pointer items-center"
             role="button"
             :aria-label="$t(label)"
             @click="$emit('insert')">
            <div class="absolute inset-x-0 top-1/2 hidden border-t-2 border-dashed border-accent-600 group-hover/insert:block"/>
            <div class="sticky left-0 lg:left-20 hidden h-5 items-center gap-x-1 whitespace-nowrap rounded-full bg-accent-600 pl-1.5 pr-2.5 text-xs font-medium text-white shadow-md group-hover/insert:flex"
                 :class="indentClass">
                <PropertyIcon name="IconPlus" class="h-3.5 w-3.5" stroke-width="2" aria-hidden="true"/>
                {{ $t(label) }}
            </div>
        </div>
    </div>
</template>

<script setup>
import {computed} from "vue";
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";

const props = defineProps({
    label: {type: String, required: true},
    // Einrückung zeigt die Ebene: Hauptposition ganz links, Zeile am weitesten eingerückt
    level: {type: String, default: 'row'},
});

defineEmits(['insert']);

const indentClass = computed(() => ({
    main: 'ml-2',
    sub: 'ml-10',
    row: 'ml-20',
}[props.level] ?? 'ml-2'));
</script>
