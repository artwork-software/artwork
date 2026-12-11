<template>
    <ChecklistTemplatesHeader :title="$t('Checklist templates')" :description="$t('Create and manage templates for checklists that can be reused across projects.')">
        <template #actions>
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="New template" @click="creating = true" />
        </template>

        <SettingsGuideBanner
            variant="banner"
            storage-key="settings-guide.checklists.templates"
            title="How checklist templates work"
            :paragraphs="guideParagraphs"
            footnote="Assigned people who are not part of the project automatically become project members when the template is applied."
            class="mb-4"
        />

        <SettingsCard>
            <div v-if="checklist_templates.length > 5" class="mb-4 max-w-md">
                <BaseInput
                    id="checklist-template-search"
                    v-model="query"
                    label="Search checklist templates"
                    :show-label="false"
                    :placeholder="$t('Search checklist templates')"
                    is-small
                />
            </div>

            <div v-if="visibleTemplates.length > 0" class="space-y-3">
                <SingleChecklistTemplateListView
                    v-for="template in visibleTemplates"
                    :key="template.id"
                    :checklist_template="template"
                    :other-names="namesExcept(checklist_templates, template.id)"
                    :initially-expanded="template.name === justCreatedName"
                />
            </div>

            <SettingsListEmpty
                v-else
                :text="$t('No checklist templates have been created yet.')"
                :filtered-text="$t('No checklist template matches your search.')"
                :filtered="query.trim() !== ''"
                action-label="New template"
                @reset="query = ''"
                @action="creating = true"
            />

            <p v-if="query.trim() !== '' && visibleTemplates.length > 0" class="mt-3 text-xs text-text-subtle">
                {{ $t('{shown} of {total} templates', {shown: visibleTemplates.length, total: checklist_templates.length}) }}
            </p>
        </SettingsCard>

        <EditChecklistTemplateModal
            v-if="creating"
            :other-names="namesExcept(checklist_templates)"
            @created="justCreatedName = $event"
            @closed="creating = false"
        />
    </ChecklistTemplatesHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import ChecklistTemplatesHeader from '@/Pages/ChecklistTemplates/Components/ChecklistTemplatesHeader.vue'
import SingleChecklistTemplateListView from '@/Pages/ChecklistTemplates/Components/SingleChecklistTemplateListView.vue'
import EditChecklistTemplateModal from '@/Pages/ChecklistTemplates/Components/EditChecklistTemplateModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import {matchesQuery, namesExcept} from '@/Artwork/Settings/settingsList.js'

const props = defineProps({
    checklist_templates: {type: Array, default: () => []},
})

const guideParagraphs = [
    'Templates are picked when creating a new checklist in a project or in your own tasks.',
    'A template brings along its tasks, their order, relative deadlines (X days after creation) and user assignments.',
]

const creating = ref(false)
const query = ref('')
// Eine eben angelegte Vorlage klappt auf, damit die Aufgaben gleich ergänzt werden können
const justCreatedName = ref('')

const visibleTemplates = computed(() => matchesQuery(props.checklist_templates, query.value))
</script>
