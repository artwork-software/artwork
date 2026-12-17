<template>
    <ArtworkBaseModal
        v-if="show"
        @close="closeModal"
        :title="isCreateMode ? $t('Create a new component') : $t('Edit component')"
        :description="modalDescription"
    >
        <!-- Ladezustand beim Bearbeiten: die Komponente wird mit ihren Berechtigungen nachgeladen -->
        <div v-if="loading" class="flex items-center gap-2 py-10 text-sm text-text-subtle" role="status">
            <PropertyIcon name="IconLoader2" class="size-5 animate-spin" aria-hidden="true" />
            {{ $t('Loading') }}…
        </div>
        <div
            v-else-if="loadFailed"
            class="rounded-md border border-danger-border bg-danger-surface px-3 py-3 text-sm text-danger"
            role="alert"
        >
            {{ $t('The component could not be loaded.') }}
        </div>
        <!-- Enter speichert hier bewusst nicht: der Dialog enthält Suchfelder und Optionslisten -->
        <form v-else :id="formId" novalidate @submit.prevent>
            <div class="grid grid-cols-1 gap-6">
                <!-- Typ-Auswahl (nur im Create) (neu) -->
                <div v-if="isCreateMode">
                    <ArtworkBaseListbox
                        v-model="selectedType"
                        :items="typesArray"
                        :option-label="(o) => `${$t(o.name)}`"
                        option-key="name"
                        by="name"
                        placeholder="Component Layout"
                        :enable-search="true"
                        :search-keys="['name']"
                    />
                    <p v-if="saveErrors.type" class="mt-1 text-[11.5px] text-danger" role="alert">
                        {{ saveErrors.type }}
                    </p>
                    <p class="mt-1.5 text-xs text-text-subtle">
                        {{ $t('The type cannot be changed once the component has been created.') }}
                    </p>
                </div>

                <!-- Name -->
                <div>
                    <div class="flex items-end gap-x-2">
                        <BaseInput
                            class="grow"
                            :label="$t('Name of the component')"
                            v-model="componentName"
                            id="componentName"
                            required
                            :error="nameError"
                        />
                        <div class="mb-2">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.name)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>
                </div>

                <!-- Basisdaten (aus availableFields / data) -->
                <div v-if="!componentToEdit?.special" class="grid grid-cols-1 gap-5">
                    <div class="text-sm font-semibold text-text">
                        {{ isCreateMode ? $t('Enter basic data') : $t('Edit basic data') }}
                    </div>

                    <!-- Titel -->
                    <div v-if="'title' in textData" class="flex items-end gap-x-2">
                        <BaseInput class="grow" :label="$t('Title')" v-model="textData.title" id="title" />
                        <div class="mb-2">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.title)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>

                    <!-- Untertext (Überschrift) -->
                    <div v-if="'subtitle' in textData" class="flex items-start gap-x-2">
                        <BaseTextarea
                            id="subtitle"
                            class="grow"
                            v-model="textData.subtitle"
                            label="Text below the heading"
                            :rows="2"
                        />
                        <div class="mt-7">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.subtitle)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>

                    <!-- Balkenfarbe (Überschrift als farbiger Abschnittsbalken) -->
                    <fieldset v-if="'bar_color' in textData">
                        <div class="flex items-center gap-x-1.5">
                            <legend class="text-xs text-text-subtle">{{ $t('Section bar') }}</legend>
                            <ToolTipComponent
                                direction="right"
                                :tooltip-text="$t(fieldTooltips.bar_color)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                class="rounded-lg border px-3 py-1.5 text-xs"
                                :class="!textData.bar_color ? 'border-accent-600 text-accent-700 font-semibold' : 'border-border-subtle text-text-muted'"
                                :aria-pressed="String(!textData.bar_color)"
                                @click="textData.bar_color = ''"
                            >
                                {{ $t('No bar') }}
                            </button>
                            <button
                                v-for="swatch in barColorSwatches"
                                :key="swatch"
                                type="button"
                                class="size-7 rounded-md ring-offset-2"
                                :class="textData.bar_color?.toLowerCase() === swatch.toLowerCase() ? 'ring-2 ring-accent-600' : 'ring-1 ring-border-subtle'"
                                :style="{ backgroundColor: swatch }"
                                :title="swatch"
                                :aria-label="$t('Bar color {0}', [swatch])"
                                :aria-pressed="String(textData.bar_color?.toLowerCase() === swatch.toLowerCase())"
                                @click="textData.bar_color = swatch"
                            />
                            <label class="flex items-center gap-2 text-xs text-text-muted">
                                <input
                                    type="color"
                                    class="h-7 w-10 cursor-pointer rounded border border-border-subtle bg-white p-0.5"
                                    :value="textData.bar_color || '#EB7A3D'"
                                    @input="textData.bar_color = $event.target.value.toUpperCase()"
                                />
                                {{ $t('Custom color') }}
                            </label>
                        </div>
                        <div
                            v-if="textData.bar_color"
                            class="mt-3 rounded-md px-4 py-2.5 text-sm font-semibold"
                            :style="{ backgroundColor: textData.bar_color, color: getTextColorBasedOnBackground(textData.bar_color) }"
                        >
                            {{ textData.title || $t('Preview') }}
                        </div>
                    </fieldset>

                    <!-- Label -->
                    <div v-if="'label' in textData" class="flex items-end gap-x-2">
                        <BaseInput class="grow" :label="$t('label')" v-model="textData.label" id="label" />
                        <div class="mb-2">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.label)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>

                    <!-- Text -->
                    <div v-if="'text' in textData" class="flex items-end gap-x-2">
                        <BaseInput class="grow" :label="$t('Text')" v-model="textData.text" id="text" />
                        <div class="mb-2">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.text)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>

                    <!-- Placeholder -->
                    <div v-if="'placeholder' in textData" class="flex items-end gap-x-2">
                        <BaseInput class="grow" :label="$t('Placeholder')" v-model="textData.placeholder" id="placeholder" />
                        <div class="mb-2">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.placeholder)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>

                    <!-- Zeichenbegrenzung (Textfeld, Textbereich) -->
                    <div v-if="'max_length' in textData">
                        <div class="flex items-center gap-x-1.5">
                            <label for="max_length" class="text-xs text-text-subtle">
                                {{ $t('Character limit') }}
                            </label>
                            <ToolTipComponent
                                direction="right"
                                :tooltip-text="$t(fieldTooltips.max_length)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                        <BaseInput
                            id="max_length"
                            class="mt-2"
                            type="number"
                            label="Character limit"
                            :show-label="false"
                            :min="1"
                            :max="65000"
                            :placeholder="$t('No limit')"
                            :model-value="textData.max_length"
                            :error="saveErrors['data.max_length'] ?? saveErrors['data.text'] ?? ''"
                            @update:model-value="textData.max_length = toNumberOrNull($event)"
                        />
                    </div>

                    <!-- Placeholder Label -->
                    <div v-if="'placeholder_label' in textData" class="flex items-end gap-x-2">
                        <BaseInput class="grow" :label="$t('Placeholder label')" v-model="textData.placeholder_label" id="placeholder_label" />
                        <div class="mb-2">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.placeholder_label)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>

                    <!-- Placeholder URL -->
                    <div v-if="'placeholder_url' in textData" class="flex items-end gap-x-2">
                        <BaseInput class="grow" :label="$t('Placeholder URL')" v-model="textData.placeholder_url" id="placeholder_url" />
                        <div class="mb-2">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.placeholder_url)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>

                    <!-- Währung (Positionstabelle) -->
                    <div v-if="'currency' in textData" class="flex items-end gap-x-2">
                        <BaseInput class="grow" :label="$t('Currency')" v-model="textData.currency" id="currency" placeholder="CHF" />
                        <div class="mb-2">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.currency)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>

                    <!-- Steuersatz (Positionstabelle) -->
                    <div v-if="'tax_rate' in textData" class="flex items-end gap-x-2">
                        <BaseInput
                            class="grow"
                            type="number"
                            :label="$t('Tax rate in percent')"
                            v-model="textData.tax_rate"
                            id="tax_rate"
                            :min="0"
                            :max="100"
                            :step="0.1"
                        />
                        <div class="mb-2">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.tax_rate)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>

                    <!-- Max Items -->
                    <div v-if="'max_items' in textData">
                        <div class="flex items-center gap-x-1.5">
                            <label for="max_items" class="text-xs text-text-subtle">
                                {{ $t(currentTypeName === 'PositionTable' ? 'Max positions' : 'Max links') }}
                            </label>
                            <ToolTipComponent
                                direction="right"
                                :tooltip-text="$t(fieldTooltips.max_items)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                        <BaseInput
                            id="max_items"
                            class="mt-2"
                            type="number"
                            :label="currentTypeName === 'PositionTable' ? 'Max positions' : 'Max links'"
                            :show-label="false"
                            :min="1"
                            :max="200"
                            :model-value="textData.max_items"
                            :error="saveErrors['data.max_items'] ?? ''"
                            @update:model-value="textData.max_items = toNumberOrNull($event)"
                        />
                    </div>

                    <!-- Hinweistext (CRM-Kontaktliste) -->
                    <div v-if="'description' in textData" class="flex items-start gap-x-2">
                        <BaseTextarea
                            id="description"
                            class="grow"
                            v-model="textData.description"
                            label="Hint text"
                            :rows="3"
                        />
                        <div class="mt-7">
                            <ToolTipComponent
                                direction="left"
                                :tooltip-text="$t(fieldTooltips.description)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                    </div>

                    <!-- Erlaubte Kontakttypen (CRM-Kontaktliste) -->
                    <fieldset v-if="Array.isArray(textData.contact_type_ids)">
                        <div class="flex items-center gap-x-1.5">
                            <legend class="text-xs text-text-subtle">{{ $t('Allowed contact types') }}</legend>
                            <ToolTipComponent
                                direction="right"
                                :tooltip-text="$t(fieldTooltips.contact_type_ids)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                        <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <div
                                v-for="contactType in crmContactTypeOptions"
                                :key="contactType.id"
                                class="flex items-center gap-2 rounded-lg border border-border-subtle px-3 py-2 text-sm text-text-muted"
                            >
                                <BaseCheckbox
                                    :id="`contact-type-${contactType.id}`"
                                    class="min-w-0 flex-1"
                                    :label="$t(contactType.name)"
                                    :model-value="textData.contact_type_ids.includes(contactType.id)"
                                    @update:model-value="toggleContactType(contactType.id, $event)"
                                />
                                <span
                                    v-if="contactType.link_only"
                                    class="shrink-0 rounded-full bg-surface-sunken px-2 py-0.5 text-xs text-text-subtle"
                                    :title="$t('These contacts are maintained in their own profile. They can only be linked here, not created or edited.')"
                                >
                                    {{ $t('Link only') }}
                                </span>
                            </div>
                        </div>
                        <p v-if="!textData.contact_type_ids.length" class="mt-1.5 text-xs text-text-subtle">
                            {{ $t('Without a selection, contacts of all contact types can be added. Freelancers and service providers only if they are selected.') }}
                        </p>
                    </fieldset>

                    <!-- Rollen (CRM-Kontaktliste) -->
                    <div v-if="'roles_enabled' in textData" class="flex items-center gap-2">
                        <BaseCheckbox id="component-roles_enabled" v-model="textData.roles_enabled" :label="$t('Use roles')" />
                        <ToolTipComponent
                            direction="right"
                            :tooltip-text="$t(fieldTooltips.roles_enabled)"
                            icon="IconInfoCircle"
                            icon-size="h-4 w-4"
                        />
                    </div>

                    <!-- Höchstzahl Kontakte (CRM-Kontaktliste) -->
                    <div v-if="'max_contacts' in textData">
                        <div class="flex items-center gap-x-1.5">
                            <label for="max_contacts" class="text-xs text-text-subtle">
                                {{ $t('Maximum number of contacts (optional)') }}
                            </label>
                            <ToolTipComponent
                                direction="right"
                                :tooltip-text="$t(fieldTooltips.max_contacts)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                        <BaseInput
                            id="max_contacts"
                            class="mt-2"
                            type="number"
                            label="Maximum number of contacts (optional)"
                            :show-label="false"
                            :min="1"
                            :max="500"
                            :model-value="textData.max_contacts ?? ''"
                            :error="saveErrors['data.max_contacts'] ?? ''"
                            @update:model-value="textData.max_contacts = toNumberOrNull($event)"
                        />
                    </div>

                    <!-- Höhe (Range) -->
                    <div v-if="'height' in textData">
                        <div class="flex items-center gap-x-1.5">
                            <label for="height" class="text-xs text-text-subtle">
                                {{ $t('Height - ({0} pixels)', [textData.height]) }}
                            </label>
                            <ToolTipComponent
                                direction="right"
                                :tooltip-text="$t(fieldTooltips.height)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                        <input
                            id="height"
                            type="range"
                            v-model.number="textData.height"
                            min="0"
                            max="150"
                            class="mt-2 h-2 w-full rounded-lg accent-accent-600"
                        />
                    </div>

                    <!-- Titelgröße (Range) -->
                    <div v-if="'title_size' in textData">
                        <div class="flex items-center gap-x-1.5">
                            <label for="title_size" class="text-xs text-text-subtle">
                                {{ $t('Font Size - ({0} pixels)', [textData.title_size]) }}
                            </label>
                            <ToolTipComponent
                                direction="right"
                                :tooltip-text="$t(fieldTooltips.title_size)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                        <input
                            id="title_size"
                            type="range"
                            v-model.number="textData.title_size"
                            min="10"
                            max="35"
                            class="mt-2 h-2 w-full rounded-lg accent-accent-600"
                        />
                    </div>

                    <!-- Show line -->
                    <div v-if="'showLine' in textData" class="flex items-center gap-2">
                        <BaseCheckbox id="component-showLine" v-model="textData.showLine" :label="$t('Show a separator line')" />
                        <ToolTipComponent
                            direction="right"
                            :tooltip-text="$t(fieldTooltips.showLine)"
                            icon="IconInfoCircle"
                            icon-size="h-4 w-4"
                        />
                    </div>

                    <!-- Checked (default) -->
                    <div v-if="'checked' in textData" class="flex items-center gap-2">
                        <BaseCheckbox id="component-checked" v-model="textData.checked" :label="$t('This checkbox is activated by default')" />
                        <ToolTipComponent
                            direction="right"
                            :tooltip-text="$t(fieldTooltips.checked)"
                            icon="IconInfoCircle"
                            icon-size="h-4 w-4"
                        />
                    </div>

                    <!-- Mehrfachauswahl erlauben (DropDown) -->
                    <div v-if="'multiple' in textData">
                        <div class="flex items-center gap-2">
                            <BaseCheckbox id="component-multiple" v-model="textData.multiple" :label="$t('Allow multiple selection')" />
                            <ToolTipComponent
                                direction="right"
                                :tooltip-text="$t(fieldTooltips.multiple)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                        <p v-if="saveErrors['data.multiple']" class="mt-1 text-xs text-danger">
                            {{ saveErrors['data.multiple'] }}
                        </p>
                    </div>

                    <!-- Optionen -->
                    <div v-if="Array.isArray(textData.options)">
                        <div class="mb-2 flex items-center gap-x-1.5">
                            <span class="text-xs text-text-subtle">{{ $t('Options') }}</span>
                            <ToolTipComponent
                                direction="right"
                                :tooltip-text="$t(fieldTooltips.options)"
                                icon="IconInfoCircle"
                                icon-size="h-4 w-4"
                            />
                        </div>
                        <BaseSortableList
                            v-model="textData.options"
                            labeled
                            list-class="grid grid-cols-1 gap-3"
                            item-class="rounded-lg border border-border-subtle p-3 bg-white"
                        >
                            <template #default="{ index }">
                                <BaseInput
                                    v-model="textData.options[index].value"
                                    :label="'Option (' + (index + 1) + ')'"
                                    :id="`option-${index}`"
                                />
                            </template>
                            <template #below="{ remove }">
                                <div v-if="textData.options.length > 1" class="mt-1 text-right">
                                    <button
                                        type="button"
                                        class="text-xs text-accent-600 hover:text-accent-700 underline underline-offset-2"
                                        @click="remove"
                                    >
                                        {{ $t('Remove') }}
                                    </button>
                                </div>
                            </template>
                        </BaseSortableList>

                        <div class="mt-2 flex items-center justify-end">
                            <button
                                class="text-xs text-accent-600 hover:text-accent-700 underline underline-offset-2"
                                type="button"
                                @click="addMoreOneOption"
                            >
                                {{ $t('Add another option') }}
                            </button>
                        </div>

                        <!-- Default Option Auswahl -->
                        <div v-if="textData.options[0]?.value" class="mt-3">
                            <div class="flex items-center gap-x-2">
                                <ArtworkBaseListbox
                                    v-if="defaultSelectionIsMultiple"
                                    class="grow"
                                    v-model="defaultSelectionList"
                                    :items="textData.options"
                                    :option-label="(o) => `${o.value}`"
                                    option-key="value"
                                    by="value"
                                    multiple
                                    :placeholder="$t('Default options')"
                                    :enable-search="true"
                                    :search-keys="['value']"
                                />
                                <ArtworkBaseListbox
                                    v-else
                                    class="grow"
                                    v-model="textData.selected"
                                    :items="textData.options"
                                    :option-label="(o) => `${o.value}`"
                                    option-key="value"
                                    by="value"
                                    placeholder="Standard Option"
                                    :enable-search="true"
                                    :search-keys="['name']"
                                />
                                <ToolTipComponent
                                    direction="left"
                                    :tooltip-text="$t(fieldTooltips.selected)"
                                    icon="IconInfoCircle"
                                    icon-size="h-4 w-4"
                                />
                            </div>

                            <div class="mt-3 text-right">
                                <button
                                    class="text-xs text-accent-600 hover:text-accent-700 underline underline-offset-2"
                                    type="button"
                                    @click="textData.selected = defaultSelectionIsMultiple ? [] : ''"
                                >
                                    {{ $t('Remove default option') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Berechtigungen -->
                <div v-if="isQualifiedForPermissions" class="rounded-xl border border-border-subtle bg-white p-4">
                    <div class="mb-3 text-sm font-bold text-text">
                        {{ $t('Configure component permissions') }}
                    </div>

                    <SettingsGuideBanner
                        variant="static"
                        title="How component permissions work"
                        class="mb-4"
                        :paragraphs="[
                            'Seeing a component always requires access to the project, editing requires write permission in the project (project team or global write permission). The settings here narrow this circle further.',
                            'Two exceptions extend editing beyond the project team: the edit right on a tab (tab settings) and the option below for the people and teams named here.',
                            'Admins always see every component. “Write permissions for all projects” only lifts the editing restriction of components a person can see – it does not override “Only the following may see”.'
                        ]"
                    />

                    <!-- Everyone can see & edit -->
                    <label class="flex items-center gap-2">
                        <input
                            type="radio"
                            value="allSeeAndEdit"
                            v-model="modulePermissions.permission_type"
                        />
                        <span class="text-sm text-text-muted">
              {{ $t('No further restriction – visible to everyone with project access, editable by everyone with write permission in the project') }}
            </span>
                    </label>

                    <!-- Everyone can see, some can edit -->
                    <div class="mt-3">
                        <label class="flex items-center gap-2">
                            <input
                                type="radio"
                                value="allSeeSomeEdit"
                                v-model="modulePermissions.permission_type"
                            />
                            <span class="text-sm text-text-muted">
                {{ $t('Visible to everyone with project access, but editing is additionally limited to:') }}
              </span>
                        </label>

                        <div v-if="modulePermissions.permission_type === 'allSeeSomeEdit'" class="mt-3">
                            <BaseInput
                                :label="$t('Search for teams and/or users')"
                                v-model="userAndTeamsQuery"
                                id="searchUsersAndTeams_1"
                                @input="searchUsersAndTeams"
                            />

                            <!-- Search dropdown -->
                            <div
                                v-if="hasSearchResults"
                                class="absolute z-10 mt-1 w-full max-h-60 overflow-auto rounded-lg border border-border-subtle bg-white text-sm shadow-lg"
                            >
                                <div class="divide-y divide-border-subtle">
                                    <div
                                        v-for="(user, idx) in userAndTeamsSearchResult.users"
                                        :key="'u_' + idx"
                                        class="px-4 py-2 hover:bg-surface-sunken cursor-pointer flex items-center gap-2"
                                        @click="addUser(user)"
                                    >
                                        <img :src="user.profile_photo_url" :alt="user.name" class="h-8 w-8 rounded-full object-cover" />
                                        <span class="truncate">{{ user.first_name }} {{ user.last_name }}</span>
                                    </div>
                                    <div
                                        v-for="(department, idx) in userAndTeamsSearchResult.departments"
                                        :key="'d_' + idx"
                                        class="px-4 py-2 hover:bg-surface-sunken cursor-pointer flex items-center gap-2"
                                        @click="addDepartment(department)"
                                    >
                                        <TeamIconCollection :iconName="department.svg_name" :alt="department.name" class="h-8 w-8" />
                                        <span class="truncate">{{ department.name }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Auswahl-Liste -->
                            <div class="mt-4 space-y-2">
                                <div
                                    v-for="user in modulePermissions.users"
                                    :key="'sel_u_' + user.id"
                                    class="flex items-center justify-between rounded-lg border-b border-border-subtle pb-2"
                                >
                                    <div class="flex items-center gap-3">
                                        <img class="h-10 w-10 rounded-full" :src="user.profile_photo_url" alt="" />
                                        <span class="text-sm font-medium text-text">
                      {{ user.first_name }} {{ user.last_name }}
                    </span>
                                    </div>
                                    <button type="button" @click="removeUser(user)" class="text-text-subtle hover:text-danger" :aria-label="$t('Remove')">
                                        <IconX class="h-5 w-5" />
                                    </button>
                                </div>

                                <div
                                    v-for="department in modulePermissions.departments"
                                    :key="'sel_d_' + department.id"
                                    class="flex items-center justify-between rounded-lg border-b border-border-subtle pb-2"
                                >
                                    <div class="flex items-center gap-3">
                                        <TeamIconCollection :iconName="department.svg_name" :alt="department.name" class="h-10 w-10" />
                                        <span class="text-sm font-medium text-text">{{ department.name }}</span>
                                    </div>
                                    <button type="button" @click="removeDepartment(department)" class="text-text-subtle hover:text-danger" :aria-label="$t('Remove')">
                                        <IconX class="h-5 w-5" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Some see & some edit -->
                    <div class="mt-4">
                        <label class="flex items-center gap-2">
                            <input
                                type="radio"
                                value="someSeeSomeEdit"
                                v-model="modulePermissions.permission_type"
                            />
                            <span class="text-sm text-text-muted">
                {{ $t('Only visible to the following (editing additionally requires write permission in the project):') }}
              </span>
                        </label>

                        <div v-if="modulePermissions.permission_type === 'someSeeSomeEdit'" class="mt-3 relative">
                            <BaseInput
                                id="searchUsersAndTeams_2"
                                :label="$t('Search for teams and/or users')"
                                v-model="userAndTeamsQuery"
                                @input="searchUsersAndTeams"
                            />

                            <!-- Search dropdown -->
                            <div
                                v-if="hasSearchResults"
                                class="absolute z-10 mt-1 w-full max-h-60 overflow-auto rounded-lg border border-border-subtle bg-white text-sm shadow-lg"
                            >
                                <div class="divide-y divide-border-subtle">
                                    <div
                                        v-for="(user, idx) in userAndTeamsSearchResult.users"
                                        :key="'su_' + idx"
                                        class="px-4 py-2 hover:bg-surface-sunken cursor-pointer flex items-center gap-2"
                                        @click="addUser(user)"
                                    >
                                        <img :src="user.profile_photo_url" :alt="user.name" class="h-8 w-8 rounded-full object-cover" />
                                        <span class="truncate">{{ user.first_name }} {{ user.last_name }}</span>
                                    </div>
                                    <div
                                        v-for="(department, idx) in userAndTeamsSearchResult.departments"
                                        :key="'sd_' + idx"
                                        class="px-4 py-2 hover:bg-surface-sunken cursor-pointer flex items-center gap-2"
                                        @click="addDepartment(department)"
                                    >
                                        <TeamIconCollection :iconName="department.svg_name" :alt="department.name" class="h-8 w-8" />
                                        <span class="truncate">{{ department.name }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Auswahl-Liste mit Write-Checkbox -->
                            <div class="mt-4 space-y-2">
                                <div
                                    v-for="user in modulePermissions.users"
                                    :key="'ss_u_' + user.id"
                                    class="flex items-center justify-between border-b border-border-subtle pb-3"
                                >
                                    <div class="flex items-center gap-3">
                                        <img class="h-10 w-10 rounded-full" :src="user.profile_photo_url" alt="" />
                                        <span class="text-sm font-medium text-text">
                      {{ user.first_name }} {{ user.last_name }}
                    </span>
                                        <BaseCheckbox
                                            :id="`component-user-write-${user.id}`"
                                            class="ml-2"
                                            :label="$t('Write permission')"
                                            :model-value="Boolean(user.pivot?.can_write)"
                                            @update:model-value="setCanWrite(user, $event)"
                                        />
                                    </div>
                                    <button type="button" @click="removeUser(user)" class="text-text-subtle hover:text-danger" :aria-label="$t('Remove')">
                                        <IconX class="h-5 w-5" />
                                    </button>
                                </div>

                                <div
                                    v-for="department in modulePermissions.departments"
                                    :key="'ss_d_' + department.id"
                                    class="flex items-center justify-between border-b border-border-subtle pb-3"
                                >
                                    <div class="flex items-center gap-3">
                                        <TeamIconCollection :iconName="department.svg_name" :alt="department.name" class="h-10 w-10" />
                                        <span class="text-sm font-medium text-text">{{ department.name }}</span>
                                        <BaseCheckbox
                                            :id="`component-department-write-${department.id}`"
                                            class="ml-2"
                                            :label="$t('Write permission')"
                                            :model-value="Boolean(department.pivot?.can_write)"
                                            @update:model-value="setCanWrite(department, $event)"
                                        />
                                    </div>
                                    <button type="button" @click="removeDepartment(department)" class="text-text-subtle hover:text-danger" :aria-label="$t('Remove')">
                                        <IconX class="h-5 w-5" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Genannte Bearbeiter:innen brauchen kein Schreibrecht im einzelnen Projekt -->
                    <div
                        v-if="modulePermissions.permission_type !== 'allSeeAndEdit'"
                        class="mt-4 rounded-lg border border-border-subtle bg-surface-sunken px-3 py-2"
                    >
                        <BaseCheckbox
                            id="component-edit_without_project_write"
                            v-model="modulePermissions.edit_without_project_write"
                            :label="$t('The people and teams named for editing may edit this component in every project they can see, even without write permission in the project')"
                        />
                        <p class="mt-1 text-xs text-text-subtle">
                            {{ $t('Without this option, they additionally need write permission in the project (project team or global write permission).') }}
                        </p>
                    </div>
                </div>

                <!-- Hinweis, wenn keine Permissions konfigurierbar -->
                <div
                    v-else-if="!isQualifiedForPermissions && componentToEdit?.type !== 'Title'"
                    class="text-xs text-text-subtle"
                >
                    {{ $t('The permissions for this component are administered via the user settings and the project.') }}
                </div>
            </div>

            <!-- Fehler des Servers, die zu keinem sichtbaren Feld gehören -->
            <ul
                v-if="otherErrors.length > 0"
                class="mt-4 space-y-1 rounded-md border border-danger-border bg-danger-surface px-3 py-2 text-xs text-danger"
                role="alert"
            >
                <li v-for="message in otherErrors" :key="message">{{ message }}</li>
            </ul>
        </form>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="processing" @click="closeModal" />
            <BaseUIButton
                variant="primary"
                :label="isCreateMode ? 'Create' : 'Save'"
                icon="IconCheck"
                :disabled="loading || loadFailed || duplicateName"
                :processing="processing"
                @click="updateOrSaveComponent"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import { IconX } from '@tabler/icons-vue'

import TeamIconCollection from '@/Layouts/Components/TeamIconCollection.vue'
import ToolTipComponent from '@/Components/ToolTips/ToolTipComponent.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import BaseSortableList from '@/Artwork/Inputs/BaseSortableList.vue'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import { useColorHelper } from '@/Composeables/UseColorHelper.js'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import { useTranslation } from "@/Composeables/Translation.js";
import { allowsMultipleSelection, selectedValues } from '@/Helper/ComponentSelection.js'
import { showAppToast } from '@/Helper/appToast.js'
import { isNewDuplicateName } from '@/Pages/Settings/ComponentManagement/componentSettingsList.js'

const $t = useTranslation()

defineOptions({ name: 'ComponentModal' })

/* Props & Emits */
const props = defineProps({
    show: { type: Boolean, required: true },
    mode: { type: String, default: 'create' }, // 'create' | 'edit'
    tabComponentTypes: { type: Object, default: () => ({}) },
    componentToEdit: { type: Object, default: null }, // Legacy: for backward compatibility
    componentId: { type: [Number, String], default: null }, // New: for lazy loading
    storeRouteName: { type: String, default: 'component.store' },
    updateRouteName: { type: String, default: 'component.update' },
    /** Route, die die Komponente mit Personen und Teams für das Bearbeiten liefert */
    showRouteName: { type: String, default: 'component.show' },
    /** Namen der übrigen Einträge für die Dublettenprüfung */
    otherNames: { type: Array, default: () => [] },
    /** Erfolgsmeldungen; leer, wenn der Server selbst eine Meldung flasht */
    createdMessage: { type: String, default: 'Component created' },
    savedMessage: { type: String, default: 'Component saved' },
})
const emit = defineEmits(['close'])

/* Helpers */
const isCreateMode = computed(() => props.mode === 'create')
const loadedComponent = ref(null) // Stores the lazy-loaded component data
const componentToEdit = computed(() => loadedComponent.value || props.componentToEdit)
const typesArray = computed(() => {
    // tabComponentTypes kann Map oder Objekt sein; wir nehmen Objekt -> Array
    if (!props.tabComponentTypes) return []
    return Object.values(props.tabComponentTypes)
})

/* Auswahl Typ (bei Create) */
const selectedType = ref(
    isCreateMode.value ? props.tabComponentTypes?.['TextField'] ?? typesArray.value[0] ?? null : null
)

/* Name */
const componentName = ref('')
const helpTexts = reactive({ name: null })

/* Text-/Konfig-Daten (Fields) */
const textData = reactive({})

/* Permissions */
const modulePermissions = reactive({
    permission_type: 'allSeeAndEdit',
    edit_without_project_write: false,
    users: [],
    departments: []
})

/* Ladezustand (Bearbeiten lädt nach) und Speichern */
const formId = `component-form-${Math.random().toString(36).slice(2, 9)}`
const loading = ref(props.mode !== 'create' && Boolean(props.componentId))
const loadFailed = ref(false)
const processing = ref(false)
const initialName = ref('')

const modalDescription = computed(() => {
    if (isCreateMode.value) return $t('Here you can create a new component.')
    if (!componentToEdit.value?.name) return ''
    return $t('Here you can edit the component {0}.', [componentToEdit.value.name])
})

/* Lazy Loading Logic */
onMounted(async () => {
    if (isCreateMode.value) {
        // Initialize for create mode
        componentName.value = ''
        textDataResetTo(selectedType.value?.availableFields ?? {})
        modulePermissions.permission_type = 'allSeeAndEdit'
        modulePermissions.users = []
        modulePermissions.departments = []
    } else if (props.componentId) {
        // Lazy load component data via API
        try {
            const { data } = await axios.get(route(props.showRouteName, { component: props.componentId }))
            loadedComponent.value = data

            // Initialize form with loaded data
            componentName.value = data.name ?? ''
            initialName.value = componentName.value
            textDataResetTo({ ...(FIELD_DEFAULTS_BY_TYPE[data.type] ?? {}), ...(data.data ?? {}) })
            modulePermissions.permission_type = data.permission_type ?? 'allSeeAndEdit'
            modulePermissions.edit_without_project_write = Boolean(data.edit_without_project_write)
            modulePermissions.users = deepClone(data.users ?? [])
            modulePermissions.departments = deepClone(data.departments ?? [])
        } catch (error) {
            loadFailed.value = true
        } finally {
            loading.value = false
        }
    } else if (props.componentToEdit) {
        // Legacy: use passed component object
        componentName.value = props.componentToEdit.name ?? ''
        initialName.value = componentName.value
        textDataResetTo({ ...(FIELD_DEFAULTS_BY_TYPE[props.componentToEdit.type] ?? {}), ...(props.componentToEdit.data ?? {}) })
        modulePermissions.permission_type = props.componentToEdit.permission_type ?? 'allSeeAndEdit'
        modulePermissions.edit_without_project_write = Boolean(props.componentToEdit.edit_without_project_write)
        modulePermissions.users = deepClone(props.componentToEdit.users ?? [])
        modulePermissions.departments = deepClone(props.componentToEdit.departments ?? [])
    }
})

/* Feld-Tooltips (Basisdaten) — Texte je nach Komponententyp */
const currentTypeName = computed(() =>
    isCreateMode.value ? selectedType.value?.name : componentToEdit.value?.type
)
const fieldTooltips = computed(() => {
    const type = currentTypeName.value
    let labelText = 'If specified, the label is displayed above the component in the project and on the print layout (optional).'
    if (type === 'Checkbox') {
        labelText = 'This text is displayed next to the checkbox in the project and on the print layout.'
    } else if (type === 'DisclosureComponent') {
        labelText = 'This text is displayed as the heading of the collapsible area in the project.'
    }
    return {
        name: 'The name is only used to find the component in the settings and when assembling tabs. It is not displayed in the project.',
        title: type === 'LinkList'
            ? 'This title is currently not displayed in the project.'
            : 'This text is displayed as a heading in the project.',
        description: 'Shown below the heading, also to invited external persons – e.g. what should be entered here.',
        subtitle: 'Optional explanatory text shown directly below the heading, e.g. an introduction to the section.',
        bar_color: 'With a color the heading is shown as a colored bar across the full width, with some space above it. This divides a tab into clearly separated sections.',
        contact_type_ids: 'Only contacts of these types can be added or linked in this list. Each type has its own button and its own form based on the CRM properties of the type. Without a selection, all contact types are allowed.',
        roles_enabled: 'Contacts are grouped by freely definable roles in the project. The special role “Artist” marks persons that appear as artists of the project everywhere (calendar, duty roster, exports).',
        max_contacts: 'Leave empty for no limit.',
        label: labelText,
        text: 'If specified, this text is pre-filled in the component when it is created (optional).',
        placeholder: 'The placeholder is displayed as long as the field is empty, as a hint what to enter (optional).',
        placeholder_label: 'Hint text for the display name field of a link as long as it is empty.',
        placeholder_url: 'Hint text for the URL field of a link as long as it is empty.',
        max_length: 'Maximum number of characters that can be entered in the project. A counter below the field shows how many are used. Leave empty for no limit.',
        max_items: type === 'PositionTable'
            ? 'Maximum number of positions that can be added in the project.'
            : 'Maximum number of links that can be added in the project.',
        currency: 'Currency code shown in front of every amount, e.g. CHF or EUR. Leave empty to use the currency of this installation.',
        tax_rate: 'Value added tax in percent. It is added to the sum of all positions and shown as a separate row. With 0 there is no tax row.',
        height: 'Height of the spacing in pixels that the component occupies in the project.',
        title_size: 'Font size of the heading in the project.',
        showLine: 'Shows a horizontal separator line within the spacing.',
        checked: 'If enabled, the checkbox is checked by default in projects until it is changed there.',
        options: type === 'CheckboxList'
            ? 'The options shown as checkboxes in the project. Several can be selected at the same time.'
            : 'The options available for selection in the dropdown in the project.',
        selected: 'This option is preselected in projects until it is changed there.',
        multiple: 'If enabled, several options can be selected in the project. It can only be turned off again as long as no project has several options selected.',
    }
})

/* Permission-Eignung */
const isQualifiedForPermissions = computed(() => {
    // Logik wie vorher, aber defensiv
    const excluded = ['Title', 'SeparatorComponent', 'ShiftTab', 'BudgetTab', 'CalendarTab']
    if (isCreateMode.value) {
        const name = selectedType.value?.name
        return name ? !excluded.includes(name) : false
    }
    const t = componentToEdit.value?.type
    return t ? !excluded.includes(t) : false
})

/* Suche User/Teams */
const userAndTeamsQuery = ref('')
const userAndTeamsSearchResult = reactive({ users: [], departments: [] })
const hasSearchResults = computed(() =>
    (userAndTeamsSearchResult.users?.length > 0 || userAndTeamsSearchResult.departments?.length > 0) &&
    userAndTeamsQuery.value.length > 0
)

function resetSearch() {
    userAndTeamsQuery.value = ''
    userAndTeamsSearchResult.users = []
    userAndTeamsSearchResult.departments = []
}

function findModulePermissionsUserIndex(id) {
    return modulePermissions.users.findIndex(u => u.id === id)
}
function findModulePermissionsDepartmentIndex(id) {
    return modulePermissions.departments.findIndex(d => d.id === id)
}

function addUser(user) {
    if (findModulePermissionsUserIndex(user.id) < 0) {
        modulePermissions.users.push(user)
    }
    resetSearch()
}
function removeUser(user) {
    const idx = findModulePermissionsUserIndex(user.id)
    if (idx >= 0) modulePermissions.users.splice(idx, 1)
}
function addDepartment(dep) {
    if (findModulePermissionsDepartmentIndex(dep.id) < 0) {
        modulePermissions.departments.push(dep)
    }
    resetSearch()
}
function removeDepartment(dep) {
    const idx = findModulePermissionsDepartmentIndex(dep.id)
    if (idx >= 0) modulePermissions.departments.splice(idx, 1)
}

async function searchUsersAndTeams() {
    const q = userAndTeamsQuery.value?.trim()
    if (!q) {
        resetSearch()
        return
    }
    try {
        const { data } = await axios.get(route('users_departments.search'), { params: { query: q } })
        // Pivot für someSeeSomeEdit hinzufügen (booleans für can_write)
        if (modulePermissions.permission_type === 'someSeeSomeEdit') {
            for (const u of data.users || []) u.pivot = u.pivot ?? { can_write: false }
            for (const d of data.departments || []) d.pivot = d.pivot ?? { can_write: false }
        }
        userAndTeamsSearchResult.users = data.users ?? []
        userAndTeamsSearchResult.departments = data.departments ?? []
    } catch (e) {
        // optional: Fehlermeldung loggen/anzeigen
        userAndTeamsSearchResult.users = []
        userAndTeamsSearchResult.departments = []
    }
}

/* Überschrift: Balkenfarben (Vorschläge; zuerst Artwork-Orange wie in den Systemvorlagen) */
const { getTextColorBasedOnBackground } = useColorHelper()
const barColorSwatches = ['#EB7A3D', '#27233C', '#FFB6E1', '#BFE3F5', '#C8EBC9', '#FFE3A3', '#E5E7EB']

/* Felder, die ältere Komponenten eines Typs noch nicht in data haben (Bearbeiten zeigt sie trotzdem an) */
const FIELD_DEFAULTS_BY_TYPE = {
    Title: { subtitle: '', bar_color: '' },
    TextField: { max_length: null },
    TextArea: { max_length: null },
    DropDown: { multiple: false },
    CrmContactListComponent: { roles_enabled: false },
}

/* Vorauswahl bei Mehrfachauswahl (CheckboxList, DropDown mit "multiple"): Liste statt Einzelwert */
const defaultSelectionIsMultiple = computed(() => allowsMultipleSelection(currentTypeName.value, textData))
const defaultSelectionList = computed({
    get: () => selectedValues(textData.selected).map((value) => ({ value })),
    set: (options) => {
        textData.selected = (options ?? []).map((option) => option?.value ?? option)
    },
})
watch(defaultSelectionIsMultiple, (isMultiple) => {
    const values = selectedValues(textData.selected)
    // Einzelauswahl-Listbox arbeitet mit Optionsobjekten (by="value")
    textData.selected = isMultiple ? values : (values.length ? { value: values[0] } : '')
})

/* Serverseitige Fehler beim Speichern (z. B. Mehrfachauswahl lässt sich nicht abschalten) */
const saveErrors = ref({})

/* Fehler am Namen: Pflichtfeld, Dublette, Meldung des Servers */
const duplicateName = computed(() => isNewDuplicateName(props.otherNames, componentName.value, initialName.value))
const nameError = computed(() => {
    if (duplicateName.value) return $t('An entry with this name already exists.')
    return helpTexts.name || saveErrors.value.name || ''
})
watch(componentName, () => {
    helpTexts.name = null
})

/* Felder, deren Fehler direkt am Feld stehen; alle übrigen Meldungen sammelt die Liste über der Fußzeile */
const ERRORS_SHOWN_AT_FIELD = ['name', 'type', 'data.multiple', 'data.max_items', 'data.max_contacts', 'data.max_length', 'data.text']
const otherErrors = computed(() => Object.entries(saveErrors.value)
    .filter(([field]) => !ERRORS_SHOWN_AT_FIELD.includes(field))
    .map(([, message]) => (Array.isArray(message) ? message[0] : message))
    .filter((message, index, all) => message && all.indexOf(message) === index))

function toNumberOrNull(value) {
    if (value === '' || value === null || value === undefined) return null
    const number = Number(value)
    return Number.isNaN(number) ? null : number
}

function setCanWrite(entry, value) {
    entry.pivot = { ...(entry.pivot ?? {}), can_write: Boolean(value) }
}

/* CRM-Kontaktliste: erlaubte Kontakttypen */
const crmContactTypeOptions = ref([])
watch(
    () => Array.isArray(textData.contact_type_ids),
    async (needsOptions) => {
        if (!needsOptions || crmContactTypeOptions.value.length) return
        try {
            const { data } = await axios.get(route('components.crm-contact-list.contact-types'))
            crmContactTypeOptions.value = data ?? []
        } catch (e) {
            crmContactTypeOptions.value = []
        }
    },
    { immediate: true },
)
function toggleContactType(id, checked) {
    const current = textData.contact_type_ids ?? []
    textData.contact_type_ids = checked ? [...new Set([...current, id])] : current.filter((typeId) => typeId !== id)
}

/* Optionen */
function addMoreOneOption() {
    if (!Array.isArray(textData.options)) textData.options = []
    textData.options.push({ value: '' })
}

/* Watch: Typwechsel -> Fields neu setzen */
watch(selectedType, (val) => {
    if (!isCreateMode.value || !val) return
    textDataResetTo(val?.availableFields ?? {})
})

/* Actions */
function closeModal() {
    if (processing.value) return
    emit('close')
}

function updateOrSaveComponent() {
    if (processing.value || loading.value || loadFailed.value) return
    helpTexts.name = null
    if (!componentName.value?.trim()) {
        helpTexts.name = $t('Please enter a name.')
        return
    }
    if (duplicateName.value) return
    if (isCreateMode.value && !selectedType.value?.name) {
        saveErrors.value = { type: $t('Please select a component type.') }
        return
    }

    const qualified = isQualifiedForPermissions.value
    const payload = {
        name: componentName.value.trim(),
        data: deepClone(textData),
        permission_type: qualified ? modulePermissions.permission_type : null,
        edit_without_project_write: qualified
            && modulePermissions.permission_type !== 'allSeeAndEdit'
            && Boolean(modulePermissions.edit_without_project_write),
        users: [],
        departments: []
    }

    if (isCreateMode.value) {
        payload.type = selectedType.value?.name
    }

    if (qualified) {
        for (const u of modulePermissions.users) {
            payload.users.push({ user_id: u.id, can_write: u.pivot ? !!u.pivot.can_write : null })
        }
        for (const d of modulePermissions.departments) {
            payload.departments.push({ department_id: d.id, can_write: d.pivot ? !!d.pivot.can_write : null })
        }
    }

    saveErrors.value = {}
    const successMessage = isCreateMode.value ? props.createdMessage : props.savedMessage
    const options = {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            processing.value = true
        },
        onSuccess: () => {
            if (successMessage) showAppToast('success', $t(successMessage))
            emit('close')
        },
        onError: (errors) => {
            saveErrors.value = errors ?? {}
        },
        onFinish: () => {
            processing.value = false
        },
    }

    if (isCreateMode.value) {
        router.post(route(props.storeRouteName), payload, options)
    } else {
        const componentId = props.componentId || componentToEdit.value?.id
        router.patch(route(props.updateRouteName, { component: componentId }), payload, options)
    }
}

/* Utils */
function deepClone(obj) {
    try {
        return JSON.parse(JSON.stringify(obj ?? {}))
    } catch {
        return {}
    }
}
function textDataResetTo(fields) {
    // hard reset von textData reactive → setze bekannte Properties
    const next = deepClone(fields)
    for (const key of Object.keys(textData)) delete textData[key]
    for (const [k, v] of Object.entries(next)) textData[k] = v
}
</script>
