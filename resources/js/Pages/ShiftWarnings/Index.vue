<template>
    <ShiftSettingsHeader
        :title="$t('Shift warnings - rules')"
        :description="$t('Shift warnings are used to monitor and enforce compliance with labor regulations and internal policies.')"
    >
        <template v-if="canEdit" #actions>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <!-- Gleiche Rechte wie „Regel anlegen" (Route-Middleware rules,edit) -->
                <BaseUIButton
                    v-for="ruleSet in ruleSets"
                    :key="ruleSet.key"
                    @click="openDefaultsModal(ruleSet)"
                    :label="ruleSet.name"
                    use-translation
                    variant="secondary"
                    :icon="ruleSet.icon"
                    class="whitespace-nowrap"
                />
                <BaseUIButton
                    variant="primary"
                    icon="IconCirclePlus"
                    label="Create new rule"
                    class="whitespace-nowrap"
                    @click="openCreateModal"
                />
            </div>
        </template>

        <SettingsGuideBanner
            storage-key="settings-guide.shift.rules"
            title="How shift warning rules work"
            class="mb-6"
            :paragraphs="[
                'Rules automatically check the shift plan for violations of working time requirements — for example maximum hours, rest times or free days.',
                'Rule violations are marked in the shift plan and collected in the \'Open violations\' tab, where you can process, ignore or compensate them with substitute days off.'
            ]"
            footnote="A rule only applies to people whose contract is assigned to it."
        />

        <RuleViewSwitch current="rules" class="mb-4" />

        <SettingsCard :title="$t('Rules')" :count="ruleList.length">
            <div v-if="ruleList.length > 5" class="max-w-md">
                <BaseInput
                    id="shift-rule-search"
                    v-model="query"
                    label="Search rules"
                    :show-label="false"
                    :placeholder="$t('Search rules')"
                    is-small
                />
            </div>

            <ul
                v-if="visibleRules.length > 0"
                class="divide-y divide-border-subtle border-y border-border-subtle"
                :class="ruleList.length > 5 ? 'mt-4' : ''"
            >
                <SettingsRow
                    v-for="rule in visibleRules"
                    :key="rule.id"
                    :name="rule.name"
                    :color="rule.warning_color || '#ff0000'"
                    :clickable="canEdit"
                    :muted="!isRuleActive(rule)"
                    @open="editRule(rule)"
                >
                    <template #chips>
                        <BaseChip>{{ formatTriggerType(rule.trigger_type) }}</BaseChip>
                        <BaseChip v-if="!isRuleActive(rule)" variant="warning">{{ $t('Deactivated') }}</BaseChip>
                    </template>
                    <template #meta>
                        <span v-if="ruleValueText(rule)">{{ $t('Value') }}: {{ ruleValueText(rule) }}</span>
                        <span v-if="ruleValueText(rule)" aria-hidden="true">·</span>
                        <span v-if="rule.contracts.length > 0">
                            {{ $t('1 contract template | {count} contract templates', {count: rule.contracts.length}, rule.contracts.length) }}
                        </span>
                        <span v-else class="text-warning">{{ $t('No contract template assigned: the rule applies to nobody') }}</span>
                        <span aria-hidden="true">·</span>
                        <span>{{ openViolationsText(rule) }}</span>
                    </template>
                    <template v-if="canEdit" #actions>
                        <span class="mr-2">
                            <ArtworkBaseToggle
                                :id="`shift-rule-active-${rule.id}`"
                                :model-value="isRuleActive(rule)"
                                :label="$t('Active')"
                                is-small
                                :disabled="togglingRuleId === rule.id"
                                @update:model-value="(value) => toggleRuleActive(rule, value)"
                            />
                        </span>
                        <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="rule.name" @click="editRule(rule)" />
                        <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="rule.name" danger @click="deleteRule(rule)" />
                    </template>
                </SettingsRow>
            </ul>

            <SettingsListEmpty
                v-else
                :class="ruleList.length > 5 ? 'mt-4' : ''"
                :text="$t('Create a rule to have the shift plan checked automatically — e.g. daily maximum hours, rest times or work on Sundays and special days.')"
                :filtered-text="$t('No rule matches your search.')"
                :filtered="query.trim() !== ''"
                :action-label="canEdit ? 'Create rule' : ''"
                @reset="query = ''"
                @action="openCreateModal"
            />
        </SettingsCard>

        <ArtworkBaseModal v-if="showModal" @close="closeModal" :title="editingRule ? 'Edit Rule' : 'Create new rule'" :description="editingRule ? 'Edit the selected rule.' : 'Create a new shift warning rule.'">
            <div class="p-5">
                <form id="shift-rule-form" @submit.prevent="saveRule">
                    <div class="grid grid-cols-1 gap-4">
                        <div>
                            <BaseInput
                                v-model="form.name"
                                label="Name"
                                required
                                id="name"
                                :error="form.errors.name ?? ''"
                            />
                        </div>

                        <div>
                            <BaseTextarea
                                v-model="form.description"
                                label="Description"
                                id="description"
                                :error="form.errors.description ?? ''"
                            />
                        </div>

                        <div v-if="editingRule" class="mb-1">
                            <label class="block text-sm font-medium text-text-muted mb-1">{{ $t('Rule type') }}</label>
                            <p class="text-sm text-text">{{ formatTriggerType(form.trigger_type) }}</p>
                        </div>

                        <div v-if="!editingRule" class="relative">
                            <Listbox as="div" class="flex relative" v-model="form.trigger_type" id="ruleType">
                                <ListboxButton v-if="form.trigger_type !== ''" class="menu-button">
                                    <div class="flex items-center justify-between w-full">
                                    <span class="truncate items-center flex">
                                        <span class="!text-text">{{ formatTriggerType(form.trigger_type) }}</span>
                                    </span>
                                        <span class="pointer-events-none">
                                    <IconChevronDown stroke-width="1.5" class="h-5 w-5 text-text" aria-hidden="true"/>
                                </span>
                                    </div>
                                </ListboxButton>
                                <ListboxButton v-else class="menu-button">
                                    <div class="flex flex-grow text-sm/5 font-bold text-text-subtle text-left subpixel-antialiased">
                                        {{ $t('Rule type') }}
                                    </div>
                                    <span class="pointer-events-none">
                                         <IconChevronDown stroke-width="1.5" class="h-5 w-5 text-text" aria-hidden="true"/>
                                    </span>
                                </ListboxButton>
                                <transition leave-active-class="transition ease-in duration-100" leave-from-class="opacity-100" leave-to-class="opacity-0">
                                    <ListboxOptions class="absolute w-full z-10 mt-16 rounded-lg bg-surface-inverse shadow-lg max-h-40 pr-2 pt-2 pb-2 text-base ring-1 ring-black ring-opacity-5 overflow-y-scroll focus:outline-none sm:text-sm">
                                        <ListboxOption as="template" class="max-h-8" v-for="type in selectableRuleTypes" :key="type" :value="type" v-slot="{ active, selected }">
                                            <li :class="[active ? ' text-white' : 'text-text-subtle', 'group hover:border-l-4 hover:border-l-success cursor-pointer flex justify-between items-center py-2 pl-3 pr-9 text-sm subpixel-antialiased']">
                                                <div class="flex">
                                            <span :class="[selected ? 'text-sm/5 font-bold text-white' : 'font-normal', 'ml-4 block truncate']">
                                                {{ formatTriggerType(type) }}
                                            </span>
                                                </div>
                                                <span :class="[active ? ' text-white' : 'text-text-subtle', ' group flex justify-end items-center text-sm subpixel-antialiased']">
                                            <IconCheck stroke-width="1.5" v-if="selected" class="h-5 w-5 flex text-success" aria-hidden="true"/>
                                        </span>
                                            </li>
                                        </ListboxOption>
                                    </ListboxOptions>
                                </transition>
                            </Listbox>
                            <p v-if="form.errors.trigger_type" class="mt-1 text-xs text-danger">{{ form.errors.trigger_type }}</p>
                        </div>

                        <SettingsGuideBanner
                            v-if="triggerTypeHint"
                            variant="static"
                            title="What does this rule check?"
                            :paragraphs="[triggerTypeHint]"
                        />

                        <!-- Wert je Regeltyp: Stunden / Tage / Uhrzeit / kein Wert -->
                        <div v-if="valueKind === 'hours' || valueKind === 'days' || valueKind === 'count'">
                            <div class="flex items-end gap-2">
                                <div class="grow">
                                    <BaseInput
                                        v-model="form.individual_number_value"
                                        :label="valueLabel"
                                        :required="!valueOptional"
                                        type="number"
                                        :min="valueOptional ? 0 : (valueKind === 'hours' ? 0.5 : 1)"
                                        :step="valueKind === 'hours' ? 0.5 : 1"
                                        :placeholder="valuePlaceholder"
                                        id="individual_number_value"
                                    />
                                </div>
                                <span class="mb-2 text-sm text-text-subtle whitespace-nowrap">
                                    {{ valueUnit }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-text-subtle">{{ valueHelpText }}</p>
                            <p v-if="form.errors.individual_number_value" class="mt-1 text-xs text-danger">
                                {{ form.errors.individual_number_value }}
                            </p>
                        </div>

                        <div v-else-if="valueKind === 'time'">
                            <BaseInput
                                v-model="timeValue"
                                :label="$t('Time of day')"
                                required
                                type="time"
                                id="individual_number_time"
                                :placeholder="valuePlaceholder"
                            />
                            <p class="mt-1 text-xs text-text-subtle">{{ valueHelpText }}</p>
                            <p v-if="form.errors.individual_number_value" class="mt-1 text-xs text-danger">
                                {{ form.errors.individual_number_value }}
                            </p>
                        </div>

                        <!-- Ausgleichszeitraum (nur Wochendurchschnitt) -->
                        <div v-if="hasPeriodWeeks">
                            <div class="flex items-end gap-2">
                                <div class="grow">
                                    <BaseInput
                                        v-model.number="form.period_weeks"
                                        :label="$t('Period (weeks)')"
                                        required
                                        type="number"
                                        :min="2"
                                        :max="104"
                                        :step="1"
                                        :placeholder="periodPlaceholder"
                                        id="period_weeks"
                                    />
                                </div>
                                <span class="mb-2 text-sm text-text-subtle whitespace-nowrap">{{ $t('Weeks') }}</span>
                            </div>
                            <p class="mt-1 text-xs text-text-subtle">{{ periodWeeksHelpText }}</p>
                            <p v-if="form.errors.period_weeks" class="mt-1 text-xs text-danger">
                                {{ form.errors.period_weeks }}
                            </p>
                        </div>

                        <!-- Zusatzparameter je Regeltyp (shift_rules.config), Definition in ruleTypes.js -->
                        <div v-if="configFields.length" class="rounded-md border border-border-subtle p-3 space-y-3">
                            <p class="text-sm font-medium text-text">{{ $t('Additional settings of this rule') }}</p>
                            <div v-for="field in configFields" :key="field.key">
                                <BaseCheckbox
                                    v-if="field.kind === 'bool'"
                                    :id="`config_${field.key}`"
                                    :model-value="!!form.config[field.key]"
                                    :label="$t(field.label)"
                                    :description="field.hint ? $t(field.hint) : undefined"
                                    @update:modelValue="(checked) => { form.config[field.key] = checked }"
                                />
                                <ArtworkBaseListbox
                                    v-else-if="field.kind === 'weekday'"
                                    :model-value="weekdayItems.find((item) => item.id === Number(form.config[field.key])) ?? null"
                                    :items="weekdayItems"
                                    by="id"
                                    option-label="name"
                                    :label="$t(field.label)"
                                    @update:modelValue="(item) => { form.config[field.key] = item?.id ?? field.default }"
                                />
                                <ArtworkBaseListbox
                                    v-else-if="field.kind === 'shiftGroups'"
                                    :model-value="shiftGroupsFromIds(form.config[field.key])"
                                    :items="shiftGroups ?? []"
                                    multiple
                                    by="id"
                                    option-label="name"
                                    :label="$t(field.label)"
                                    :placeholder="$t('No shift groups selected')"
                                    :empty-text="$t('No shift groups available. Create them in the tab \'shift groups\'.')"
                                    @update:modelValue="(items) => { form.config[field.key] = (items ?? []).map((item) => item.id) }"
                                />
                                <BaseInput
                                    v-else-if="field.kind === 'time'"
                                    v-model="form.config[field.key]"
                                    :label="$t(field.label)"
                                    type="time"
                                    :id="`config_${field.key}`"
                                />
                                <BaseInput
                                    v-else-if="field.kind === 'int' || field.kind === 'hours'"
                                    v-model="form.config[field.key]"
                                    :label="$t(field.label)"
                                    type="number"
                                    :min="field.min ?? (field.kind === 'hours' ? 0.5 : 1)"
                                    :max="field.max"
                                    :step="field.kind === 'hours' ? 0.5 : 1"
                                    :placeholder="field.placeholder ?? ''"
                                    :id="`config_${field.key}`"
                                />
                                <BaseInput
                                    v-else
                                    v-model="configText[field.key]"
                                    :label="$t(field.label)"
                                    :required="!!field.required"
                                    type="text"
                                    :placeholder="field.placeholder ?? ''"
                                    :id="`config_${field.key}`"
                                />
                                <p v-if="field.hint && field.kind !== 'bool'" class="mt-1 text-xs text-text-subtle">{{ $t(field.hint) }}</p>
                                <p v-if="configError(field.key)" class="mt-1 text-xs text-danger">{{ configError(field.key) }}</p>
                            </div>
                        </div>

                        <div>
                            <BaseInput
                                v-model.number="form.default_compensation_days"
                                :label="$t('Default substitute days off')"
                                type="number"
                                id="default_compensation_days"
                                :min="0.5"
                                :step="0.5"
                            />
                            <p class="mt-1 text-xs text-text-subtle">{{ $t('Default number of substitute days off when a violation occurs') }}</p>
                            <p v-if="form.errors.default_compensation_days" class="mt-1 text-xs text-danger">
                                {{ form.errors.default_compensation_days }}
                            </p>
                        </div>

                        <div>
                            <BaseInput
                                v-model.number="form.default_compensation_deadline_days"
                                :label="$t('Default compensation deadline (days)')"
                                type="number"
                                id="default_compensation_deadline_days"
                                :min="1"
                                :step="1"
                            />
                            <p class="mt-1 text-xs text-text-subtle">{{ $t('Number of days after violation date by which the compensation day must be granted') }}</p>
                            <p v-if="form.errors.default_compensation_deadline_days" class="mt-1 text-xs text-danger">
                                {{ form.errors.default_compensation_deadline_days }}
                            </p>
                        </div>

                        <div>
                            <div class="flex items-center mb-2">
                                <label class="block text-sm font-medium text-text-muted mr-2">{{ $t('Warning color')}}</label>
                            </div>
                            <ColorPickerComponent
                                v-model="form.warning_color"
                                :label="$t('Warning color')"
                                class="!w-full"
                                :color="form.warning_color"
                                @updateColor="addColor"
                            />
                            <p v-if="form.errors.warning_color" class="mt-1 text-xs text-danger">{{ form.errors.warning_color }}</p>
                        </div>

                        <div>
                            <div class="relative">
                                <ArtworkBaseListbox
                                    v-model="selectedRuleContracts"
                                    :items="contracts ?? []"
                                    multiple
                                    by="id"
                                    option-label="name"
                                    :placeholder="$t('Assign contracts')"
                                    :search-threshold="0"
                                    search-placeholder="Search contracts..."
                                    :empty-text="$t('No contracts found.')"
                                />
                            </div>

                            <!-- Display selected contracts -->
                            <div class="mt-2">
                                <span v-if="form.contract_ids.length > 0" class="text-sm text-text-muted">
                                    {{ form.contract_ids.length }} {{ $t('Contract(s) selected')}}
                                </span>
                                <span v-else class="text-sm text-text-subtle">{{ $t('No contracts selected')}}</span>
                            </div>

                            <SettingsGuideBanner
                                variant="static"
                                title="Who is covered by this rule?"
                                class="mt-3"
                                :paragraphs="[
                                    'Without assigned contracts this rule applies to nobody: only people who have one of the assigned contracts in their user profile are checked.'
                                ]"
                            />
                        </div>

                        <!-- Benachrichtigen: Personen, die bei neuen Verstößen informiert werden -->
                        <div v-if="users && users.length">
                            <div class="relative">
                                <Listbox as="div" class="flex relative" v-model="form.user_ids" id="notifyUserIds" multiple>
                                    <ListboxButton class="menu-button">
                                        <div class="flex flex-grow text-sm/5 font-bold text-text-subtle text-left subpixel-antialiased">
                                            {{ $t('Notify on rule violation') }}
                                        </div>
                                        <span class="pointer-events-none">
                                            <IconChevronDown stroke-width="1.5" class="h-5 w-5 text-text" aria-hidden="true"/>
                                        </span>
                                    </ListboxButton>
                                    <transition leave-active-class="transition ease-in duration-100" leave-from-class="opacity-100" leave-to-class="opacity-0">
                                        <ListboxOptions class="absolute w-full z-10 mt-16 rounded-lg bg-surface-inverse shadow-lg max-h-40 pr-2 pt-2 pb-2 text-base ring-1 ring-black ring-opacity-5 overflow-y-scroll focus:outline-none sm:text-sm">
                                            <ListboxOption
                                                as="template"
                                                class="max-h-8"
                                                v-for="user in users"
                                                :key="user.id"
                                                :value="user.id"
                                                v-slot="{ active, selected }"
                                            >
                                                <li :class="[active ? ' text-white' : 'text-text-subtle', 'group hover:border-l-4 hover:border-l-success cursor-pointer flex justify-between items-center py-2 pl-3 pr-9 text-sm subpixel-antialiased']">
                                                    <div class="flex">
                                                        <span :class="[selected ? 'text-sm/5 font-bold text-white' : 'font-normal', 'ml-4 block truncate']">
                                                            {{ user.first_name }} {{ user.last_name }}
                                                        </span>
                                                    </div>
                                                    <span :class="[active ? ' text-white' : 'text-text-subtle', ' group flex justify-end items-center text-sm subpixel-antialiased']">
                                                        <IconCheck stroke-width="1.5" v-if="selected" class="h-5 w-5 flex text-success" aria-hidden="true"/>
                                                    </span>
                                                </li>
                                            </ListboxOption>
                                        </ListboxOptions>
                                    </transition>
                                </Listbox>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-1">
                                <span
                                    v-for="user in selectedNotifyUsers"
                                    :key="user.id"
                                    class="inline-flex items-center gap-1 rounded-full bg-surface-sunken px-2 py-0.5 text-xs text-text"
                                >
                                    {{ user.first_name }} {{ user.last_name }}
                                    <button type="button" class="text-text-subtle hover:text-danger" @click="removeNotifyUser(user.id)">
                                        <IconX class="h-3 w-3" stroke-width="2" />
                                    </button>
                                </span>
                                <span v-if="!selectedNotifyUsers.length" class="text-sm text-text-subtle">{{ $t('Nobody is notified') }}</span>
                            </div>
                        </div>
                        <!-- Altbestand: Empfänger*innen ohne Dienstplan-Recht werden beim Bearbeiten aus dem Formular
                             genommen (und beim nächsten Speichern serverseitig bereinigt) — kurz erklären, warum -->
                        <p v-if="removedNotifyRecipients > 0" class="text-xs text-text-subtle">
                            {{ $t('{n} recipients without shift-plan permission were removed from this rule.', { n: removedNotifyRecipients }) }}
                        </p>
                    </div>

                </form>
            </div>
            <template #footer>
                <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="form.processing" @click="closeModal" />
                <BaseUIButton
                    variant="primary"
                    type="submit"
                    form="shift-rule-form"
                    :label="editingRule ? 'Save' : 'Create'"
                    icon="IconCheck"
                    :processing="form.processing"
                />
            </template>
        </ArtworkBaseModal>

        <!-- Regelsatz anlegen (gesetzliche Standardregeln nach ArbZG, NV Bühne …) -->
        <ArtworkBaseModal
            v-if="showDefaultsModal && activeRuleSet"
            @close="closeDefaultsModal"
            :title="activeRuleSet.name"
            :description="activeRuleSet.description"
        >
            <div class="p-5">
                <form id="shift-rule-defaults-form" @submit.prevent="saveDefaults">
                    <SettingsGuideBanner
                        variant="static"
                        title="What happens here?"
                        :paragraphs="[
                            'The rules below are created with the standard values of this rule set. Afterwards they are ordinary rules: you can rename, adjust or delete them at any time.',
                            'A rule that already exists with the same type, value and settings is not created again. It is only assigned to the selected contract templates that are still missing.'
                        ]"
                    />

                    <div class="mt-4 flex items-center justify-between">
                        <p class="text-sm font-medium text-text">{{ $t('Rules to create') }}</p>
                        <button type="button" class="text-xs text-text-subtle underline hover:text-text" @click="toggleAllDefaultRules">
                            {{ allDefaultRulesSelected ? $t('Deselect all') : $t('Select all') }}
                        </button>
                    </div>
                    <ul class="mt-2 divide-y divide-border-subtle rounded-lg border border-border-subtle">
                        <li v-for="definition in activeRuleSetRules" :key="definition.key" class="px-3 py-2">
                            <BaseCheckbox
                                :id="`legal-default-${definition.key}`"
                                :model-value="defaultsForm.rules.includes(definition.key)"
                                :description="`${definition.legal_basis} – ${definition.reason}`"
                                @update:modelValue="(checked) => toggleDefaultRule(definition.key, checked)"
                            >
                                <template #label>
                                    <span class="flex flex-wrap items-baseline gap-x-2">
                                        <span>{{ definition.name }}</span>
                                        <span class="text-xs font-normal text-text-subtle">{{ defaultRuleValueText(definition) }}</span>
                                    </span>
                                </template>
                            </BaseCheckbox>
                        </li>
                    </ul>
                    <p v-if="defaultsForm.errors.rules" class="mt-1 text-xs text-danger">{{ defaultsForm.errors.rules }}</p>

                    <div class="mt-4">
                        <div class="relative">
                            <ArtworkBaseListbox
                                v-model="selectedDefaultContracts"
                                :items="contracts ?? []"
                                multiple
                                by="id"
                                option-label="name"
                                :placeholder="$t('Assign contracts')"
                                :search-threshold="0"
                                search-placeholder="Search contracts..."
                                :empty-text="$t('No contracts found.')"
                            />
                        </div>
                        <div class="mt-2">
                            <span v-if="defaultsForm.contract_ids.length > 0" class="text-sm text-text-muted">
                                {{ defaultsForm.contract_ids.length }} {{ $t('Contract(s) selected') }}
                            </span>
                            <span v-else class="text-sm text-text-subtle">{{ $t('No contracts selected') }}</span>
                        </div>
                        <p v-if="defaultsForm.errors.contract_ids" class="mt-1 text-xs text-danger">{{ defaultsForm.errors.contract_ids }}</p>
                        <SettingsGuideBanner
                            variant="static"
                            title="Who is covered by this rule?"
                            class="mt-3"
                            :paragraphs="[
                                'Without assigned contracts this rule applies to nobody: only people who have one of the assigned contracts in their user profile are checked.'
                            ]"
                        />
                    </div>

                </form>
            </div>
            <template #footer>
                <BaseUIButton
                    label="Cancel"
                    is-cancel-button
                    hide-icon
                    :disabled="defaultsForm.processing"
                    @click="closeDefaultsModal"
                />
                <BaseUIButton
                    variant="primary"
                    type="submit"
                    form="shift-rule-defaults-form"
                    label="Create selected rules"
                    icon="IconCheck"
                    :disabled="defaultsForm.rules.length === 0"
                    :processing="defaultsForm.processing"
                />
            </template>
        </ArtworkBaseModal>

        <ConfirmDeleteModal
            v-if="ruleToDelete"
            :title="$t('Delete rule')"
            :description="deleteRuleDescription"
            :loading="deletingRule"
            @delete="confirmDeleteRule"
            @closed="closeDeleteRuleModal"
        />
    </ShiftSettingsHeader>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import ShiftSettingsHeader from "@/Pages/Settings/Components/ShiftSettingsHeader.vue";
