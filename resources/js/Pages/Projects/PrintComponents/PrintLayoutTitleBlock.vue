<template>
    <!-- Titelblock oben auf der ersten Seite: Projektname, Layout, Datum, optional Key Visual und Logo -->
    <section class="pl-title-block">
        <img v-if="showKeyVisual && keyVisualSrc" :src="keyVisualSrc" class="pl-title-block__visual" alt="" @error="keyVisualFailed = true" />
        <div class="pl-title-block__text">
            <div class="pl-title-block__eyebrow">{{ eyebrow }}</div>
            <h1 class="pl-title-block__name">{{ title }}</h1>
            <div class="pl-title-block__meta">{{ meta }}</div>
        </div>
        <img v-if="showLogo && logoSrc && !logoFailed" :src="logoSrc" class="pl-title-block__logo" alt="" @error="logoFailed = true" />
    </section>
</template>

<script setup>
import {computed, ref} from "vue";

const props = defineProps({
    title: {type: String, default: ''},
    eyebrow: {type: String, default: ''},
    meta: {type: String, default: ''},
    keyVisualPath: {type: String, default: null},
    logoSrc: {type: String, default: null},
    showKeyVisual: {type: Boolean, default: true},
    showLogo: {type: Boolean, default: true},
})

const keyVisualFailed = ref(false);
const logoFailed = ref(false);

const keyVisualSrc = computed(() => props.keyVisualPath && !keyVisualFailed.value
    ? `/storage/keyVisual/${props.keyVisualPath}`
    : null);
</script>
