<template>
    <div class="pl-project-title">
        <img
            v-if="hasKeyVisual"
            :src="imageSrc"
            :alt="$t('Current key visual')"
            class="pl-project-title__visual"
            @error="onImgError"
        />
        <span class="pl-title-text">{{ project.title }}</span>
    </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';

interface Project {
    title: string;
    key_visual_path?: string | null;
}

const props = defineProps<{
    project: Project;
}>();

// Fehlt das Bild auf dem Server, nur den Titel drucken statt eines kaputten Bildsymbols
const imageFailed = ref(false);
const hasKeyVisual = computed<boolean>(() => Boolean(props.project?.key_visual_path) && !imageFailed.value);
const imageSrc = computed<string>(() => `/storage/keyVisual/${props.project.key_visual_path}`);

function onImgError() {
    imageFailed.value = true;
}
</script>