import SettingsGuideBanner from "@/Artwork/Guide/SettingsGuideBanner.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue";
import BaseTextarea from "@/Artwork/Inputs/BaseTextarea.vue";
import ColorPickerComponent from "@/Components/Globale/ColorPickerComponent.vue";
import {IconCheck, IconChevronDown, IconX} from "@tabler/icons-vue";
import {Listbox, ListboxButton, ListboxOption, ListboxOptions} from "@headlessui/vue";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import SettingsCard from "@/Artwork/Settings/SettingsCard.vue";
import SettingsRow from "@/Artwork/Settings/SettingsRow.vue";
import SettingsRowAction from "@/Artwork/Settings/SettingsRowAction.vue";
import SettingsListEmpty from "@/Artwork/Settings/SettingsListEmpty.vue";
import BaseChip from "@/Artwork/Chips/BaseChip.vue";
import ArtworkBaseToggle from "@/Artwork/Toggles/ArtworkBaseToggle.vue";
import {showAppToast} from "@/Helper/appToast.js";
import {useShiftSettingsAccess} from "@/Composeables/useShiftSettingsAccess.js";
import {filterRules, ruleActiveState} from "@/Pages/ShiftWarnings/ruleList.js";
import RuleViewSwitch from "@/Pages/ShiftWarnings/Components/RuleViewSwitch.vue";
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import {
    RULE_TYPES,
    SELECTABLE_RULE_TYPES,
    decimalHourToTime,
    formatNumber,
    WEEKDAY_KEYS,
    defaultRuleConfig,
    displayToMonthDay,
    formatRuleValue,
    monthDayToDisplay,
    ruleTypeConfigFields,
    ruleTypeHasPeriodWeeks,
    ruleTypeLabelKey,
    ruleTypeValueKind,
    ruleTypeValueOptional,
    timeToDecimalHour,
} from "@/Pages/ShiftWarnings/ruleTypes.js";

