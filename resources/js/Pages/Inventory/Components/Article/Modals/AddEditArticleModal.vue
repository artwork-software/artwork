<template>
    <ArtworkBaseModal @close="handleClose" :modal-size="articleForm.is_detailed_quantity ? 'max-w-7xl' : 'max-w-4xl'"
                      full-modal :title="article ? $t('Edit article') : $t('Add Article')"
                      :description="article ? $t('Edit the article details') : $t('Add a new article')">
        <form @submit.prevent="submit">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 px-6 pb-4">
                <div class="col-span-1">
                    <div @click="addImage"
                         @keydown.enter.prevent="addImage"
                         @keydown.space.prevent="addImage"
                         @dragenter.prevent="isDraggingImages = true"
                         @dragover.prevent="isDraggingImages = true"
                         @dragleave.prevent="handleImageDragLeave"
                         @drop.stop.prevent="handleImageDrop"
                         role="button"
                         tabindex="0"
                         :aria-dropeffect="isDraggingImages ? 'copy' : undefined"
                         :class="isDraggingImages ? 'border-accent-600 bg-accent-50' : 'border-border hover:border-border-strong'"
                         class="relative block w-full rounded-lg border-2 border-dashed p-12 cursor-pointer text-center transition-colors focus:ring-2 focus:ring-accent-600 focus:ring-offset-2 focus:outline-hidden">
                        <component :is="IconPhotoPlus" class="mx-auto size-12 text-text-subtle" aria-hidden="true"/>
                        <span class="mt-2 block text-sm font-semibold text-text">
                            {{ isDraggingImages ? $t('Drop here') : $t('Upload Images') }}
                        </span>
                        <span v-if="!isDraggingImages" class="mt-1 block text-xs text-text-subtle">
                            {{ $t('or drag and drop') }}
                        </span>
                        <input type="file" accept="image/*,.heic,.heif" class="sr-only" ref="articleImageInput" multiple
                               @input="handleImageInput"/>
                    </div>
                </div>
                <div class="col-span-3">
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div v-for="(image, index) in allImages" :key="image._origin === 'old' ? image.id : index"
                             class="relative p-2 rounded-lg border bg-white shadow-sm hover:border-warning cursor-pointer transition duration-200 ease-in-out"
                             @click="currentMainImage = index"
                             :class="currentMainImage === index ? 'border-warning-border' : 'border-border-subtle'">
                            <IconCircleX @click.stop="removeImage(image)"
                                         class="absolute top-1 right-1 text-accent-600 h-5 w-5 hover:text-danger "/>
                            <div class="flex flex-col items-center justify-center w-full truncate min-h-16 gap-y-2">
                                <div v-if="image._origin === 'old'">
                                    <img :src="createImageURL(image)" alt="New image preview"
                                         class="w-full h-24 object-cover"
                                         @error="(e) => e.target.src = usePage().props.big_logo"/>
                                </div>
                                <div v-else>
                                    <!-- HEIC-Previews kann der Browser nicht rendern (Konvertierung passiert erst serverseitig) → Fallback-Logo -->
                                    <img :src="createImageURL(image)" alt="New image preview"
                                         class="w-full h-24 object-cover"
                                         @error="(e) => e.target.src = usePage().props.big_logo"/>
                                </div>
                                <div class="flex w-full justify-center">
                                    <div class="truncate font-medium font-lexend text-xs">
                                        {{ image._origin === 'old' ? image.image.split('/').pop() : image.name }}
                                    </div>
                                </div>
                                <!-- Ansicht des Bilds: legt im Shop die Reihenfolge fest (Vorderseite, Rückseite, Seite, Detail) -->
                                <div v-if="shopEnabled" class="w-full" @click.stop>
                                    <SearchableSelect
                                        :model-value="imageRoles[imageRoleKey(image)] ?? null"
                                        :options="IMAGE_ROLE_OPTIONS"
                                        :empty-option="{ label: 'View: none', value: null }"
                                        translate-option-labels
                                        :search-threshold="99"
                                        @update:model-value="imageRoles[imageRoleKey(image)] = $event"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div v-if="imageUploadErrors.length" class="px-6 pb-4">
                <p v-for="(error, idx) in imageUploadErrors" :key="idx" class="text-sm text-danger font-lexend">
                    {{ error }}
                </p>
            </div>

            <div class="px-6 pb-4">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div class="col-span-full">
                        <BaseInput
                            id="name" v-model="articleForm.name"
                            :label="$t('Name*')"
                            required
                            @focusout="onFieldSave('name', articleForm.name)"
                        />
                        <p v-if="fieldStatus.name === 'success'" class="text-xs text-success mt-1">{{ $t('Change saved successfully') }}</p>
                        <p v-if="fieldStatus.name === 'error'" class="text-xs text-danger mt-1">{{ fieldErrorMessages.name || $t('This field must not be empty') }}</p>
                    </div>

                    <div class="col-span-full">
                        <BaseTextarea
                            id="description"
                            v-model="articleForm.description"
                            :label="$t('Description')"
                            @focusout="onFieldSave('description', articleForm.description)"
                        />
                        <p v-if="fieldStatus.description === 'success'" class="text-xs text-success mt-1">{{ $t('Change saved successfully') }}</p>
                    </div>

                    <!-- Verleihpreis: leer = Preis aus den Eigenschaften, ein Wert überschreibt ihn -->
                    <div v-if="pricingEnabled" class="col-span-full md:col-span-2">
                        <BaseInput
                            id="price_override"
                            v-model="articleForm.price_override"
                            type="number"
                            step="0.01"
                            min="0"
                            :label="$t('Rental price (manual)')"
                            without-translation
                            :placeholder="calculatedPriceLabel"
                            :error="articleForm.errors.price_override ?? ''"
                        />
                        <p v-if="priceOverrideDeviates" class="mt-1 flex items-start gap-1.5 text-xs text-warning">
                            {{ $t('The price differs from the price of the properties ({price}).', { price: calculatedPriceLabel }) }}
                        </p>
                        <p v-else class="mt-1 text-xs text-text-subtle">
                            {{ $t('Leave empty to use the price that results from the properties. It is saved with the Save button.') }}
                        </p>
                    </div>

                    <!-- Einzelne Artikel aus dem Shop nehmen, auch wenn ihre Kategorie freigegeben ist -->
                    <div v-if="shopEnabled" class="col-span-full md:col-span-2">
                        <BaseCheckbox
                            id="article-show-in-shop"
                            v-model="articleForm.show_in_shop"
                            :label="$t('Show in the public shop')"
                            :description="$t('Applies only if the category is released for the shop. Switch off for items that are not lent, for example during repair.')"
                        />
                    </div>
                </div>
            </div>

            <!-- tags -->
            <div class="px-6 pb-4 border-t border-border-subtle pt-5">
                <BasePageTitle
                    :title="$t('Tags')"
                    :description="$t('Use tags to better organize this article. Depending on tag permissions, saving may be restricted. You can only assign tags for which you have permission.')"
                />

                <!-- Ausgewählte Tags -->
                <div class="mt-3 flex flex-wrap gap-2 min-h-[2rem]">
                    <button
                        v-for="tag in selectedTags"
                        :key="tag.id"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium border bg-white transition"
                        :style="{
                            backgroundColor: (tag.color || '#4f46e5') + '10',
                            borderColor: (tag.color || '#4f46e5') + '40',
                            color: tag.color || '#4f46e5'
                        }"
                        @click="toggleTag(tag)">
                    <span class="inline-flex h-2 w-2 rounded-full" :style="{ backgroundColor: tag.color || '#4f46e5' }"/>
                        <span class="truncate max-w-[150px]">{{ tag.name }}</span>
                        <IconLock v-if="tag.has_restricted_permissions" class="h-3 w-3"/>
                        <span class="ml-1 text-[10px] opacity-70 hover:opacity-100" @click.stop="toggleTag(tag)">×</span>
                    </button>

                    <span v-if="!selectedTags.length" class="text-[11px] text-text-subtle">
                        {{ $t('No tags assigned yet. Select tags from the list below.') }}
                    </span>
                </div>

                <!-- Tag-Suche & Auswahl -->
                <div class="mt-4 space-y-3">
                    <BaseInput
                        v-model="tagSearch"
                        :label="$t('Search tags')"
                        :placeholder="$t('Search by tag name')"
                        id="tag-search"
                    />

                    <div class="max-h-44 overflow-y-auto rounded-xl border border-border-subtle bg-surface-sunken px-3 py-2 text-xs">
                        <template v-for="group in tagGroupsForSelection" :key="group.key">
                            <p class="mt-2 mb-1 text-[10px] font-semibold uppercase tracking-wide text-text-subtle flex items-center gap-2">
                                <span class="inline-flex h-5 w-5 items-center justify-center rounded-md bg-white shadow-sm">
                                    <IconTag class="h-3.5 w-3.5 text-text-subtle" />
                                </span>
                                <span class="truncate">
                                    {{ group.label }}
                                </span>
                            </p>

                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="tag in group.tags"
                                    :key="tag.id"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 bg-white hover:bg-surface-sunken transition"
                                    :class="{ 'text-text-subtle cursor-not-allowed': tag.has_restricted_permissions && !userCanUseTag(tag)
                                    }"
                                    :style="{ borderColor: (tag.color || '#4f46e5') + '40' }"
                                    @click="canSelectTag(tag) && toggleTag(tag)">
                                    <span class="inline-flex h-1.5 w-1.5 rounded-full" :style="{ backgroundColor: tag.color || '#4f46e5' }"/>
                                    <span class="truncate max-w-[140px]">{{ tag.name }}</span>
                                    <IconLock v-if="tag.has_restricted_permissions" class="h-3 w-3" :class="userCanUseTag(tag) ? 'text-warning' : 'text-text-subtle'"/>
                                </button>
                            </div>
                        </template>

                        <p v-if="!tagGroupsForSelection.length || !tagGroupsForSelection.some(g => g.tags.length)" class="text-[11px] text-text-subtle mt-1">
                            {{ $t('No tags match your search.') }}
                        </p>
                    </div>
                </div>

                <!-- Hinweis bei fehlenden Berechtigungen -->
                <BaseAlertComponent
                    v-if="forbiddenTags.length"
                    class="mt-3"
                    type="error"
                    :message="$t('You do not have permission to use one or more of the selected tags. Please remove them or contact your administrator.')"
                />
            </div>

            <div class="bg-surface-sunken px-10 -mx-4 py-6 mb-5">
                <div class="mb-5">
                    <ArtworkBaseListbox
                        v-model="selectedCategory"
                        :items="categories"
                        by="id"
                        option-label="name"
                        option-key="id"
                        :label="$t('Select Category')"
                        :placeholder="$t('Please select a Category')"
                        @update:model-value="val => onCategorySave('inventory_category_id', val?.id ?? null)"
                    />
                    <p v-if="fieldStatus.inventory_category_id === 'success'" class="text-xs text-success mt-1">{{ $t('Change saved successfully') }}</p>
                </div>
                <div class="pb-4" v-if="selectedCategory && selectedCategory.subcategories.length > 0">
                    <ArtworkBaseListbox
                        v-model="selectedSubCategory"
                        :items="selectedCategory.subcategories"
                        by="id"
                        option-label="name"
                        option-key="id"
                        :label="$t('Select Sub-Category')"
                        :placeholder="$t('Please select a Sub-Category')"
                        @change="val => updateSelectedSubCategory(val)"
                        @update:model-value="val => onCategorySave('inventory_sub_category_id', val?.id ?? null)"
                    />
                    <p v-if="fieldStatus.inventory_sub_category_id === 'success'" class="text-xs text-success mt-1">{{ $t('Change saved successfully') }}</p>
                    <div class="flex items-center justify-end mt-3" v-if="selectedSubCategory">
                        <div
                            class="text-xs text-accent-600 underline underline-offset-4 hover:text-accent-700 duration-200 ease-in-out cursor-pointer"
                            @click="selectedSubCategory = null">{{ $t('Remove the sub-category assignment') }}
                        </div>
                    </div>
                </div>
            </div>

            <div class="px-6 pb-5" v-if="selectedCategory">
                <div class="grid grid-cols-6 gap-x-4">
                    <div class="col-span-3">
                        <BaseInput
                            type="number"
                            id="quantity" v-model="articleForm.quantity"
                            :label="$t('Total quantity*')"
                            :max="10000000"
                            :maxlength="1000000"
                            required
                            :disabled="articleForm.is_detailed_quantity"
                            @focusout="onFieldSave('quantity', articleForm.quantity)"
                        />
                        <!-- Bei Einzelinventar ist die Gesamtmenge IMMER die Summe der Einzelbestände
                             und nicht manuell änderbar (Abnahme MAT-05 Ref. 1.24) -->
                        <p v-if="articleForm.is_detailed_quantity" class="text-xs text-text-subtle mt-1">{{ $t('Calculated automatically from the sum of the individual inventory items') }}</p>
                        <p v-if="fieldStatus.quantity === 'success'" class="text-xs text-success mt-1">{{ $t('Change saved successfully') }}</p>
                        <p v-if="fieldStatus.quantity === 'error'" class="text-xs text-danger mt-1">{{ fieldErrorMessages.quantity || $t('This field must not be empty') }}</p>
                        <div v-if="articleForm.is_detailed_quantity && calculateTotalQuantity !== articleForm.quantity" class="mt-1 flex items-center gap-x-1">
                            <span class="text-xs text-danger font-lexend">{{ $t('Sum of detailed articles') }}: </span>
                            <button type="button" class="text-xs font-semibold text-accent-600 hover:text-accent-700 font-lexend flex items-center gap-x-0.5" @click="articleForm.quantity = calculateTotalQuantity">
                                {{ formatQuantity(calculateTotalQuantity) }}
                                <component :is="IconClick" class="size-3.5" />
                            </button>
                        </div>
                    </div>
                    <div class="col-span-3">
                        <div class="mb-4">
                            <BaseCheckbox
                                v-model="articleForm.is_detailed_quantity"
                                :label="$t('Single inventory capable')"
                                :description="$t('If activated, each individual piece of this article can be provided with its own properties')"
                            />
                        </div>
                        <!--<div class="flex gap-3 w-full" v-if="selectedCategory">
                            <div class="flex h-6 shrink-0 items-center">
                                <div class="group grid size-4 grid-cols-1">
                                    <input id="is_detailed_quantity" aria-describedby="is_detailed_quantity-description"
                                           v-model="articleForm.is_detailed_quantity" name="is_detailed_quantity"
                                           type="checkbox" class="aw-checklist-input"/>
                                    <svg class="aw-input-svg" viewBox="0 0 14 14" fill="none">
                                        <path class="opacity-0 group-has-checked:opacity-100" d="M3 8L6 11L11 3.5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                        <path class="opacity-0 group-has-indeterminate:opacity-100" d="M3 7H11" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </div>
                            </div>
                            <div class="text-sm/6">
                                <label for="is_detailed_quantity" class="font-medium text-text">
                                    {{ $t('Single inventory capable') }}
                                </label>
                                <p id="is_required-description" class="text-text-subtle">
                                    {{
                                        $t('If activated, each individual piece of this article can be provided with its own properties')
                                    }}
                                </p>
                            </div>
                        </div>-->
                    </div>
                </div>

                <div v-if="!articleForm.is_detailed_quantity && selectedCategory" class="ml-4 relative">
                    <div v-for="(statusValue, index) in articleForm.statusValues">
                        <div class="grid grid-cols-2 gap-x-4 mb-3">
                            <div class="flex items-center">
                                <div class="absolute top-0 left-0 w-px h-[90%] bg-border"></div>
                                <div class="font-lexend text-sm flex items-center text-text-subtle">
                                    <div class="w-5 h-px bg-border"></div>
                                    <!-- Ref. 1.29: der Default-Status („Einsatzbereit") wird visuell hervorgehoben —
                                         über das default-Flag statt eines Namens-Vergleichs, damit Umbenennung
                                         und englische Installationen die Hervorhebung nicht verlieren -->
                                    <div class="ml-4 text-text"
                                         :class="statusValue.default ? 'font-bold text-base' : ''">
                                        {{ statusValue.name }}
                                    </div>
                                </div>
                            </div>
                            <div>
                                <BaseInput
                                    type="number"
                                    :id="'quantity-' + statusValue.id" v-model="statusValue.value"
                                    :label="$t('Quantity')"
                                    :max="10000000"
                                    :maxlength="1000000"
                                    required
                                />
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="calculateStatusQuantityInArticle > articleForm.quantity || calculateStatusQuantityInArticle < articleForm.quantity">
                        <p class="text-danger font-lexend text-sm mt-2"
                           v-if="calculateStatusQuantityInArticle > articleForm.quantity">
                            {{
                                $t('The sum of the quantities of the status values exceeds the total quantity of the article')
                            }}
                        </p>
                        <p class="text-danger font-lexend text-sm mt-2"
                           v-if="calculateStatusQuantityInArticle < articleForm.quantity">
                            {{
                                $t('The sum of the quantities of the status values falls below the total quantity of the article')
                            }}
                        </p>
                        <div class="flex items-center justify-between font-lexend text-sm mt-1">
                            <span>{{ $t('Total quantity') }}:</span>
                            <span
                                v-if="calculateStatusQuantityInArticle > articleForm.quantity || calculateStatusQuantityInArticle < articleForm.quantity"
                                @click="articleForm.quantity = calculateStatusQuantityInArticle"
                                class="flex items-center gap-x-0.5 cursor-pointer">
                                   <ToolTipWithTextComponent
                                       :text="formatQuantity(calculateStatusQuantityInArticle)"
                                       classes="text-accent-600"
                                       icon-right
                                       stroke="2"
                                       :icon="IconClick"
                                       icon-size="size-4"
                                       :tooltip-text="$t('Click to set the article quantity to the detailed article quantity')"/>
                            </span>
                            <span class="font-bold"
                                  v-else>{{ formatQuantity(calculateStatusQuantityInArticle) ?? 0 }}</span>
                        </div>
                    </div>
                </div>
            </div>



            <!-- category properties: je Herkunft ein Rahmen (Kategorie, Unterkategorie, Altfelder) -->
            <div class="px-6"
                 v-if="articleForm.properties.length > 0 && selectedCategory && !articleForm.is_detailed_quantity">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <BasePageTitle
                        :title="$t('Category & subcategory based properties')"
                        :description="$t('The fields of this article come from its category and sub-category. The frames show where each field comes from.')"
                    />
                    <a
                        v-if="canEditCategorySchema"
                        :href="categorySettingsUrl"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex shrink-0 items-center gap-1 text-xs font-medium text-accent-600 hover:text-accent-700"
                    >
                        <PropertyIcon name="IconAdjustments" class="size-3.5" aria-hidden="true" />
                        {{ $t('Adjust the fields of the category') }}
                        <PropertyIcon name="IconExternalLink" class="size-3" aria-hidden="true" />
                    </a>
                </div>
                <div class="mt-6 mb-8 space-y-5 pb-4">
                    <fieldset
                        v-for="(group, groupIndex) in propertyGroups"
                        :key="group.key"
                        class="min-w-0 rounded-lg border px-4 pb-1"
                        :class="group.key === 'legacy' ? 'border-dashed border-border' : 'border-border-subtle'"
                    >
                        <legend class="flex items-center gap-1.5 px-2 text-xs font-medium text-text-subtle">
                            <PropertyIcon :name="originIcon(group.key)" class="size-3.5" aria-hidden="true" />
                            {{ originLabel(group) }}
                        </legend>
                        <p v-if="group.key === 'legacy'" class="px-2 pt-1 text-xs text-text-subtle">
                            {{ $t('These fields come from an earlier category or assignment. They are kept until you remove them here.') }}
                        </p>
                        <div class="inline-block min-w-full align-middle">
                            <table class="min-w-full divide-y divide-border">
                                <thead :class="groupIndex > 0 ? 'sr-only' : ''">
                                <tr class="divide-x divide-border-subtle">
                                    <th scope="col"
                                        class="w-2/5 py-3 pr-4 pl-4 text-left text-sm font-semibold text-text sm:pl-0">
                                        {{ $t('Name') }}
                                    </th>
                                    <th scope="col" class="w-1/5 px-4 py-3 text-left text-sm font-semibold text-text">
                                        {{ $t('Type') }}
                                    </th>
                                    <th scope="col"
                                        class="py-3 pr-4 pl-4 text-left text-sm font-semibold text-text sm:pr-0">
                                        {{ $t('Value') }}
                                    </th>
                                </tr>
                                </thead>
                                <tbody class="divide-y divide-border-subtle bg-white">
                                <tr v-for="property in group.items" :key="property?.id"
                                    class="divide-x divide-border-subtle">
                                    <td class="w-2/5 py-4 pr-4 pl-4 text-sm font-medium text-text sm:pl-0">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="first-letter:capitalize">
                                                {{ property?.name }}
                                                <span v-if="property.is_required" class="text-danger" :title="$t('Required field')">*</span>
                                            </span>
                                            <div class="flex items-center gap-x-2">
                                                <ToolTipComponent
                                                    v-if="property?.tooltip_text"
                                                    :tooltip-text="property?.tooltip_text"
                                                    :icon="IconInfoCircle"
                                                    icon-size="size-4"
                                                    direction="top"
                                                    tooltipCssClass="break-all !text-xs"
                                                />
                                                <button
                                                    v-if="group.key === 'legacy' && canRemoveLegacyProperty(property)"
                                                    type="button"
                                                    class="rounded p-0.5 text-text-subtle hover:bg-danger-surface hover:text-danger"
                                                    :aria-label="$t('Remove field “{name}”', {name: property.name})"
                                                    :title="$t('Remove field')"
                                                    @click="removeLegacyProperty(property)"
                                                >
                                                    <IconTrash class="size-4" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="w-1/5 p-4 text-sm whitespace-nowrap text-text-subtle capitalize text-sm/5 font-bold text-text-subtle cursor-default">
                                        {{ $t(capitalizeFirstLetter(property?.type)) }}
                                    </td>

                                    <td class="text-sm whitespace-nowrap text-text-subtle sm:pr-0">
                                        <InventoryStylelessCombobox
                                            v-if="property.type === 'room'"
                                            v-model="property.value"
                                            :items="rooms"
                                            :returnObject="false"
                                            by="id"
                                            option-label="name"
                                            option-key="id"
                                            :placeholder="$t('Please select a Room')"
                                            :label="$t('Room')"
                                            :search-fields="['name']"
                                            coerce="number"
                                        />

                                        <InventoryStylelessCombobox
                                            v-if="property.type === 'manufacturer'"
                                            v-model="property.value"
                                            :items="manufacturers"
                                            :returnObject="false"
                                            by="id"
                                            option-label="name"
                                            option-key="id"
                                            :placeholder="$t('Please select a Manufacturer')"
                                            :label="$t('Manufacturer')"
                                            :search-fields="['name']"
                                            coerce="number"
                                        />

                                        <input
                                            v-if="property.type !== 'file' && property.type !== 'checkbox' && property.type !== 'room' && property.type !== 'manufacturer' && property.type !== 'selection' && property.type !== 'year'"
                                            :type="property.type" v-model="property.value"
                                            :required="property.is_required"
                                            class="block w-full rounded-md bg-white border-none text-xs px-3 py-1.5 text-text outline-0 -outline-offset-1 outline-border placeholder:text-text-subtle focus:outline-0 ring-0 focus:ring-0"
                                            :placeholder="property.is_required ? $t('Value*') : $t('Value')"
                                        />

                                        <input
                                            v-if="property.type === 'year'"
                                            type="number" v-model="property.value"
                                            :required="property.is_required"
                                            min="1900" max="2100" step="1"
                                            class="block w-full rounded-md bg-white border-none text-xs px-3 py-1.5 text-text outline-0 -outline-offset-1 outline-border placeholder:text-text-subtle focus:outline-0 ring-0 focus:ring-0"
                                            :placeholder="property.is_required ? $t('Year*') : $t('Year')"
                                        />

                                        <div v-if="property.type === 'file'" class="px-3 py-1.5">
                                            <PropertyFileCell
                                                :article-id="$props.article?.id ?? null"
                                                v-model="property.value"
                                                :required="property.is_required"
                                            />
                                        </div>


                                        <div v-if="property.type === 'checkbox'" class="px-3">
                                            <input type="checkbox" :checked="booleanValue(property.value)"
                                                   @change="property.value = $event.target.checked" class="input-checklist"/>
                                        </div>


                                        <div v-if="property.type === 'selection'" class="">
                                            <div class="grid grid-cols-1 p-2">
                                                <SearchableSelect
                                                    v-model="property.value"
                                                    :options="property.select_values"
                                                    :placeholder="property.is_required ? $t('Please select') + '*' : $t('Please select')"
                                                />
                                            </div>
                                        </div>


                                    </td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </fieldset>
                </div>
            </div>


            <div class="px-6 bg-surface-sunken py-6 hidden">
                <div class="flex gap-3">
                    <div class="flex h-6 shrink-0 items-center">
                        <div class="group grid size-4 grid-cols-1">
                            <input id="is_detailed_quantity" aria-describedby="is_detailed_quantity-description"
                                   v-model="articleForm.is_detailed_quantity" name="is_detailed_quantity"
                                   type="checkbox" class="input-checklist"/>
                        </div>
                    </div>
                    <div class="text-sm/6">
                        <label for="is_detailed_quantity" class="font-medium text-text">
                            {{ $t('Single inventory capable')}}
                        </label>
                        <p id="is_required-description" class="text-text-subtle">
                            {{
                                $t('If activated, each individual piece of this article can be provided with its own properties')
                            }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Detailed quantity -->
            <div class="px-6" v-if="articleForm.is_detailed_quantity">
                <!-- Neu: zentrale, artikelübergreifende Eigenschaften -->
                <div v-if="acrossProperties.length" class="mb-6">
                    <BasePageTitle
                        :title="$t('Across-article properties')"
                        :description="$t('These properties are shared across all detailed articles and can be edited here once')"
                    />
                    <div class="mt-4 bg-surface-sunken rounded-lg border border-border-subtle p-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="col-span-1" v-for="prop in acrossProperties" :key="prop.id">
                                <div class="flex items-center justify-between">
                                    <div class="block text-xs font-medium text-text-muted py-1.5">
                                        {{ prop.name }} <span v-if="prop.is_required">*</span>
                                        <span v-if="detailedOriginHints[prop.id]" class="ml-1 font-normal text-text-subtle">· {{ detailedOriginHints[prop.id] }}</span>
                                    </div>
                                    <div>
                                        <ToolTipComponent
                                            v-if="prop.tooltip_text"
                                            :tooltip-text="prop.tooltip_text"
                                            :icon="IconInfoCircle" icon-size="size-4"
                                            direction="left"
                                        />
                                    </div>
                                </div>

                                <!-- room -->
                                <InventoryCombobox
                                    v-if="prop.type === 'room'"
                                    v-model="acrossValues[prop.id]"
                                    :items="rooms"
                                    :return-object="false"
                                    by="id"
                                    option-label="name"
                                    option-key="id"
                                    :placeholder="$t('Please select a Room')"
                                    :search-fields="['name']"
                                    coerce="number"
                                />

                                <!-- manufacturer -->
                                <InventoryCombobox
                                    v-else-if="prop.type === 'manufacturer'"
                                    v-model="acrossValues[prop.id]"
                                    :items="manufacturers"
                                    :return-object="false"
                                    by="id"
                                    option-label="name"
                                    option-key="id"
                                    :placeholder="$t('Please select a Manufacturer')"
                                    :search-fields="['name']"
                                    coerce="number"
                                />
                                <!-- selection -->
                                <div v-else-if="prop.type === 'selection'">
                                    <div class="grid grid-cols-1 p-2">
                                        <SearchableSelect
                                            v-model="acrossValues[prop.id]"
                                            :options="prop.select_values"
                                            :placeholder="prop.is_required ? $t('Please select') + '*' : $t('Please select')"
                                        />
                                    </div>
                                </div>

                                <!-- file -->
                                <div v-else-if="prop.type === 'file'">
                                    <PropertyFileCell
                                        :article-id="$props.article?.id ?? null"
                                        :model-value="acrossValues[prop.id]"
                                        :required="prop.is_required"
                                        @update:model-value="val => setAcrossValue(prop.id, val)"
                                    />
                                </div>

                                <!-- checkbox -->
                                <div v-else-if="prop.type === 'checkbox'" class="px-3 items-center flex">
                                    <div class="flex gap-3">
                                        <div class="flex h-6 shrink-0 items-center">
                                            <div class="group grid size-4 grid-cols-1">
                                                <input
                                                    :checked="booleanValue(acrossValues[prop.id])"
                                                    @change="setAcrossValue(prop.id, $event.target.checked)"
                                                    type="checkbox" class="aw-checklist-input"
                                                    :id="'across-property-' + prop.id"
                                                />
                                                <svg class="pointer-events-none col-start-1 row-start-1 size-3.5 self-center justify-self-center stroke-white group-has-disabled:stroke-text-subtle dark:group-has-disabled:stroke-white/25" viewBox="0 0 14 14" fill="none">
                                                    <path class="opacity-0 group-has-checked:opacity-100" d="M3 8L6 11L11 3.5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                    <path class="opacity-0 group-has-indeterminate:opacity-100" d="M3 7H11" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                </svg>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- default input -->
                                <BaseInput
                                    v-else
                                    :id="'across-property-' + prop.id"
                                    :type="prop.type"
                                    v-model="acrossValues[prop.id]"
                                    :required="prop.is_required"
                                    :placeholder="prop.is_required ? $t('Value*') : $t('Value')"
                                />
                            </div>
                        </div>
                    </div>
                </div>


                <div class="mb-4">
                    <BasePageTitle
                        :title="$t('Detailed article properties')"
                        :description="$t('These properties apply to each individual article. Select the desired article from the list on the left or add new ones and maintain their individual properties on the right.')"
                    />
                </div>

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-[1fr_1.8fr] items-stretch">
                    <div class="h-full min-h-0 flex flex-col bg-surface-sunken rounded-lg border border-border-subtle insert-shadow-md">
                        <div class="space-y-2 p-4">
                            <div>
                                <BaseInput
                                    v-model="searchDetailedArticleQuery"
                                    id="search_detailed_article"
                                    :label="$t('Search for detailed articles')"/>
                            </div>

                            <!-- NEU: Auswahl- und Multi-Action-Leiste -->
                            <div class="flex items-center justify-between mt-1">
                                <div class="flex gap-1.5">
                                    <div class="flex h-6 shrink-0 items-center">
                                        <div class="group grid size-4 grid-cols-1">
                                            <input
                                                id="allVisibleSelected"
                                                aria-describedby="allVisibleSelected-description"
                                                name="comments"
                                                type="checkbox"
                                                :checked="allVisibleSelected"
                                                @change="toggleSelectAllVisible($event.target.checked)"
                                                class="aw-checklist-input" />
                                            <svg class="pointer-events-none col-start-1 row-start-1 size-3.5 self-center justify-self-center stroke-white group-has-disabled:stroke-text-subtle dark:group-has-disabled:stroke-white/25" viewBox="0 0 14 14" fill="none">
                                                <path class="opacity-0 group-has-checked:opacity-100" d="M3 8L6 11L11 3.5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                <path class="opacity-0 group-has-indeterminate:opacity-100" d="M3 7H11" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </div>
                                    </div>
                                    <div class="text-sm/6">
                                        <label for="allVisibleSelected" class="text-xs text-text dark:text-white">{{ $t('Select all') }}</label>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3" v-if="hasSelection">
                                    <span class="text-xs text-text-subtle">{{ selectionCount }}</span>
                                    <button
                                        type="button"
                                        class="text-accent-600 text-xs hover:text-accent-700 duration-200 ease-in-out cursor-pointer"
                                        @click="openBulkEdit"
                                    >
                                        {{ $t('Edit selection') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="text-danger text-xs hover:text-danger duration-200 ease-in-out cursor-pointer"
                                        @click="confirmMultiEditDeleteModalOpen = true"
                                    >
                                        {{ $t('Delete selection') }}
                                    </button>
                                </div>
                            </div>

                            <!-- NEU: Bulk-Edit-Panel -->
                            <div v-if="bulkEdit.open" class="mt-2 border border-border-subtle rounded-md bg-white p-3">
                                <div class="grid grid-cols-1 gap-3">
                                    <div class="col-span-full">
                                        <div
                                            class="px-3 py-3 text-sm block w-full font-lexend shadow-sm border border-border-subtle rounded-md placeholder-transparent focus:outline-none focus:ring-1 focus:ring-accent-600 focus:border-accent-600">
                                            <label class="block text-[10px] font-medium text-text-muted pl-1 pb-1">
                                                {{ $t('Status') }}
                                            </label>
                                            <SearchableSelect
                                                v-model="bulkEdit.status"
                                                :options="statusList"
                                                value-key="$self"
                                                label-key="name"
                                                color-key="color"
                                                :empty-option="{ label: 'Do not change', value: null }"
                                                :placeholder="$t('Do not change')"
                                            />
                                        </div>
                                    </div>

                                    <div v-if="!detailedAlwaysOne" class="col-span-full">
                                        <BaseInput
                                            type="number"
                                            id="bulk_quantity"
                                            v-model="bulkEdit.quantity"
                                            :label="$t('Quantity')"
                                            :max="10000000"
                                            :maxlength="1000000"
                                        />
                                    </div>

                                    <!-- NEU: Property-Auswahl (nur nicht-across_articles, Schnittmenge der Auswahl) -->
                                    <div class="col-span-full" v-if="bulkEditableProperties.length">
                                        <div
                                            class="px-3 py-3 text-sm block w-full font-lexend shadow-sm border border-border-subtle rounded-md placeholder-transparent focus:outline-none focus:ring-1 focus:ring-accent-600 focus:border-accent-600">
                                            <label class="block text-[10px] font-medium text-text-muted pl-1 pb-1">
                                                {{ $t('Property') }}
                                            </label>
                                            <SearchableSelect
                                                v-model="bulkEdit.propertyId"
                                                :options="bulkEditableProperties"
                                                value-key="id"
                                                label-key="name"
                                                :empty-option="{ label: 'Do not change', value: null }"
                                                :placeholder="$t('Do not change')"
                                            />
                                        </div>
                                    </div>

                                    <!-- NEU: Property-Wert-Eingabe je nach Prop-Typ -->
                                    <div class="col-span-full" v-if="selectedBulkProp">
                                        <div
                                            class="px-3 py-3 text-sm block w-full font-lexend shadow-sm border border-border-subtle rounded-md placeholder-transparent focus:outline-none focus:ring-1 focus:ring-accent-600 focus:border-accent-600">
                                            <label class="block text-[10px] font-medium text-text-muted pl-1 pb-1">
                                                {{ $t('Property value') }}
                                            </label>

                                            <!-- Checkbox -->
                                            <div v-if="selectedBulkProp.type === 'checkbox'" class="px-1">
                                                <input type="checkbox"
                                                       class="aw-checklist-input"
                                                       :checked="Boolean(bulkEdit.propertyValue)"
                                                       @change="bulkEdit.propertyValue = $event.target.checked" />
                                            </div>

                                            <!-- Selection -->
                                            <div v-else-if="selectedBulkProp.type === 'selection'">
                                                <SearchableSelect
                                                    v-model="bulkEdit.propertyValue"
                                                    :options="selectedBulkProp.select_values"
                                                    :placeholder="$t('Please select')"
                                                />
                                            </div>

                                            <!-- Room -->
                                            <InventoryStylelessCombobox
                                                v-else-if="selectedBulkProp.type === 'room'"
                                                v-model="bulkEdit.propertyValue"
                                                :items="rooms"
                                                :returnObject="false"
                                                by="id"
                                                option-label="name"
                                                option-key="id"
                                                :placeholder="$t('Please select a Room')"
                                                :search-fields="['name']"
                                                coerce="number"
                                            />

                                            <!-- Manufacturer -->
                                            <InventoryStylelessCombobox
                                                v-else-if="selectedBulkProp.type === 'manufacturer'"
                                                v-model="bulkEdit.propertyValue"
                                                :items="manufacturers"
                                                :returnObject="false"
                                                by="id"
                                                option-label="name"
                                                option-key="id"
                                                :placeholder="$t('Please select a Manufacturer')"
                                                :search-fields="['name']"
                                                coerce="number"
                                            />

                                            <!-- Default Input -->
                                            <BaseInput
                                                v-else
                                                :type="selectedBulkProp.type"
                                                id="bulk_property_value"
                                                v-model="bulkEdit.propertyValue"
                                                :placeholder="$t('Value')"
                                            />
                                        </div>
                                    </div>

                                    <div class="col-span-full flex justify-end gap-2">
                                        <button type="button"
                                                class="text-xs text-text-subtle hover:text-text-muted"
                                                @click="cancelBulkEdit">
                                            {{ $t('Cancel') }}
                                        </button>
                                        <button type="button"
                                                class="text-xs text-accent-600 hover:text-accent-700"
                                                @click="applyBulkEdit">
                                            {{ $t('Apply') }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="flex-1 min-h-0 flex flex-col">
                            <!-- Liste -->
                            <ul class="flex-1 min-h-0 overflow-y-auto divide-y divide-border-subtle divide-dashed" role="list">
                                <li v-for="(item, idx) in filteredDetailedArticles" :key="item.id ?? item._key ?? `idx-${idx}`" class="">
                                    <!-- NEU: Checkbox + Button nebeneinander -->
                                    <div class="flex items-center group w-full cursor-pointer hover:text-accent-600 hover:bg-border-subtle focus:text-accent-600 focus:outline-hidden gap-1.5 px-4 py-2"
                                         :class="[ isActiveDetailedArticle(item) || isSelected(item) ? 'text-accent-600 bg-surface-sunken' : 'text-text',
                                             isDetailedArticleIncomplete(item) ? 'border-l-2 border-danger bg-danger-surface' : ''
                                         ]">

                                        <div class="flex gap-1.5">
                                            <div class="flex h-6 shrink-0 items-center">
                                                <div class="group grid size-4 grid-cols-1">
                                                    <input
                                                        id="allVisibleSelected"
                                                        aria-describedby="allVisibleSelected-description"
                                                        name="comments"
                                                        type="checkbox"
                                                        :checked="isSelected(item)"
                                                        @click.stop="toggleSelection(item, null, $event)"
                                                        class="aw-checklist-input" />
                                                    <svg class="pointer-events-none col-start-1 row-start-1 size-3.5 self-center justify-self-center stroke-white group-has-disabled:stroke-text-subtle dark:group-has-disabled:stroke-white/25" viewBox="0 0 14 14" fill="none">
                                                        <path class="opacity-0 group-has-checked:opacity-100" d="M3 8L6 11L11 3.5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                        <path class="opacity-0 group-has-indeterminate:opacity-100" d="M3 7H11" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                    </svg>
                                                </div>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            class="flex items-center justify-between w-full"
                                            @click="changeActiveDetailedArticleForEditing(item)"
                                            @keydown.enter.prevent="changeActiveDetailedArticleForEditing(item)"
                                            @keydown.space.prevent="changeActiveDetailedArticleForEditing(item)"
                                            :aria-pressed="isActiveDetailedArticle(item)">
                                          <span class="text-sm font-medium truncate flex flex-col items-start">
                                            <template v-if="showInventoryNumberAsName && item.inventory_number">
                                                <span>{{ formatInventoryNumber(item.inventory_number) }}</span>
                                                <span class="text-xs font-normal text-text-subtle">{{ item.name }}</span>
                                            </template>
                                            <template v-else>
                                                <span>{{ item.name }}</span>
                                                <span v-if="item.inventory_number" class="font-mono text-xs font-normal text-text-subtle">{{ formatInventoryNumber(item.inventory_number) }}</span>
                                            </template>
                                          </span>

                                            <span class="flex items-center gap-x-2">
                                            <!-- Hover/Fokus-Actions -->
                                                <span class="opacity-0 group-hover:opacity-100 group-focus:opacity-100 ease-in-out duration-200 flex items-center gap-x-2">
                                                  <!-- Kopieren -->
                                                  <button
                                                      type="button"
                                                      class="text-text-subtle hover:text-text-muted duration-200 ease-in-out"
                                                      :aria-label="$t('Copy')"
                                                      @click.stop="copyDetailedArticle(item)"
                                                  >
                                                    <component :is="IconCopy" class="h-4 w-4" aria-hidden="true"/>
                                                  </button>

                                                    <!-- Löschen -->
                                                  <button
                                                      type="button"
                                                      class="text-text-subtle hover:text-danger duration-200 ease-in-out"
                                                      :aria-label="$t('Delete')"
                                                      @click.stop="removeOpenDetailedArticle(item)"
                                                  >
                                                    <component :is="IconTrash" class="h-4 w-4" aria-hidden="true"/>
                                                  </button>
                                                </span>

                                                <!-- Menge -->
                                                <span v-if="Number(item.quantity) > 0" class="text-xs border rounded-lg px-3 py-0.5" :style="{backgroundColor: item.status.color + '20', borderColor: item.status.color + '50', color: item.status.color}">
                                                  {{ item.quantity }}
                                                </span>
                                          </span>
                                        </button>
                                    </div>
                                </li>

                                <!-- Empty State -->
                                <li v-if="articleForm.detailed_article_quantities.length === 0"
                                    class="text-danger text-sm px-4">
                                    {{ $t('No detailed articles found') }}
                                </li>
                            </ul>

                            <!-- Footer / Add -->
                            <div class="p-4 space-y-2">
                                <div class="flex items-center gap-x-3">
                                    <button
                                        type="button"
                                        class="text-accent-600 hover:text-accent-700 duration-200 ease-in-out text-xs flex items-center gap-x-2 cursor-pointer"
                                        @click="addNewDetailedArticle">
                                        <component :is="IconCirclePlus" class="h-5 w-5" aria-hidden="true"/>
                                        <span>{{ $t('Add Detailed Article') }}</span>
                                    </button>
                                    <button
                                        type="button"
                                        class="text-accent-600 hover:text-accent-700 duration-200 ease-in-out text-xs flex items-center gap-x-2 cursor-pointer"
                                        @click="initBulkCreate">
                                        <component :is="IconCopyPlus" class="h-5 w-5" aria-hidden="true"/>
                                        <span>{{ $t('Bulk create') }}</span>
                                    </button>
                                </div>

                                <!-- Bulk Create Panel -->
                                <div v-if="showBulkCreatePanel" class="border border-border-subtle rounded-md bg-white p-3 space-y-3">
                                    <BaseInput
                                        type="number"
                                        id="bulk_create_count"
                                        v-model.number="bulkCreateData.count"
                                        :label="$t('Count')"
                                        :min="1"
                                        :max="100"
                                    />
                                    <div
                                        class="px-3 py-3 text-sm block w-full font-lexend shadow-sm border border-border-subtle rounded-md placeholder-transparent focus:outline-none focus:ring-1 focus:ring-accent-600 focus:border-accent-600">
                                        <label class="block text-[10px] font-medium text-text-muted pl-1 pb-1">
                                            {{ $t('Status') }}
                                        </label>
                                        <SearchableSelect
                                            v-model="bulkCreateData.status"
                                            :options="statusList"
                                            value-key="$self"
                                            label-key="name"
                                            color-key="color"
                                            :placeholder="$t('Please select')"
                                        />
                                    </div>

                                    <!-- Property-Vorbelegung -->
                                    <template v-for="prop in bulkCreateData.properties" :key="prop.id">
                                        <div>
                                            <div class="flex items-center justify-between mb-1">
                                                <span class="text-xs font-medium text-text-muted">
                                                    {{ prop.name }} <span v-if="prop.is_required">*</span>
                                                </span>
                                                <ToolTipComponent
                                                    v-if="prop.tooltip_text"
                                                    :tooltip-text="prop.tooltip_text"
                                                    :icon="IconInfoCircle" icon-size="size-4"
                                                    direction="left"
                                                />
                                            </div>

                                            <InventoryCombobox
                                                v-if="prop.type === 'room'"
                                                v-model="prop.value"
                                                :items="rooms"
                                                :return-object="false"
                                                by="id"
                                                option-label="name"
                                                option-key="id"
                                                :placeholder="$t('Please select a Room')"
                                                :search-fields="['name']"
                                                coerce="number"
                                            />

                                            <InventoryCombobox
                                                v-else-if="prop.type === 'manufacturer'"
                                                v-model="prop.value"
                                                :items="manufacturers"
                                                :return-object="false"
                                                by="id"
                                                option-label="name"
                                                option-key="id"
                                                :placeholder="$t('Please select a Manufacturer')"
                                                :search-fields="['name']"
                                                coerce="number"
                                            />

                                            <div v-else-if="prop.type === 'selection'">
                                                <SearchableSelect
                                                    v-model="prop.value"
                                                    :options="prop.select_values"
                                                    :empty-option="{ label: 'Please select', value: '' }"
                                                    :placeholder="$t('Please select')"
                                                />
                                            </div>

                                            <div v-else-if="prop.type === 'checkbox'" class="px-1">
                                                <input type="checkbox"
                                                       :checked="booleanValue(prop.value)"
                                                       @change="prop.value = $event.target.checked"
                                                       class="aw-checklist-input" />
                                            </div>

                                            <BaseInput
                                                v-else-if="prop.type !== 'file'"
                                                :id="'bulk-prop-' + prop.id"
                                                :type="prop.type"
                                                v-model="prop.value"
                                                :placeholder="prop.is_required ? $t('Value*') : $t('Value')"
                                            />
                                        </div>
                                    </template>

                                    <div class="flex justify-end gap-2">
                                        <button type="button"
                                                class="text-xs text-text-subtle hover:text-text-muted cursor-pointer"
                                                @click="showBulkCreatePanel = false">
                                            {{ $t('Cancel') }}
                                        </button>
                                        <button type="button"
                                                class="text-xs text-accent-600 hover:text-accent-700 cursor-pointer"
                                                @click="executeBulkCreate">
                                            {{ $t('Create items') }}
                                        </button>
                                    </div>
                                </div>
                            </div>


                        </div>
                    </div>
                    <div>
                        <!-- NEU: Panel nur anzeigen, wenn ein aktiver Detailed-Artikel existiert -->
                        <div v-if="activeDetailedArticleForEditing" class="grid grid-cols-1 md:grid-cols-4 gap-4 pt-4">
                            <div class="col-span-full">
                                <BaseInput
                                    :id="'name-' + activeDetailedArticleForEditing.name"
                                    v-model="activeDetailedArticleForEditing.name"
                                    :label="$t('Name*')"
                                    required
                                    @focusout="onDetailedFieldSave(activeDetailedArticleForEditing, 'name', activeDetailedArticleForEditing.name)"
                                />
                                <p v-if="activeDetailedArticleForEditing?.id && detailedFieldStatus[activeDetailedArticleForEditing.id + '_name'] === 'success'" class="text-xs text-success mt-1">{{ $t('Change saved successfully') }}</p>
                                <p v-if="activeDetailedArticleForEditing?.id && detailedFieldStatus[activeDetailedArticleForEditing.id + '_name'] === 'error'" class="text-xs text-danger mt-1">{{ $t('This field must not be empty') }}</p>
                            </div>

                            <div class="col-span-full">
                                <BaseTextarea
                                    :id="'description-' + activeDetailedArticleForEditing.name"
                                    v-model="activeDetailedArticleForEditing.description"
                                    :label="$t('Description')"
                                    @focusout="onDetailedFieldSave(activeDetailedArticleForEditing, 'description', activeDetailedArticleForEditing.description)"
                                />
                                <p v-if="activeDetailedArticleForEditing?.id && detailedFieldStatus[activeDetailedArticleForEditing.id + '_description'] === 'success'" class="text-xs text-success mt-1">{{ $t('Change saved successfully') }}</p>
                            </div>

                            <div v-if="!detailedAlwaysOne" class="col-span-full">
                                <BaseInput
                                    type="number"
                                    :id="'quantity-' + activeDetailedArticleForEditing.name"
                                    v-model="activeDetailedArticleForEditing.quantity"
                                    :label="$t('Quantity*')"
                                    :max="10000000"
                                    :maxlength="1000000"
                                    required
                                    @focusout="onDetailedFieldSave(activeDetailedArticleForEditing, 'quantity', activeDetailedArticleForEditing.quantity)"
                                />
                                <p v-if="activeDetailedArticleForEditing?.id && detailedFieldStatus[activeDetailedArticleForEditing.id + '_quantity'] === 'success'" class="text-xs text-success mt-1">{{ $t('Change saved successfully') }}</p>
                            </div>

                            <div class="col-span-full">
                                <div
                                    class="px-3 py-3 text-sm block w-full font-lexend shadow-sm border border-border-subtle rounded-md placeholder-transparent focus:outline-none focus:ring-1 focus:ring-accent-600 focus:border-accent-600">
                                    <label for="location" class="block text-[10px] font-medium text-text-muted pl-1 pb-1">
                                        {{ $t('Status*') }}
                                    </label>
                                    <SearchableSelect
                                        v-model="activeDetailedArticleForEditing.status"
                                        :options="statusList"
                                        value-key="$self"
                                        label-key="name"
                                        color-key="color"
                                        :placeholder="$t('Please select a status') + '*'"
                                        @change="onDetailedStatusSave(activeDetailedArticleForEditing, activeDetailedArticleForEditing.status)"
                                    />
                                </div>
                                <p v-if="activeDetailedArticleForEditing?.id && detailedFieldStatus[activeDetailedArticleForEditing.id + '_inventory_article_status_id'] === 'success'" class="text-xs text-success mt-1">{{ $t('Change saved successfully') }}</p>
                            </div>

                            <!-- Vorher: v-for und v-if auf demselben Element -->
                            <!-- Nachher: v-for in template, v-if im inneren Div und :key gesetzt -->
                            <template v-for="property in activeDetailedArticleForEditing?.properties" :key="property?.id">
                                <div class="col-span-full" v-if="!property.across_articles">
                                    <div class="flex items-center justify-between">
                                        <div class="block text-xs font-medium text-text-muted py-1.5">
                                            {{ property.name }} <span v-if="property.is_required">*</span>
                                            <span v-if="detailedOriginHints[property.id]" class="ml-1 font-normal text-text-subtle">· {{ detailedOriginHints[property.id] }}</span>
                                        </div>
                                        <div class="flex items-center gap-1">
                                            <ToolTipComponent
                                                v-if="property.tooltip_text"
                                                :tooltip-text="property.tooltip_text"
                                                :icon="IconInfoCircle" icon-size="size-4"
                                                direction="left"
                                            />
                                            <button
                                                v-if="isLegacyPieceProperty(property) && canRemoveLegacyProperty(property)"
                                                type="button"
                                                class="rounded p-0.5 text-text-subtle hover:bg-danger-surface hover:text-danger"
                                                :aria-label="$t('Remove field “{name}”', {name: property.name})"
                                                :title="$t('Remove field')"
                                                @click="removeLegacyPropertyFromPiece(activeDetailedArticleForEditing, property)"
                                            >
                                                <IconTrash class="size-4" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </div>

                                    <InventoryCombobox
                                        v-if="property.type === 'room'"
                                        v-model="property.value"
                                        :items="rooms"
                                        :return-object="false"
                                        by="id"
                                        option-label="name"
                                        option-key="id"
                                        :placeholder="$t('Please select a Room')"
                                        :search-fields="['name']"
                                        coerce="number"
                                        @update:model-value="val => onDetailedPropertySave(activeDetailedArticleForEditing, property.id, val)"
                                    />

                                    <InventoryCombobox
                                        v-else-if="property.type === 'manufacturer'"
                                        v-model="property.value"
                                        :items="manufacturers"
                                        :return-object="false"
                                        by="id"
                                        option-label="name"
                                        option-key="id"
                                        :placeholder="$t('Please select a Manufacturer')"
                                        :search-fields="['name']"
                                        coerce="number"
                                        @update:model-value="val => onDetailedPropertySave(activeDetailedArticleForEditing, property.id, val)"
                                    />

                                    <BaseInput
                                        :id="'property-' + property.id"
                                        v-else-if="property.type === 'year'"
                                        type="number" v-model="property.value"
                                        :required="property.is_required"
                                        :placeholder="property.is_required ? $t('Year*') : $t('Year')"
                                        @focusout="onDetailedPropertySave(activeDetailedArticleForEditing, property.id, property.value)"
                                    />

                                    <BaseInput
                                        :id="'property-' + property.id"
                                        v-else-if="property.type !== 'file' && property.type !== 'checkbox' && property.type !== 'selection'"
                                        :type="property.type" v-model="property.value"
                                        :required="property.is_required"
                                        :placeholder="property.is_required ? $t('Value*') : $t('Value')"
                                        @focusout="onDetailedPropertySave(activeDetailedArticleForEditing, property.id, property.value)"
                                    />

                                    <div v-else-if="property.type === 'file'">
                                        <PropertyFileCell
                                            :article-id="$props.article?.id ?? null"
                                            v-model="property.value"
                                            :required="property.is_required"
                                            @update:model-value="val => onDetailedPropertySave(activeDetailedArticleForEditing, property.id, val)"
                                        />
                                    </div>

                                    <div v-else-if="property.type === 'checkbox'" class="px-3 items-center flex">
                                        <input type="checkbox" :checked="booleanValue(property.value)"
                                               @change="($event) => { property.value = $event.target.checked; onDetailedPropertySave(activeDetailedArticleForEditing, property.id, $event.target.checked) }"
                                               class="input-checklist"/>
                                    </div>

                                    <div v-else-if="property.type === 'selection'" class="">
                                        <div class="relative w-full">
                                            <SearchableSelect
                                                v-model="property.value"
                                                :options="property.select_values"
                                                :placeholder="property.is_required ? $t('Please select') + '*' : $t('Please select')"
                                                @change="onDetailedPropertySave(activeDetailedArticleForEditing, property.id, property.value)"
                                            />
                                        </div>
                                    </div>

                                    <p v-if="activeDetailedArticleForEditing?.id && detailedFieldStatus[activeDetailedArticleForEditing.id + '_prop_' + property.id] === 'success'" class="text-xs text-success mt-1">{{ $t('Change saved successfully') }}</p>
                                    <p v-if="activeDetailedArticleForEditing?.id && detailedFieldStatus[activeDetailedArticleForEditing.id + '_prop_' + property.id] === 'error'" class="text-xs text-danger mt-1">{{ $t('This field must not be empty') }}</p>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

            </div>
            <div class="flex flex-col items-center justify-center my-10 gap-y-3">
                <div class="relative" @click="onDisabledButtonClick">
                    <BaseUIButton type="submit" :label="article ? $t('Update') : $t('Create')" is-add-button
                                :processing="articleForm.processing"
                                :disabled="isButtonDisabled"
                    />
                    <div v-if="isButtonDisabled" class="absolute inset-0 cursor-pointer" />
                </div>
                <div v-if="showValidationHints && isButtonDisabled && validationErrors.length" class="flex flex-col items-center gap-y-1">
                    <p v-for="(error, idx) in validationErrors" :key="idx" class="text-danger font-lexend text-sm text-center">
                        {{ error }}
                    </p>
                </div>
                <div v-if="serverErrors.length" class="flex flex-col items-center gap-y-1 px-6">
                    <p class="text-danger font-lexend text-sm text-center font-semibold">
                        {{ $t('The article could not be saved:') }}
                    </p>
                    <p v-for="(error, idx) in serverErrors" :key="idx" class="text-danger font-lexend text-sm text-center">
                        {{ error }}
                    </p>
                </div>
            </div>
        </form>

        <ConfirmDeleteModal
            v-if="confirmMultiEditDeleteModalOpen"
            :title="$t('Delete selected articles')"
            :description="$t('Are you sure you want to delete the selected articles? This action cannot be undone.')"
            @delete="bulkDeleteSelected"
            @closed="confirmMultiEditDeleteModalOpen = false"
        />

        <!-- delete Single Article -->
        <ConfirmDeleteModal
            v-if="confirmSingleDeleteModalOpen"
            :title="$t('Delete Detailed Article')"
            :description="$t('Are you sure you want to delete this detailed article? This action cannot be undone.')"
            @delete="removeDetailedArticle"
            @closed="confirmSingleDeleteModalOpen = null"
        />

    </ArtworkBaseModal>


</template>

<script setup>
import { useInventoryPricing } from '@/Pages/Inventory/Pricing/useInventoryPricing.js'
import { deviatesFromSuggestion } from '@/Pages/Inventory/Pricing/inventoryPricing.js'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'

import axios from 'axios'
import {useForm, usePage, router} from '@inertiajs/vue3'
import {usePermission} from '@/Composeables/Permission.js'
import {computed, inject, onMounted, ref, watch, nextTick} from 'vue'
import ToolTipComponent from '@/Components/ToolTips/ToolTipComponent.vue'
import FormButton from '@/Layouts/Components/General/Buttons/FormButton.vue'
import TinyPageHeadline from '@/Components/Headlines/TinyPageHeadline.vue'
import ToolTipWithTextComponent from '@/Components/ToolTips/ToolTipWithTextComponent.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import SearchableSelect from "@/Artwork/Listbox/SearchableSelect.vue";
import InventoryStylelessCombobox
    from "@/Pages/Inventory/Components/Article/Modals/Components/InventoryStylelessCombobox.vue";
import InventoryCombobox from "@/Pages/Inventory/Components/Article/Modals/Components/InventoryCombobox.vue";
import PropertyFileCell from "@/Pages/Inventory/Components/Article/PropertyFileCell.vue";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue";
import { isCheckboxChecked } from "@/Helper/CheckboxValue.js";
import {IconCirclePlus, IconCircleX, IconClick, IconCopy, IconCopyPlus, IconInfoCircle, IconLock, IconPhoto, IconPhotoPlus, IconTag, IconTrash} from "@tabler/icons-vue"
import BasePageTitle from "@/Artwork/Titles/BasePageTitle.vue";
import BaseAlertComponent from "@/Components/Alerts/BaseAlertComponent.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import {useTranslation} from "@/Composeables/Translation.js";
import {getDroppedArticleImageFiles, validateArticleImageFiles} from "./articleImageFiles.js";
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";
import {groupPropertiesByOrigin, isRequiredField, legacyFieldCheck, originOf, schemaOf, uniqueById, withOwnLegacyFields} from "@/Pages/Inventory/Components/Article/propertyOrigin.js";


const $t = useTranslation()

// === Inline-Autosave state ===
const fieldStatus = ref({})
// Fehlermeldung des Servers je Feld (z. B. Gesamtmenge kleiner als die übrigen Statusmengen) –
// ohne sie zeigte jeder Inline-Fehler „Dieses Feld darf nicht leer sein“
const fieldErrorMessages = ref({})
const detailedFieldStatus = ref({})
const originalValues = ref({})
const originalDetailedValues = ref({})
const isEditMode = computed(() => !!props.article)
const hasInlineSaved = ref(false)

const acrossValues = ref({})
const detailedAlwaysOne = computed(() => usePage().props.inventoryDetailedArticlesAlwaysQuantityOne ?? false)
const showInventoryNumberAsName = computed(() => usePage().props.inventoryShowInventoryNumberAsName ?? false)
const inventoryNumberPrefix = computed(() => usePage().props.inventoryNumberPrefix ?? '')
const formatInventoryNumber = (num) => num ? inventoryNumberPrefix.value + num : ''
const props = defineProps({article: {type: Object, required: false, default: null}})

const properties = inject('properties')
const categories = inject('categories')
const rooms = inject('rooms')
const manufacturers = inject('manufacturers')
const statuses = inject('statuses')

// inject tag groups and tags
const tagGroups = inject('tagGroups', [])
const tags = inject('tags', [])

const emits = defineEmits(['close'])

const handleClose = () => {
    if (hasInlineSaved.value) {
        router.reload({ preserveScroll: true, onFinish: () => emits('close') })
    } else {
        emits('close')
    }
}

const articleImageInput = ref(null)
const isDraggingImages = ref(false)
const articleToDelete = ref(null)
const confirmMultiEditDeleteModalOpen = ref(false)
const confirmSingleDeleteModalOpen = ref(false)
// Immer null statt undefined: sonst gilt das Setzen in onMounted als Wechsel und die Watcher bauen die Felder um
const selectedCategory = ref((props.article ? categories.find(c => c.id === props.article.inventory_category_id) : null) ?? null)
const selectedSubCategory = ref((props.article ? categories.find(c => c.id === props.article.inventory_category_id)?.subcategories.find(s => s.id === props.article.inventory_sub_category_id) : null) ?? null)
const currentMainImage = ref(0)
const queryManufacturer = ref('')
const query = ref('')
const searchDetailedArticleQuery = ref('')
const activeId = ref(null)
const activeKey = ref(null)
const storedDetailedArticleQuantities = ref([])
const showValidationHints = ref(false)
/* Neu: zentrale Werte für artikelübergreifende Eigenschaften */


const filteredPeople = computed(() => query.value ? rooms.filter(r => r.name.toLowerCase().includes(query.value.toLowerCase())) : rooms)
const filteredDetailedArticles = computed(() => {
  const q = searchDetailedArticleQuery.value.toLowerCase()
  if (!q) return articleForm.detailed_article_quantities || []

  return (articleForm.detailed_article_quantities || []).filter(d => {
    if ((d?.name ?? '').toLowerCase().includes(q)) return true
    if (d?.inventory_number) {
      if (d.inventory_number.toLowerCase().includes(q)) return true
      if (formatInventoryNumber(d.inventory_number).toLowerCase().includes(q)) return true
    }
    if ((d?.description ?? '').toLowerCase().includes(q)) return true
    if ((d?.status?.name ?? '').toLowerCase().includes(q)) return true
    if ((d?.properties ?? []).some(p => String(p?.value ?? '').toLowerCase().includes(q))) return true
    return false
  })
})
const filteredManufacturers = computed(() => queryManufacturer.value ? manufacturers.filter(m => m.name.toLowerCase().includes(queryManufacturer.value.toLowerCase())) : manufacturers)
const itemsDetailed = computed(() => articleForm.detailed_article_quantities ?? [])

const changeActiveDetailedArticleForEditing = (d) => {
    activeDetailedArticleForEditing.value = d
}
const isActiveDetailedArticle = (d) => !!d && ((activeId.value != null && d.id === activeId.value) || (activeKey.value != null && d._key === activeKey.value))
const uid = () => Math.random().toString(36).slice(2) + Date.now().toString(36)
const ensureKeys = (arr = []) => {
    for (const a of arr) if (a && a._key == null) a._key = uid()
}
const getIsDeletable = id => properties?.find(p => p.id === id)?.is_deletable ?? false
const statusList = Array.isArray(statuses) ? statuses : Object.values(statuses ?? {})
const defaultStatus = () => statusList.find(s => s.default) ?? statusList[0] ?? null

const getValue = (prop) => {
    if (prop.type === 'selection' && (prop.value === '' || prop.value == null)) return ''
    return prop.value ?? prop.pivot?.value ?? ''
}

const booleanValue = isCheckboxChecked

const findSelectValues = (propId) => properties?.find?.(p => p.id === propId)?.select_values ?? []

// Verleihpreis: Vergleichswert ist der Preis aus den Eigenschaften zum Zeitpunkt des Öffnens
const { pricingEnabled } = useInventoryPricing()
const { formatCurrency: formatPriceCurrency } = useInstanceFormat()
const calculatedPrice = props.article?.pricing?.lines?.length ? props.article.pricing.calculated : null
const calculatedPriceLabel = calculatedPrice !== null ? formatPriceCurrency(calculatedPrice) : ''
const priceOverrideDeviates = computed(() => deviatesFromSuggestion(articleForm.price_override, calculatedPrice))

const articleForm = useForm({
    name: props.article?.name ?? '',
    description: props.article?.description ?? '',
    inventory_category_id: props.article?.inventory_category_id ?? null,
    inventory_sub_category_id: props.article?.inventory_sub_category_id ?? null,
    quantity: props.article?.quantity ?? 0,
    price_override: props.article?.price_override ?? '',
    show_in_shop: props.article?.show_in_shop ?? true,
    image_roles: {},
    new_image_roles: [],
    statusValues: statusList.map(s => ({
        id: s.id,
        name: s.name,
        default: s.default ?? false,
        value: props.article ? props.article.status_values.find(v => v.id === s.id)?.pivot?.value ?? 0 : 0
    })),
    is_detailed_quantity: props.article?.is_detailed_quantity ?? false,
    oldImages: [],
    newImages: [],
    removed_image_ids: [],

    // 🔴 NEU: Tags am Artikel
    tag_ids: props.article?.tags?.map(t => t.id) ?? [],
    properties: props.article ? props.article.properties.map(p => ({
        id: p.id,
        name: p.name,
        tooltip_text: p.tooltip_text,
        type: p.type,
        value: p.individual_value ? '' : getValue(p),
        is_required: p.is_required,
        categoryProperty: getIsDeletable(p.id),
        select_values: p.select_values,
        across_articles: !!p.across_articles,
        individual_value: !!p.individual_value,
    })) : [],
    detailed_article_quantities: props.article ? (props.article.detailed_article_quantities?.map(da => ({
        id: da.id,
        name: da.name, description: da.description, quantity: da.quantity, inventory_number: da.inventory_number ?? null,
        properties: da.properties.map(p => ({
            id: p.id,
            name: p.name,
            tooltip_text: p.tooltip_text,
            type: p.type,
            value: p.individual_value ? '' : getValue(p),
            is_required: p.is_required,
            categoryProperty: getIsDeletable(p.id),
            select_values: p.select_values,
            across_articles: !!p.across_articles,
            individual_value: !!p.individual_value,
        })) ?? [],
        status: da.status ? (statusList.find(s => s.id === da.status.id) ?? da.status) : defaultStatus(),
    })) ?? []) : [],
    main_image_index: 0,
})

const getNextProvisionalDetailNumber = () => {
    const articles = articleForm.detailed_article_quantities || []
    let max = 0
    for (const a of articles) {
        if (a.inventory_number) {
            const parts = a.inventory_number.split('-')
            const num = parseInt(parts[parts.length - 1], 10)
            if (!isNaN(num) && num > max) max = num
        }
    }
    return max + 1
}

const generateProvisionalInventoryNumber = () => {
    const parentNumber = props.article?.inventory_number
    if (!parentNumber) return null
    const next = getNextProvisionalDetailNumber()
    return parentNumber + '-' + String(next).padStart(3, '0')
}

const removeOpenDetailedArticle = (item) => {
    // The list renders the FILTERED collection — remember the item itself,
    // an index would point at the wrong entry of the unfiltered list.
    articleToDelete.value = item
    confirmSingleDeleteModalOpen.value = true
}

const buildProp = (src, existing = null) => {
    const isSel = src.type === 'selection'
    return {
        id: src.id,
        name: src.name,
        tooltip_text: src.tooltip_text,
        type: src.type,
        value: existing?.value ?? src.value ?? src.pivot?.value ?? '',
        is_required: !!src.is_required,
        categoryProperty: getIsDeletable(src.id),
        select_values: isSel ? (Array.isArray(src.select_values) ? src.select_values : findSelectValues(src.id)) : src.select_values,
        across_articles: !!src.across_articles,
        individual_value: !!src.individual_value,
    }
}

const mergePropsById = (currentProps = [], incoming = []) => {
    const currentMap = new Map(currentProps.map(p => [p.id, {...p}]))
    // NUR incoming Properties zurückgeben, aber mit Werten aus currentProps mergen
    return incoming.map(np => buildProp(np, currentMap.get(np.id)))
}

/**
 * Setzt die Felder des Artikels bzw. jedes Einzelstücks auf newProps. Mit isLegacy bleiben die eigenen
 * Altfelder stehen (Felder, die schon vor dem Wechsel zu keiner Kategorie oder Unterkategorie gehörten):
 * sie verschwinden nur über „Entfernen“, nicht nebenbei beim Wechsel der Unterkategorie.
 */
const applyPropsToForm = (newProps, isLegacy = null) => {
    const rebuild = (current) => withOwnLegacyFields(mergePropsById(current, newProps), current, isLegacy)
    if (articleForm.is_detailed_quantity && articleForm.detailed_article_quantities.length) {
        for (const da of articleForm.detailed_article_quantities) {
            da.properties = rebuild(Array.isArray(da.properties) ? da.properties : [])
        }
    } else {
        articleForm.properties = rebuild(articleForm.properties || [])
    }
}


const getCurrentProps = () => (articleForm.is_detailed_quantity && articleForm.detailed_article_quantities.length)
    ? (articleForm.detailed_article_quantities[0].properties || [])
    : (articleForm.properties || [])

/* Neu: berechnete Liste artikelübergreifender Eigenschaften */
const acrossProperties = computed(() => {
    if (!articleForm.is_detailed_quantity) return []
    const first = articleForm.detailed_article_quantities?.[0]
    const propsArr = first?.properties || []
    const result = []
    const seen = new Set()
    for (const p of propsArr) {
        if (p?.across_articles && !seen.has(p.id)) {
            result.push(p)
            seen.add(p.id)
        }
    }
    return result
})

/* Neu: Helper zum Setzen eines Wertes */
const setAcrossValue = (id, val) => {
    acrossValues.value = {...acrossValues.value, [id]: val}
}

/* Neu: Synchronisiert acrossValues in alle Unterartikel-Properties */
const syncAcrossValuesToDetailedArticles = () => {
    const vals = acrossValues.value || {}
    for (const da of articleForm.detailed_article_quantities || []) {
        for (const p of da.properties || []) {
            if (p.across_articles && Object.prototype.hasOwnProperty.call(vals, p.id)) {
                p.value = vals[p.id]
            }
        }
    }
}

/* Neu: Initialisiert acrossValues aus den vorhandenen Properties und hält sie aktuell */
watch(acrossProperties, (list) => {
    const map = {...acrossValues.value}
    let changed = false
    for (const p of list) {
        if (!(p.id in map)) {
            map[p.id] = p.value ?? ''
            changed = true
        }
    }
    for (const key of Object.keys(map)) {
        if (!list.some(p => String(p.id) === String(key))) {
            delete map[key]
            changed = true
        }
    }
    if (changed) acrossValues.value = map
    syncAcrossValuesToDetailedArticles()
}, {immediate: true, deep: true})

/* Neu: Reagiere auf Änderungen an acrossValues */
watch(acrossValues, () => {
    syncAcrossValuesToDetailedArticles()
}, {deep: true})



const activeDetailedArticleForEditing = computed({
    get() {
        const arr = itemsDetailed.value;
        ensureKeys(arr)
        if (!arr.length) return null
        if (activeId.value != null) {
            const byId = arr.find(a => a?.id === activeId.value);
            if (byId) return byId
        }
        if (activeKey.value != null) {
            const byKey = arr.find(a => a?._key === activeKey.value);
            if (byKey) return byKey
        }
        const first = arr[0];
        first?.id != null ? activeId.value = first.id : activeKey.value = first._key;
        return first
    },
    set(val) {
        if (!val) {
            activeId.value = null;
            activeKey.value = null;
            return
        }
        if (val.id != null) {
            activeId.value = val.id;
            activeKey.value = null;
            return
        }
        ensureKeys(itemsDetailed.value);
        activeKey.value = val._key;
        activeId.value = null
    }
})

watch(itemsDetailed, (arr) => {
    ensureKeys(arr)
    if (!arr?.length) {
        activeId.value = null;
        activeKey.value = null;
        return
    }
    if (!activeDetailedArticleForEditing.value) {
        const first = arr[0];
        first?.id != null ? activeId.value = first.id : activeKey.value = first._key
    }
}, {deep: true, immediate: true})


const checkIfEveryPropertyWhereAreRequiredIsFilled = computed(() => {
    const checkList = (propsArr) => propsArr?.every(p => !p.is_required || getValue(p))
    if (articleForm.is_detailed_quantity) return articleForm.detailed_article_quantities?.every(da => da.status && checkList(da.properties))
    return checkList(articleForm.properties)
})

const isDetailedArticleIncomplete = (da) => {
    if (!da) return false
    if (!da.status) return true
    return da.properties?.some(p => p.is_required && !getValue(p)) ?? false
}

const calculateTotalQuantity = computed(() => {
    const total = (articleForm.detailed_article_quantities || []).reduce((sum, d) => {
        const q = parseInt(d?.quantity, 10);
        return sum + (isNaN(q) ? 0 : q)
    }, 0)
    articleForm.quantity = total
    return total
})

const calculateStatusQuantityInArticle = computed(() =>
    articleForm.statusValues.reduce((t, s) => {
        const q = parseInt(s.value, 10);
        return t + (isNaN(q) ? 0 : q)
    }, 0)
)

const formatQuantity = (q) => q?.toString()?.replace(/\B(?=(\d{3})+(?!\d))/g, '.')
const addImage = () => articleImageInput.value?.click()
const capitalizeFirstLetter = (v) => String(v).charAt(0).toUpperCase() + String(v).slice(1)


// Backend validation errors (422) — without this they were silently swallowed
// and the modal just stayed open with no feedback.
const serverErrors = computed(() => Object.values(articleForm.errors ?? {}))

const submit = () => {

    if (!canSaveWithTags.value) {
        // Optional: Scroll zum Tag-Bereich oder Toast
        return
    }


    articleForm.main_image_index = currentMainImage.value
    // Ansichten der Bilder: vorhandene nach ID (leer = keine), neue in der Reihenfolge der hochgeladenen Dateien
    articleForm.image_roles = Object.fromEntries(
        articleForm.oldImages.map(image => [image.id, imageRoles.value[imageRoleKey({...image, _origin: 'old'})] ?? ''])
    )
    articleForm.new_image_roles = articleForm.newImages.map(file => imageRoles.value[imageRoleKey({_origin: 'new', file})] ?? '')
    articleForm.inventory_sub_category_id = selectedSubCategory.value?.id ?? null

    if (!articleForm.is_detailed_quantity) storedDetailedArticleQuantities.value = []

    if (props.article) {
        // complete_form: leere Listen (Tags, Einzelartikel, Eigenschaften) fehlen in FormData ganz –
        // das Backend leert sie nur, wenn es weiß, dass das ganze Formular kommt
        articleForm.transform(d => ({...d, _method: 'PATCH', complete_form: 1}))
        articleForm.post(route('inventory-management.articles.update', props.article.id), {
            preserveScroll: true, forceFormData: true, onSuccess: () => emits('close')
        })
    } else {
        articleForm.post(route('inventory-management.articles.store'), {
            preserveScroll: true, forceFormData: true,
            onSuccess: () => {
                articleForm.reset();
                selectedCategory.value = null;
                selectedSubCategory.value = null;
                articleImageInput.value = 0;
                storedDetailedArticleQuantities.value = [];
                emits('close')
            }
        })
    }
}

/** Felder für ein neues Einzelstück: wie beim ersten, aber ohne dessen Altfelder */
const templatePropsForNewPiece = () => {
    const isLegacy = legacyFieldCheck(selectedCategory.value, selectedSubCategory.value)
    return (articleForm.detailed_article_quantities?.[0]?.properties ?? []).filter(p => !isLegacy(p))
}

const addNewDetailedArticle = () => {
    const baseProps = templatePropsForNewPiece().map(p => ({
        id: p.id, name: p.name, tooltip_text: p.tooltip_text, type: p.type, value: '', is_required: p.is_required,
        categoryProperty: getIsDeletable(p.id), select_values: p.select_values,
        across_articles: p.across_articles ?? false, individual_value: p.individual_value ?? false,
    })) ?? []

    const newItem = {
        _key: uid(),
        name: $t('New article'),
        description: '',
        quantity: detailedAlwaysOne.value ? 1 : 0,
        properties: baseProps,
        status: defaultStatus(),
        inventory_number: generateProvisionalInventoryNumber(),
    }
    articleForm.detailed_article_quantities.push(newItem)
    activeDetailedArticleForEditing.value = newItem
    // Neu: Sicherstellen, dass across-Werte in den neuen Artikel geschrieben werden
    syncAcrossValuesToDetailedArticles()
}

const removeDetailedArticle = () => {
    const arr = articleForm.detailed_article_quantities
    const target = articleToDelete.value
    if (!Array.isArray(arr) || target == null || typeof target !== 'object') return
    let index = arr.indexOf(target)
    if (index === -1) {
        const key = itemKey(target)
        index = key != null ? arr.findIndex(a => itemKey(a) === key) : -1
    }
    if (index < 0) return
    const removed = arr[index]
    arr.splice(index, 1)

    // Auswahl bereinigen
    const k = itemKey(removed)
    if (k != null && selectedDetailedKeys.value.has(k)) {
        const next = new Set(selectedDetailedKeys.value)
        next.delete(k)
        selectedDetailedKeys.value = next
    }

    // Aktiven Eintrag neu setzen
    activeDetailedArticleForEditing.value = arr.length ? arr[Math.min(index, arr.length - 1)] : null

    // Wenn nichts mehr übrig ist: Auswahl und Bulk-Edit schließen
    if (!arr.length) {
        clearSelection()
        cancelBulkEdit()

    }
    // close all confirm modals
    confirmSingleDeleteModalOpen.value = false
}

const copyDetailedArticle = (d) => {
    const copiedProps = d.properties.map(p => ({...p, value: p.individual_value ? '' : p.value}))
    const newItem = {
        _key: uid(),
        name: d.name,
        description: d.description,
        quantity: detailedAlwaysOne.value ? 1 : (d.quantity ?? 0),
        properties: copiedProps,
        status: d.status,
        inventory_number: generateProvisionalInventoryNumber(),
    }
    articleForm.detailed_article_quantities.push(newItem)
    activeDetailedArticleForEditing.value = newItem
    // Neu: across-Werte angleichen
    syncAcrossValuesToDetailedArticles()
}

// Ansicht je Bild (nur mit eingeschaltetem Shop): Schlüssel = Bild-ID bzw. Datei bei noch nicht gespeicherten Bildern
const shopEnabled = computed(() => !!usePage().props.inventoryShopEnabled)
const IMAGE_ROLE_OPTIONS = [
    // kurze Wörter: die Bildkachel ist schmal
    {id: 'front', name: 'View: front'},
    {id: 'back', name: 'View: back'},
    {id: 'side', name: 'View: side'},
    {id: 'detail', name: 'View: detail'},
]
const imageRoles = ref(Object.fromEntries((props.article?.images ?? []).map(image => ['old-' + image.id, image.role ?? null])))
const imageRoleKey = (image) => image._origin === 'old'
    ? 'old-' + image.id
    : 'new-' + image.file.name + '-' + image.file.lastModified

const maxImageSizeMb = computed(() => usePage().props.inventoryArticleImageMaxSizeMb ?? 10)
const imageUploadErrors = ref([])

const setNewArticleImages = (files) => {
    const {validFiles, errors} = validateArticleImageFiles(files, maxImageSizeMb.value, $t)
    articleForm.newImages = validFiles
    imageUploadErrors.value = errors
}

const handleImageInput = (event) => {
    setNewArticleImages(event.target.files)
    // Reset so selecting the same file again re-triggers the input event.
    event.target.value = ''
}

const handleImageDragLeave = (event) => {
    if (event.currentTarget.contains(event.relatedTarget)) return

    isDraggingImages.value = false
}

const handleImageDrop = (event) => {
    isDraggingImages.value = false
    setNewArticleImages(getDroppedArticleImageFiles(event))
}

const allImages = computed(() => [
    ...articleForm.oldImages.map(img => ({...img, _origin: 'old'})),
    ...articleForm.newImages.map(file => ({_origin: 'new', file}))
])

const removeImage = (image) => {
    if (image._origin === 'old') {
        articleForm.removed_image_ids.push(image.id)
        const i = articleForm.oldImages.findIndex(x => x.id === image.id)
        if (i > -1) articleForm.oldImages.splice(i, 1)
    } else if (image._origin === 'new') {
        const i = articleForm.newImages.findIndex(f => f.name === image.file.name && f.lastModified === image.file.lastModified)
        if (i > -1) articleForm.newImages.splice(i, 1)
    }
}

const createImageURL = (img) => !img ? '' : (img._origin === 'old' && img.image ? `/storage/${img.thumbnail || img.image}` : (img._origin === 'new' && img.file instanceof Blob ? URL.createObjectURL(img.file) : ''))

const updateSelectedSubCategory = (sc) => {
    selectedSubCategory.value = null;
    nextTick(() => {
        selectedSubCategory.value = sc
    })
}

watch(selectedCategory, (val, oldVal) => {
    let propsArr = getCurrentProps()
    const isLegacy = legacyFieldCheck(oldVal, selectedSubCategory.value)

    // Alte Kategorie-Properties explizit entfernen (basierend auf alter Kategorie)
    if (oldVal && Array.isArray(oldVal.properties)) {
        const oldCatPropIds = new Set(oldVal.properties.map(p => p.id))
        propsArr = propsArr.filter(p => !oldCatPropIds.has(p.id))
    }

    // Zusätzlich alle mit categoryProperty-Flag entfernen (Fallback)
    propsArr = propsArr.filter(p => !p.categoryProperty)

    if (!val || !Array.isArray(val.properties)) {
        articleForm.inventory_category_id = null;
        applyPropsToForm(propsArr, isLegacy);
        return
    }

    articleForm.inventory_category_id = val.id
    selectedSubCategory.value = null

    const incoming = val.properties.map(p => {
        const withSelects = {...p, ...(p.type === 'selection' && !p.select_values ? {select_values: findSelectValues(p.id)} : {})};
        const merged = buildProp(withSelects, propsArr.find(ep => ep.id === p.id));
        merged.categoryProperty = true;
        return merged
    })
    const ids = new Set(incoming.map(p => p.id))
    propsArr = [...propsArr.filter(p => !ids.has(p.id)), ...incoming]
    applyPropsToForm(propsArr, isLegacy)
    // Neu: nach Übernahme der Kategorie-Properties synchronisieren
    syncAcrossValuesToDetailedArticles()
})

watch(selectedSubCategory, (val, oldVal) => {
    let propsArr = getCurrentProps()
    const isLegacy = legacyFieldCheck(selectedCategory.value, oldVal)

    // Alte Subkategorie-Properties explizit entfernen (basierend auf alter Subkategorie). Was auch die
    // Kategorie führt (Altbestand mit doppelter Zuordnung), bleibt.
    if (oldVal && Array.isArray(oldVal.properties)) {
        const keptByCategory = new Set((selectedCategory.value?.properties ?? []).map(p => p.id))
        const oldSubCatPropIds = new Set(oldVal.properties.map(p => p.id))
        propsArr = propsArr.filter(p => !oldSubCatPropIds.has(p.id) || keptByCategory.has(p.id))
    }

    // Wenn keine Subkategorie mehr: NUR Kategorie-Properties behalten
    if (!val) {
        articleForm.inventory_sub_category_id = null
        if (selectedCategory.value && Array.isArray(selectedCategory.value.properties)) {
            const catIds = new Set(selectedCategory.value.properties.map(p => p.id))
            // Behalte nur: manuelle Properties (!categoryProperty) ODER echte Kategorie-Properties
            propsArr = propsArr.filter(p => !p.categoryProperty || catIds.has(p.id))
        } else {
            propsArr = propsArr.filter(p => !p.categoryProperty)
        }
        applyPropsToForm(propsArr, isLegacy);
        return
    }

    // Alte Subkategorie-Properties entfernen, aber Kategorie-Properties behalten (für Wechsel zu neuer Subkategorie)
    if (selectedCategory.value) {
        const catIds = new Set((selectedCategory.value.properties || []).map(p => p.id))
        propsArr = propsArr.filter(p => !p.categoryProperty || catIds.has(p.id))
    } else {
        propsArr = propsArr.filter(p => !p.categoryProperty)
    }

    if (!Array.isArray(val.properties)) return
    articleForm.inventory_sub_category_id = val.id
    const incoming = val.properties.map(p => {
        const withSelects = {...p, ...(p.type === 'selection' && !p.select_values ? {select_values: findSelectValues(p.id)} : {})};
        const merged = buildProp(withSelects, propsArr.find(ep => ep.id === p.id));
        merged.categoryProperty = true;
        return merged
    })
    const ids = new Set(incoming.map(p => p.id))
    propsArr = [...propsArr.filter(p => !ids.has(p.id)), ...incoming]
    applyPropsToForm(propsArr, isLegacy)
    // Neu: nach Übernahme der Subkategorie-Properties synchronisieren
    syncAcrossValuesToDetailedArticles()
})

watch(() => articleForm.is_detailed_quantity, (isDetailed) => {
    if (isDetailed) {
        if (storedDetailedArticleQuantities.value.length) {
            articleForm.detailed_article_quantities = storedDetailedArticleQuantities.value
        } else {
            const baseProps = (articleForm.properties || []).map(p => ({
                id: p.id,
                name: p.name,
                tooltip_text: p.tooltip_text,
                type: p.type,
                value: p.value ?? p.pivot?.value ?? '',
                is_required: !!p.is_required,
                categoryProperty: getIsDeletable(p.id),
                select_values: p.select_values,
                across_articles: !!p.across_articles,
                individual_value: !!p.individual_value,
            }))
            articleForm.detailed_article_quantities = [{
                name: articleForm.name || $t('New article'),
                description: articleForm.description,
                quantity: detailedAlwaysOne.value ? 1 : '',
                properties: baseProps,
                status: defaultStatus()
            }]
        }
        articleForm.properties = []
        ensureKeys(articleForm.detailed_article_quantities)
        if (articleForm.detailed_article_quantities.length) activeDetailedArticleForEditing.value = articleForm.detailed_article_quantities[0]
        // Neu: beim Umschalten auf detailliert initialisieren und synchronisieren
        const firstProps = articleForm.detailed_article_quantities?.[0]?.properties || []
        const init = {}
        for (const p of firstProps) if (p.across_articles) init[p.id] = p.value ?? ''
        acrossValues.value = init
        syncAcrossValuesToDetailedArticles()
        // NEU: Auswahl/Bulk-Edit beim Umschalten initialisieren
        clearSelection()
        cancelBulkEdit()
    } else {
        storedDetailedArticleQuantities.value = [...articleForm.detailed_article_quantities]
        articleForm.properties = articleForm.detailed_article_quantities[0]?.properties?.length
            ? articleForm.detailed_article_quantities[0].properties.map(p => ({
                id: p.id,
                name: p.name,
                tooltip_text: p.tooltip_text,
                type: p.type,
                value: p.value ?? p.pivot?.value ?? '',
                is_required: !!p.is_required,
                categoryProperty: getIsDeletable(p.id),
                select_values: p.select_values,
                across_articles: !!p.across_articles,
                individual_value: !!p.individual_value,
            }))
            : []
        articleForm.detailed_article_quantities = []
        activeDetailedArticleForEditing.value = null
        // NEU: Auswahl/Bulk-Edit beim Verlassen bereinigen
        clearSelection()
        cancelBulkEdit()
    }
})


onMounted(() => {
    if (props.article) {
        selectedCategory.value = categories?.find(c => c.id === props.article.inventory_category_id) ?? null
        selectedSubCategory.value = categories.find(c => c.id === props.article.inventory_category_id)?.subcategories.find(sc => sc.id === props.article.inventory_sub_category_id) ?? null

        const categoryProps = uniqueById([...(selectedCategory.value?.properties ?? []), ...(selectedSubCategory.value?.properties ?? [])])
            .map(p => ({
                id: p.id,
                name: p.name,
                tooltip_text: p.tooltip_text,
                type: p.type,
                value: p.value ?? p.pivot?.value ?? '',
                is_required: p.is_required,
                across_articles: p.across_articles ?? false,
                individual_value: p.individual_value ?? false,
                categoryProperty: getIsDeletable(p.id),
                select_values: p.select_values
            }))

        if (props.article.is_detailed_quantity) {
            if (!props.article.detailed_article_quantities?.length) {
                articleForm.detailed_article_quantities = [{
                    name: props.article.name,
                    description: props.article.description,
                    quantity: '',
                    properties: [...categoryProps],
                    status: defaultStatus()
                }]
            } else {
                articleForm.detailed_article_quantities = props.article.detailed_article_quantities.map(da => {
                    const daProps = da.properties || []
                    const daPropIds = new Set(daProps.map(p => p.id))

                    // Existing detailed article properties with their values
                    const existingDaProps = daProps.map(p => ({
                        id: p.id,
                        name: p.name,
                        tooltip_text: p.tooltip_text,
                        type: p.type,
                        value: p.value ?? p.pivot?.value ?? '',
                        is_required: p.is_required,
                        across_articles: p.across_articles ?? false,
                        individual_value: p.individual_value ?? false,
                        categoryProperty: getIsDeletable(p.id),
                        select_values: p.select_values
                    }))

                    // Add new category properties that are not yet in this detailed article
                    const newCatProps = categoryProps.filter(cp => !daPropIds.has(cp.id))

                    return {
                        id: da.id,
                        name: da.name,
                        description: da.description,
                        quantity: da.quantity,
                        inventory_number: da.inventory_number ?? null,
                        properties: uniqueById([...existingDaProps, ...newCatProps]),
                        status: da.status ? (statusList.find(s => s.id === da.status.id) ?? da.status) : defaultStatus(),
                    }
                })
            }
            articleForm.properties = []
        } else {
            // Merge article properties with category/subcategory properties
            const articleProps = props.article.properties || []
            const articlePropIds = new Set(articleProps.map(p => p.id))

            // Existing article properties with their values
            const existingProps = articleProps.map(p => ({
                id: p.id,
                name: p.name,
                tooltip_text: p.tooltip_text,
                type: p.type,
                value: p.value ?? p.pivot?.value ?? '',
                is_required: p.is_required,
                across_articles: p.across_articles ?? false,
                individual_value: p.individual_value ?? false,
                categoryProperty: getIsDeletable(p.id),
                select_values: p.select_values
            }))

            // Add new category properties that are not yet in the article
            const newCategoryProps = categoryProps.filter(cp => !articlePropIds.has(cp.id))

            articleForm.properties = uniqueById([...existingProps, ...newCategoryProps])
            articleForm.detailed_article_quantities = []
        }

        if (props.article.images) articleForm.oldImages = [...props.article.images]
    }

    if (articleForm.detailed_article_quantities.length) {
        activeDetailedArticleForEditing.value = articleForm.detailed_article_quantities[0]
        // Neu: Initialbefüllung und Sync beim Editieren bestehender Artikel
        const firstProps = articleForm.detailed_article_quantities?.[0]?.properties || []
        const init = {}
        for (const p of firstProps) if (p.across_articles) init[p.id] = p.value ?? ''
        acrossValues.value = init
        syncAcrossValuesToDetailedArticles()
        // NEU: Auswahl initial leeren
        clearSelection()
    }

    // Inline-Autosave: Original-Werte merken
    if (props.article) {
        originalValues.value = {
            name: props.article.name ?? '',
            description: props.article.description ?? '',
            quantity: props.article.quantity ?? 0,
            inventory_category_id: props.article.inventory_category_id ?? null,
            inventory_sub_category_id: props.article.inventory_sub_category_id ?? null,
        }
        // Original-Werte der Detailed Articles merken
        const dv = {}
        for (const da of (props.article.detailed_article_quantities || [])) {
            if (da.id) {
                dv[`${da.id}_name`] = da.name ?? ''
                dv[`${da.id}_description`] = da.description ?? ''
                dv[`${da.id}_quantity`] = da.quantity ?? 0
                dv[`${da.id}_inventory_article_status_id`] = da.status?.id ?? null
                // Property-Werte merken
                for (const p of (da.properties || [])) {
                    dv[`${da.id}_prop_${p.id}`] = p.pivot?.value ?? p.value ?? ''
                }
            }
        }
        originalDetailedValues.value = dv
    }
})

// NEU: Auswahl- und Bulk-Edit-States
const selectedDetailedKeys = ref(new Set())
const bulkEdit = ref({ open: false, status: null, quantity: '', propertyId: null, propertyValue: null })

// NEU: Helper für Keys/Selection
const itemKey = (it) => {
  if (!it) return null
  if (it.id != null) return it.id
  if (it._key == null) it._key = uid()
  return it._key
}
const isSelected = (it) => selectedDetailedKeys.value.has(itemKey(it))

const visibleKeys = computed(() => {
  ensureKeys(articleForm.detailed_article_quantities || [])
  return filteredDetailedArticles.value.map(itemKey).filter(k => k != null)
})

const selectionCount = computed(() => selectedDetailedKeys.value.size)
const hasSelection = computed(() => selectionCount.value > 0)
const allVisibleSelected = computed(() =>
  visibleKeys.value.length > 0 &&
  visibleKeys.value.every(k => selectedDetailedKeys.value.has(k))
)

// NEU: Ausgewählte Detailed-Artikel
const selectedDetailedItems = computed(() => {
  const keys = selectedDetailedKeys.value
  if (!keys.size) return []
  const arr = articleForm.detailed_article_quantities || []
  ensureKeys(arr)
  return arr.filter(da => keys.has(itemKey(da)))
})

// NEU: Schnittmenge editierbarer Properties (nicht across_articles) über die Selektion
const bulkEditableProperties = computed(() => {
  const sel = selectedDetailedItems.value
  if (!sel.length) return []
  const count = sel.length
  const map = new Map()
  for (const da of sel) {
    for (const p of (da.properties || [])) {
      if (p.across_articles) continue
      const entry = map.get(p.id)
      if (!entry) {
        map.set(p.id, { id: p.id, name: p.name, type: p.type, select_values: p.select_values ?? [], seen: 1 })
      } else {
        entry.seen++
      }
    }
  }
  return Array.from(map.values()).filter(e => e.seen === count).map(({seen, ...rest}) => rest)
})

// NEU: aktuell gewählte Bulk-Property
const selectedBulkProp = computed(() =>
  bulkEditableProperties.value.find(p => p.id === bulkEdit.value.propertyId) || null
)

const lastClickedIndex = ref(null)

const toggleSelection = (it, checked = null, event = null) => {
  const k = itemKey(it)
  if (k == null) return

  const list = filteredDetailedArticles.value
  const currentIndex = list.indexOf(it)

  // Shift-Click: Bereich zwischen letztem Klick und aktuellem auswählen/abwählen
  if (event?.shiftKey && lastClickedIndex.value != null && currentIndex !== -1 && currentIndex !== lastClickedIndex.value) {
    const from = Math.min(lastClickedIndex.value, currentIndex)
    const to = Math.max(lastClickedIndex.value, currentIndex)
    const selecting = !selectedDetailedKeys.value.has(k)
    const next = new Set(selectedDetailedKeys.value)
    for (let i = from; i <= to; i++) {
      const rangeKey = itemKey(list[i])
      if (rangeKey != null) { selecting ? next.add(rangeKey) : next.delete(rangeKey) }
    }
    selectedDetailedKeys.value = next
    lastClickedIndex.value = currentIndex
    return
  }

  const next = new Set(selectedDetailedKeys.value)
  const shouldSelect = checked == null ? !next.has(k) : !!checked
  if (shouldSelect) next.add(k); else next.delete(k)
  selectedDetailedKeys.value = next
  lastClickedIndex.value = currentIndex !== -1 ? currentIndex : null
}

const toggleSelectAllVisible = (checked) => {
  const next = new Set(selectedDetailedKeys.value)
  for (const k of visibleKeys.value) checked ? next.add(k) : next.delete(k)
  selectedDetailedKeys.value = next
}

const clearSelection = () => { selectedDetailedKeys.value = new Set() }

// NEU: Bulk-Edit-Steuerung
const openBulkEdit = () => { bulkEdit.value.open = true }
const cancelBulkEdit = () => { bulkEdit.value = { open: false, status: null, quantity: '', propertyId: null, propertyValue: null } }

// NEU: Selektion ändert sich -> ungültige Property-Auswahl zurücksetzen
watch(selectedDetailedKeys, () => {
  if (!bulkEditableProperties.value.find(p => p.id === bulkEdit.value.propertyId)) {
    bulkEdit.value.propertyId = null
    bulkEdit.value.propertyValue = null
  }
})

// NEU: applyBulkEdit um Property-Update erweitern
const applyBulkEdit = () => {
  const arr = articleForm.detailed_article_quantities || []
  const qRaw = bulkEdit.value.quantity
  const hasQ = qRaw !== '' && qRaw != null && !isNaN(parseInt(qRaw, 10))
  const qVal = hasQ ? parseInt(qRaw, 10) : null
  const statusVal = bulkEdit.value.status
  const propId = bulkEdit.value.propertyId
  const propValRaw = bulkEdit.value.propertyValue
  const propMeta = selectedBulkProp.value

  for (const da of arr) {
    const k = itemKey(da)
    if (!selectedDetailedKeys.value.has(k)) continue

    if (statusVal) da.status = statusVal
    if (hasQ) da.quantity = qVal

    if (propId && propMeta) {
      const p = (da.properties || []).find(pp => pp.id === propId && !pp.across_articles)
      if (p) {
        if (propMeta.type === 'checkbox') {
          p.value = Boolean(propValRaw)
        } else if (propMeta.type === 'room' || propMeta.type === 'manufacturer') {
          p.value = propValRaw === '' || propValRaw == null ? '' : Number(propValRaw)
        } else {
          p.value = propValRaw
        }
      }
    }
  }

  cancelBulkEdit()
}

const bulkDeleteSelected = () => {
  const keys = selectedDetailedKeys.value
  if (!keys.size) return
  const arr = articleForm.detailed_article_quantities
  for (let i = arr.length - 1; i >= 0; i--) {
    const k = itemKey(arr[i])
    if (keys.has(k)) arr.splice(i, 1)
  }
  clearSelection()
    confirmMultiEditDeleteModalOpen.value = false
  activeDetailedArticleForEditing.value = arr.length ? arr[0] : null
}


const page = usePage()
const { can, hasAdminRole } = usePermission(page.props)

/* ---------- Herkunft der Felder: Kategorie, Unterkategorie, Altfelder ---------- */

const byGlobalPropertyOrder = (a, b) => {
    const order = (property) => properties?.findIndex?.((entry) => entry.id === property.id) ?? -1
    return order(a) - order(b)
}

/** Felder des einfachen Artikels je Herkunft, in der Reihenfolge der Zuordnung */
const propertyGroups = computed(() => groupPropertiesByOrigin(
    articleForm.properties,
    selectedCategory.value,
    selectedSubCategory.value,
    byGlobalPropertyOrder
))

const originIcon = (key) => ({category: 'IconCategory', sub: 'IconCategory2', legacy: 'IconHistory'})[key] ?? 'IconTag'

const originLabel = (group) => {
    if (group.key === 'category') {
        return $t('From category “{name}”', {name: group.name})
    }
    if (group.key === 'sub') {
        return $t('From sub-category “{name}”', {name: group.name})
    }
    return $t('No longer part of the category')
}

/** Herkunft je Eigenschaft für die Einzelstück-Ansicht; nur nötig, wenn es mehr als eine Herkunft gibt */
const detailedOriginHints = computed(() => {
    if (!articleForm.is_detailed_quantity) {
        return {}
    }
    // Alle Einzelstücke: ein Altfeld kann auch nur an einem späteren Stück hängen
    const groups = groupPropertiesByOrigin(
        (articleForm.detailed_article_quantities ?? []).flatMap((piece) => piece.properties ?? []),
        selectedCategory.value,
        selectedSubCategory.value
    )
    if (groups.length < 2) {
        return {}
    }
    const hints = {}
    for (const group of groups) {
        for (const property of group.items) {
            hints[property.id] = group.key === 'legacy' ? $t('No longer part of the category') : group.name
        }
    }
    return hints
})

const canEditCategorySchema = computed(() => hasAdminRole() || can('inventory.settings'))
const categorySettingsUrl = computed(() => selectedCategory.value ? route('inventory-management.settings.category', {
    category: selectedCategory.value.id,
    ...(selectedSubCategory.value?.id ? {sub: selectedSubCategory.value.id} : {}),
}) : '#')

// Altfelder mit hochgeladener Datei bleiben: sonst läge die Datei ohne Bezug im Speicher
const canRemoveLegacyProperty = (property) => !(property.type === 'file' && property.value)

const removeLegacyProperty = (property) => {
    articleForm.properties = articleForm.properties.filter((entry) => entry.id !== property.id)
}

/** Altfeld an einem Einzelstück? (weder Kategorie noch Unterkategorie führen es) */
const isLegacyPieceProperty = (property) => originOf(property.id, selectedCategory.value, selectedSubCategory.value) === 'legacy'
    && getIsDeletable(property.id)

const removeLegacyPropertyFromPiece = (piece, property) => {
    if (piece) {
        piece.properties = piece.properties.filter((entry) => entry.id !== property.id)
    }
}

/**
 * Pflichtfelder: überall Pflicht (Eigenschaft) oder nur in dieser Kategorie/Unterkategorie (Zuordnung).
 * Läuft nach den Watchern, die die Felder beim Wechsel der Kategorie neu aufbauen.
 */
const applySchemaRequirements = () => {
    const schema = schemaOf(selectedCategory.value, selectedSubCategory.value)
    const apply = (list) => {
        for (const property of list ?? []) {
            const catalogEntry = properties?.find?.((entry) => entry.id === property.id)
            const everywhere = catalogEntry ? catalogEntry.is_required : property.is_required
            property.is_required = isRequiredField(property.id, everywhere, schema)
        }
    }
    apply(articleForm.properties)
    for (const detailedArticle of articleForm.detailed_article_quantities ?? []) {
        apply(detailedArticle.properties)
    }
}

watch(
    [
        selectedCategory,
        selectedSubCategory,
        () => articleForm.is_detailed_quantity,
        () => articleForm.properties.length,
        () => articleForm.detailed_article_quantities.length,
    ],
    applySchemaRequirements,
    {flush: 'post'}
)
onMounted(() => nextTick(applySchemaRequirements))
const currentUser = computed(() => page.props.auth?.user || null)
const currentUserDepartmentIds = computed(() =>
    (page.props.auth?.user?.department_ids || [])
)

// 🔹 Tag-Auswahl-States
const tagSearch = ref('')

const selectedTagIds = computed({
    get: () => articleForm.tag_ids || [],
    set: (val) => { articleForm.tag_ids = val || [] }
})

const allTags = computed(() => tags || [])

const selectedTags = computed(() =>
    allTags.value.filter(t => selectedTagIds.value.includes(t.id))
)

const availableTags = computed(() => {
    const q = tagSearch.value.toLowerCase()
    return allTags.value.filter(tag => {
        if (selectedTagIds.value.includes(tag.id)) return false
        if (!q) return true
        return (tag.name || '').toLowerCase().includes(q)
    })
})

// 🔹 Tags nach Gruppen für Auswahl gruppieren
const tagGroupsForSelection = computed(() => {
    const map = new Map()

    ;(tagGroups || []).forEach(g => {
        map.set(g.id, {
            key: `g-${g.id}`,
            label: g.name,
            tags: []
        })
    })

    const ungrouped = {
        key: 'ungrouped',
        label: $t('Ungrouped tags'),
        tags: []
    }

    availableTags.value.forEach(tag => {
        const gid = tag.inventory_tag_group_id
        if (gid && map.has(gid)) {
            map.get(gid).tags.push(tag)
        } else {
            ungrouped.tags.push(tag)
        }
    })

    const result = Array.from(map.values()).filter(g => g.tags.length)
    if (ungrouped.tags.length) result.push(ungrouped)

    return result
})

// 🔹 Berechtigungsprüfung je Tag
const userCanUseTag = (tag) => {
    if (!tag?.has_restricted_permissions) return true

    // Admins dürfen immer alle Tags verwenden
    if (hasAdminRole()) return true

    const user = currentUser.value
    if (!user) return false

    // explizit freigegebene User
    if ((tag.allowed_users || []).some(u => u.id === user.id)) {
        return true
    }

    // Departments (Teams)
    const deptIds = currentUserDepartmentIds.value
    if (!deptIds.length) return false

    return (tag.allowed_departments || []).some(d => deptIds.includes(d.id))
}

// 🔹 Tags, für die der User KEINE Berechtigung hat
const forbiddenTags = computed(() =>
    selectedTags.value.filter(t => !userCanUseTag(t))
)

// 🔹 darf gespeichert werden?
const canSaveWithTags = computed(() => forbiddenTags.value.length === 0)

const isButtonDisabled = computed(() => {
    return !checkIfEveryPropertyWhereAreRequiredIsFilled.value || !selectedCategory.value ||
        (articleForm.is_detailed_quantity && (calculateTotalQuantity.value !== articleForm.quantity)) ||
        (!articleForm.is_detailed_quantity && (calculateStatusQuantityInArticle.value !== articleForm.quantity)) || !canSaveWithTags.value
})

const validationErrors = computed(() => {
    const errors = []
    if (articleForm.is_detailed_quantity && calculateTotalQuantity.value !== articleForm.quantity) {
        errors.push($t('The specified total quantity does not match the specified individual quantities'))
    }
    if (!checkIfEveryPropertyWhereAreRequiredIsFilled.value) {
        errors.push($t('A required field is missing'))
    }
    return errors
})

const onDisabledButtonClick = () => {
    if (isButtonDisabled.value) {
        showValidationHints.value = true
    }
}

watch(isButtonDisabled, (disabled) => {
    if (!disabled) showValidationHints.value = false
})

// 🔹 kann Tag angeklickt werden?
const canSelectTag = (tag) => userCanUseTag(tag)

// 🔹 Tag toggeln
const toggleTag = (tag) => {
    const ids = new Set(selectedTagIds.value)
    if (ids.has(tag.id)) {
        ids.delete(tag.id)
    } else {
        ids.add(tag.id)
    }
    selectedTagIds.value = Array.from(ids)
}

// === Inline-Autosave Logik (nur Edit-Modus) ===
const articleRequiredFields = ['name', 'quantity']

// Der Server gleicht eine Inline-Mengenänderung im Standard-Status aus – nur diesen im Formular
// nachziehen, sonst überschreibt „Speichern“ (complete_form) ihn wieder mit dem alten Wert. Andere
// Statusmengen bleiben, wie sie im Formular stehen (dort ggf. noch ungespeicherte Eingaben).
const applyServerStatusValues = (statusValues) => {
    if (!Array.isArray(statusValues)) return
    for (const serverStatusValue of statusValues.filter(s => s.default)) {
        const statusValue = articleForm.statusValues.find(s => s.id === serverStatusValue.id)
        if (statusValue) {
            statusValue.value = serverStatusValue.value
        }
    }
}

const onFieldSave = async (field, value) => {
    if (!isEditMode.value) return
    if (value === originalValues.value[field]) return
    fieldErrorMessages.value[field] = null
    if (articleRequiredFields.includes(field) && (value === null || value === '')) {
        fieldStatus.value[field] = 'error'
        return
    }
    try {
        const response = await axios.patch(route('inventory-management.articles.update-field', props.article.id), { field, value })
        if (field === 'quantity') {
            applyServerStatusValues(response?.data?.status_values)
        }
        fieldStatus.value[field] = 'success'
        hasInlineSaved.value = true
        originalValues.value[field] = value
        setTimeout(() => { fieldStatus.value[field] = null }, 3000)
    } catch (error) {
        fieldErrorMessages.value[field] = error?.response?.data?.error ?? null
        fieldStatus.value[field] = 'error'
    }
}

const onCategorySave = async (field, value) => {
    if (!isEditMode.value) return
    if (value === originalValues.value[field]) return
    if (field === 'inventory_category_id' && (value === null || value === '')) {
        fieldStatus.value[field] = 'error'
        return
    }
    try {
        await axios.patch(route('inventory-management.articles.update-field', props.article.id), { field, value })
        fieldStatus.value[field] = 'success'
        hasInlineSaved.value = true
        originalValues.value[field] = value
        setTimeout(() => { fieldStatus.value[field] = null }, 3000)
    } catch {
        fieldStatus.value[field] = 'error'
    }
}

const detailedRequiredFields = ['name']

const onDetailedFieldSave = async (detailedArticle, field, value) => {
    if (!isEditMode.value || !detailedArticle?.id) return
    const key = `${detailedArticle.id}_${field}`
    if (value === originalDetailedValues.value[key]) return
    if (detailedRequiredFields.includes(field) && (value === null || value === '')) {
        detailedFieldStatus.value[key] = 'error'
        return
    }
    try {
        await axios.patch(route('inventory-management.articles.detailed.update-field', detailedArticle.id), { field, value })
        detailedFieldStatus.value[key] = 'success'
        hasInlineSaved.value = true
        originalDetailedValues.value[key] = value
        setTimeout(() => { detailedFieldStatus.value[key] = null }, 3000)
    } catch {
        detailedFieldStatus.value[key] = 'error'
    }
}

const onDetailedStatusSave = async (detailedArticle, statusObj) => {
    if (!isEditMode.value || !detailedArticle?.id || !statusObj?.id) return
    const key = `${detailedArticle.id}_inventory_article_status_id`
    if (statusObj.id === originalDetailedValues.value[key]) return
    try {
        await axios.patch(route('inventory-management.articles.detailed.update-field', detailedArticle.id), {
            field: 'inventory_article_status_id',
            value: statusObj.id
        })
        detailedFieldStatus.value[key] = 'success'
        hasInlineSaved.value = true
        originalDetailedValues.value[key] = statusObj.id
        setTimeout(() => { detailedFieldStatus.value[key] = null }, 3000)
    } catch {
        detailedFieldStatus.value[key] = 'error'
    }
}

const onDetailedPropertySave = async (detailedArticle, propertyId, value) => {
    if (!isEditMode.value || !detailedArticle?.id) return
    const key = `${detailedArticle.id}_prop_${propertyId}`
    if (value === originalDetailedValues.value[key]) return
    const prop = detailedArticle.properties?.find(p => p.id === propertyId)
    if (prop?.is_required && (value === null || value === '')) {
        detailedFieldStatus.value[key] = 'error'
        return
    }
    try {
        await axios.patch(route('inventory-management.articles.detailed.update-property', detailedArticle.id), {
            property_id: propertyId,
            value: value ?? ''
        })
        detailedFieldStatus.value[key] = 'success'
        hasInlineSaved.value = true
        originalDetailedValues.value[key] = value
        setTimeout(() => { detailedFieldStatus.value[key] = null }, 3000)
    } catch {
        detailedFieldStatus.value[key] = 'error'
    }
}

// === Mehrfach-Einzelinventar-Erstellung ===
const showBulkCreatePanel = ref(false)
const bulkCreateData = ref({
    count: 1,
    status: null,
    properties: [],
})

// Properties die im Bulk-Create-Panel bearbeitet werden können (nicht across_articles)
const bulkCreateProperties = computed(() => {
    return templatePropsForNewPiece().filter(p => !p.across_articles)
})

const initBulkCreate = () => {
    bulkCreateData.value = {
        count: 1,
        status: defaultStatus(),
        properties: bulkCreateProperties.value.map(p => ({
            id: p.id,
            name: p.name,
            tooltip_text: p.tooltip_text,
            type: p.type,
            value: '',
            is_required: p.is_required,
            select_values: p.select_values,
        })),
    }
    showBulkCreatePanel.value = true
}

const executeBulkCreate = () => {
    const count = Math.min(Math.max(parseInt(bulkCreateData.value.count, 10) || 1, 1), 100)
    const baseProps = templatePropsForNewPiece().map(p => ({
        id: p.id, name: p.name, tooltip_text: p.tooltip_text, type: p.type, value: '', is_required: p.is_required,
        categoryProperty: getIsDeletable(p.id), select_values: p.select_values,
        across_articles: p.across_articles ?? false, individual_value: p.individual_value ?? false,
    })) ?? []

    // Vorausgefüllte Werte aus dem Bulk-Panel übernehmen
    const prefillMap = new Map()
    for (const bp of (bulkCreateData.value.properties || [])) {
        if (bp.value !== '' && bp.value != null) {
            prefillMap.set(bp.id, bp.value)
        }
    }

    const currentLength = articleForm.detailed_article_quantities.length
    for (let i = 0; i < count; i++) {
        const newItem = {
            _key: uid(),
            name: $t('New article') + ' ' + (currentLength + i + 1),
            description: '',
            quantity: 1,
            properties: baseProps.map(p => {
                const copy = {...p}
                if (!copy.across_articles && prefillMap.has(copy.id)) {
                    copy.value = prefillMap.get(copy.id)
                }
                return copy
            }),
            status: bulkCreateData.value.status || defaultStatus(),
            inventory_number: generateProvisionalInventoryNumber(),
        }
        articleForm.detailed_article_quantities.push(newItem)
    }
    syncAcrossValuesToDetailedArticles()
    showBulkCreatePanel.value = false
}
</script>


<style scoped>

</style>
