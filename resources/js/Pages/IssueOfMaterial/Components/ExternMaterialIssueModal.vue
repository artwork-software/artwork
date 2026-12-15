<template>
    <form @submit.prevent="submit" @keydown.enter="preventEnterSubmit" class="mx-auto w-full px-4 md:px-6">
        <!-- Page Header -->
        <header class="mb-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="inline-flex items-center gap-2 rounded-full bg-gradient-to-r from-info-surface to-accent-100 px-3 py-1 ring-1 ring-inset ring-info-border">
                        <span class="inline-block size-1.5 rounded-full bg-info"></span>
                        <span class="text-[11px] font-semibold text-info tracking-wide">{{ rental ? $t('Rental') : $t('External Material Issue') }}</span>
                    </div>
                    <template v-if="rental">
                        <h1 class="mt-2 text-xl md:text-2xl font-bold tracking-tight text-text">
                            {{ externMaterialIssue?.id ? $t('Edit rental') : $t('New rental') }}
                        </h1>
                        <p class="text-sm text-text-subtle">
                            {{ $t('Choose the borrower, the period and the articles. Fields marked with * are required.') }}
                        </p>
                    </template>
                    <template v-else>
                        <h1 class="mt-2 text-xl md:text-2xl font-bold tracking-tight text-text">
                            {{ externMaterialIssue?.id ? $t('Edit external material issue') : $t('Create external material issue') }}
                        </h1>
                        <p class="text-sm text-text-subtle">
                            {{ $t('Here you can capture the basic information for the external material issue. Fields marked with * are required.') }}
                        </p>
                    </template>
                </div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center rounded-full bg-accent-50 px-2.5 py-1 text-xs font-medium text-accent-700 ring-1 ring-inset ring-accent-200">
                    {{ externMaterialIssueForm.articles?.length || 0 }} {{ $t('articles') }}
                    </span>
                                        <span class="inline-flex items-center rounded-full bg-success-surface px-2.5 py-1 text-xs font-medium text-success ring-1 ring-inset ring-success-border">
                    {{ externMaterialIssueForm.files?.length || 0 }} {{ $t('files') }}
                    </span>
                                        <span v-if="externMaterialIssueForm.special_items?.length" class="inline-flex items-center rounded-full bg-special-violet-surface px-2.5 py-1 text-xs font-medium text-special-violet ring-1 ring-inset ring-special-violet-border">
                    {{ externMaterialIssueForm.special_items.length }} {{ $t('Special article') }}
                    </span>
                </div>
            </div>
        </header>

        <!-- Konflikt-Leiste: Zeigt Überbuchungen im Zeitraum an -->
        <section v-if="hasConflicts" class="mb-6 rounded-2xl border border-danger-border bg-danger-surface/70 p-4 ring-1 ring-inset ring-danger-border">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-start gap-3">
                    <div class="grid size-8 place-items-center rounded-full bg-danger text-white text-xs font-bold">!</div>
                    <div>
                        <h3 class="text-sm font-semibold text-danger/90">{{ $t('Conflicts regarding availability') }}</h3>
                        <p class="text-xs text-danger">
                            {{ $t('There are') }} <strong>{{ conflicts.length }}</strong> {{ $t('Items with a quantity higher than available in the selected period.') }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-xs font-medium text-danger ring-1 ring-inset ring-danger-border hover:bg-danger-surface" @click="scrollToFirstConflict">
                        {{ $t('Show first conflict') }}
                    </button>
                    <button type="button" class="inline-flex items-center rounded-lg bg-danger px-3 py-1.5 text-xs font-semibold text-white hover:bg-danger" @click="fixAllConflicts">
                        {{ $t('Automatically adjust quantities') }}
                    </button>
                </div>
            </div>


            <!-- Konfliktliste (kompakt) -->
            <div class="mt-3 grid gap-2 md:grid-cols-2">
                <div v-for="c in conflicts" :key="c.id" class="flex items-center justify-between rounded-lg bg-white px-3 py-2 ring-1 ring-border-subtle">
                    <div class="min-w-0 pr-2">
                        <p class="truncate text-xs font-medium text-text">{{ c.name }}</p>
                        <p class="text-[11px] text-text-subtle">{{ $t('Requested') }}: {{ c.wanted }} • {{ $t('Available') }}: {{ c.available }}</p>
                    </div>
                    <button v-if="externMaterialIssueForm.articles[c.index]?.images?.length > 0" type="button" class="text-xs font-medium text-accent-700 underline shrink-0" @click="openLightbox(0, externMaterialIssueForm.articles[c.index]?.images || [])">{{ $t('Show images') }}</button>
                </div>
            </div>
        </section>



        <div class="space-y-8">
            <!-- Verleih: Ausleiher*in zuerst, dann Zeitraum und Ausgabe. Kein Materialwert, Projekt weiter unten -->
            <template v-if="rental">
                <section class="rounded-2xl border border-border-subtle bg-white shadow-sm">
                    <div class="border-b border-border-subtle bg-gradient-to-r from-info-surface via-info-surface to-transparent px-6 py-4 rounded-t-2xl">
                        <h2 class="text-base font-semibold text-text flex items-center gap-2">
                            <span class="inline-block size-2 rounded-full bg-info"></span>
                            {{ $t('Borrower') }}
                        </h2>
                        <p class="text-xs text-text-subtle">
                            {{ rentalCrmEnabled
                                ? $t('Link a CRM contact: name, e-mail, phone and address are taken from there.')
                                : $t('Who borrows the articles?') }}
                        </p>
                    </div>
                    <div class="p-6 grid grid-cols-1 gap-6 md:grid-cols-4">
                        <div v-if="rentalCrmEnabled" class="md:col-span-4">
                            <RentalCustomerPicker
                                :contact="crmContact"
                                :create="externMaterialIssueForm.create_crm_contact"
                                @update:contact="onCrmContactChange"
                                @update:create="externMaterialIssueForm.create_crm_contact = $event"
                            />
                            <BaseAlertComponent
                                v-if="overdueRentalsOfContact > 0"
                                type="warning"
                                class="!mb-0 mt-3"
                                :title="$t('This contact still has overdue rentals')"
                                :message="$t('{count} rental(s) of this contact are overdue and not returned yet.', { count: overdueRentalsOfContact })"
                            />
                        </div>
                        <div class="md:col-span-4 lg:col-span-2">
                            <BaseInput id="external_name" v-model="externMaterialIssueForm.external_name" :label="$t('Name of the borrower') + ' *'" type="text" />
                            <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.external_name">{{ externMaterialIssueForm.errors.external_name }}</p>
                        </div>
                        <div class="md:col-span-2 lg:col-span-1">
                            <BaseInput id="external_email" v-model="externMaterialIssueForm.external_email" :label="$t('E-mail')" type="email" />
                            <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.external_email">{{ externMaterialIssueForm.errors.external_email }}</p>
                        </div>
                        <div class="md:col-span-2 lg:col-span-1">
                            <BaseInput id="external_phone" v-model="externMaterialIssueForm.external_phone" :label="$t('Phone')" type="text" />
                            <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.external_phone">{{ externMaterialIssueForm.errors.external_phone }}</p>
                        </div>
                        <div class="md:col-span-4">
                            <BaseInput id="external_address" v-model="externMaterialIssueForm.external_address" :label="$t('Address')" type="text" />
                            <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.external_address">{{ externMaterialIssueForm.errors.external_address }}</p>
                        </div>
                        <!-- Verleih aus einer Shop-Anfrage: die anfragende Person auf Wunsch über die Zusage informieren -->
                        <div v-if="externMaterialIssueForm.shop_request_id && externMaterialIssue?.shop_request_has_email" class="md:col-span-4">
                            <BaseCheckbox
                                id="notify_shop_requester"
                                v-model="externMaterialIssueForm.notify_shop_requester"
                                :label="$t('Inform the requester by e-mail that the request was accepted')"
                                :description="$t('The e-mail lists the articles and the period of this issue. It goes to the address of the shop request.')"
                            />
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-border-subtle bg-white shadow-sm">
                    <div class="border-b border-border-subtle px-6 py-4 rounded-t-2xl">
                        <h2 class="text-base font-semibold text-text flex items-center gap-2">
                            <span class="inline-block size-2 rounded-full bg-info"></span>
                            {{ $t('Period and handover') }}
                        </h2>
                    </div>
                    <div class="p-6 grid grid-cols-1 gap-6 md:grid-cols-4">
                        <div class="md:col-span-2">
                            <BaseInput id="issue_date" v-model="externMaterialIssueForm.issue_date" :label="$t('Issue Date') + ' *'" type="date" />
                            <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.issue_date">{{ externMaterialIssueForm.errors.issue_date }}</p>
                        </div>
                        <div class="md:col-span-2">
                            <BaseInput id="return_date" v-model="externMaterialIssueForm.return_date" :label="$t('Return Date') + ' *'" type="date" />
                            <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.return_date">{{ externMaterialIssueForm.errors.return_date }}</p>
                            <p class="text-xs font-medium text-danger mt-1" v-if="isReturnDateBeforeIssueDate">{{ $t('Return date cannot be earlier than issue date') }}</p>
                        </div>
                        <!-- neue Ausleihe: sagt vor dem Speichern, ob sie als ausgegeben oder als Reservierung angelegt wird -->
                        <p v-if="!externMaterialIssue?.id && externMaterialIssueForm.issue_date" class="md:col-span-4 -mt-3 text-xs text-text-muted">
                            {{ $t(startsLater ? 'Starts later: the rental is saved as a reservation until you hand it over.' : 'Starts today or earlier: the rental is saved as handed over.') }}
                        </p>
                        <div v-if="externMaterialIssue?.overdue_unreturned" class="md:col-span-4">
                            <BaseAlertComponent
                                type="warning"
                                class="!mb-0"
                                :title="$t('Return open – material blocked')"
                                :message="$t('The return date has passed and no return has been entered yet. The articles stay reserved until the return is entered.')"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <UserSearch @user-selected="selectIssueBy" :label="$t('Issued By')" v-if="!issueBy" />
                            <div v-else>
                                <span class="text-xs font-medium text-text-subtle">{{ $t('Issued By') }}</span>
                                <div class="mt-1 flex items-center justify-between rounded-xl border border-accent-200 bg-accent-50 px-3 py-2">
                                    <div class="flex items-center gap-2">
                                        <img class="size-8 rounded-full object-cover" :src="issueBy.profile_photo_url" alt="" />
                                        <span class="text-sm font-semibold text-accent-700">{{ issueBy.first_name }} {{ issueBy.last_name }}</span>
                                    </div>
                                    <button type="button" class="text-xs font-medium text-accent-700 underline" @click="issueBy = null">
                                        {{ $t('Change') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="md:col-span-2">
                            <BaseInput id="name" type="text" v-model="externMaterialIssueForm.name" :label="$t('Title of the rental (optional)')" />
                            <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.name">{{ externMaterialIssueForm.errors.name }}</p>
                        </div>
                    </div>
                </section>
            </template>

            <!-- Base data & External contact -->
            <section v-else class="rounded-2xl border border-border-subtle bg-white shadow-sm">
                <div class="border-b border-border-subtle bg-gradient-to-r from-info-surface via-info-surface to-transparent px-6 py-4 rounded-t-2xl">
                    <h2 class="text-base font-semibold text-text flex items-center gap-2">
                        <span class="inline-block size-2 rounded-full bg-info"></span>
                        {{ $t('Base data') }}
                    </h2>
                    <p class="text-xs text-text-subtle">{{ $t('Capture name, value, period and contact.') }}</p>
                </div>
                <!-- Project -->
                <div class="px-6 pt-2">
                    <template v-if="!selectedProject">
                        <ProjectSearch @project-selected="addProject" :get-first-last-event="true" show-recent-projects :label="$t('Project assignment (optional)')" />
                        <LastedProjects :limit="10" @select="addProjectFromRecent" />
                    </template>
                    <div v-else class="mt-1">
                        <span class="text-xs font-medium text-text-subtle">{{ $t('Selected project') }}</span>
                        <div class="mt-1 flex items-center justify-between rounded-xl border border-accent-200 bg-accent-50 px-3 py-1">
                            <div class="text-sm font-semibold text-accent-700">{{ selectedProject.name }}</div>
                            <button type="button" class="text-xs font-medium text-accent-700 underline" @click="removeProject">
                                {{ $t('Remove assignment') }}
                            </button>
                        </div>
                    </div>
                </div>
                <div class="p-6 grid grid-cols-1 gap-6 md:grid-cols-4">
                    <div class="md:col-span-2">
                        <BaseInput id="name" type="text" v-model="externMaterialIssueForm.name" :label="$t('Material issue name') + ' *'" />
                        <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.name">{{ externMaterialIssueForm.errors.name }}</p>
                    </div>
                    <div class="md:col-span-2">
                        <BaseInput id="material_value" type="number" :step="0.01" v-model="externMaterialIssueForm.material_value" :label="$t('Material Value') + ' *'" />
                        <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.material_value">{{ externMaterialIssueForm.errors.material_value }}</p>
                    </div>


                    <div class="md:col-span-2">
                        <BaseInput id="issue_date" v-model="externMaterialIssueForm.issue_date" :label="$t('Issue Date') + ' *'" type="date" />
                        <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.issue_date">{{ externMaterialIssueForm.errors.issue_date }}</p>
                    </div>
                    <div class="md:col-span-2">
                        <BaseInput id="return_date" v-model="externMaterialIssueForm.return_date" :label="$t('Return Date') + ' *'" type="date" />
                        <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.return_date">{{ externMaterialIssueForm.errors.return_date }}</p>
                        <p class="text-xs font-medium text-danger mt-1" v-if="isReturnDateBeforeIssueDate">{{ $t('Return date cannot be earlier than issue date') }}</p>
                    </div>
                    <!-- Seit 10/2026: externe Ausgaben blockieren die Artikel bis zur bestätigten Rückgabe -->
                    <div class="md:col-span-4">
                        <BaseAlertComponent
                            v-if="externMaterialIssue?.overdue_unreturned"
                            type="warning"
                            class="!mb-0"
                            :title="$t('Return open – material blocked')"
                            :message="$t('The return date has passed and no return has been entered yet. The articles stay reserved until the return is entered.')"
                        />
                        <BaseAlertComponent
                            v-else
                            type="info"
                            class="!mb-0"
                            :message="$t('The articles stay reserved until the return is confirmed – even after the return date. Use “Enter return” as soon as the material is back.')"
                        />
                    </div>


                    <div class="md:col-span-2">
                        <BaseInput id="external_name" v-model="externMaterialIssueForm.external_name" :label="$t('External Name') + ' *'" type="text" />
                        <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.external_name">{{ externMaterialIssueForm.errors.external_name }}</p>
                    </div>
                    <div>
                        <BaseInput id="external_email" v-model="externMaterialIssueForm.external_email" :label="$t('External E-Mail')" type="email" />
                        <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.external_email">{{ externMaterialIssueForm.errors.external_email }}</p>
                    </div>
                    <!-- Ausgabe aus einer Shop-Anfrage: die anfragende Person auf Wunsch über die Zusage informieren -->
                    <div v-if="externMaterialIssueForm.shop_request_id && externMaterialIssue?.shop_request_has_email" class="md:col-span-2">
                        <BaseCheckbox
                            id="notify_shop_requester"
                            v-model="externMaterialIssueForm.notify_shop_requester"
                            :label="$t('Inform the requester by e-mail that the request was accepted')"
                            :description="$t('The e-mail lists the articles and the period of this issue. It goes to the address of the shop request.')"
                        />
                    </div>
                    <div>
                        <BaseInput id="external_phone" v-model="externMaterialIssueForm.external_phone" :label="$t('External Phone')" type="text" />
                        <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.external_phone">{{ externMaterialIssueForm.errors.external_phone }}</p>
                    </div>
                    <div class="md:col-span-2">
                        <BaseInput id="external_address" v-model="externMaterialIssueForm.external_address" :label="$t('External Address')" type="text" />
                        <p class="text-xs text-danger mt-0.5" v-if="externMaterialIssueForm.errors.external_address">{{ externMaterialIssueForm.errors.external_address }}</p>
                    </div>


                    <!-- Issued By -->
                    <div class="md:col-span-4">
                        <UserSearch @user-selected="selectIssueBy" :label="$t('Issued By')" v-if="!issueBy" />
                        <div v-else class="mt-1">
                            <span class="text-xs font-medium text-text-subtle">{{ $t('Issued By') }}</span>
                            <div class="mt-1 flex items-center justify-between rounded-xl border border-accent-200 bg-accent-50 px-3 py-2">
                                <div class="flex items-center gap-2">
                                    <img class="size-8 rounded-full object-cover" :src="issueBy.profile_photo_url" alt="" />
                                    <span class="text-sm font-semibold text-accent-700">{{ issueBy.first_name }} {{ issueBy.last_name }}</span>
                                </div>
                                <button type="button" class="text-xs font-medium text-accent-700 underline" @click="issueBy = null">
                                    {{ $t('Remove assignment') }}
                                </button>
                            </div>
                        </div>
                    </div>


                    <!-- Return remarks -->
                    <div class="md:col-span-4">
                        <BaseTextarea id="return_remarks" v-model="externMaterialIssueForm.return_remarks" :label="$t('Defects after return')" />
                    </div>
                </div>
            </section>

            <!-- Search & select items -->
            <section class="space-y-6">
                <!-- Artikelsuche (links) + Auswahl (rechts) 50/50 nebeneinander -->
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2 items-start">
                <!-- Found articles (left column) -->
                <!-- Tablet hochkant: Liste begrenzt und in sich scrollbar, damit die Auswahl darunter erreichbar bleibt -->
                <div class="rounded-2xl border border-border-subtle bg-white shadow-sm flex flex-col max-h-[28rem] lg:sticky lg:top-0 lg:max-h-[calc(100vh-11rem)]">
                    <div class="sticky top-0 z-10 border-b border-border-subtle bg-white/90 backdrop-blur px-5 py-3 rounded-t-2xl space-y-3">
                        <div class="flex items-center w-full gap-x-3">
                            <BaseInput
                                id="articleSearchFilter"
                                v-model="articleSearchFilter"
                                class="w-full"
                                :label="$t('Search article, (sub)category...')"
                                :placeholder="$t('Search article, (sub)category...')"
                            />
                            <!-- Materialsets und Kopien könnten nicht freigegebene Artikel in den Verleih bringen -->
                            <template v-if="!rental">
                                <ToolTipComponent @click="showSelectMaterialSetModal = true" :icon="IconPackages" :tooltip-text="$t('Select material set')" icon-size="size-7" tooltip-width="w-fit whitespace-nowrap" position="top" />
                                <ToolTipComponent @click="showCopyIssueModal = true" :icon="IconCopy" :tooltip-text="$t('Copy material from another material issue')" icon-size="size-7" tooltip-width="w-fit whitespace-nowrap" position="top" />
                            </template>
                            <button
                                v-else-if="scanningEnabled"
                                type="button"
                                class="inline-flex h-10 shrink-0 items-center gap-2 rounded-lg bg-accent-600 px-3 text-sm font-semibold text-white hover:bg-accent-700"
                                @click="scanFieldRef?.openCamera()"
                            >
                                <IconScan class="size-5" stroke-width="1.5" aria-hidden="true" />
                                {{ $t('Scan code') }}
                            </button>
                            <InventoryFunctionBarFilter @close="reloadArticlesWithNewFilter" />
                        </div>
                        <InventoryScanField
                            ref="scanFieldRef"
                            id="issueArticleScan"
                            :show-label="false"
                            width-class="w-full"
                            @resolved="addScannedArticle"
                        />
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="font-semibold flex items-center gap-2">
                                <span class="inline-block size-2 rounded-full bg-accent-600"></span>
                                {{ rental ? $t('Articles released for rental') : $t('Found Articles') }}
                                <span v-if="filteredArticles && filteredArticles.length > 0" class="text-sm font-normal text-text-subtle">
                                    · {{ filteredArticles.length }} {{ filteredArticles.length === 1 ? $t('article found') : $t('articles found') }}
                                </span>
                            </h3>
                            <span class="inline-flex items-center rounded-full bg-accent-50 px-2.5 py-1 text-xs font-medium text-accent-700 ring-1 ring-inset ring-accent-200 shrink-0">
                                {{ externMaterialIssueForm.articles?.length || 0 }} {{ $t('selected') }}
                            </span>
                        </div>
                    </div>

                    <div ref="scrollContainer" class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                        <div class="grid grid-cols-1 gap-3 2xl:grid-cols-2">
                            <div v-for="article in filteredArticles" :key="article.id" class="rounded-xl border p-3 shadow-sm transition" :class="selectedQuantityById[article.id] ? 'border-success-border bg-success-surface/50 ring-1 ring-success-border' : 'border-border-subtle bg-surface-sunken/60 hover:bg-surface-sunken hover:border-accent-200'">
                                <button type="button" class="w-full text-left" @click="addArticleToIssue(article)">
                                    <div class="flex items-start gap-3">
                                        <img v-if="article?.images?.[0]?.image" :src="'/storage/' + article.images[0].image" :alt="article.images[0].alt || ''" class="h-12 w-12 rounded-lg border border-border-subtle object-cover" @error="(e) => e.target.src = usePage().props.big_logo" />
                                        <div class="min-w-0 w-full">
                                            <div class="font-medium truncate flex items-center gap-1.5">
                                                <component :is="IconCircleCheck" v-if="selectedQuantityById[article.id]" class="h-4 w-4 shrink-0 text-success" />
                                                <span class="truncate min-w-0">{{ article.name }}</span>
                                                <span v-if="selectedQuantityById[article.id]" class="ml-auto shrink-0 rounded-full bg-success-surface px-1.5 py-0.5 text-[10px] font-semibold text-success" :title="$t('selected')">×{{ selectedQuantityById[article.id] }}</span>
                                            </div>
                                            <div class="text-xs text-text-subtle line-clamp-2" v-if="article.description">{{ article.description }}</div>
                                            <div class="mt-2 flex flex-wrap items-center gap-2 text-[11px]">
                                                <template v-for="(status, i) in article.status_values" :key="i">
                                                    <div v-if="status.default" class="inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5" :style="{ borderColor: status.color, backgroundColor: status.color + '15' }" :title="status.name">
                                                        <span class="inline-block size-1.5 rounded-full" :style="{ backgroundColor: status.color }"></span>
                                                        <span class="tabular-nums">{{ status.name }}</span>
                                                        <span class="tabular-nums">{{ article.availableStock?.ready ?? status.pivot.value ?? 0 }}</span>
                                                    </div>
                                                </template>
                                                <span class="ml-auto text-text-subtle">{{ $t('Category') }}: {{ article.category.name }}<span v-if="article.sub_category"> • {{ $t('Subcategory') }}: {{ article.sub_category.name }}</span></span>
                                            </div>
                                        </div>
                                    </div>
                                </button>
                            </div>
                        </div>

                        <!-- Empty state -->
                        <div v-if="!filteredArticles.length && !loadingMore" class="py-10 text-center text-sm text-text-subtle">
                            {{ $t('No articles found') }}
                        </div>

                        <!-- Infinite-scroll sentinel + status -->
                        <div ref="loadMoreSentinel" class="h-px"></div>
                        <div v-if="loadingMore" class="flex justify-center py-4">
                            <span class="inline-block h-5 w-5 animate-spin rounded-full border-2 border-accent-600 border-t-transparent"></span>
                        </div>
                        <div v-else-if="!hasMoreArticles && filteredArticles.length" class="pt-3 text-center text-xs text-text-subtle">
                            {{ $t('All articles loaded') }}
                        </div>
                    </div>
                </div>

                    <!-- Selected items (right column) -->
                    <div class="rounded-2xl border border-border-subtle bg-white shadow-sm flex flex-col lg:sticky lg:top-0 lg:max-h-[calc(100vh-11rem)]">
                        <div class="border-b border-border-subtle px-6 py-4 rounded-t-2xl flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="text-base font-semibold text-text flex items-center gap-2">
                                    <span class="inline-block size-2 rounded-full bg-accent-600"></span>
                                    {{ $t('Selected items') }}
                                </h3>
                                <p class="text-xs text-text-subtle">{{ $t(rental ? 'The articles of this rental. Adjust the quantity or remove articles.' : 'Here you can see the items you have selected for the material issue. Adjust the quantity or remove items.') }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                <div class="text-lg font-bold tabular-nums leading-none text-text">{{ externMaterialIssueForm.articles?.length || 0 }}</div>
                                <div class="text-[11px] text-text-subtle">{{ $t('selected') }}</div>
                            </div>
                        </div>

                        <div class="min-h-0 flex-1 overflow-y-auto p-5">
                            <div v-if="usageError" class="mb-4 flex items-start justify-between gap-3 rounded-lg border border-warning-border bg-warning-surface px-3 py-2 text-xs text-warning">
                                <span>{{ $t(usageError) }}</span>
                                <button type="button" class="shrink-0 font-medium text-warning hover:text-warning" @click="usageError = null">
                                    <IconX class="h-4 w-4" />
                                </button>
                            </div>
                            <div v-if="externMaterialIssueForm.articles.length > 0" class="divide-y divide-border-subtle/80">
                                <div v-for="(article, index) in externMaterialIssueForm.articles" :key="index" :data-article-row="index" class="space-y-2 py-3">
                                  <div class="flex flex-col gap-3 2xl:flex-row 2xl:items-center 2xl:justify-between">
                                    <div class="flex w-full items-start gap-4">
                                        <!-- Single preview with zoom overlay -->
                                        <div v-if="article?.images?.length" class="shrink-0">
                                            <div class="group relative h-16 w-16 cursor-zoom-in overflow-hidden rounded-lg border border-border-subtle shadow-sm" @click="openLightbox(0, article.images)">
                                                <img :src="'/storage/' + article.images[0].image" :alt="article.images[0].alt || ''" class="block h-full w-full object-cover" @error="(e) => e.target.src = usePage().props.big_logo" />
                                                <div class="pointer-events-none absolute inset-0 grid place-items-center bg-black/0 transition group-hover:bg-black/30">
                                                    <component :is="IconWindowMaximize" class="h-4 w-4 text-white opacity-0 transition group-hover:opacity-100" />
                                                </div>
                                            </div>
                                        </div>

                                        <div class="min-w-0">
                                            <h4 class="text-sm font-semibold text-text flex items-center gap-1">
                                                {{ article.name }}
                                                <component :is="IconListDetails" class="h-4 w-4 text-text-subtle hover:text-text-muted" @click="articleForDetailModal = article" />
                                            </h4>
                                            <!-- gescannte Einzelstücke dieser Position -->
                                            <div v-if="article.pieces?.length" class="mt-1 flex flex-wrap items-center gap-1 text-xs text-text-muted">
                                                {{ $t('Pieces') }}:
                                                <span v-for="piece in article.pieces" :key="piece.id" class="inline-flex items-center gap-1 rounded-full border border-border-subtle bg-surface-sunken py-0.5 pl-2 pr-1 font-mono">
                                                    {{ pieceLabel(piece) }}
                                                    <button type="button" class="rounded-full hover:text-danger" :aria-label="$t('Remove piece {name}', { name: pieceLabel(piece) })" @click="detachPiece(article, piece.id)">
                                                        <IconX class="size-3" />
                                                    </button>
                                                </span>
                                            </div>
                                            <div class="mt-0.5 text-xs text-text-muted flex items-center gap-1">
                                                {{ props.planningDate ? $t('Available stock on date') : $t('Available stock in period') }}:
                                                <span v-if="!article.availableStockRequestIsLoading" class="tabular-nums inline-flex items-center gap-1" :class="{ 'text-success': (article.availableStock?.available ?? 0) > 0,
                                                  'text-danger': (article.availableStock?.available ?? 0) === 0
                                                }">{{ article.availableStock?.available ?? 0 }}
                                                  <button type="button" class="underline" @click="getArticleDataForUsage(article)">
                                                    <component :is="IconInfoCircle" class="h-3.5 w-3.5" stroke-width="1.5" />
                                                  </button>
                                                </span>
                                                <span v-else class="inline-flex items-center gap-1 text-text-subtle">
                                                    {{ $t('Fetching') }}
                                                    <component :is="IconLoader" class="h-3.5 w-3.5 animate-spin text-text-subtle" stroke-width="1.5" />
                                                </span>
                                            </div>
                                            <div v-if="article.quantity > (article.availableStock?.available ?? 0) && (props.planningDate || (externMaterialIssueForm.issue_date && externMaterialIssueForm.return_date))" class="mt-1 inline-flex items-center gap-1.5 rounded-md bg-danger-surface px-2 py-1 text-[11px] font-medium text-danger ring-1 ring-inset ring-danger-border">
                                                <span>{{ $t('Overbooking') }}</span>
                                                <button type="button" class="underline" @click="getArticleDataForUsage(article)">{{ $t('Details') }}</button>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-4 md:gap-6">
                                        <div class="w-28">
                                            <BaseInput :id="'article-quantity-' + index" type="number" v-model="article.quantity" :label="$t('Menge')" :input-classes="article.quantity > (article.availableStock?.available ?? 0) && externMaterialIssueForm.issue_date && externMaterialIssueForm.return_date ? '!border-danger !bg-danger-surface' : ''" />
                                        </div>
                                        <button type="button" class="rounded-md p-2 text-text-subtle hover:bg-surface-sunken hover:text-danger" @click="removeArticle(index)">
                                            <component :is="IconTrash" class="h-5 w-5" stroke-width="1.5" />
                                        </button>
                                    </div>
                                  </div>
                                    <IssuePositionPricing
                                        v-if="pricingEnabled"
                                        :article="article"
                                        :index="index"
                                        :price-mode="externMaterialIssueForm.price_mode"
                                        :line="pricingTotals.lines[index]"
                                        :error="externMaterialIssueForm.errors['articles.' + index + '.unit_price'] ?? ''"
                                    />
                                </div>
                            </div>
                            <div v-else>
                                <BaseAlertComponent :message="$t('No items selected')" type="info" class="text-center" />
                            </div>
                        </div>
                    </div>
                </div>
                <!-- /50-50 Raster -->

                <IssuePricingSummary
                    v-if="pricingEnabled && externMaterialIssueForm.articles.length > 0"
                    v-model:price-mode="externMaterialIssueForm.price_mode"
                    v-model:discount="externMaterialIssueForm.discount"
                    v-model:charges="externMaterialIssueForm.charges"
                    :totals="pricingTotals"
                />

                <!-- Sekundär: Sonderartikel (volle Breite) -->
                <div class="space-y-6">
                    <!-- Special items -->
                    <div class="rounded-2xl border border-border-subtle bg-white shadow-sm">
                        <div class="flex items-center justify-between gap-3 border-b border-border-subtle px-6 py-4 rounded-t-2xl">
                            <div>
                                <h3 class="text-base font-semibold text-text flex items-center gap-2">
                                    <span class="inline-block size-2 rounded-full bg-special-violet"></span>
                                    {{ $t('Special items') }}
                                </h3>
                                <p class="text-xs text-text-subtle">{{ $t('Add items that are not listed in the system.') }}</p>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="flex items-center gap-2 text-xs text-text-muted">
                                    <input type="checkbox" v-model="externMaterialIssueForm.special_items_done" class="h-4 w-4 rounded border-border text-special-violet focus:ring-accent-600" />
                                    <span>{{ $t('Special items done') }}</span>
                                </label>
                                <button type="button" class="inline-flex items-center gap-1 rounded-lg bg-special-violet px-3 py-1.5 text-xs font-semibold text-white hover:bg-special-violet" @click="addSpecialItem">
                                    <component :is="IconCirclePlus" class="h-3.5 w-3.5" />
                                    {{ $t('Add special article') }}
                                </button>
                            </div>
                        </div>

                        <div class="max-h-[26rem] overflow-y-auto p-6">
                            <div class="divide-y divide-dashed divide-border-subtle">
                                <div v-for="(article, index) in externMaterialIssueForm.special_items" :key="index" class="py-3">
                                    <div class="grid grid-cols-1 gap-4 md:grid-cols-9">
                                        <BaseInput :id="'special-article-name-' + index" type="text" v-model="article.name" :label="$t('Article Name')" class="md:col-span-6" />
                                        <BaseInput :id="'special-article-quantity' + index" type="number" v-model="article.quantity" :label="$t('Quantity')" class="md:col-span-2" />
                                        <div class="flex items-center justify-center">
                                            <button type="button" class="rounded-md p-2 text-text-subtle hover:bg-surface-sunken hover:text-danger" @click="removeSpecialArticle(index)">
                                                <component :is="IconTrash" class="h-5 w-5" stroke-width="1.5" />
                                            </button>
                                        </div>
                                        <BaseTextarea :id="'special-article-description-' + index" v-model="article.description" rows="1" :label="$t('Description')" class="md:col-span-9" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Verleih: Projekt und Mängel sind Nebensache und stehen deshalb hier unten -->
            <section v-if="rental" class="rounded-2xl border border-border-subtle bg-white shadow-sm">
                <div class="border-b border-border-subtle px-6 py-4 rounded-t-2xl">
                    <h2 class="text-base font-semibold text-text flex items-center gap-2">
                        <span class="inline-block size-2 rounded-full bg-text-subtle"></span>
                        {{ $t('Further details') }}
                    </h2>
                    <p class="text-xs text-text-subtle">{{ $t(externMaterialIssue?.id ? 'Optional: assign a project or note defects.' : 'Optional: assign a project.') }}</p>
                </div>
                <div class="p-6 space-y-6">
                    <div>
                        <template v-if="!selectedProject">
                            <ProjectSearch @project-selected="addProject" :get-first-last-event="true" :label="$t('Project assignment (optional)')" />
                        </template>
                        <div v-else>
                            <span class="text-xs font-medium text-text-subtle">{{ $t('Selected project') }}</span>
                            <div class="mt-1 flex items-center justify-between rounded-xl border border-accent-200 bg-accent-50 px-3 py-1">
                                <div class="text-sm font-semibold text-accent-700">{{ selectedProject.name }}</div>
                                <button type="button" class="text-xs font-medium text-accent-700 underline" @click="removeProject">
                                    {{ $t('Remove assignment') }}
                                </button>
                            </div>
                        </div>
                    </div>
                    <BaseTextarea v-if="externMaterialIssue?.id" id="return_remarks" v-model="externMaterialIssueForm.return_remarks" :label="$t('Defects after return')" />
                </div>
            </section>

            <!-- Files -->
            <section class="rounded-2xl border border-border-subtle bg-white shadow-sm">
                <div class="border-b border-border-subtle px-6 py-4 rounded-t-2xl bg-gradient-to-r from-success-surface via-success-surface to-transparent">
                    <h2 class="text-base font-semibold text-text flex items-center gap-2">
                        <span class="inline-block size-2 rounded-full bg-success"></span>
                        {{ $t(rental ? 'Files for the rental' : 'Files for material output') }}
                    </h2>
                </div>
                <div class="p-6 grid grid-cols-1 gap-6 md:grid-cols-2 items-stretch">
                    <div>
                        <button @click="$refs.externMaterialIssueFiles.click()" type="button" class="relative block w-full max-h-56 min-h-56 rounded-2xl border-2 border-dashed border-success-border/70 p-10 text-center hover:border-success-border focus:outline-hidden focus:ring-2 focus:ring-success focus:ring-offset-2">
                            <component :is="IconFile" class="mx-auto size-12 text-success" stroke-width="1" />
                            <span class="mt-2 block text-sm font-semibold text-success">{{ $t('Select file') }}</span>
                            <input @change="upload" class="hidden" ref="externMaterialIssueFiles" id="file" type="file" multiple />
                        </button>
                    </div>

                    <div class="rounded-xl border border-border-subtle bg-surface-sunken p-4 max-h-56 min-h-56 overflow-y-auto">
                        <div v-if="props.externMaterialIssue?.files?.length" class="space-y-2">
                            <div v-for="(file, index) in props.externMaterialIssue.files" :key="'existing-' + index" class="flex items-center gap-3 rounded-lg border border-border-subtle bg-white px-3 py-2">
                                <!-- Vorschau für Bilder UND PDFs, Klick öffnet den Viewer
                                     (Abnahme MAT-03 Ref. 1.16, gleiches Muster wie Projekt-Dokumente) -->
                                <FilePreview
                                    v-if="isImageFile(file.original_name) || isPdfFileName(file.original_name)"
                                    :src="issueFileUrl(file, true)"
                                    :name="file.original_name"
                                    :type="isPdfFileName(file.original_name) ? 'pdf' : 'image'"
                                    size="sm"
                                    class="shrink-0"
                                    @open="openAttachmentPreview(file)"
                                />
                                <div class="min-w-0 flex-1">
                                    <a :href="issueFileUrl(file)" target="_blank" download class="truncate text-sm font-medium text-accent-700 hover:underline">
                                        {{ file.original_name }}
                                    </a>
                                </div>
                                <button type="button" class="rounded-md p-1.5 text-text-subtle hover:bg-surface-sunken hover:text-danger" @click="removeFile(file.id)">
                                    <component :is="IconTrash" class="h-4 w-4" stroke-width="1.5" />
                                </button>
                            </div>
                        </div>

                        <div v-if="externMaterialIssueForm.files?.length" class="mt-3 space-y-2">
                            <div v-for="(file, index) in externMaterialIssueForm.files" :key="'new-' + index" class="flex items-center gap-3 rounded-lg border border-border-subtle bg-white px-3 py-2">
                                <!-- Thumbnail für neue Bilddateien -->
                                <div v-if="isImageFile(file.name || file.original_name) && filePreviewUrl(file)" class="shrink-0">
                                    <div class="overflow-hidden rounded border border-border-subtle shadow-sm" style="width: 40px; height: 40px;">
                                        <img :src="filePreviewUrl(file)" :alt="file.name || file.original_name" class="block h-full w-full object-cover" @error="(e) => e.target.src = usePage().props.big_logo" />
                                    </div>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h4 class="truncate text-sm font-medium">{{ file.name ?? file.original_name }}</h4>
                                    <p v-if="file.size" class="text-[11px] text-text-subtle">{{ (file.size / 1024 / 1024).toFixed(2) }} MB</p>
                                </div>
                                <button type="button" class="rounded-md p-1.5 text-text-subtle hover:bg-surface-sunken hover:text-danger" @click="externMaterialIssueForm.files.splice(index, 1)">
                                    <component :is="IconTrash" class="h-4 w-4" stroke-width="1.5" />
                                </button>
                            </div>
                        </div>

                        <div v-if="!props.externMaterialIssue?.files?.length && !externMaterialIssueForm.files?.length" class="grid h-full place-items-center text-xs text-text-subtle">
                            {{ $t('No files selected') }}
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Sticky Action Bar -->
        <div class="sticky bottom-0 z-40 mt-8 -mx-4 md:-mx-6 bg-gradient-to-t from-white via-white/80 to-transparent pt-4">
            <div class="mx-auto w-full px-4 md:px-6">
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border-subtle bg-white/90 p-3 backdrop-blur shadow-sm">
                    <div class="text-xs text-text-muted">
                        {{ $t('Selected') }}: <span class="font-medium">{{ externMaterialIssueForm.articles?.length || 0 }}</span> {{ $t('articles') }} • {{ $t('Files') }}: <span class="font-medium">{{ externMaterialIssueForm.files?.length || 0 }}</span>
                    </div>
                    <p v-if="externMaterialIssueForm.errors.articles" class="w-full text-xs text-danger" role="alert">{{ externMaterialIssueForm.errors.articles }}</p>
                    <FormButton :text="externMaterialIssue?.id ? $t('Update') : $t('Save')" :disabled="externMaterialIssueForm.processing || !externMaterialIssueForm.issue_date || !externMaterialIssueForm.return_date || isMaterialValueInvalid || isReturnDateBeforeIssueDate" type="submit" />
                </div>
            </div>
        </div>

        <!-- Single global Galleria for lightbox -->
        <Galleria
            v-if="displayCustom"
            v-model:activeIndex="activeIndex"
            v-model:visible="displayCustom"
            :value="lightboxImages"
            :responsiveOptions="responsiveOptions"
            :numVisible="7"
            :pt="{ mask: { onClick: onMaskClick } }"
            containerStyle="max-width: 850px"
            :circular="true"
            :fullScreen="true"
            :showItemNavigators="true"
            :showThumbnails="true"
        >
            <template #item="slotProps">
                <img :src="'/storage/' + slotProps.item.image" :alt="slotProps.item.alt || ''" style="width: 100%; max-height: 75vh; object-fit: contain; display: block" @error="(e) => e.target.src = usePage().props.big_logo" />
            </template>
            <template #thumbnail="slotProps">
                <img :src="'/storage/' + slotProps.item.image" :alt="slotProps.item.alt || ''" class="w-20 max-w-20" style="display: block" @error="(e) => e.target.src = usePage().props.big_logo" />
            </template>
        </Galleria>
    </form>

    <ArticleSearchFilterModal
        v-if="showArticleFilterModal"
        @close="showArticleFilterModal = false"
        @add-article="addArticleToIssue"
    />

    <SelectMaterialSetModal
        v-if="showSelectMaterialSetModal"
        @close="showSelectMaterialSetModal = false"
        @add-material-set="addMaterialSetToIssue"
    />

    <ApplyMaterialSetConfirmModal
        v-if="materialSetOverlaps.length"
        :overlaps="materialSetOverlaps"
        @close="closeApplyMaterialSetConfirm"
        @apply="confirmApplyMaterialSet"
    />

    <CopyFromMaterialIssueModal
        v-if="showCopyIssueModal"
        issue-type="extern"
        :exclude-issue-id="externMaterialIssueForm.id"
        @close="showCopyIssueModal = false"
        @copy-issue="addArticlesFromCopiedIssue"
    />

    <ArticleDetailModal :article="articleForDetailModal" v-if="articleForDetailModal" @close="articleForDetailModal = null" :show-button-for-edit-and-delete="false" />

    <ArticleUsageModal :details-for-modal="articleForUsageModal" v-if="articleForUsageModal" @close="articleForUsageModal = null" />

    <!-- Bild-/PDF-Viewer für Dateianhänge (Abnahme MAT-03 Ref. 1.16) -->
    <FileViewerModal
        v-if="attachmentPreview"
        :src="attachmentPreview.src"
        :name="attachmentPreview.name"
        :type="attachmentPreview.type"
        @close="attachmentPreview = null"
    />
</template>

<script setup>

import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import RoomSearch from "@/Components/SearchBars/RoomSearch.vue";
import UserSearch from "@/Components/SearchBars/UserSearch.vue";
import BaseAlertComponent from "@/Components/Alerts/BaseAlertComponent.vue";
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue";
import BaseTextarea from "@/Artwork/Inputs/BaseTextarea.vue";
import ArticleSearchFilterModal from "@/Pages/IssueOfMaterial/Components/ArticleSearchFilterModal.vue";
import ProjectSearch from "@/Components/SearchBars/ProjectSearch.vue";
import LastedProjects from "@/Artwork/LastedProjects.vue";
import FormButton from "@/Layouts/Components/General/Buttons/FormButton.vue";
import {router, useForm, usePage} from "@inertiajs/vue3";
import {computed, nextTick, onBeforeUnmount, onMounted, ref, watch} from "vue";
import debounce from "lodash.debounce";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import SelectMaterialSetModal from "@/Pages/IssueOfMaterial/Components/SelectMaterialSetModal.vue";
import ApplyMaterialSetConfirmModal from "@/Pages/IssueOfMaterial/Components/ApplyMaterialSetConfirmModal.vue";
import CopyFromMaterialIssueModal from "@/Pages/IssueOfMaterial/Components/CopyFromMaterialIssueModal.vue";
import InventoryFunctionBarFilter from "@/Artwork/Filter/InventoryFunctionBarFilter.vue";
import InventoryScanField from "@/Pages/Inventory/Identifiers/InventoryScanField.vue";
import IssuePositionPricing from "@/Pages/Inventory/Pricing/IssuePositionPricing.vue";
import IssuePricingSummary from "@/Pages/Inventory/Pricing/IssuePricingSummary.vue";
import {useInventoryPricing} from "@/Pages/Inventory/Pricing/useInventoryPricing.js";
import {issueTotals} from "@/Pages/Inventory/Pricing/inventoryPricing.js";
import {useIssueScan} from "@/Pages/Inventory/Identifiers/useIssueScan.js";
import {attachPiece, detachPiece, initialPieces, pieceLabel} from "@/Pages/IssueOfMaterial/Components/issuePieces.js";
import RentalCustomerPicker from "@/Pages/IssueOfMaterial/Components/RentalCustomerPicker.vue";
import {borrowerFromContact, isReleasedForRental, rentalTitle} from "@/Pages/IssueOfMaterial/Components/rentalDeskTools.js";
import {useInventoryIdentifiers} from "@/Pages/Inventory/Identifiers/useInventoryIdentifiers.js";
import {useTranslation} from "@/Composeables/Translation.js";
import axios from "axios";
import ArticleUsageModal from "@/Pages/Inventory/Components/Planning/ArticleUsageModal.vue";
import ArticleDetailModal from "@/Pages/Inventory/Components/Article/Modals/ArticleDetailModal.vue";
import FilePreview from "@/Artwork/Files/FilePreview.vue";
import FileViewerModal from "@/Artwork/Files/FileViewerModal.vue";
import Galleria from "primevue/galleria";
import {IconCircleCheck, IconCirclePlus, IconCopy, IconFile, IconInfoCircle, IconListDetails, IconLoader, IconPackages, IconScan, IconTrash, IconWindowMaximize, IconX} from "@tabler/icons-vue";

const $t = useTranslation()

const props = defineProps({
    externMaterialIssue: {
        type: Object,
        required: false,
        default: () => ({
            material_value: 0.00,
            name: '',
            issue_date: '',
            return_date: '',
            return_remarks: '',
            external_name: '',
            external_address: '',
            external_email: '',
            external_phone: '',
            files: [],
            articles: [],
            special_items: [],
            special_items_done: false,
            issued_by_id: null,
            project_id: null,
            project: null
        })
    },
    loadArticleFormBasket: {
        type: Boolean,
        required: false,
        default: false,
    },
    /** Verleih: eigener Aufbau (Ausleiher*in zuerst), nur freigegebene Artikel, kein Materialwert */
    rental: {
        type: Boolean,
        required: false,
        default: false,
    },
    planningDate: {
        type: String,
        required: false,
        default: null,
    },
    project: {
        type: Object,
        required: false,
        default: null,
    },
    firstEvent: {
        type: Object,
        required: false,
        default: null,
    },
    lastEvent: {
        type: Object,
        required: false,
        default: null,
    },
})


// Map articles and ensure pivot quantities are correctly assigned
const mapArticlesWithQuantity = (articles) => {
    if (!articles || !Array.isArray(articles)) return [];

    return articles.map(article => ({
        ...article,
        // Map pivot.quantity to quantity for form binding
        quantity: article.pivot?.quantity || article.quantity || 1,
        // gespeicherter Verleihpreis und Rabatt der Position
        unit_price: article.pivot?.unit_price ?? null,
        discount: article.pivot?.discount_type
            ? { name: article.pivot.discount_name, type: article.pivot.discount_type, value: Number(article.pivot.discount_value) }
            : null,
        // beim Scannen festgehaltene Einzelstücke der Position
        pieces: initialPieces(article, props.externMaterialIssue?.article_pieces),
        detailed_article_ids: initialPieces(article, props.externMaterialIssue?.article_pieces).map((piece) => piece.id),
        // Preserve pivot data for reference
        pivot: article.pivot
    }));
};

/**
 * Verleihpreise: neue Positionen übernehmen den aktuellen Preis des Artikels als Vorschlag.
 */
const { pricingEnabled, defaultPriceMode } = useInventoryPricing()
const rentalEnabled = computed(() => !!usePage().props.inventoryRentalEnabled)
const rentalCrmEnabled = computed(() => !!usePage().props.inventoryRentalCrm)
const crmContact = ref(props.externMaterialIssue?.crm_contact
    ? { id: props.externMaterialIssue.crm_contact.id, display_name: props.externMaterialIssue.crm_contact.display_name }
    : null)
const priceFieldsFor = (article) => ({
    unit_price: pricingEnabled.value && article?.pricing?.has_price ? article.pricing.effective : null,
    discount: null,
    pricing: article?.pricing ?? null,
})

const externMaterialIssueForm = useForm({
    id: props.externMaterialIssue.id ?? null,
    name: props.externMaterialIssue.name,
    material_value: props.externMaterialIssue.material_value,
    issue_date: props.externMaterialIssue.issue_date ? String(props.externMaterialIssue.issue_date).slice(0, 10) : '',
    return_date: props.externMaterialIssue.return_date ? String(props.externMaterialIssue.return_date).slice(0, 10) : '',
    return_remarks: props.externMaterialIssue.return_remarks,
    external_name: props.externMaterialIssue.external_name,
    external_address: props.externMaterialIssue.external_address,
    external_email: props.externMaterialIssue.external_email,
    external_phone: props.externMaterialIssue.external_phone,
    files: [], // New files to upload
    existing_files: props.externMaterialIssue?.files || [], // Keep track of existing files
    articles: mapArticlesWithQuantity(props.externMaterialIssue?.articles || []),
    special_items: props.externMaterialIssue?.special_items || [],
    special_items_done: props.externMaterialIssue?.special_items_done || false,
    issued_by_id: props.externMaterialIssue?.issued_by_id || null,
    project_id: props.externMaterialIssue?.project_id || null,
    // Shop-Anfrage, aus der diese Ausgabe entsteht (gilt mit dem Speichern als erledigt)
    // freie Positionen mit Betrag; charges_present zeigt dem Server, dass eine fehlende Liste "keine" heißt
    charges: (props.externMaterialIssue?.pricing?.charges ?? []).map((charge) => ({ ...charge })),
    charges_present: 1,
    // Kund*in aus dem CRM (optional) bzw. als Funduskund*in neu anlegen
    crm_contact_id: props.externMaterialIssue?.crm_contact_id ?? null,
    create_crm_contact: false,
    // Verleih-Marke: aus der Ausgabe, sonst für Ausgaben aus einer Shop-Anfrage vorbelegt
    is_rental: props.rental || Boolean(props.externMaterialIssue?.is_rental ?? props.externMaterialIssue?.shop_request_id),
    shop_request_id: props.externMaterialIssue?.shop_request_id ?? null,
    notify_shop_requester: !!props.externMaterialIssue?.shop_request_id && !!props.externMaterialIssue?.shop_request_has_email,
    price_mode: props.externMaterialIssue?.price_mode || defaultPriceMode.value,
    discount: props.externMaterialIssue?.discount_type
        ? {
            name: props.externMaterialIssue.discount_name,
            type: props.externMaterialIssue.discount_type,
            value: Number(props.externMaterialIssue.discount_value),
        }
        : null,
})

// gewählter CRM-Kontakt: Name, E-Mail, Telefon und Adresse kommen aus dem CRM und ersetzen die Eingaben
// Datum des Rechners: heute oder früher wird direkt ausgegeben, später reserviert (wie ExternalIssueService::store)
const startsLater = computed(() => {
    const now = new Date()
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`

    return String(externMaterialIssueForm.issue_date).slice(0, 10) > today
})
const overdueRentalsOfContact = ref(0)
const onCrmContactChange = (contact) => {
    crmContact.value = contact
    overdueRentalsOfContact.value = 0
    externMaterialIssueForm.crm_contact_id = contact?.id ?? null
    if (contact) {
        Object.assign(externMaterialIssueForm, borrowerFromContact(externMaterialIssueForm, { name: contact.display_name }))
        fillContactData(contact.id)
    }
}
// E-Mail, Telefon und Adresse aus den im CRM dafür gewählten Feldern
const fillContactData = async (contactId) => {
    try {
        const { data } = await axios.get(route('extern-issue-of-material.customer-contact', contactId), { skipErrorToast: true })
        // inzwischen ein anderer Kontakt gewählt: diese Antwort gehört nicht mehr dazu
        if (externMaterialIssueForm.crm_contact_id === contactId) {
            Object.assign(externMaterialIssueForm, borrowerFromContact(externMaterialIssueForm, data))
            if (!crmContact.value?.display_name && data.name) {
                crmContact.value = { id: contactId, display_name: data.name }
            }
            overdueRentalsOfContact.value = Number(data.overdue_rentals ?? 0)
        }
    } catch (error) {
        // ohne die Angaben bleibt es beim Namen
    }
}

// neue Ausleihe mit vorbelegtem Kontakt (Einstieg aus dem CRM): Angaben direkt aus dem CRM holen
if (props.rental && !props.externMaterialIssue?.id && externMaterialIssueForm.crm_contact_id) {
    fillContactData(externMaterialIssueForm.crm_contact_id)
}

const pricingTotals = computed(() => issueTotals(externMaterialIssueForm.articles, {
    priceMode: externMaterialIssueForm.price_mode,
    issueDate: externMaterialIssueForm.issue_date,
    returnDate: externMaterialIssueForm.return_date,
    discount: externMaterialIssueForm.discount,
    charges: externMaterialIssueForm.charges,
}))

const selectedProject = ref(
    props.externMaterialIssue?.project
    ?? (!props.externMaterialIssue?.id && props.project?.id ? props.project : null)
)

// Projektkontext (z. B. Projekt-Tab): Projekt und Zeitraum bei Neuanlage vorbelegen
if (!props.externMaterialIssue?.id && selectedProject.value) {
    externMaterialIssueForm.project_id = selectedProject.value.id ?? null
    if (!externMaterialIssueForm.name && selectedProject.value.name) {
        externMaterialIssueForm.name = selectedProject.value.name
    }
    const contextStart = props.firstEvent?.formatted_dates?.start_without_time ?? null
    const contextEnd = props.lastEvent?.formatted_dates?.end_without_time ?? null
    if (!externMaterialIssueForm.issue_date && contextStart) {
        externMaterialIssueForm.issue_date = contextStart
    }
    if (!externMaterialIssueForm.return_date && contextEnd) {
        externMaterialIssueForm.return_date = contextEnd
    }
}

// Merkt sich automatisch aus der Projektauswahl übernommene Werte — beim Wechsel der
// Projektzuordnung werden nur diese überschrieben (Abnahme Ref. 3.36), manuell
// geänderte Werte bleiben stehen
const autoFilled = ref({ name: null, issueDate: null, returnDate: null })

const releaseAutoFilledValues = () => {
    if (autoFilled.value.name !== null && externMaterialIssueForm.name === autoFilled.value.name) {
        externMaterialIssueForm.name = ''
    }
    if (autoFilled.value.issueDate !== null && externMaterialIssueForm.issue_date === autoFilled.value.issueDate) {
        externMaterialIssueForm.issue_date = ''
    }
    if (autoFilled.value.returnDate !== null && externMaterialIssueForm.return_date === autoFilled.value.returnDate) {
        externMaterialIssueForm.return_date = ''
    }
    autoFilled.value = { name: null, issueDate: null, returnDate: null }
}

// Auswahl aus der "Zuletzt geöffnete Projekte"-Kachelliste: die localStorage-Einträge
// tragen keine first_event/last_event-Daten — für die Zeitraum-Vorbelegung wie in der
// ProjectSearch-Schnellauswahl über die reguläre Projektsuche nachladen.
const addProjectFromRecent = async (project) => {
    let toAdd = project
    if (project?.name) {
        try {
            const {data} = await axios.post(route('project.scoutSearch'), {
                project_search: project.name,
                get_first_last_event: true,
                wantsJson: true,
            })
            const match = Array.isArray(data)
                ? data.find((p) => Number(p.id) === Number(project.id))
                : null
            if (match) toAdd = match
        } catch {
            /* Fallback: Rohdaten aus der Schnellauswahl übernehmen */
        }
    }
    addProject(toAdd)
}

const addProject = (project) => {
    selectedProject.value = project ?? null
    if (!project) return
    externMaterialIssueForm.project_id = project.id ?? null

    // Wechsel der Projektzuordnung: Werte des vorherigen Projekts freigeben,
    // damit die Vorbelegung unten neu greift
    releaseAutoFilledValues()

    // Name nur setzen, wenn leer
    if (!externMaterialIssueForm.name && project.name) {
        externMaterialIssueForm.name = project.name
        autoFilled.value.name = project.name
    }

    // Zeitraum aus erstem/letztem Termin vorbelegen — nur, wenn die Felder leer sind
    const startDate = project.first_event?.formatted_dates?.start_without_time ?? null
    const endDate = project.last_event?.formatted_dates?.end_without_time ?? null
    if (!externMaterialIssueForm.issue_date && startDate) {
        externMaterialIssueForm.issue_date = startDate
        autoFilled.value.issueDate = startDate
    }
    if (!externMaterialIssueForm.return_date && endDate) {
        externMaterialIssueForm.return_date = endDate
        autoFilled.value.returnDate = endDate
    }
}

const removeProject = () => {
    selectedProject.value = null
    externMaterialIssueForm.project_id = null
}

const showArticleFilterModal = ref(false)
const showSelectMaterialSetModal = ref(false)
const showCopyIssueModal = ref(false)
// Verleih: wer ihn anlegt, gibt in der Regel auch aus (änderbar)
const issueBy = ref(props.externMaterialIssue?.issued_by
    || (props.rental && !props.externMaterialIssue?.id ? usePage().props.auth?.user ?? null : null))
const scanFieldRef = ref(null)
const { scanningEnabled } = useInventoryIdentifiers()

// Artikel Pagination State (aligned with internal)
const articles = ref([])
const loadingMore = ref(false)
const isFetchingArticles = ref(false)
const scrollContainer = ref(null)
const loadMoreSentinel = ref(null)
let articleObserver = null
const hasMoreArticles = ref(true)
const paginationPage = ref(1)
const articleForDetailModal = ref(null);
const articleForUsageModal = ref(null);
// Translation key of the last usage-lookup error (shown inline in the selection panel).
const usageError = ref(null);
const articleSearchFilter = ref("");

const baskets = ref([]);
const isLoadingBaskets = ref(true);
const currentBasket = ref(1);

const isReturnDateBeforeIssueDate = computed(() => {
    if (!externMaterialIssueForm.issue_date || !externMaterialIssueForm.return_date) {
        return false
    }

    const issueDate = new Date(externMaterialIssueForm.issue_date)
    const returnDate = new Date(externMaterialIssueForm.return_date)

    return returnDate < issueDate
})

const conflicts = computed(() => {
    const arts = (externMaterialIssueForm?.articles ?? [])
    const hasPeriod = !!(externMaterialIssueForm?.issue_date && externMaterialIssueForm?.return_date)
    if (!hasPeriod) return []
    return arts
        .map((a, index) => {
            const available = a?.availableStock?.available ?? 0
            const wanted = Number(a?.quantity ?? 0)
            return wanted > available
                ? { index, id: a?.id ?? index, name: a?.name ?? ('#' + index), wanted, available }
                : null
        })
        .filter(Boolean)
})

const hasConflicts = computed(() => conflicts.value.length > 0)

// Wie StoreExternalIssueRequest: Pflichtfeld, 0 ist erlaubt, negative Werte nicht.
const isMaterialValueInvalid = computed(() => {
    const value = externMaterialIssueForm.material_value
    if (value === null || value === undefined || value === '') return true
    const numericValue = Number(value)
    return !Number.isFinite(numericValue) || numericValue < 0
})

// Server-side search: filtering happens in the API (name, category, subcategory),
// so the found list always mirrors what the server returns for the current term.
const filteredArticles = computed(() => articles.value)

// Lookup of already-selected article id -> chosen quantity, so the "Found Articles"
// cards can show a "selected · ×N" marker without scanning the array per card.
const selectedQuantityById = computed(() => {
    const map = {};
    for (const a of externMaterialIssueForm.articles) {
        if (a?.id != null) {
            map[a.id] = Number(a.quantity ?? 0);
        }
    }
    return map;
})

// Re-run the unified loader from page 1 on every search change. The current term
// is always read inside fetchArticles(), so search and pagination stay in sync
// (fixes the old client-side filter that only searched already-loaded pages).
const searchArticlesFromServer = debounce(() => {
    fetchArticles({ reset: true });
}, 300);

watch(articleSearchFilter, () => {
    searchArticlesFromServer();
})

// Scrollt zur ersten konfliktbehafteten Zeile und hebt sie kurz hervor
function scrollToFirstConflict () {
    if (!conflicts.value.length) return
    nextTick(() => {
        const idx = conflicts.value[0].index
        const el = document.querySelector(`[data-article-row="${idx}"]`) | null
        if (el) {
            el.scrollIntoView({ behavior: 'smooth', block: 'center' })
            el.classList.add('ring-2','ring-danger-border','rounded-xl')
            setTimeout(() => el.classList.remove('ring-2','ring-danger-border','rounded-xl'), 1400)
        }
    })
}

// Setzt alle Konflikt-Mengen auf „max. verfügbar“
function fixAllConflicts () {
    conflicts.value.forEach(c => {
        const art = externMaterialIssueForm.articles[c.index]
        if (!art) return
        const avail = Number(c.available ?? 0)
        art.quantity = Math.max(0, avail)
    })
}

const activeIndex = ref(0);
const responsiveOptions = ref([
    {
        breakpoint: '1024px',
        numVisible: 5
    },
    {
        breakpoint: '768px',
        numVisible: 3
    },
    {
        breakpoint: '560px',
        numVisible: 1
    }
]);
const displayCustom = ref(false);

const imageClick = (index) => {
    activeIndex.value = index;
    displayCustom.value = true;
};

const lightboxImages = ref([])

function openLightbox(startIndex, images) {
    lightboxImages.value = images || []
    // @ts-ignore
    activeIndex.value = startIndex || 0
    // @ts-ignore
    displayCustom.value = true
}



const onMaskClick = (e) => {
    if (e.target === e.currentTarget) {
        displayCustom.value = false
    }
}


const addSpecialItem = () => {
    externMaterialIssueForm.special_items.push({
        id: null,
        name: '',
        quantity: 1
    })
}

const removeSpecialArticle = (index) => {
    externMaterialIssueForm.special_items.splice(index, 1)
}

// piece: gescanntes Einzelstück (optional). Rückgabe false = das Stück hängt schon an der Position.
const addArticleToIssue = (article, piece = null) => {
    // Check if the article is already in the array
    const existingArticleIndex = externMaterialIssueForm.articles.findIndex(
        (a) => a.id === article.id
    );
    if (piece && existingArticleIndex !== -1) {
        // ein Stück zählt einmal: die Menge wächst nur, wenn sie für die Stücke nicht mehr reicht
        const attached = attachPiece(externMaterialIssueForm.articles[existingArticleIndex], piece);
        if (attached) {
            checkAvailableStock();
        }
        return attached;
    }
    if (existingArticleIndex === -1) {
        // Article doesn't exist, add it
        externMaterialIssueForm.articles.push({
            id: article.id,
            name: article.name,
            description: article.description,
            quantity: 1,
            ...priceFieldsFor(article),
            availableStock: 0,
            availableStockRequestIsLoading: true,
            detailedArticleQuantities:
                article.detailed_article_quantities || [],
            category: article.category || null,
            subCategory: article.sub_category || null,
            images: article.images || [],
            properties: article.properties || [],
            room: article.room || null,
            manufacturer: article.manufacturer || null,
            status_values: article.status_values || [],
            pieces: [],
            detailed_article_ids: [],
        });
        if (piece) {
            attachPiece(externMaterialIssueForm.articles[externMaterialIssueForm.articles.length - 1], piece);
        }
    } else {
        // Article already selected → clicking it again increases the quantity by 1.
        const existingArticle =
            externMaterialIssueForm.articles[existingArticleIndex];
        existingArticle.quantity = Number(existingArticle.quantity ?? 0) + 1;
        if (!existingArticle.availableStock) {
            existingArticle.availableStock = 0;
            existingArticle.availableStockRequestIsLoading = true;
        }
    }

    // after add check the available stock
    checkAvailableStock();
    return true;
};

// Verleih: ein gescannter Artikel ohne Freigabe für den Verleih wird nicht hinzugefügt
const { addScannedArticle } = useIssueScan(
    addArticleToIssue,
    (article) => (props.rental && !isReleasedForRental(article) ? 'This article is not released for rental.' : null)
);

// Set-Anwendung mit Rückfrage: Überschneiden sich Set-Artikel mit bereits gewählten,
// entscheidet der Nutzer im Modal, ob die Set-Mengen addiert werden.
const pendingMaterialSet = ref(null)
const materialSetOverlaps = ref([])

const addMaterialSetToIssue = (materialSet) => {
    const overlaps = (materialSet.items ?? [])
        .filter((item) => item.article?.id)
        .filter((item) => externMaterialIssueForm.articles.some((a) => a.id === item.article.id))
        .map((item) => ({
            id: item.article.id,
            name: item.article.name,
            existingQuantity: Number(externMaterialIssueForm.articles.find((a) => a.id === item.article.id)?.quantity ?? 0),
            setQuantity: item.quantity || 1,
        }))

    if (overlaps.length > 0) {
        pendingMaterialSet.value = materialSet
        materialSetOverlaps.value = overlaps
        return
    }

    applyMaterialSetToIssue(materialSet, false)
}

const applyMaterialSetToIssue = (materialSet, additive) => {
    for (const item of materialSet.items ?? []) {
        // Items gelöschter Artikel haben keine article-Relation mehr
        if (!item.article?.id) continue;
        const existingArticle = externMaterialIssueForm.articles.find((a) => a.id === item.article.id)

        if (!existingArticle) {
            externMaterialIssueForm.articles.push({
                id: item.article.id,
                name: item.article.name,
                description: item.article.description,
                quantity: item.quantity || 1,
                ...priceFieldsFor(item.article),
                availableStock: 0,
                availableStockRequestIsLoading: true,
            })
        } else if (additive) {
            existingArticle.quantity = Number(existingArticle.quantity ?? 0) + (item.quantity || 1)
        }
    }
    checkAvailableStock()
}

const confirmApplyMaterialSet = (additive) => {
    if (pendingMaterialSet.value) {
        applyMaterialSetToIssue(pendingMaterialSet.value, additive)
    }
    closeApplyMaterialSetConfirm()
}

const closeApplyMaterialSetConfirm = () => {
    pendingMaterialSet.value = null
    materialSetOverlaps.value = []
}

// Übernimmt alle Artikel einer anderen Materialausgabe mit deren Mengen
// (pivot.quantity). Bereits ausgewählte Artikel werden aufsummiert.
const addArticlesFromCopiedIssue = (issue) => {
    for (const article of issue?.articles ?? []) {
        if (!article?.id) continue;
        const copiedQuantity = Number(article.pivot?.quantity ?? 1);
        const existingArticleIndex = externMaterialIssueForm.articles.findIndex(
            (a) => a.id === article.id
        );

        if (existingArticleIndex === -1) {
            externMaterialIssueForm.articles.push({
                id: article.id,
                name: article.name,
                description: article.description,
                quantity: copiedQuantity,
                ...priceFieldsFor(article),
                availableStock: 0,
                availableStockRequestIsLoading: true,
                detailedArticleQuantities: article.detailed_article_quantities || [],
                category: article.category || null,
                subCategory: article.subCategory || article.sub_category || null,
                images: article.images || [],
                properties: article.properties || [],
                room: article.room || null,
                manufacturer: article.manufacturer || null,
                status_values: article.status_values || [],
            });
        } else {
            const existingArticle = externMaterialIssueForm.articles[existingArticleIndex];
            existingArticle.quantity = Number(existingArticle.quantity ?? 0) + copiedQuantity;
        }
    }

    checkAvailableStock();
};

// Single source of truth for the "Found Articles" list. ALWAYS sends the current
// search term + date window, so paging (reset:false) stays filtered exactly like
// the initial search (reset:true).
const fetchArticles = async ({ reset = false } = {}) => {
    if (isFetchingArticles.value) return;
    if (!reset && !hasMoreArticles.value) return;

    isFetchingArticles.value = true;
    loadingMore.value = true;

    if (reset) {
        paginationPage.value = 1;
        hasMoreArticles.value = true;
    }

    const search = (articleSearchFilter.value || '').trim();

    try {
        const response = await axios.get(route('inventory.articles.api', {
            page: paginationPage.value,
            search: search || undefined,
            start_date: externMaterialIssueForm.issue_date || undefined,
            end_date: externMaterialIssueForm.return_date || undefined,
            rental_only: props.rental ? 1 : undefined,
        }));

        const paginator = response.data.articles;
        const incoming = paginator.data || [];

        if (reset) {
            articles.value = incoming;
        } else {
            for (const article of incoming) {
                if (!articles.value.some((a) => a.id === article.id)) {
                    articles.value.push(article);
                }
            }
        }

        hasMoreArticles.value = !!paginator.next_page_url;
        paginationPage.value = (paginator.current_page ?? paginationPage.value) + 1;
    } catch (e) {
        console.error('Fehler beim Laden der Artikel:', e);
    }
    loadingMore.value = false;
    isFetchingArticles.value = false;
}

// Thin wrappers so existing callers (date watcher, filter bar) don't need to change.
const loadMoreArticles = () => fetchArticles({ reset: false })
const reloadArticlesWithNewFilter = () => fetchArticles({ reset: true })

const getArticleDataForUsage = async (article) => {
    const startDate = props.planningDate || externMaterialIssueForm.issue_date;
    const endDate = props.planningDate || externMaterialIssueForm.return_date;
    if (!article?.id || !startDate || !endDate) {
        return;
    }

    usageError.value = null;

    // The usage detail endpoint iterates day by day and caps the range at one
    // year. Catch this client-side so the user gets a clear hint instead of a
    // silent 422.
    const dayDiff = Math.abs((new Date(endDate).getTime() - new Date(startDate).getTime()) / 86400000);
    if (dayDiff > 366) {
        usageError.value = 'The period is too large for the usage details (max. 1 year). Please narrow the period.';
        return;
    }

    article.availableStockRequestIsLoading = true;
    try {
        const response = await axios.get(route('inventory.articles.usage'), {
            params: {
                article_id: article.id,
                start_date: startDate,
                end_date: endDate,
            }
        });
        // Die Nutzungsdaten werden im Modal angezeigt
        articleForUsageModal.value = response.data.data;
    } catch (error) {
        usageError.value = 'Usage details could not be loaded.';
        console.error('Fehler beim Abrufen der Artikel-Nutzungsdaten:', error);
    } finally {
        article.availableStockRequestIsLoading = false;
    }
};

const removeArticle = (index) => {
    externMaterialIssueForm.articles.splice(index, 1)
}
const emits = defineEmits(['close', 'saved'])

// Verhindert, dass Enter in einem Eingabefeld das Formular (und damit Speichern) auslöst.
// Textareas bleiben ausgenommen, damit Zeilenumbrüche weiterhin möglich sind.
const preventEnterSubmit = (event) => {
    if (event.target?.tagName !== 'TEXTAREA') {
        event.preventDefault();
    }
};

// Nutzdaten-Vergleich für die Verwerfen-Rückfrage im Wrapper-Modal (Abnahme Ref. 3.7):
// bewusst OHNE availableStock/availableStockRequestIsLoading — die schreiben die
// asynchronen Verfügbarkeits-Requests in die Form-Artikel, form.isDirty wäre damit
// immer true, ohne dass der User etwas geändert hat
const dirtyComparableState = () => JSON.stringify({
    name: externMaterialIssueForm.name,
    project: externMaterialIssueForm.project_id ?? null,
    materialValue: externMaterialIssueForm.material_value,
    issueDate: externMaterialIssueForm.issue_date,
    returnDate: externMaterialIssueForm.return_date,
    returnRemarks: externMaterialIssueForm.return_remarks,
    external: [
        externMaterialIssueForm.external_name,
        externMaterialIssueForm.external_address,
        externMaterialIssueForm.external_email,
        externMaterialIssueForm.external_phone,
    ],
    issuedBy: issueBy.value?.id ?? null,
    specialItems: (externMaterialIssueForm.special_items ?? []).map((s) => [s.name, s.quantity]),
    specialItemsDone: externMaterialIssueForm.special_items_done,
    articles: (externMaterialIssueForm.articles ?? []).map((a) => [a.id, Number(a.quantity), a.unit_price ?? null, a.discount ?? null]),
    pricing: [externMaterialIssueForm.price_mode, externMaterialIssueForm.discount],
    newFiles: externMaterialIssueForm.files.length,
    existingFiles: (externMaterialIssueForm.existing_files ?? []).length,
})

let initialDirtySnapshot = ''
onMounted(() => {
    initialDirtySnapshot = dirtyComparableState()
})

defineExpose({
    submit: () => submit(),
    isDirty: () => dirtyComparableState() !== initialDirtySnapshot,
})

const submit = () => {

    // Create a list of existing file IDs to preserve them during update
    if (props.externMaterialIssue?.files) {
        externMaterialIssueForm.existing_file_ids = props.externMaterialIssue.files.map(file => file.id)
    }

    if (issueBy.value) {
        externMaterialIssueForm.issued_by_id = issueBy.value.id
    } else {
        externMaterialIssueForm.issued_by_id = null
    }

    // Verleih ohne eigene Bezeichnung: er heißt nach der ausleihenden Person
    if (props.rental && !String(externMaterialIssueForm.name ?? '').trim()) {
        externMaterialIssueForm.name = rentalTitle($t('Rental'), externMaterialIssueForm.external_name)
    }

    // unvollständige freie Positionen (ohne Text oder Betrag) nicht mitschicken
    externMaterialIssueForm.charges = (externMaterialIssueForm.charges ?? [])
        .filter((charge) => String(charge.name ?? '').trim() !== '' && Number(charge.amount) > 0);

    if(props.externMaterialIssue?.id){
        // Use post instead of patch for better file upload handling
        externMaterialIssueForm._method = 'PATCH'
        externMaterialIssueForm.post(route('extern-issue-of-material.update', props.externMaterialIssue.id), {
            onSuccess: () => {
                clearConsumedBasket()
                emits('saved')
                emits('close')
            }
        })
    } else {
        externMaterialIssueForm.post(route('extern-issue-of-material.store'), {
            onSuccess: () => {
                clearConsumedBasket()
                emits('saved')
                emits('close')
            }
        })
    }
}


const checkAvailableStock = async () => {
    const startDate = props.planningDate || externMaterialIssueForm.issue_date;
    const endDate = props.planningDate || externMaterialIssueForm.return_date;

    if (!startDate || !endDate || externMaterialIssueForm.articles.length === 0) {
        return
    }

    const ids = externMaterialIssueForm.articles.map(a => a.id).filter(Boolean)
    for (const article of externMaterialIssueForm.articles) {
        article.availableStockRequestIsLoading = true
        article.availableStock = null
        article.overbooked = false
    }

    try {
        const response = await axios.post(
            route('inventory.articles.available-stock.batch'),
            {
                article_ids: ids,
                type: 'extern',
                issue_id: externMaterialIssueForm?.id || null,
                start_date: startDate,
                end_date: endDate,
            }
        )

        const resultMap = response.data.data

        for (const article of externMaterialIssueForm.articles) {
            const stock = resultMap[article.id]

            article.availableStockRequestIsLoading = false
            article.availableStock = stock

            if (article.quantity && stock && stock.available < article.quantity) {
                article.overbooked = true
            }
        }

    } catch (error) {
        console.error('Fehler bei Verfügbarkeitsabfrage (Batch):', error)
        for (const article of externMaterialIssueForm.articles) {
            article.availableStockRequestIsLoading = false
            article.availableStock = null
            article.overbooked = false
        }
    }
}

const upload = (event) => {
    const files = event.target.files
    if (files.length > 0) {
        for (let i = 0; i < files.length; i++) {
            externMaterialIssueForm.files.push(files[i])
        }
    }
}

const removeFile = (id) => {
    router.delete(route('extern-issue-of-material.file.delete', id), {
        onSuccess: () => {
            // Update both the form files and the original files array
            if (props.externMaterialIssue && props.externMaterialIssue.files) {
                props.externMaterialIssue.files = props.externMaterialIssue.files.filter(file => file.id !== id)
            }
        }
    })
}

const selectIssueBy = (user) => {
    issueBy.value = user
}

// Helper function to check if file is an image based on extension
const isImageFile = (filename) => {
    if (!filename) return false;
    const extension = filename.split('.').pop()?.toLowerCase();
    const imageExtensions = ['png', 'jpe', 'jpeg', 'jpg', 'gif', 'bmp', 'ico', 'tiff', 'tif', 'svg', 'svgz'];
    return imageExtensions.includes(extension);
};

const isPdfFileName = (filename) => (filename || '').split('.').pop()?.toLowerCase() === 'pdf';

// Anhänge liegen auf der privaten Disk; inline=1 für die Bild-/PDF-Vorschau.
const issueFileUrl = (file, inline = false) => route('extern-issue-of-material.file.download', {
    externalIssue: file.external_issue_id ?? props.externMaterialIssue?.id,
    externalIssueFile: file.id,
    ...(inline ? { inline: 1 } : {}),
});

// Bild-/PDF-Vorschau für gespeicherte Anhänge (Abnahme MAT-03 Ref. 1.16)
const attachmentPreview = ref(null);
const openAttachmentPreview = (file) => {
    attachmentPreview.value = {
        src: issueFileUrl(file, true),
        name: file.original_name,
        type: isPdfFileName(file.original_name) ? 'pdf' : 'image',
    };
};

// Helper function to create preview URL for file objects
const filePreviewUrl = (file) => {
    if (!file) return null;
    try {
        return URL.createObjectURL(file);
    } catch (error) {
        console.error('Error creating file preview URL:', error);
        return null;
    }
};


watch(
    () => [externMaterialIssueForm.issue_date, externMaterialIssueForm.return_date],
    debounce(() => {
        checkAvailableStock()
        reloadArticlesWithNewFilter()
    }, 300)
)

onMounted(() => {
    if((props.externMaterialIssue?.articles?.length ?? 0) > 0){
        checkAvailableStock()
    }
    fetchArticles({ reset: true })

    if (props.loadArticleFormBasket){
        loadBaskets();
    }

    // Auto-load the next page as the user scrolls the found-articles list to its
    // end. Replaces the manual "load more" button; also fires when the sentinel is
    // already visible, so short result sets fill up automatically too.
    nextTick(() => {
        if (!loadMoreSentinel.value || !scrollContainer.value) return;
        articleObserver = new IntersectionObserver((entries) => {
            if (entries[0]?.isIntersecting && hasMoreArticles.value && !isFetchingArticles.value) {
                fetchArticles({ reset: false });
            }
        }, { root: scrollContainer.value, rootMargin: '250px' });
        articleObserver.observe(loadMoreSentinel.value);
    });
})

onBeforeUnmount(() => {
    if (articleObserver) {
        articleObserver.disconnect();
        articleObserver = null;
    }
})

const loadBaskets = async () => {
    try {
        const response = await axios
            .get(route("inventory.product_basket.get_baskets"))
            .then((res) => res.data);

        baskets.value = response?.baskets ?? [];

        // Fallback für currentBasket, falls nötig
        if (!baskets.value.find(b => b.id === currentBasket.value) && baskets.value.length) {
            currentBasket.value = baskets.value[0].id;
        }

        // Automatisch den eigenen Warenkorb übernehmen — die API liefert nur
        // die Baskets des eingeloggten Users (eine feste ID gibt es nicht).
        const ownBasket = baskets.value.find(b => b.id === currentBasket.value) ?? baskets.value[0];
        if (ownBasket) {
            addBasketArticlesToIssue(ownBasket);
        }
    } catch (e) {
        console.error(e);
        baskets.value = [];
    } finally {
        isLoadingBaskets.value = false;
    }
};

function mapBasketArticleToIssueArticle(ba) {
    const art = ba?.article ?? {};
    return {
        id: art.id,
        name: art.name,
        description: art.description,
        quantity: Number(ba?.quantity ?? 1),                 // Menge aus dem Basket
        total_quantity: art.quantity,                        // Gesamtbestand für Detailmodal
        is_detailed_quantity: art.is_detailed_quantity,
        ...priceFieldsFor(art),
        availableStock: 0,
        availableStockRequestIsLoading: true,
        detailed_article_quantities: art.detailed_article_quantities ?? [],
        category: art.category ?? null,
        subCategory: art.sub_category ?? null,               // camelCase
        sub_category: art.sub_category ?? null,              // snake_case Kompatibilität
        images: art.images ?? [],
        properties: art.properties ?? [],
        room: art.room ?? null,
        manufacturer: art.manufacturer ?? null,
        status_values: art.status_values ?? [],
    };
}

function addBasketArticlesToIssue(basket) {
    if (!basket?.basket_articles?.length) return;

    for (const ba of basket.basket_articles) {
        const art = ba?.article;
        if (!art?.id) continue;

        const idx = externMaterialIssueForm.articles.findIndex(a => a.id === art.id);

        if (idx === -1) {
            // Neu aufnehmen mit der in Basket hinterlegten Menge
            externMaterialIssueForm.articles.push(mapBasketArticleToIssueArticle(ba));
        } else {
            // Bereits vorhanden → Menge aufsummieren
            const addQty = Number(ba?.quantity ?? 1);
            externMaterialIssueForm.articles[idx].quantity = Number(externMaterialIssueForm.articles[idx].quantity ?? 0) + addQty;

            // Falls Felder bisher minimal waren, fehlende Felder nachziehen
            const enriched = mapBasketArticleToIssueArticle(ba);
            externMaterialIssueForm.articles[idx] = {
                ...enriched,
                // eigene Menge behalten (bereits gemerged)
                quantity: externMaterialIssueForm.articles[idx].quantity,
                // bereits ggf. geladene availableStock-Flags respektieren
                availableStock: externMaterialIssueForm.articles[idx].availableStock ?? enriched.availableStock,
                availableStockRequestIsLoading: true,
            };
        }
    }

    // Verfügbarkeiten nachziehen
    checkAvailableStock();

    // Der Korb wird erst nach ERFOLGREICHEM Speichern der Ausgabe geleert —
    // beim Abbrechen bleiben die Artikel im Warenkorb erhalten.
    pendingBasketClearId.value = basket.id;
}

const pendingBasketClearId = ref(null);

function clearConsumedBasket() {
    if (!pendingBasketClearId.value) return;
    router.post(route("inventory.product_basket.remove_articles", {productBasket: pendingBasketClearId.value}), {
        basket_id: pendingBasketClearId.value
    });
    pendingBasketClearId.value = null;
}

</script>

<style scoped>

</style>