const props = defineProps({
    rules: Array,
    availableRuleTypes: Array,
    contracts: Array,
    users: { type: Array, default: () => [] },
    // Gesetzliche Standardregeln (Definitionen aus LegalDefaultShiftRules, keine Kopie hier)
    legalDefaultRules: { type: Array, default: () => [] },
    // Regelsätze (ShiftRuleSets): je Satz key, name, description, icon und rules
    ruleSets: { type: Array, default: () => [] },
    // Schichtgruppen für Zusatzparameter, die Schichtgruppen referenzieren
    shiftGroups: { type: Array, default: () => [] },
})

const { t: $t } = useI18n()

// Wer nur ansehen darf, bekommt keine Knöpfe (Spiegel der Middleware shift-settings-area:rules,edit)
const { canEdit: canEditArea } = useShiftSettingsAccess()
const canEdit = computed(() => canEditArea('rules'))

// --- Liste: Suche, Kennzahlen je Zeile, Schalter „aktiv" ------------------------------------

const ruleList = computed(() => props.rules ?? [])
const query = ref('')
const visibleRules = computed(() => filterRules(ruleList.value, query.value, formatTriggerType))

function ruleValueText(rule) {
    const value = formatRuleValue(rule, $t)
    return value && value !== '–' ? value : ''
}

