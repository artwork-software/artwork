<template>
    <ArtworkBaseModal
        @close="$emit('close')"
        modal-size="max-w-7xl"
        full-modal
        :title="artistResidency.id ? $t('Edit artist residency') : $t('Add artist residency')"
        :description="artistResidency.id ? $t('Edit the artist residency for this project.') : $t('Add a new artist residency for this project.')"
    >
        <form @submit.prevent="createOrUpdateArtistResidency" v-if="props.accommodations.length > 0">
            <div class="px-6 pb-2">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- FORM -->
                    <div class="md:col-span-2 space-y-6 ">
                        <!-- Artist -->
                        <section class="rounded-xl border border-border-subtle bg-white shadow-sm">
                            <header class="flex items-center justify-between px-4 pt-4">
                                <h3 class="text-sm font-semibold text-text pl-3 border-l-4 border-accent-700">
                                    {{ $t('Artist') }}
                                </h3>
                                <div class="flex items-center gap-x-3">
                                    <div class="text-xs text-accent-600 cursor-pointer hover:underline" @click="selectArtist = !selectArtist">
                                        {{ selectArtist ? $t('Close artist selection') : $t('Assign existing artist') }}
                                    </div>
                                    <span class="inline-flex items-center rounded-full border border-text-inverse/30 bg-text-inverse/10 px-2 py-0.5 text-[11px] font-medium text-accent-700">
                                      {{ project?.name }}
                                    </span>
                                </div>
                            </header>
                            <div class="p-4">
                                <!-- Wenn ein Künstler ausgewählt ist (z. B. aus vorherigem Residency), zeige nur diesen -->
                                <div v-if="selectedArtist && !selectArtist">
                                    <div class="flex items-center justify-between rounded-xl border border-border-subtle bg-surface-sunken p-4">
                                        <!-- Avatar + Name -->
                                        <div class="flex items-center gap-4">
                                            <div class="flex h-10 w-10 items-center justify-center rounded-full bg-accent-700 text-white font-semibold text-sm">
                                                {{ selectedArtist.name?.slice(0, 2).toUpperCase() }}
                                            </div>
                                            <div class="flex flex-col">
                                                <span class="text-sm font-medium text-text">{{ selectedArtist.name }}</span>
                                                <span v-if="selectedArtist.display_only && selectedArtist.contact_type_name" class="text-xs text-text-subtle">
                                                    {{ selectedArtist.contact_type_name }}
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Entfernen Button -->
                                        <button
                                            type="button"
                                            @click="selectedArtist = null; selectArtist = true"
                                            class="text-xs font-medium text-danger hover:underline"
                                        >
                                            {{ $t('Remove artist') }}
                                        </button>
                                    </div>

                                    <!-- CRM-Felder bei CRM-Artist -->
                                    <!-- Kontakt aus einem anderen Adressbuch: Daten nur anzeigen, gepflegt werden sie dort -->
                                    <p v-if="selectedArtist.display_only" class="mt-3 text-xs text-text-subtle" role="note">
                                        {{ $t('This person comes from the address book "{type}". The contact details are shown here and maintained there.', { type: selectedArtist.contact_type_name ?? '' }) }}
                                    </p>
                                    <div v-if="selectedArtist.is_crm" class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                                        <template v-for="prop in selectedContactProperties" :key="prop.id">
                                            <CrmPropertyValueInput
                                                :property="prop"
                                                :value="crmPropertyValues[prop.id] ?? ''"
                                                :required="prop.is_required && !selectedArtist.display_only"
                                                :disabled="!canManageCrm || selectedArtist.display_only === true"
                                                uniform-label
                                                @update:value="crmPropertyValues[prop.id] = $event"
                                            />
                                        </template>
                                    </div>
                                </div>

                                <!-- Wenn kein Artist gewählt ist und selectArtist = false, zeige dynamische CRM-Felder -->
                                <div v-else-if="!selectArtist" class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                                    <template v-for="prop in orderedArtistProperties" :key="prop.id">
                                        <CrmPropertyValueInput
                                            :property="prop"
                                            :value="crmPropertyValues[prop.id] ?? ''"
                                            :required="prop.is_required"
                                            uniform-label
                                            @update:value="crmPropertyValues[prop.id] = $event"
                                        />
                                    </template>
                                    <!-- Checkbox: nur beim Erstellen sichtbar -->
                                    <div v-if="!artistResidency.id" class="md:col-span-2 flex items-center gap-2 mt-2">
                                        <input
                                            type="checkbox"
                                            id="do_not_save_artist"
                                            v-model="artistResidency.do_not_save_artist"
                                            class="rounded border-border text-accent-700 focus:ring-accent-700"
                                        />
                                        <label for="do_not_save_artist" class="text-sm text-text-muted">
                                            {{ $t('Do not save artist in database') }}
                                        </label>
                                    </div>
                                    <!-- Info-Text: beim Bearbeiten, wenn do_not_save_artist aktiv -->
                                    <div v-if="artistResidency.id && artistResidency.do_not_save_artist" class="md:col-span-2 flex items-center gap-2 mt-2 rounded-lg bg-accent-50 border border-accent-200 px-3 py-2">
                                        <component :is="IconInfoCircle" class="h-4 w-4 text-accent-600 shrink-0" />
                                        <span class="text-sm text-accent-700">
                                            {{ $t('Artist was not automatically saved in the database') }}
                                        </span>
                                    </div>
                                </div>

                                <div v-else>
                                    <!-- Suchfeld -->
                                    <BaseInput
                                        v-model="artistSearch"
                                        id="search_artist"
                                        :label="$t('Search artist')"
                                        :placeholder="$t('Search by name')"
                                        no-margin-top
                                    />

                                    <!-- Künstler-Auswahl als Card-Grid -->
                                    <div class="mt-4 max-h-[360px] overflow-y-auto rounded-xl border border-border-subtle bg-surface-sunken p-3">
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                            <div
                                                v-for="artist in filteredArtists"
                                                :key="artist.id"
                                                @click="selectedArtist = artist; selectArtist = false"
                                                class="group relative flex cursor-pointer items-center gap-4 rounded-xl border border-border p-4 transition-all duration-150 ease-in-out"
                                                :class="{ 'border-accent-700 bg-accent-700/10 ring-2 ring-accent-700/50':
                                                        selectedArtist?.id === artist.id,
                                                    'hover:border-accent-700/40 hover:bg-accent-700/5':
                                                        selectedArtist?.id !== artist.id
                                                }"
                                            >
                                                <!-- Avatar -->
                                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent-700 text-white font-bold text-sm">
                                                    {{ artist.name.slice(0, 2).toUpperCase() }}
                                                </div>

                                                <!-- Name -->
                                                <div class="flex flex-col overflow-hidden">
                                                    <span class="truncate font-medium text-sm text-text">{{ artist.name }}</span>
                                                    <span v-if="artist.display_only" class="truncate text-xs text-text-subtle">{{ artist.contact_type_name }}</span>
                                                </div>

                                                <!-- Check -->
                                                <div v-if="selectedArtist?.id === artist.id" class="absolute right-3 top-3 text-accent-700">
                                                    <component :is="IconCheck" class="h-5 w-5" />
                                                </div>
                                            </div>
                                        </div>

                                        <div v-if="filteredArtists.length === 0" class="text-center text-sm text-text-subtle py-4">
                                            {{ $t('No matching artist found.') }}
                                        </div>
                                    </div>
                                </div>



                            </div>
                        </section>
                        <!-- Accommodation & Room -->
                        <section class="rounded-xl border border-border-subtle bg-white shadow-sm">
                            <header class="px-4 pt-4">
                                <h3 class="text-sm font-semibold text-text pl-3 border-l-4 border-text-inverse">
                                    {{ $t('Accommodation & room') }}
                                </h3>
                            </header>
                            <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <ArtworkBaseListbox
                                        v-model="selectedAccommodation"
                                        :items="props.accommodations"
                                        by="id"
                                        label="Accommodation"
                                    />
                                    <div v-if="showValidationErrors && validationErrors.accommodation" class="mt-1 text-sm text-danger">
                                        {{ $t(validationErrors.accommodation) }}
                                    </div>
                                    <!-- Neuer Tab: der Dialog behält seine Eingaben -->
                                    <a
                                        v-if="props.canViewAccommodations && selectedAccommodation?.id"
                                        :href="route('accommodation.show', selectedAccommodation.id)"
                                        target="_blank"
                                        rel="noopener"
                                        class="mt-1 inline-block text-xs font-medium text-accent-700 underline hover:text-accent-700/80"
                                    >
                                        {{ $t('Edit daily allowance and breakfast deduction of this accommodation') }}
                                    </a>
                                </div>

                                <div>
                                    <ArtworkBaseListbox
                                        v-model="selectedRoomType"
                                        v-if="selectedAccommodation"
                                        :items="selectedAccommodation.room_types"
                                        by="id"
                                        use-translations
                                        label="Room Type"
                                    />
                                    <div v-if="showValidationErrors && validationErrors.roomType" class="mt-1 text-sm text-danger">
                                        {{ $t(validationErrors.roomType) }}
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Travel & costs -->
                        <section class="rounded-xl border border-border-subtle bg-white shadow-sm">
                            <div class="flex items-center justify-between px-4 pt-4">
                                <header class="">
                                    <h3 class="text-sm font-semibold text-text pl-3 border-l-4 border-accent-700">
                                        {{ $t('Travel & costs') }}
                                    </h3>
                                </header>
                                <div>
                                    <VueDatePicker
                                        v-model="dateValuePicker"
                                        model-auto
                                        range
                                        multi-calendars
                                        :preset-dates="customShortcuts"
                                        :enable-time-picker="false"
                                        :teleport="true"
                                        auto-position="bottom"
                                        :format="format"
                                        :preview-format="'dd.MM.yyyy'"
                                        :cancelText="$t('Cancel')" :selectText="$t('Apply')"
                                        :locale="usePage().props.auth.user.language"
                                    >
                                        <template #trigger>
                                            <ToolTipComponent
                                                direction="right"
                                                :tooltip-text="$t('Period picker')"
                                                :icon="IconCalendar"
                                                icon-size="h-5 w-5"
                                                classesButton="ui-button"
                                            />
                                        </template>
                                        <template #preset-date-range-button="{ label, value }">
                                      <span
                                          role="button"
                                          :tabindex="0"
                                          @click="() => handleShortcut(value)"
                                          @keyup.enter.prevent="() => handleShortcut(value)"
                                          @keyup.space.prevent="() => handleShortcut(value)"
                                      >
                                        {{ label }}
                                      </span>
                                        </template>
                                    </VueDatePicker>
                                </div>
                            </div>
                            <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-4">
                                <!-- Arrival -->
                                <div class="flex items-end gap-4">
                                    <BaseInput type="date" v-model="artistResidency.arrival_date" :label="$t('Arrival date')" id="arrival_date" class="w-full" />
                                    <BaseInput type="time" v-model="artistResidency.arrival_time" :label="$t('Arrival time')" id="arrival_time" class="w-full" />
                                </div>

                                <!-- Departure -->
                                <div class="flex items-end gap-4">
                                    <BaseInput type="date" v-model="artistResidency.departure_date" :label="$t('Date departure')" id="departure_date" class="w-full" />
                                    <BaseInput type="time" v-model="artistResidency.departure_time" :label="$t('Departure time')" id="departure_time" class="w-full" />
                                </div>

                                <!-- Vertragspartner*in: bestimmt Tabelle und Seite im Per-Diem-Export -->
                                <div v-if="contractPartners.length > 0" class="col-span-full">
                                    <ArtworkBaseListbox
                                        :model-value="selectedContractPartner"
                                        :items="contractPartnerOptions"
                                        by="id"
                                        option-label="display_name"
                                        :label="$t('Contract partner')"
                                        :enable-search="false"
                                        @update:model-value="artistResidency.contract_partner_crm_contact_id = $event?.id ?? null"
                                    />
                                </div>

                                <!-- Costs -->
                                <BaseInput
                                    type="number"
                                    v-model="artistResidency.cost_per_night"
                                    :label="$t('Cost per night')"
                                    id="cost_per_night"
                                    :step="0.01"
                                    :max="50000"
                                />
                                <div></div>

                                <BaseInput
                                    type="number"
                                    v-model="artistResidency.daily_allowance"
                                    :label="$t('Daily allowance')"
                                    id="daily_allowance"
                                    :step="0.01"
                                    :max="50000"
                                />
                                <BaseInput
                                    type="number"
                                    v-model="artistResidency.additional_daily_allowance"
                                    :label="$t('Additional daily allowance')"
                                    id="additional_daily_allowance"
                                    :step="0.5"
                                    :min="0"
                                    :max="50000"
                                />

                                <BaseInput
                                    type="number"
                                    v-model.number="artistResidency.breakfast_count"
                                    :label="$t('Number of breakfasts')"
                                    id="breakfast_count"
                                    :step="1"
                                    :min="0"
                                    :max="50000"
                                />
                                <BaseInput
                                    type="number"
                                    v-model.number="artistResidency.breakfast_deduction_per_day"
                                    :label="$t('Deduction per breakfast')"
                                    id="breakfast_deduction_per_day"
                                    :step="0.01"
                                    :min="0"
                                    :max="50000"
                                />
                            </div>

                            <!-- KPIs (mobile only) -->
                            <div class="p-4 md:hidden">
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <div class="rounded-xl border border-border-subtle bg-surface-sunken p-3">
                                        <div class="flex items-center">
                                            <h4 class="text-sm/5 font-bold text-text-subtle">{{ $t('No. of overnight stays') }}</h4>
                                            <ToolTipComponent
                                                :icon="IconInfoCircle"
                                                icon-size="h-4 w-4 ml-2"
                                                :tooltip-text="$t('The number of nights is calculated from the arrival and departure dates.')"
                                                direction="bottom"
                                            />
                                        </div>
                                        <div class="mt-2 text-sm/5 font-semibold text-text tabular-nums">{{ calculateTotalNights() }}</div>
                                    </div>

                                    <div class="rounded-xl border border-border-subtle bg-surface-sunken p-3">
                                        <h4 class="text-sm/5 font-bold text-text-subtle">{{ $t('Costs for overnight stays') }}</h4>
                                        <div class="mt-2 text-sm/5 font-semibold text-text tabular-nums">
                                            <span class="underline decoration-double underline-offset-2">{{ calculateTotalCost }} {{ $currencySymbol() }}</span>
                                        </div>
                                    </div>

                                    <div class="rounded-xl border border-border-subtle bg-surface-sunken p-3">
                                        <div class="flex items-center">
                                            <h4 class="text-sm/5 font-bold text-text-subtle">{{ $t('Daily allowance entitlement') }}</h4>
                                            <ToolTipComponent
                                                :icon="IconInfoCircle"
                                                icon-size="h-4 w-4 ml-2"
                                                :tooltip-text="$t('Daily allowance entitlement is calculated from the number of overnight stays and the daily allowance.')"
                                                direction="bottom"
                                            />
                                        </div>
                                        <div class="mt-2 text-sm/5 font-semibold text-text tabular-nums">
                                            {{ calculateTotalNights() + (Number(artistResidency.additional_daily_allowance) || 0) }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Description -->
                        <section class="rounded-xl border border-border-subtle bg-white shadow-sm">
                            <div class="p-4">
                                <BaseTextarea v-model="artistResidency.description" :label="$t('Description')" id="description" />
                            </div>
                        </section>
                    </div>

                    <!-- SUMMARY -->
                    <aside class="md:col-span-1">
                        <div class="md:sticky md:top-4 rounded-xl border border-border-subtle bg-white shadow-sm p-4">
                            <h4 class="text-sm font-semibold text-text pl-3 border-l-4 border-text-inverse">
                                {{ $t('Summary') }}
                            </h4>

                            <!-- Übernachtungen -->
                            <div class="mt-3">
                                <h5 class="text-xs font-semibold text-text-subtle uppercase tracking-wide mb-2">{{ $t('Overnight stays') }}</h5>
                                <dl class="space-y-2">
                                    <div class="flex items-center justify-between">
                                        <dt class="text-sm text-text-muted">{{ $t('No. of overnight stays') }}</dt>
                                        <dd>
                                            <CountUp
                                                :value="Number(calculateTotalNights())"
                                                :decimals="0"
                                                :locale="numberLocale"
                                                class="tabular-nums text-sm font-semibold text-text"
                                            />
                                        </dd>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <dt class="text-sm text-text-muted">{{ $t('Cost per night') }}</dt>
                                        <dd>
                                            <CountUp
                                                :value="Number(artistResidency.cost_per_night)"
                                                :decimals="2"
                                                :suffix="' ' + $currencySymbol()"
                                                :locale="numberLocale"
                                                class="tabular-nums text-sm font-semibold text-text"
                                            />
                                        </dd>
                                    </div>
                                    <div class="flex items-center justify-between border-t border-border-subtle pt-2">
                                        <dt class="text-sm font-semibold text-text">{{ $t('Total costs for overnight stays') }}</dt>
                                        <dd>
                                            <CountUp
                                                :value="Number(calculateTotalCost)"
                                                :decimals="2"
                                                :suffix="' ' + $currencySymbol()"
                                                :locale="numberLocale"
                                                class="tabular-nums text-sm font-semibold text-text"
                                            />
                                        </dd>
                                    </div>
                                </dl>
                            </div>

                            <!-- Tagegeld -->
                            <div class="mt-4">
                                <h5 class="text-xs font-semibold text-text-subtle uppercase tracking-wide mb-2">{{ $t('Daily allowance') }}</h5>
                                <dl class="space-y-2">
                                    <div class="flex items-center justify-between">
                                        <dt class="text-sm text-text-muted">{{ $t('Daily allowance entitlement') }}</dt>
                                        <dd>
                                            <CountUp
                                                :value="Number(calculateTotalNights() + (Number(artistResidency.additional_daily_allowance) || 0))"
                                                :decimals="0"
                                                :locale="numberLocale"
                                                class="tabular-nums text-sm font-semibold text-text"
                                            />
                                        </dd>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <dt class="text-sm text-text-muted">{{ $t('Daily allowance per day') }}</dt>
                                        <dd>
                                            <CountUp
                                                :value="Number(artistResidency.daily_allowance)"
                                                :decimals="2"
                                                :suffix="' ' + $currencySymbol()"
                                                :locale="numberLocale"
                                                class="tabular-nums text-sm font-semibold text-text"
                                            />
                                        </dd>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <dt class="text-sm text-text-muted">{{ $t('Daily allowance costs before deduction') }}</dt>
                                        <dd>
                                            <CountUp
                                                :value="Number(calculateTotalDailyAllowance)"
                                                :decimals="2"
                                                :suffix="' ' + $currencySymbol()"
                                                :locale="numberLocale"
                                                class="tabular-nums text-sm font-semibold text-text"
                                            />
                                        </dd>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <dt class="text-sm text-text-muted">{{ $t('Breakfast deduction') }}</dt>
                                        <dd>
                                            <CountUp
                                                :value="Number(calculateBreakfastDeduction)"
                                                :decimals="2"
                                                :suffix="' ' + $currencySymbol()"
                                                :locale="numberLocale"
                                                class="tabular-nums text-sm font-semibold text-danger"
                                            />
                                        </dd>
                                    </div>
                                    <div class="flex items-center justify-between border-t border-border-subtle pt-2">
                                        <dt class="text-sm font-semibold text-text">{{ $t('Payout per diem') }}</dt>
                                        <dd>
                                            <CountUp
                                                :value="Number(calculatePayoutPerDiem)"
                                                :decimals="2"
                                                :suffix="' ' + $currencySymbol()"
                                                :locale="numberLocale"
                                                class="tabular-nums text-sm font-semibold text-text"
                                            />
                                        </dd>
                                    </div>
                                </dl>
                            </div>

                            <!-- Gesamtkosten -->
                            <div class="flex items-center justify-between border-t-2 border-border mt-4 pt-3">
                                <dt class="text-sm font-bold text-text">{{ $t('Total cost') }}</dt>
                                <dd>
                                    <CountUp
                                        :value="Number(calculateTotalCost) + Number(calculatePayoutPerDiem)"
                                        :decimals="2"
                                        :suffix="' ' + $currencySymbol()"
                                        :locale="numberLocale"
                                        class="tabular-nums text-sm font-bold text-text"
                                    />
                                </dd>
                            </div>

                            <p class="mt-3 text-[11px] text-text-subtle">
                                {{ $t('Values update automatically when dates or rates change.') }}
                            </p>

                            <div v-if="crmValuesModified && canManageCrm && selectedArtist?.is_crm && !selectedArtist?.display_only"
                                 class="flex items-center gap-2 mt-4">
                                <input
                                    type="checkbox"
                                    id="sync_crm_changes"
                                    v-model="syncCrmChanges"
                                    class="rounded border-border text-accent-700 focus:ring-accent-700"
                                />
                                <label for="sync_crm_changes" class="text-sm text-text-muted">
                                    {{ $t('Apply changes to artist in CRM') }}
                                </label>
                            </div>

                            <div class="my-6 flex w-full items-center justify-center">
                                <BaseUIButton
                                    type="submit"
                                    :loading="artistResidency.processing"
                                    :disabled="artistResidency.processing"
                                    :label="artistResidency.id ? $t('Save') : $t('Create')"
                                    is-add-button
                                />
                            </div>

                        </div>
                        <!-- SUBMIT -->

                    </aside>
                </div>
            </div>


        </form>

        <!-- EMPTY STATE -->
        <div v-else class="mx-10 my-10 -mt-2 rounded-xl border border-danger-border bg-danger/10 px-4 py-5">
            <h4 class="mb-1 text-sm font-bold text-danger">
                {{ $t('Attention') }}
            </h4>
            <AlertComponent
                :text="$t('First create at least one accommodation in the CRM under the contact type “Accommodation” before you can maintain an artist residency.')"
                type="error"
            />
            <Link
                v-if="can('can view crm') || hasAdminRole()"
                :href="route('crm.index', { type: 'accommodation' })"
                class="mt-2 inline-block text-sm font-medium text-accent-700 underline hover:text-accent-700/80"
            >
                {{ $t('Open accommodations in the CRM') }}
            </Link>
        </div>
    </ArtworkBaseModal>
</template>



<script setup>

import {Link, useForm, usePage} from "@inertiajs/vue3";
import { toYmd } from "@/Helper/IsoWeek.js";
import { accommodationResidencyDefaults } from "@/Pages/Projects/Components/ArtistResidenciesComponents/accommodationResidencyDefaults.js";
import {computed, ref, watch} from "vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import AlertComponent from "@/Components/Alerts/AlertComponent.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseTextarea from "@/Artwork/Inputs/BaseTextarea.vue";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import CountUp from "@/Artwork/Visual/CountUp.vue";
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import {IconCalendar, IconCheck, IconInfoCircle} from "@tabler/icons-vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import VueDatePicker from "@vuepic/vue-datepicker";
import CrmPropertyValueInput from "@/Pages/CRM/Components/CrmPropertyValueInput.vue";
import {useTranslation} from "@/Composeables/Translation.js";
import {usePermission} from "@/Composeables/Permission.js";
import {useInstanceFormat} from "@/Composeables/InstanceFormat.js";
const $t = useTranslation()
// Zahlen im Format der Instanz (Einstellungen → Regionale Formate)
const { numberLocale } = useInstanceFormat()
const { can, hasAdminRole } = usePermission(usePage().props)
const canManageCrm = computed(() => can('crm manager') || hasAdminRole())

const props = defineProps({
    project: {
        type: Object,
        required: true
    },
    artist_residency: {
        type: Object,
        required: false,
        defaults: null
    },
    accommodations: {
        type: Array,
        required: true,
        default: () => []
    },
    artists: {
        type: Array,
        required: true,
        default: () => []
    },
    crmArtists: {
        type: Array,
        required: false,
        default: () => []
    },
    crmAccommodations: {
        type: Array,
        required: false,
        default: () => []
    },
    artistContactTypeProperties: {
        type: Array,
        required: false,
        default: () => []
    },
    /** Weitere Kontaktarten laut Einstellung: [{id, name, properties, contacts}], am Aufenthalt nur angezeigt */
    additionalContactTypes: {
        type: Array,
        required: false,
        default: () => []
    },
    defaultBreakfastDeduction: {
        type: Number,
        required: false,
        default: 5.60
    },
    defaultDoNotSaveArtist: {
        type: Boolean,
        required: false,
        default: false
    },
    defaultDailyAllowance: {
        type: Number,
        required: false,
        default: 0.00
    },
    canViewAccommodations: {
        type: Boolean,
        required: false,
        default: false
    },
    /** Vertragspartner*innen des Projekts ({id, display_name}) */
    contractPartners: {
        type: Array,
        required: false,
        default: () => []
    },
    /** Vorbelegung beim Anlegen aus der Tabelle einer Vertragspartner*in */
    defaultContractPartnerId: {
        type: Number,
        required: false,
        default: null
    }
})

// Vorname / Nachname / Künstler*innen Name werden in der Eingabemaske nach vorne sortiert,
// der Rest behält die vom Backend gelieferte Reihenfolge (sort_order).
const orderedArtistProperties = computed(() => {
    const priority = ['Vorname', 'Nachname', 'Künstler*innen Name']
    const rank = (name) => {
        const index = priority.indexOf(name)
        return index === -1 ? priority.length : index
    }
    return [...(props.artistContactTypeProperties ?? [])].sort((a, b) => rank(a.name) - rank(b.name))
})

// Kontakt aus einem anderen Adressbuch als Künstler*innen (siehe props.additionalContactTypes)
const displayOnlyContact = (contact, type) => ({
    id: contact.id,
    name: contact.display_name,
    property_values: contact.property_values ?? [],
    is_crm: true,
    display_only: true,
    contact_type_id: type?.id ?? null,
    contact_type_name: type?.name ?? '',
})

const formatDate = (date) => {
    if(date) {
        let utcDate = new Date(date)
        let localDate = new Date(utcDate.getTime() - utcDate.getTimezoneOffset() * 60000);
        return localDate ? localDate.toISOString().split('T')[0] : null;
    }else {
        return ''
    }
}

const emit = defineEmits(['close'])
const selectedAccommodation = ref(props.accommodations?.find(accommodation => accommodation.id === props.artist_residency?.accommodation_id) || props.accommodations[0] || null)
const selectedRoomType = ref(selectedAccommodation.value?.room_types?.find(room => room.id === parseInt(props.artist_residency?.type_of_room)) || null)

const accommodationDefaults = (accommodation) => accommodationResidencyDefaults(accommodation, {
    dailyAllowance: props.defaultDailyAllowance,
    breakfastDeduction: props.defaultBreakfastDeduction,
})

const selectArtist = ref(false)
const selectedArtist = ref(props.artist_residency?.artist_contact || props.artist_residency?.artist || null)
const validationErrors = ref({})
const showValidationErrors = ref(false)

// CRM property values (keyed by property ID)
const crmPropertyValues = ref({})
const syncCrmChanges = ref(false)
const originalCrmPropertyValues = ref({})

const crmValuesModified = computed(() => {
    if (!selectedArtist.value?.is_crm) return false
    for (const key of Object.keys(crmPropertyValues.value)) {
        if ((crmPropertyValues.value[key] ?? '') !== (originalCrmPropertyValues.value[key] ?? '')) return true
    }
    return false
})

// Pre-fill CRM property values when editing with an existing CRM contact
if (props.artist_residency?.crm_property_overrides) {
    // Overrides exist — use them for display
    const overrides = props.artist_residency.crm_property_overrides
    for (const [key, val] of Object.entries(overrides)) {
        crmPropertyValues.value[key] = val
    }
    // Original = CRM-Werte (zum Vergleich)
    if (props.artist_residency?.artist_contact?.property_values) {
        props.artist_residency.artist_contact.property_values.forEach(pv => {
            originalCrmPropertyValues.value[pv.crm_property_id] = pv.value
        })
    }
} else if (props.artist_residency?.artist_contact?.property_values) {
    // Keine Overrides → CRM-Werte direkt
    props.artist_residency.artist_contact.property_values.forEach(pv => {
        crmPropertyValues.value[pv.crm_property_id] = pv.value
    })
    originalCrmPropertyValues.value = { ...crmPropertyValues.value }
}

// Mark selected artist as CRM if it comes from artist_contact
if (props.artist_residency?.artist_contact && selectedArtist.value) {
    const linkedContact = props.artist_residency.artist_contact
    const linkedType = linkedContact.contact_type ?? null
    selectedArtist.value = linkedType && linkedType.slug !== 'artist'
        ? displayOnlyContact(linkedContact, linkedType)
        : {
            id: linkedContact.id,
            name: linkedContact.display_name,
            property_values: linkedContact.property_values ?? [],
            is_crm: true,
        }
}

// Eigenschaften der ausgewählten Person: bei anderen Adressbüchern die der dortigen Kontaktart
const selectedContactProperties = computed(() => {
    if (!selectedArtist.value?.display_only) return orderedArtistProperties.value
    const type = (props.additionalContactTypes ?? [])
        .find(candidate => Number(candidate.id) === Number(selectedArtist.value.contact_type_id))
    return type?.properties ?? []
})

const artistResidency = useForm({
    id: props.artist_residency ? props.artist_residency.id : null,
    name: props.artist_residency?.do_not_save_artist ? (props.artist_residency.name ?? '') : '',
    first_name: props.artist_residency?.do_not_save_artist ? (props.artist_residency.first_name ?? '') : '',
    last_name: props.artist_residency?.do_not_save_artist ? (props.artist_residency.last_name ?? '') : '',
    phone_number: props.artist_residency?.do_not_save_artist ? (props.artist_residency.phone_number ?? '') : '',
    position: props.artist_residency?.do_not_save_artist ? (props.artist_residency.position ?? '') : '',
    artist_id: props.artist_residency?.artist ? props.artist_residency.artist.id : null,
    artist_crm_contact_id: props.artist_residency?.artist_crm_contact_id ?? null,
    crm_property_values: {},
    sync_crm_changes: false,
    do_not_save_artist: props.artist_residency?.do_not_save_artist ?? props.defaultDoNotSaveArtist,
    accommodation_id: null,
    project_id: props.project.id,
    arrival_date: props.artist_residency ? formatDate(props.artist_residency.arrival_date) : '',
    arrival_time: props.artist_residency ? props.artist_residency.arrival_time : '',
    departure_date: props.artist_residency ? formatDate(props.artist_residency.departure_date) : '',
    departure_time: props.artist_residency ? props.artist_residency.departure_time : '',
    type_of_room: null,
    cost_per_night: props.artist_residency ? props.artist_residency.cost_per_night : 0.00,
    daily_allowance: props.artist_residency ? props.artist_residency.daily_allowance : accommodationDefaults(selectedAccommodation.value).daily_allowance,
    additional_daily_allowance: props.artist_residency ? props.artist_residency.additional_daily_allowance : 0.00,
    breakfast_count: props.artist_residency ? (props.artist_residency.breakfast_count ?? 0) : 0,
    breakfast_deduction_per_day: props.artist_residency ? (props.artist_residency.breakfast_deduction_per_day ?? props.defaultBreakfastDeduction) : accommodationDefaults(selectedAccommodation.value).breakfast_deduction_per_day,
    description: props.artist_residency ? props.artist_residency.description : '',
    contract_partner_crm_contact_id: props.artist_residency
        ? (props.artist_residency.contract_partner_crm_contact_id ?? null)
        : props.defaultContractPartnerId,
    days: 0,
})

const contractPartnerOptions = computed(() => [
    {id: null, display_name: $t('Without contract partner')},
    ...props.contractPartners,
])
const selectedContractPartner = computed(() =>
    contractPartnerOptions.value.find(
        (partner) => Number(partner.id) === Number(artistResidency.contract_partner_crm_contact_id)
            && partner.id !== null
    ) ?? contractPartnerOptions.value[0]
)

const calculateTotalNights = () => {
    const arrivalDate = new Date(artistResidency.arrival_date)
    const departureDate = new Date(artistResidency.departure_date)

    const timeDifference = departureDate.getTime() - arrivalDate.getTime()
    const daysDifference = timeDifference / (1000 * 3600 * 24)

    if(isNaN(daysDifference)) {
        return 0
    }

    return daysDifference
}

const calculateTotalCost = computed(() => {
    return (artistResidency.cost_per_night * calculateTotalNights()).toFixed(2)
})

const calculateTotalDailyAllowance = computed(() => {
    return (artistResidency.daily_allowance * (calculateTotalNights() + (Number(artistResidency.additional_daily_allowance) || 0)))
})

const calculateBreakfastDeduction = computed(() => {
    return (artistResidency.breakfast_count || 0) * (artistResidency.breakfast_deduction_per_day || 0)
})

const calculatePayoutPerDiem = computed(() => {
    return Number(calculateTotalDailyAllowance.value) - Number(calculateBreakfastDeduction.value)
})



const formattedDepartureDate = computed(() => {
    let utcDate = new Date(artistResidency.departure_date)
    let localDate = null;
    if(artistResidency.departure_date){
        localDate = new Date(utcDate.getTime() - utcDate.getTimezoneOffset() * 60000);
    }
    return localDate ? localDate.toISOString().split('T')[0] : null;
})

const createOrUpdateArtistResidency = () => {
    // Clear previous validation errors
    validationErrors.value = {}
    showValidationErrors.value = false

    // Validate required fields
    if(!selectedAccommodation.value) {
        validationErrors.value.accommodation = 'Please select an accommodation'
        showValidationErrors.value = true
    }

    if(!selectedRoomType.value) {
        validationErrors.value.roomType = 'Please select a room type'
        showValidationErrors.value = true
    }

    // If validation fails, don't proceed
    if(showValidationErrors.value) {
        return
    }

    artistResidency.days = calculateTotalNights();
    artistResidency.type_of_room = selectedRoomType.value.id;
    artistResidency.accommodation_id = selectedAccommodation.value.id;

    // Set CRM property values and sync flag on the form — ensure all values are strings
    const stringifiedValues = {}
    for (const [key, val] of Object.entries(crmPropertyValues.value)) {
        stringifiedValues[key] = val !== null && val !== '' ? String(val) : ''
    }
    artistResidency.crm_property_values = stringifiedValues
    artistResidency.sync_crm_changes = syncCrmChanges.value

    // Derive name/first_name/last_name/phone_number/position from CRM properties
    const displayOnly = selectedArtist.value?.display_only === true
    const nameSourceProperties = displayOnly ? selectedContactProperties.value : props.artistContactTypeProperties
    const kuenstlerNameProp = nameSourceProperties.find(p => p.name === 'Künstler*innen Name')
    const vornameProp = nameSourceProperties.find(p => p.name === 'Vorname')
    const nachnameProp = nameSourceProperties.find(p => p.name === 'Nachname')
    const telefonProp = nameSourceProperties.find(p => p.name === 'Telefon')
    const positionProp = nameSourceProperties.find(p => p.name === 'Position')
    if (displayOnly) {
        // Anderes Adressbuch: nichts zurückschreiben, der Anzeigename kommt aus dem Kontakt
        artistResidency.crm_property_values = {}
        artistResidency.sync_crm_changes = false
        artistResidency.do_not_save_artist = false
    }
    artistResidency.name = displayOnly
        ? (selectedArtist.value.name ?? '')
        : (kuenstlerNameProp ? (crmPropertyValues.value[kuenstlerNameProp.id] ?? '') : '')
    artistResidency.first_name = vornameProp ? (crmPropertyValues.value[vornameProp.id] ?? '') : ''
    artistResidency.last_name = nachnameProp ? (crmPropertyValues.value[nachnameProp.id] ?? '') : ''
    artistResidency.phone_number = telefonProp ? (crmPropertyValues.value[telefonProp.id] ?? '') : ''
    artistResidency.position = positionProp ? (crmPropertyValues.value[positionProp.id] ?? '') : ''

    // Bug-Fix: CRM artist -> artist_crm_contact_id, Legacy artist -> artist_id
    if (selectedArtist.value?.is_crm) {
        artistResidency.artist_crm_contact_id = selectedArtist.value.id
        artistResidency.artist_id = null
    } else {
        artistResidency.artist_id = selectedArtist.value?.id ?? null
        artistResidency.artist_crm_contact_id = null
    }

    if(artistResidency.id){
        artistResidency.patch(route('artist-residencies.update', {artistResidency: artistResidency.id}), {
            preserveScroll: true,
            onSuccess: () => {
                emit('close', true)
            }
        })
    } else {
        artistResidency.post(route('artist-residencies.store', {project: props.project.id}),{
            preserveScroll: true,
            onSuccess: () => {
                emit('close', true)
            }
        })
    }
}


const artistSearch = ref('')

const allArtists = computed(() => {
    // Merge legacy artists with CRM artists, preferring CRM
    const crmArtists = (props.crmArtists ?? []).map(c => ({
        id: c.id,
        name: c.display_name,
        property_values: c.property_values ?? [],
        is_crm: true,
    }))

    // Personen aus weiteren, in den Einstellungen freigeschalteten Adressbüchern
    const additionalContacts = (props.additionalContactTypes ?? []).flatMap(type =>
        (type.contacts ?? []).map(contact => displayOnlyContact(contact, type))
    )

    if (crmArtists.length > 0 || additionalContacts.length > 0) {
        return [...crmArtists, ...additionalContacts]
    }

    return props.artists
})

const filteredArtists = computed(() => {
    if (!artistSearch.value) return allArtists.value
    return allArtists.value.filter(a =>
        a.name?.toLowerCase().includes(artistSearch.value.toLowerCase())
    )
})

// When a CRM artist is selected, pre-fill property values
watch(selectedArtist, (newArtist) => {
    if (newArtist?.is_crm && newArtist.property_values) {
        crmPropertyValues.value = {}
        newArtist.property_values.forEach(pv => {
            crmPropertyValues.value[pv.crm_property_id] = pv.value
        })
        originalCrmPropertyValues.value = { ...crmPropertyValues.value }
        syncCrmChanges.value = false
    }
})

// Beim Wechsel der Unterkunft deren Vorgaben übernehmen (beim Öffnen eines bestehenden Aufenthalts bleibt alles stehen)
watch(selectedAccommodation, (newAccommodation, oldAccommodation) => {
    if (!newAccommodation || newAccommodation.id === oldAccommodation?.id) {
        return
    }
    const defaults = accommodationDefaults(newAccommodation)
    artistResidency.daily_allowance = defaults.daily_allowance
    artistResidency.breakfast_deduction_per_day = defaults.breakfast_deduction_per_day
})

// Auto-fill cost_per_night when accommodation and room type are selected
watch(
    [selectedAccommodation, selectedRoomType],
    ([newAccommodation, newRoomType]) => {
        if (newAccommodation && newRoomType) {
            // Find the room type in the accommodation's room_types with pivot data
            const roomTypeWithCost = newAccommodation.room_types?.find(rt => rt.id === newRoomType.id)
            if (roomTypeWithCost && roomTypeWithCost.pivot && roomTypeWithCost.pivot.cost_per_night) {
                artistResidency.cost_per_night = roomTypeWithCost.pivot.cost_per_night
            }
        }
    },
    { deep: true }
)

function format(date) {
    const d = new Date(date);
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

// Refs & State
const dateValue = ref(props.dateValueArray ? [...props.dateValueArray] : []);
const dateValuePicker = ref(props.dateValueArray ? [...props.dateValueArray] : []);


// Formatter
const formatter = ref({
    date: 'YYYY-MM-DD',
    month: 'MMM'
});

// Shortcuts
const customShortcuts = [
    {
        label: $t('Today'),
        value: () => {
            const today = new Date();
            today.setHours(12, 0, 0, 0);
            return [new Date(today), new Date(today)];
        }
    },
    {
        label: $t('Current week'),
        value: () => {
            const today = new Date();
            const first = new Date(today);
            const last = new Date(today);
            const day = today.getDay();
            const offset = day === 0 ? -6 : 1;
            first.setDate(today.getDate() - day + offset);
            last.setDate(first.getDate() + 6);
            first.setHours(12, 0, 0, 0);
            last.setHours(12, 0, 0, 0);
            return [first, last];
        }
    },
    {
        label: $t('Current month'),
        value: () => {
            const today = new Date();
            const first = new Date(today.getFullYear(), today.getMonth(), 1, 12, 0, 0, 0);
            const last = new Date(today.getFullYear(), today.getMonth() + 1, 0, 12, 0, 0, 0);
            return [first, last];
        }
    },
    {
        label: $t('Current year'),
        value: () => {
            const today = new Date();
            const first = new Date(today.getFullYear(), 0, 1, 12, 0, 0, 0);
            const last = new Date(today.getFullYear(), 11, 31, 12, 0, 0, 0);
            return [first, last];
        }
    },
    {
        label: $t('Next 7 days'),
        value: () => {
            const start = new Date();
            const end = new Date();
            start.setDate(start.getDate() + 1);
            end.setDate(end.getDate() + 7);
            start.setHours(12, 0, 0, 0);
            end.setHours(12, 0, 0, 0);
            return [start, end];
        }
    },
    {
        label: $t('Next 14 days'),
        value: () => {
            const start = new Date();
            const end = new Date();
            start.setDate(start.getDate() + 1);
            end.setDate(end.getDate() + 14);
            start.setHours(12, 0, 0, 0);
            end.setHours(12, 0, 0, 0);
            return [start, end];
        }
    },
    {
        label: $t('Next 30 days'),
        value: () => {
            const start = new Date();
            const end = new Date();
            start.setDate(start.getDate() + 1);
            end.setDate(end.getDate() + 30);
            start.setHours(12, 0, 0, 0);
            end.setHours(12, 0, 0, 0);
            return [start, end];
        }
    },
    {
        label: $t('Next 90 days'),
        value: () => {
            const start = new Date();
            const end = new Date();
            start.setDate(start.getDate() + 1);
            end.setDate(end.getDate() + 90);
            start.setHours(12, 0, 0, 0);
            end.setHours(12, 0, 0, 0);
            return [start, end];
        }
    },
    {
        label: $t('Next 12 months'),
        value: () => {
            const start = new Date();
            const end = new Date();
            start.setDate(start.getDate() + 1);
            end.setFullYear(end.getFullYear() + 1);
            end.setDate(end.getDate() - 1);
            start.setHours(12, 0, 0, 0);
            end.setHours(12, 0, 0, 0);
            return [start, end];
        }
    },
];

// Computed
const formattedStartDate = computed({
    get() {
        return dateValue.value.length > 0 && dateValue.value[0] instanceof Date
            ? dateValue.value[0].toISOString().slice(0, 10)
            : '';
    },
    set(value) {
        const date = value ? new Date(value + 'T12:00:00') : null;
        if (dateValue.value.length > 0) {
            dateValue.value[0] = date;
        } else {
            dateValue.value[0] = date;
            dateValue.value.push(null);
        }
    }
});
const formattedEndDate = computed({
    get() {
        return dateValue.value.length > 1 && dateValue.value[1] instanceof Date
            ? dateValue.value[1].toISOString().slice(0, 10)
            : '';
    },
    set(value) {
        const date = value ? new Date(value + 'T12:00:00') : null;
        if (dateValue.value.length > 1) {
            dateValue.value[1] = date;
        } else {
            if (dateValue.value.length === 0) dateValue.value.push(null);
            dateValue.value[1] = date;
        }
    }
});


const handleShortcut = (value) => {
    dateValue.value = value();
};

// watch dateValuePicker and update it to start and end date of artistResidency
watch(dateValuePicker, (newValue) => {
    if (newValue.length === 2) {
        artistResidency.arrival_date = newValue[0] ? toYmd(newValue[0]) : '';
        artistResidency.departure_date = newValue[1] ? toYmd(newValue[1]) : '';
    }
}, { immediate: true });

// When arrival_date is a valid complete date (YYYY-MM-DD) and departure_date is empty, set departure_date to one day later
watch(() => artistResidency.arrival_date, (newValue) => {
    if (newValue && /^\d{4}-\d{2}-\d{2}$/.test(newValue) && !artistResidency.departure_date) {
        const parsed = new Date(newValue + 'T12:00:00');
        if (!isNaN(parsed.getTime()) && parsed.getFullYear() >= 1900) {
            const nextDay = new Date(parsed);
            nextDay.setDate(nextDay.getDate() + 1);
            artistResidency.departure_date = nextDay.toISOString().slice(0, 10);
        }
    }
});

// When arrival_time is a valid complete time (HH:MM) and departure_time is empty, set departure_time to the same time
watch(() => artistResidency.arrival_time, (newValue) => {
    if (newValue && /^\d{2}:\d{2}$/.test(newValue) && !artistResidency.departure_time) {
        artistResidency.departure_time = newValue;
    }
});
</script>

<style scoped>
.tabular-nums { font-variant-numeric: tabular-nums; }

/* kleine, sanfte Fade/Slide-Animation */
.fade-up-enter-active, .fade-up-leave-active { transition: all .15s ease; }
.fade-up-enter-from { opacity: 0; transform: translateY(2px); }
.fade-up-enter-to { opacity: 1; transform: translateY(0); }
.fade-up-leave-from { opacity: 1; transform: translateY(0); }
.fade-up-leave-to { opacity: 0; transform: translateY(-2px); }
</style>