function openViolationsText(rule) {
    const count = rule.open_violations_count ?? 0
    return count > 0
        ? $t('1 open violation | {count} open violations', { count }, count)
        : $t('No open violations')
}

// Der Schalter zeigt den neuen Zustand sofort; scheitert das Speichern, springt er zurück
const pendingActive = reactive({})
const togglingRuleId = ref(null)
const isRuleActive = (rule) => ruleActiveState(rule, pendingActive)

function toggleRuleActive(rule, value) {
    if (togglingRuleId.value !== null) return
    pendingActive[rule.id] = value
    togglingRuleId.value = rule.id
    router.patch(route('shift-rules.active.update', rule.id), { is_active: value }, {
        preserveScroll: true,
        preserveState: true,
        onError: () => showAppToast('error', $t('Failed to save')),
        onFinish: () => {
            // Nach Erfolg liefert die Seite den gespeicherten Zustand, sonst gilt wieder der alte
            delete pendingActive[rule.id]
            togglingRuleId.value = null
        },
    })
}

const showModal = ref(false)
const editingRule = ref(null)
// Anzahl der beim Öffnen entfernten Benachrichtigungs-Empfänger*innen ohne Dienstplan-Recht (Altbestand)
const removedNotifyRecipients = ref(0)
const ruleToDelete = ref(null)

// Vertragsauswahl: durchsuchbare Mehrfachauswahl (Häuser haben schnell 50+ Verträge).
// Die Formulare halten IDs, die Listbox arbeitet mit Objekten – hier die Brücke.
const contractsById = computed(() => new Map((props.contracts ?? []).map((contract) => [contract.id, contract])))
const contractsFromIds = (ids) => (ids ?? []).map((id) => contractsById.value.get(id)).filter(Boolean)

const form = useForm({
    name: '',
    description: '',
    trigger_type: '',
    individual_number_value: null,
    period_weeks: null,
    // Zusatzparameter je Regeltyp (shift_rules.config), null wenn der Typ keine kennt
    config: null,
    warning_color: '#ff6b6b',
    default_compensation_days: null,
    default_compensation_deadline_days: null,
    contract_ids: [],
    user_ids: []
})

// --- Zusatzparameter je Regeltyp ------------------------------------------------------------

const configFields = computed(() => ruleTypeConfigFields(form.trigger_type))

// Kalendertage werden als "TT.MM." eingegeben und als "MM-DD" gespeichert: Texte getrennt halten
const configText = reactive({})

const weekdayItems = computed(() => WEEKDAY_KEYS.map((key, index) => ({ id: index + 1, name: $t(key) })))

const shiftGroupsById = computed(() => new Map((props.shiftGroups ?? []).map((group) => [group.id, group])))
const shiftGroupsFromIds = (ids) => (ids ?? []).map((id) => shiftGroupsById.value.get(id)).filter(Boolean)

/** Konfiguration des Formulars setzen: Standardwerte des Typs, überschrieben mit den gespeicherten Werten */
function applyConfig(type, stored = null) {
    const defaults = defaultRuleConfig(type)
    form.config = defaults ? { ...defaults, ...(stored ?? {}) } : null
    Object.keys(configText).forEach((key) => delete configText[key])
    ruleTypeConfigFields(type).forEach((field) => {
        if (field.kind === 'monthDay') {
            configText[field.key] = monthDayToDisplay(form.config[field.key])
        } else if (field.kind === 'monthDayList') {
            configText[field.key] = (form.config[field.key] ?? []).map(monthDayToDisplay).join(', ')
        }
    })
}

/** Konfiguration zum Speichern: Kalendertag-Texte in "MM-DD" übersetzen, leere Zahlen als null */
function configForSubmit() {
    if (!form.config) return null
    const config = { ...form.config }
    ruleTypeConfigFields(form.trigger_type).forEach((field) => {
        if (field.kind === 'monthDay') {
            config[field.key] = displayToMonthDay(configText[field.key]) || null
        } else if (field.kind === 'monthDayList') {
            config[field.key] = String(configText[field.key] ?? '')
                .split(',')
                .map((part) => displayToMonthDay(part))
                .filter((part) => part !== '')
        } else if ((field.kind === 'int' || field.kind === 'hours') && config[field.key] === '') {
            config[field.key] = null
        }
    })
    return config
}

/** Validierungsfehler eines Zusatzparameters (auch von Listeneinträgen wie config.excluded_dates.0) */
function configError(key) {
    const prefix = `config.${key}`
    const match = Object.keys(form.errors).find((errorKey) => errorKey === prefix || errorKey.startsWith(`${prefix}.`))
    return match ? form.errors[match] : null
}

// Beim Anlegen: Regeltyp gewählt → Standardwerte seiner Zusatzparameter
watch(() => form.trigger_type, (type) => {
    if (!editingRule.value) {
        applyConfig(type)
    }
})

// Nur Typen anbieten, die das Backend kennt (availableRuleTypes) — in der Reihenfolge aus ruleTypes.js
const selectableRuleTypes = computed(() => {
    const backend = props.availableRuleTypes ?? []
    return SELECTABLE_RULE_TYPES.filter((type) => backend.includes(type))
})

function formatTriggerType(type) {
    const key = ruleTypeLabelKey(type)
    return key ? $t(key) : type
}

const triggerTypeHint = computed(() => {
    const hint = RULE_TYPES[form.trigger_type]?.hint
    return hint ? $t(hint) : null
})

const valueKind = computed(() => (form.trigger_type ? ruleTypeValueKind(form.trigger_type) : 'none'))
const valueOptional = computed(() => ruleTypeValueOptional(form.trigger_type))
const valuePlaceholder = computed(() => RULE_TYPES[form.trigger_type]?.placeholder ?? '')
const hasPeriodWeeks = computed(() => ruleTypeHasPeriodWeeks(form.trigger_type))
const periodPlaceholder = computed(() => RULE_TYPES[form.trigger_type]?.periodPlaceholder ?? '')

// Erklärt, was Wert und Zeitraum beim Wochendurchschnitt steuern — mit den aktuellen Eingaben
const periodWeeksHelpText = computed(() => $t(
    'For every week the average of the last {n} weeks is checked. If it exceeds {x} h, a violation is created.',
    {
        n: form.period_weeks || periodPlaceholder.value || 'n',
        x: form.individual_number_value || valuePlaceholder.value || 'x',
    }
))

const valueLabel = computed(() => {
    switch (valueKind.value) {
        case 'hours':
            return $t('Value (hours)')
        case 'count':
            return $t('Value (count)')
        default:
            return $t('Value (days)')
    }
})

const valueUnit = computed(() => {
    switch (valueKind.value) {
        case 'hours':
            return 'h'
        case 'count':
            return $t('Sundays')
        default:
            return $t('Days')
    }
})

const valueHelpText = computed(() => {
    switch (valueKind.value) {
        case 'hours':
            return $t('Hours, half hours allowed (e.g. 8 or 10.5).')
        case 'days':
            if (form.trigger_type === 'minFreeDaysPerWeek') {
                return $t('Whole days. Leave empty or 0 to use "free whole days per week" from the contract.')
            }
            return $t('Whole days.')
        case 'count':
            if (form.trigger_type === 'minFreeSundaysPerYear') {
                return $t('Whole number. Leave empty or 0 for the legal default of 15 free Sundays per calendar year.')
            }
            return $t('Whole number. Leave empty or 0 to use the target from the contract (free Sundays with Saturday/Monday per season half).')
        case 'time':
            return $t('Time of day as HH:MM — a morning off requires the shift to start at or after this time, an afternoon off requires it to end at or before.')
        default:
            return ''
    }
})

// Uhrzeit-Picker (HH:MM) <-> Dezimalstunde im Formular (14:30 <-> 14.5)
const timeValue = computed({
    get: () => decimalHourToTime(form.individual_number_value),
    set: (value) => {
        form.individual_number_value = timeToDecimalHour(value)
    },
})

const selectedNotifyUsers = computed(() =>
    (props.users ?? []).filter((user) => form.user_ids.includes(user.id))
)

function removeNotifyUser(userId) {
    form.user_ids = form.user_ids.filter((id) => id !== userId)
}

function openCreateModal() {
    editingRule.value = null
    resetForm()
    showModal.value = true
}

const addColor = (color) => {
    form.warning_color = color
}

function editRule(rule) {
    editingRule.value = rule
    form.name = rule.name
    form.description = rule.description || ''
    form.trigger_type = rule.trigger_type
    form.individual_number_value = ruleTypeValueKind(rule.trigger_type) === 'none' ? null : rule.individual_number_value
    form.period_weeks = ruleTypeHasPeriodWeeks(rule.trigger_type) ? (rule.period_weeks ?? null) : null
    applyConfig(rule.trigger_type, rule.config)
    form.warning_color = rule.warning_color
    form.default_compensation_days = rule.default_compensation_days ?? null
    form.default_compensation_deadline_days = rule.default_compensation_deadline_days ?? null
    form.contract_ids = rule.contracts ? rule.contracts.map(c => c.id) : []
    // Nur Personen übernehmen, die der Controller als berechtigt liefert (props.users) — Altbestand
    // ohne Dienstplan-Recht fällt aus dem Formular und wird beim nächsten Speichern bereinigt.
    const eligibleUserIds = new Set((props.users ?? []).map((user) => user.id))
    const notifyUserIds = rule.users_to_notify ? rule.users_to_notify.map(u => u.id) : []
    form.user_ids = notifyUserIds.filter((id) => eligibleUserIds.has(id))
    removedNotifyRecipients.value = notifyUserIds.length - form.user_ids.length
    form.clearErrors()
    showModal.value = true
}

function closeModal() {
    showModal.value = false
    editingRule.value = null
    resetForm()
}

function resetForm() {
    removedNotifyRecipients.value = 0
    form.name = ''
    form.description = ''
    form.trigger_type = ''
    form.individual_number_value = null
    form.period_weeks = null
    applyConfig('')
    form.warning_color = '#ff6b6b'
    form.default_compensation_days = null
    form.default_compensation_deadline_days = null
    form.contract_ids = []
    form.user_ids = []
    form.clearErrors()
}

function saveRule() {
    const url = editingRule.value
        ? route('shift-rules.update', editingRule.value.id)
        : route('shift-rules.store')

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            closeModal()
        }
    }

    // Typen ohne Wert senden null (Backend ignoriert den Wert und speichert 0); Zeitraum nur beim Wochendurchschnitt
    form.transform((data) => ({
        ...data,
        individual_number_value: valueKind.value === 'none' ? null : data.individual_number_value,
        period_weeks: hasPeriodWeeks.value ? data.period_weeks : null,
        config: configForSubmit(),
    }))

    if (editingRule.value) {
        form.put(url, options)
    } else {
        form.post(url, options)
    }
}

// --- Regelsätze (gesetzliche Standardregeln, NV Bühne …) ------------------------------------

const showDefaultsModal = ref(false)
// Der Regelsatz, dessen Dialog gerade offen ist
const activeRuleSet = ref(null)
const activeRuleSetRules = computed(() => activeRuleSet.value?.rules ?? [])

const defaultsForm = useForm({
    set: null,
    rules: [],
    contract_ids: [],
})

const selectedRuleContracts = computed({
    get: () => contractsFromIds(form.contract_ids),
    set: (items) => { form.contract_ids = (items ?? []).map((contract) => contract.id) },
})
const selectedDefaultContracts = computed({
    get: () => contractsFromIds(defaultsForm.contract_ids),
    set: (items) => { defaultsForm.contract_ids = (items ?? []).map((contract) => contract.id) },
})

const allDefaultRulesSelected = computed(() =>
    activeRuleSetRules.value.length > 0 && defaultsForm.rules.length === activeRuleSetRules.value.length
)

function openDefaultsModal(ruleSet) {
    activeRuleSet.value = ruleSet
    defaultsForm.set = ruleSet.key
    // Alle Regeln vorbelegt. Vorlagen nur bei den gesetzlichen Standardregeln: Sie gelten für alle,
    // ein Tarif-Regelsatz dagegen nur für die Verträge, die diesem Tarif unterliegen.
    defaultsForm.rules = ruleSet.rules.map((definition) => definition.key)
    defaultsForm.contract_ids = ruleSet.key === 'legal'
        ? (props.contracts ?? []).map((contract) => contract.id)
        : []
    defaultsForm.clearErrors()
    showDefaultsModal.value = true
}

function closeDefaultsModal() {
    showDefaultsModal.value = false
}

function toggleDefaultRule(key, checked) {
    if (checked) {
        if (!defaultsForm.rules.includes(key)) defaultsForm.rules = [...defaultsForm.rules, key]
    } else {
        defaultsForm.rules = defaultsForm.rules.filter((item) => item !== key)
    }
}

function toggleAllDefaultRules() {
    defaultsForm.rules = allDefaultRulesSelected.value
        ? []
        : activeRuleSetRules.value.map((definition) => definition.key)
}

/** Wert + ggf. Ersatzruhetag-Voreinstellung einer Standardregel, z. B. "48 h Ø über 24 Wochen" */
function defaultRuleValueText(definition) {
    const parts = []
    const value = formatRuleValue(definition, $t)
    if (value && value !== '–') parts.push(value)
    if (definition.default_compensation_days) {
        parts.push($t('{days} substitute day(s) off within {deadline} days', {
            days: formatNumber(definition.default_compensation_days),
            deadline: definition.default_compensation_deadline_days ?? '–',
        }))
    }
    return parts.join(' · ')
}

function saveDefaults() {
    defaultsForm.post(route('shift-rules.defaults.store'), {
        preserveScroll: true,
        onSuccess: () => closeDefaultsModal(),
    })
}

// --- Löschen ----------------------------------------------------------------------------------

const deletingRule = ref(false)

/**
 * Nennt Name und Zahl der offenen Verstöße, die mit gelöscht werden, und weist auf die Alternative
 * „deaktivieren“ hin (dann bleiben die offenen Verstöße stehen).
 */
const deleteRuleDescription = computed(() => {
    const rule = ruleToDelete.value
    if (!rule) return ''
    const count = rule.deletable_violations_count ?? 0
    const parts = [$t('The rule “{name}” is deleted.', { name: rule.name })]
    parts.push(count > 0
        ? $t(
            '1 open violation of this rule is deleted with it. | {count} open violations of this rule are deleted with it.',
            { count },
            count
        )
        : $t('It has no open violations that would be deleted with it.'))
    parts.push($t('Processed, ignored and manually created violations stay as history.'))
    if (rule.is_active) {
        parts.push($t('Alternative: deactivate the rule with the switch in the list. It is then no longer checked and its open violations stay.'))
    }
    return parts.join(' ')
})

function deleteRule(rule) {
    ruleToDelete.value = rule
}

function closeDeleteRuleModal() {
    if (deletingRule.value) return
    ruleToDelete.value = null
}

function confirmDeleteRule() {
    if (!ruleToDelete.value || deletingRule.value) return
    deletingRule.value = true
    router.delete(route('shift-rules.destroy', ruleToDelete.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deletingRule.value = false
            ruleToDelete.value = null
        },
    })
}
</script>
