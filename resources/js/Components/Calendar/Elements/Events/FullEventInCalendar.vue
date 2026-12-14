<template>
    <div
        :style="{
      minHeight: isHeightFull ? '100%' : (totalHeight - heightSubtraction(event)) * heightZoom + 'px',
      backgroundColor: eventBgColor,
      '--event-contrast-color': eventTextColor,
      zoom: contentZoom,
      lineHeight: innerLineHeight,
      /* Multi-Edit-Auswahlring (accent + dunkle Außenlinie) und/oder
         Hervorhebungs-Innenring — kombiniert in containerBoxShadow */
      boxShadow: containerBoxShadow
    }"
        class="group/singleEvent rounded-lg border transition-[border,background-color] duration-150"
        :class="[
      event.occupancy_option ? 'event-disabled' : '',
      // Zustandsdarstellung statt Deckkraft: hervorgehoben = Außenrahmen (Innenring
      // via boxShadow), nicht relevant = 7%-Fläche + gestrichelter Rahmen + fixe Textfarbe
      isEmphasized ? 'border-[rgba(0,0,0,0.18)]' : (isDimmed ? 'border-dashed border-border text-[#3F424A]' : 'border-black/5'),
      isHeightFull ? 'h-full' : (expandDays ? '' : 'h-full'),
      pageProps.auth.user.calendar_daily_view ? 'overflow-y-auto' : '',
      // Tagesansicht (Container event): schmale Kacheln (überlappende Termine) blenden
      // unter 10rem Details aus (Info-Icon); zusätzlich Höhen-Container (Kachelhöhe =
      // Termindauer, per Wrapper fix): niedrige Kacheln zeigen die Statusleiste nur als Farbstreifen.
      // Wochenansicht (Container tile): schmale Raumspalten stapeln nur einspaltig,
      // alle Infos und das Kontextmenü bleiben direkt sichtbar
      isInDailyView ? '[container:event/size] overflow-x-hidden' : (adaptToTileWidth ? '@container/tile overflow-x-hidden' : ''),
      multiEdit ? 'relative' : 'cursor-pointer'
    ]"
        :data-chain-id="event.processChainId || null"
        @mouseenter="highlightChain(event.processChainId, true)"
        @mouseleave="highlightChain(event.processChainId, false)"
        @click="onTileClick"
    >
        <!-- Multi-Edit Overlay -->
        <!-- Klick bubbelt zum Event-Wrapper in BaseCalendar (onEventClick), der die Auswahl toggelt -->
        <div
            v-if="checkIfMultiEditIsEnabled"
            class="absolute inset-0 z-10 rounded-lg hidden group-hover/singleEvent:flex items-center justify-center"
            :class="event.considerOnMultiEdit ? '!flex bg-accent-200/50' : 'bg-accent-600/35'"
        >
            <div v-if="event.considerOnMultiEdit" class="bg-white rounded-md p-0.5">
                <component :is="IconSquareCheckFilled" class="size-6 text-accent-600" />
            </div>

            <!-- wirkliche Checkbox bleibt, nur optisch versteckt -->
            <input
                v-model="event.considerOnMultiEdit"
                aria-describedby="candidates-description"
                name="candidates"
                type="checkbox"
                :id="event.id"
                class="input-checklist hidden"
                @change="changeMultiEditCheckbox(event.id, event.considerOnMultiEdit, event.roomId, event.start, event.end)"
            />
        </div>

        <!-- Status-Leiste oben (kompakt) -->
        <!-- Niedrige Tagesansicht-Kachel (< 5rem): nur Farbstreifen, Text im title -->
        <div
            v-if="event.isPlanning && !event.hasVerification"
            class="w-full rounded-t-lg bg-accent-600 px-2 py-1 text-[10px] font-lexend text-white select-none [@container_event_(height_<_5rem)]:h-1 [@container_event_(height_<_5rem)]:py-0"
            :title="$t('Planned Event')"
        >
            <span class="[@container_event_(height_<_5rem)]:hidden">{{ $t('Planned Event') }}</span>
        </div>
        <div
            v-else-if="event.hasVerification"
            class="w-full rounded-t-lg bg-special-orange px-2 py-1 text-[10px] font-lexend text-white select-none [@container_event_(height_<_5rem)]:h-1 [@container_event_(height_<_5rem)]:py-0"
            :title="$t('Verification requested')"
        >
            <span class="[@container_event_(height_<_5rem)]:hidden">{{ $t('Verification requested') }}</span>
        </div>

        <!-- Projektgruppen-Balken (nur wenn display_project_groups aktiv UND Projekt einer Gruppe zugeordnet ist) -->
        <div
            v-if="calSettings.display_project_groups && event.project?.isInGroup && event.project?.group && event.project?.group.length > 0 && !event.project?.isGroup"
            class="w-full rounded-t-lg px-2 py-1 border-b border-black/15"
            :style="{
                backgroundColor: event.project.group[0].color ? event.project.group[0].color + '40' : 'transparent'
            }"
        >
            <div class="flex items-center gap-1.5 min-w-0">
                <a
                    :href="getEditHref(event.project.group[0].id)"
                    class="block w-full min-w-0 hover:text-accent-700 hover:underline underline-offset-2 transition ease-in-out duration-200"
                    @mouseenter="showProjectGroupTooltipHandler"
                    @mouseleave="hideProjectGroupTooltip"
                >
                    <span ref="projectGroupNameSpan" :class="[expandDays ? 'break-words' : 'truncate', 'block w-full font-semibold text-xs text-black']">
                        {{ event.project.group[0].name }}
                    </span>
                    <Teleport to="body">
                        <div
                            v-if="isProjectGroupNameTruncated && showProjectGroupNameTooltip"
                            class="fixed z-[9999] pointer-events-none"
                            :style="{ top: projectGroupTooltipPosition.top + 'px', left: projectGroupTooltipPosition.left + 'px' }"
                        >
                            <div class="rounded-lg bg-surface-inverse px-4 py-0.5 text-[14px] text-white whitespace-nowrap">
                                {{ event.project.group[0].name }}
                            </div>
                        </div>
                    </Teleport>
                </a>
            </div>
        </div>

        <!-- Projektname: eigener Balken oberhalb des Events -->
        <div
            v-if="event.project?.name && event.project?.id"
            class="w-full px-2 py-1 border-b border-black/15"
            :style="{
                backgroundColor: event.project?.isGroup && event.project?.color ? event.project.color + '40' : 'transparent'
            }"
        >
            <div
                class="flex items-center gap-1.5 min-w-0"
                :style="{
                  color: event.project?.isGroup ? 'black' : eventTextColor
                }"
            >
                <!-- Projekt-Status Punkt (fixe Größe) -->
                <div
                    v-if="calSettings.project_status && event.project?.status"
                    class="group relative shrink-0 flex-none size-3.5 min-w-3.5 min-h-3.5 rounded-full border"
                    :style="{ backgroundColor: event?.project?.status?.color + '33', borderColor: event?.project?.status?.color }"
                    title=""
                >
                    <div class="absolute hidden group-hover:block top-5 z-99">
                        <div class="rounded-full bg-surface-inverse px-4 py-0.5 text-[14px] text-white">
                            {{ event?.project?.status?.name }}
                        </div>
                    </div>
                </div>

                <!-- Terminart-Abkürzung vor dem Projektnamen, wenn kein Terminname angezeigt wird -->
                <span
                    v-if="!displaysEventName && event.eventType?.abbreviation"
                    class="shrink-0 font-semibold text-xs opacity-80"
                >
                    {{ event.eventType.abbreviation }}:
                </span>

                <!-- Projektname als Link, einzeilig mit Tooltip bei Trunkierung -->
                <a
                    :href="getEditHref(event.project?.id)"
                    class="relative group flex-1 min-w-0 hover:text-accent-700 hover:underline underline-offset-2 transition ease-in-out duration-200"
                    @mouseenter="showTooltip"
                    @mouseleave="hideTooltip"
                >
                    <span ref="projectNameSpan" :class="[expandDays ? 'break-words' : 'truncate', 'block w-full font-semibold text-xs']">
                        {{ event.project?.name }}
                    </span>
                    <Teleport to="body">
                        <div
                            v-if="isNameTruncated && showProjectNameTooltip"
                            class="fixed z-[9999] pointer-events-none"
                            :style="{ top: tooltipPosition.top + 'px', left: tooltipPosition.left + 'px' }"
                        >
                            <div class="rounded-lg bg-surface-inverse px-4 py-0.5 text-[14px] text-white whitespace-nowrap">
                                {{ event.project?.name }}
                            </div>
                        </div>
                    </Teleport>
                </a>
            </div>
        </div>
        <!-- CONTENT: Detailliert ab mittlerem Zoom -->
        <div v-if="showFullContent" class="relative grid grid-cols-1 md:grid-cols-3 gap-x-3 px-2.5 py-2 @max-[10rem]/event:grid-cols-1! @max-[10rem]/event:px-1.5 @max-[10rem]/tile:grid-cols-1! @max-[10rem]/tile:px-1.5">
            <!-- Linke 2/3 Spalte (schmale Kachel: volle Breite, rechts Platz für das Kontextmenü) -->
            <div class="col-span-2 min-w-0 @max-[10rem]/event:col-span-1! @max-[10rem]/event:pr-5 @max-[10rem]/tile:col-span-1! @max-[10rem]/tile:pr-5">
                <div class="flex items-start">
                    <!-- Text-Block -->
                    <div
                        class="min-w-0 flex-1"
                        :style="{ color: eventTextColor }"
                    >
                        <!-- Kopfzeile -->
                        <div class="relative space-y-0.5">
                            <div v-if="false" class="flex items-center gap-1.5 min-w-0">
                                <!-- Projekt-Status Punkt -->
                                <div
                                    v-if="calSettings.project_status && event.project?.status"
                                    class="group relative shrink-0 flex-none size-3.5 min-w-3.5 min-h-3.5 rounded-full border"
                                    :style="{ backgroundColor: event?.project?.status?.color + '33', borderColor: event?.project?.status?.color }"
                                    title=""
                                >
                                    <div class="absolute hidden group-hover:block top-5 z-99">
                                        <div class="rounded-full bg-surface-inverse px-4 py-0.5 text-[14px] text-white">
                                            {{ event?.project?.status?.name }}
                                        </div>
                                    </div>
                                </div>

                                <!-- Projektname (Link) -->
                                <a
                                    v-if="event.project?.name && event.project?.id"
                                    :href="getEditHref(event.project?.id)"
                                    class="relative group flex-1 min-w-0 hover:text-accent-700 hover:underline underline-offset-2 transition ease-in-out duration-200"
                                >
                                  <span ref="projectNameSpan" :class="['block w-full font-semibold', isProjectNameLong ? 'text-[13px] leading-4 two-line-clamp' : 'truncate text-sm']">
                                    {{ event.project?.name }}
                                  </span>
                                  <div v-if="isNameTruncated" class="absolute hidden group-hover:block top-5 left-0 z-50 w-42">
                                    <div class="rounded-lg bg-surface-inverse px-4 py-0.5 text-[14px] text-white">
                                      {{ event.project?.name }}
                                    </div>
                                  </div>
                                </a>
                            </div>

                            <!-- Artists -->
                            <div v-if="calSettings.project_artists && event.project?.artistNames" :class="[expandDays ? 'break-words' : 'truncate', 'text-xs/5 font-bold']">
                                <ProjectArtistNames :text="event.project?.artistNames" :linked-artists="event.project?.linkedArtists ?? []" />
                            </div>

                            <!-- Eventname -->
                            <div
                                v-if="displaysEventName"
                                :class="[expandDays ? 'break-words' : 'truncate', 'relative text-xs/4 font-semibold']"
                                @mouseenter="showEventNameTooltipHandler"
                                @mouseleave="hideEventNameTooltip"
                            >
                                <span ref="eventNameSpan" :class="[expandDays ? 'break-words' : 'truncate', 'block w-full']">
                                    {{ eventNameLabel }}
                                </span>
                                <Teleport to="body">
                                    <div
                                        v-if="isEventNameTruncated && showEventNameTooltipFlag"
                                        class="fixed z-[9999] pointer-events-none"
                                        :style="{ top: eventNameTooltipPosition.top + 'px', left: eventNameTooltipPosition.left + 'px' }"
                                    >
                                        <div class="rounded-lg bg-surface-inverse px-4 py-0.5 text-[14px] text-white whitespace-nowrap">
                                            {{ eventNameLabel }}
                                        </div>
                                    </div>
                                </Teleport>
                            </div>

                            <!-- Terminstatus (Anzeigeeinstellung "Terminstatus ausgeschrieben", eigene Zeile unter dem Terminnamen) -->
                            <div
                                v-if="showEventStatusName && !project && showDetailRows"
                                class="flex items-center gap-1.5 text-xs/5 min-w-0 @max-[10rem]/event:hidden"
                            >
                                <span
                                    class="size-2.5 shrink-0 rounded-full border"
                                    :style="{ backgroundColor: event.eventStatus.color + '33', borderColor: event.eventStatus.color }"
                                ></span>
                                <span :class="[expandDays ? 'break-words' : 'truncate', 'subpixel-antialiased opacity-90']">
                                    {{ event.eventStatus.name }}
                                </span>
                            </div>

                            <!-- Eventtyp (nur ausgeschrieben, wenn kein Name sichtbar ist) + Projekt-State-Indicator rechts -->
                            <div
                                v-if="showFullEventTypeName || (calSettings.project_status && event.projectStateColor)"
                                class="flex items-center justify-between"
                            >
                                <div
                                    v-if="showFullEventTypeName"
                                    :class="[expandDays ? 'break-words' : 'truncate', 'text-xs/5 opacity-90 min-w-0 flex-1']"
                                    @mouseenter="showEventTypeTooltipHandler"
                                    @mouseleave="hideEventTypeTooltip"
                                >
                                    <span ref="eventTypeSpan" :class="[expandDays ? 'break-words' : 'truncate', 'block w-full']">
                                        {{ event?.eventType?.name }}
                                    </span>
                                    <Teleport to="body">
                                        <div
                                            v-if="isEventTypeTruncated && showEventTypeTooltipFlag"
                                            class="fixed z-[9999] pointer-events-none"
                                            :style="{ top: eventTypeTooltipPosition.top + 'px', left: eventTypeTooltipPosition.left + 'px' }"
                                        >
                                            <div class="rounded-lg bg-surface-inverse px-4 py-0.5 text-[14px] text-white whitespace-nowrap">
                                                {{ event?.eventType?.name }}
                                            </div>
                                        </div>
                                    </Teleport>
                                </div>
                                <div v-if="calSettings.project_status && event.projectStateColor" class="ml-auto pl-2">
                                    <div :class="[event.projectStateColor, zoom_factor <= 0.8 ? 'border-2' : 'border-4']" class="rounded-full"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Einlass (Anzeigeeinstellung "Einlass", nur Starttag-Kachel, nicht bei kleinem Zoom) -->
                        <div
                            v-if="showAdmissionTime && !project && showDetailRows"
                            class="mt-0.5 flex items-center gap-1.5 text-xs/5 @max-[10rem]/event:hidden"
                        >
                            <component
                                :is="IconDoorEnter"
                                class="size-3.5 shrink-0"
                                stroke-width="2"
                                :style="{ color: eventTextColor }"
                            />
                            <span class="text-xs/[18px] subpixel-antialiased whitespace-nowrap" :style="{ color: eventTypeTextColor }">
                                {{ $t('Admission') }} {{ event.admission_time }}
                            </span>
                        </div>

                        <!-- Ticketverkauf (Artwork-Tickets, nur freigegebene Termine, nur Starttag); Klick öffnet die Gästeliste -->
                        <button
                            v-if="ticketSales && !project && zoom_factor >= 0.8"
                            type="button"
                            class="mt-0.5 flex cursor-pointer items-center gap-1.5 rounded text-xs/5 hover:underline underline-offset-2"
                            :title="ticketSalesLabel"
                            @click.stop="showTicketDetails = true"
                        >
                            <component
                                :is="IconTicket"
                                class="size-3.5 shrink-0"
                                stroke-width="2"
                                :style="{ color: eventTextColor }"
                            />
                            <span
                                class="text-xs/[18px] subpixel-antialiased tabular-nums whitespace-nowrap"
                                :class="ticketSales.cancelled ? 'line-through' : ''"
                                :style="{ color: eventTypeTextColor }"
                            >
                                {{ ticketSales.sold }} / {{ ticketSales.capacity }}
                            </span>
                        </button>

                        <!-- Zeit/Optionen Zeile -->
                        <div class="mt-0.5 flex items-center gap-1.5 text-xs/5 @max-[10rem]/tile:flex-wrap!" :class="[isSameDay && !project && !atAGlance ? 'flex-nowrap' : 'flex-wrap']">
                            <component
                                :is="IconRepeat"
                                v-if="calSettings.repeating_events && event.is_series"
                                class="size-3.5 shrink-0"
                                stroke-width="2"
                                :style="{ color: eventTextColor }"
                            />
                            <span v-if="event.processChainId" class="inline-flex shrink-0" :title="chainTitle">
                                <IconRoute class="size-3.5" stroke-width="2" :style="{ color: eventTextColor }" />
                            </span>
                            <component
                                :is="IconClock"
                                v-if="!event.allDay && isSameDay"
                                class="size-3.5 shrink-0"
                                stroke-width="2"
                                :style="{ color: eventTextColor }"
                            />
                            <div
                                class="subpixel-antialiased min-w-0 @max-[10rem]/event:truncate"
                                :class="[zoom_factor >= 1 ? 'text-xs/[18px]' : '', isSameDay && !project && !atAGlance ? 'whitespace-nowrap' : '']"
                                :style="{ color: eventTypeTextColor }"
                            >
                                <!-- gleicher Tag -->
                                <template v-if="isSameDay && !project && !atAGlance">
                                    <span v-if="event.allDay">{{ $t('Full day') }}</span>
                                    <span v-else>{{ resolvedFormattedDates.startTime + ' - ' + resolvedFormattedDates.endTime }}</span>
                                </template>

                                <!-- mehrtägig -->
                                <template v-else>
                                  <span v-if="event.allDay">
                                    <template v-if="atAGlance && isSameDay">
                                      {{ $t('Full day') }}, {{ resolvedFormattedDates.start_without_year }}
                                    </template>
                                    <template v-else>
                                      {{ $t('Full day') }}, {{ resolvedFormattedDates.start_without_year }} - {{ resolvedFormattedDates.end_without_year }}
                                    </template>
                                  </span>
                                                    <span v-else>
                                    <template v-if="!isSameDay">
                                      <span class="text-danger pr-0.5">!</span>
                                      {{ resolvedFormattedDates.startDateTime_without_year  + ' - ' +  resolvedFormattedDates.endDateTime_without_year }}
                                    </template>
                                    <template v-else>
                                      <template v-if="atAGlance">
                                        {{ resolvedFormattedDates.startDateTime_without_year + ' - ' + resolvedFormattedDates.endTime }}
                                      </template>
                                      <template v-else>
                                        {{ resolvedFormattedDates.startTime + ' - ' + resolvedFormattedDates.endTime }}
                                      </template>
                                    </template>
                                  </span>
                                </template>
                            </div>

                            <!-- Options -->
                            <div v-if="event.option_string && calSettings.options" class=" text-xs/5 @max-[10rem]/event:hidden @max-[10rem]/tile:basis-full">
                                <span
                                    v-if="!atAGlance && isSameDay"
                                    class="text-xs/[18px] font-medium subpixel-antialiased"
                                    :style="{ lineHeight: innerLineHeight, fontSize: innerFontSize }"
                                >
                                  , {{ event.option_string }}
                                </span>
                                                <span v-else class="text-xs/[18px] font-medium subpixel-antialiased ml-0.5">
                                  ({{ event.option_string.charAt(7) }})
                                </span>
                            </div>
                        </div>

                        <!-- Schmale Tagesansicht-Kachel: alles außer Name + Zeit steckt hinter dem Info-Icon -->
                        <component
                            v-if="isInDailyView"
                            :is="IconInfoCircle"
                            class="mt-1 hidden size-5 cursor-pointer @max-[10rem]/event:block"
                            stroke-width="1.5"
                            :style="{ color: eventTextColor }"
                            @click.stop="toggleSmallZoomTooltip"
                        />

                        <!-- Projektleiter -->
                        <div
                            v-if="calSettings.project_management && event?.project?.leaders?.length > 0"
                            class="mt-2 -ml-1.5 @max-[10rem]/event:hidden"
                        >
                            <div v-if="event?.project?.leaders && !project && showDetailRows" class="ml-2 flex flex-wrap items-center gap-1">
                                <span v-if="showCreatorLeaderLabels" class="text-[10px] font-semibold opacity-80">{{ $t('PM:') }}</span>
                                <UserPopoverTooltip
                                    v-for="user in event?.project?.leaders?.slice(0,3)"
                                    :key="'leader-'+user.id"
                                    :user="user"
                                    lazy-load
                                    width="5"
                                    height="5"
                                />
                                <div v-if="event?.project?.leaders.length >= 4" class="ml-1">
                                    <!-- Float mit Portal, damit die Liste nicht am overflow der Kalenderzelle abgeschnitten wird -->
                                    <Menu as="div" class="relative">
                                        <Float
                                            portal
                                            strategy="fixed"
                                            flip
                                            :offset="6"
                                            placement="bottom-start"
                                            enter="transition ease-out duration-150"
                                            enter-from="opacity-0 scale-95"
                                            enter-to="opacity-100 scale-100"
                                            leave="transition ease-in duration-100"
                                            leave-from="opacity-100 scale-100"
                                            leave-to="opacity-0 scale-95"
                                        >
                                            <MenuButton class="rounded-full focus:outline-none">
                                                <div class="flex h-5 w-5 items-center justify-center rounded-full bg-black text-[11px] font-semibold text-white">
                                                    +{{ event?.project?.leaders.length - 3 }}
                                                </div>
                                            </MenuButton>
                                            <MenuItems class="z-[10000] w-72 rounded-lg bg-surface-inverse py-1 ring-1 ring-black/5 focus:outline-none">
                                                <MenuItem v-for="user in event?.project?.leaders" :key="'menu-'+user.id" v-slot="{ active }">
                                                    <Link
                                                        href="#"
                                                        :class="[active ? ' ' : 'text-text-subtle', 'group flex items-center px-4 py-2 text-sm subpixel-antialiased']"
                                                    >
                                                        <img class="h-5 w-5 rounded-full" :src="user.profile_photo_url" alt="" />
                                                        <span class="ml-4">{{ user.first_name }} {{ user.last_name }}</span>
                                                    </Link>
                                                </MenuItem>
                                            </MenuItems>
                                        </Float>
                                    </Menu>
                                </div>
                            </div>
                        </div>

                        <!-- Terminersteller*in (Anzeigeeinstellung "Terminersteller*in") -->
                        <div
                            v-if="calSettings.show_event_creator && event?.created_by && !project && showDetailRows"
                            class="mt-1 ml-0.5 flex flex-wrap items-center gap-1 @max-[10rem]/event:hidden"
                        >
                            <span v-if="showCreatorLeaderLabels" class="text-[10px] font-semibold opacity-80">{{ $t('Creator:') }}</span>
                            <UserPopoverTooltip
                                :user="event.created_by"
                                lazy-load
                                width="5"
                                height="5"
                            />
                        </div>

                        <!-- Beschreibung -->
                        <div
                            v-if="calSettings.description"
                            class="mt-2 @max-[10rem]/event:hidden"
                            :style="{ color: eventTypeTextColor }"
                        >
                            <EventNoteComponent :event="event" />
                        </div>
                    </div>

                </div>
            </div>

            <!-- Rechte 1/3 Spalte: Properties + Aktionen. Schmale Kachel: Kontextmenü oben rechts
                 über der Kachel; Properties/Timeline in der Wochenansicht als Zeile unter dem Text,
                 in der Tagesansicht im Info-Tooltip -->
            <div class="pt-1 flex flex-col justify-start items-end @max-[10rem]/event:pt-0 @max-[10rem]/tile:flex-row @max-[10rem]/tile:flex-wrap @max-[10rem]/tile:items-center @max-[10rem]/tile:justify-start @max-[10rem]/tile:gap-2">
                <!-- Kontext-Menü -->
                <div class="opacity-0 group-hover/singleEvent:opacity-100 transition-opacity duration-150 @max-[10rem]/event:absolute @max-[10rem]/event:top-2 @max-[10rem]/event:right-0.5 @max-[10rem]/tile:absolute @max-[10rem]/tile:top-2 @max-[10rem]/tile:right-0.5">
                    <BaseMenu has-no-offset :dots-color="calSettings.high_contrast ? 'text-white' : ''" white-menu-background class="cursor-pointer">
                        <BaseMenuItem white-menu-background v-if="event?.isPlanning && !event.hasVerification && canManageVerification && !requestOnlyApproves" @click="SendEventToVerification" :icon="IconLock" :title="directBookingOnly ? 'Confirm as fixed event' : 'Request verification'" />
                        <BaseMenuItem white-menu-background v-if="event?.isPlanning && event.hasVerification && canManageVerification" @click="cancelVerification" :icon="IconLockOpen" title="Withdraw verification request" />
                        <BaseMenuItem white-menu-background v-if="canApprove" @click="approveRequest" :icon="IconChecks" :title="event.hasVerification ? 'Approve verification' : 'Approve'" />
                        <BaseMenuItem white-menu-background v-if="!directBookingOnly && event.hasVerification && verifierForEventTypIds?.includes(event.eventType?.id)" @click="showRejectEventVerificationModal = true" :icon="IconCircleX" title="Reject verification" />

                        <BaseMenuItem white-menu-background v-if="event.occupancy_option && !event.isPlanning && (isRoomAdmin || hasAdminRole)" @click="$emit('acceptRoomRequest', event)" :icon="IconChecks" title="Accept room request" />
                        <BaseMenuItem white-menu-background @click="$emit('editEvent', event)" :icon="IconEdit" title="edit" />
                        <BaseMenuItem white-menu-background v-if="canStartEventChain" @click="calendarStartEventChain(event)" :icon="IconRoute" title="Create event chain" />
                        <!-- „Untertermin anlegen“ entfernt (12/2026): Untertermine sind Altbestand, bestehende werden nur noch
                             angezeigt und bearbeitet. Offener Punkt: Untertermine ganz ablösen (siehe SubEvent-Model). -->
                        <BaseMenuItem white-menu-background v-if="isRoomAdmin || isCreator || hasAdminRole || can('create events without request') || (event.isPlanning && can('can edit planning calendar'))" @click="$emit('showDeclineEventModal', event)" :icon="IconX" title="Decline event" />
                        <BaseMenuItem white-menu-background v-if="(isRoomAdmin || isCreator || hasAdminRole || can('create events without request') || (event.isPlanning && can('can edit planning calendar'))) && (event.is_series || event.series_id)" @click="deleteSeriesEvents" :icon="IconTrash" title="Delete all series events" />
                        <BaseMenuItem white-menu-background v-if="(isRoomAdmin || isCreator || hasAdminRole || can('create events without request') || (event.isPlanning && can('can edit planning calendar'))) && (event.is_series || event.series_id)" @click="showEditSeriesModal = true" :icon="IconEdit" title="Edit all series events" />
                        <BaseMenuItem white-menu-background v-if="(can('can edit planning calendar') || hasAdminRole) && !event.isPlanning" @click="showConvertToPlanningModal = true" :icon="IconCalendarPlus" title="Convert to planned event" />
                        <BaseMenuItem white-menu-background v-if="isRoomAdmin || isCreator || hasAdminRole || can('create events without request') || (event.isPlanning && can('can edit planning calendar'))" @click="$emit('openConfirmModal', event, 'main')" :icon="IconTrash" title="Delete" />
                        <BaseMenuItem white-menu-background v-if="event.hasTimelines && (can('create events without request') || hasAdminRole)" @click="showCreateTimelinePresetModal = true" :icon="IconDeviceFloppy" title="Save timeline as preset" />
                        <BaseMenuItem white-menu-background @click="showSearchTimelinePresetModal = true" :icon="IconFileImport" title="Import timeline preset" />
                    </BaseMenu>
                </div>

                <!-- Timeline Icon: direkt unter dem Kontextmenü statt unten rechts, dort liegt
                     beim Hovern der „+"-Button der Zelle (CalendarDayRow) darüber -->
                <div
                    v-if="calSettings.show_timeline"
                    class="mb-2 cursor-pointer @max-[10rem]/event:hidden @max-[10rem]/tile:mb-0"
                    data-no-edit-click
                    @click="openTimelineModal"
                >
                    <component
                        :is="IconTimeline"
                        class="size-5"
                        stroke-width="1.5"
                        :style="{
                            color: event.hasTimelines
                                ? eventTextColor
                                : (calSettings.high_contrast
                                    ? eventTextColor + '80'
                                    : undefined)
                        }"
                        :class="!event.hasTimelines && !calSettings.high_contrast ? 'text-gray-400' : ''"
                    />
                </div>

                <!-- Properties als Icons (nur Anzeige, dürfen vom „+"-Button kurz verdeckt werden) -->
                <div class="grid grid-cols-5 md:grid-cols-2 gap-2 @max-[10rem]/event:hidden @max-[10rem]/tile:flex @max-[10rem]/tile:flex-wrap @max-[10rem]/tile:gap-1.5">
                    <div v-for="property in event.eventProperties" :key="property.id" class="col-span-1 group/property relative">
                        <PropertyIcon
                            :name="property.icon"
                            class="size-3.5 opacity-90"
                            :style="{ color: eventTextColor }"
                        />
                        <div class="absolute hidden group-hover/property:block bottom-full left-1/2 -translate-x-1/2 mb-1 z-50 whitespace-nowrap">
                            <div class="rounded-lg bg-surface-inverse px-3 py-1 text-xs text-white">
                                {{ property.name }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- CONTENT: Kompakte Ansicht bei kleinem Zoom mit Info-Icon -->
        <div
            v-else
            class="flex h-full items-center gap-2 px-2.5 py-2"
            :class="[zoom_factor < 0.6 ? 'justify-center' : '']"
        >
            <div class="flex items-center gap-1.5">
                <component
                    :is="IconInfoCircle"
                    class="size-6 cursor-pointer flex-shrink-0"
                    stroke-width="1.5"
                    @click.stop="toggleSmallZoomTooltip"
                />
                <div class="w-16 max-w-16 text-left" v-if="zoom_factor > 0.4">
                    <div v-if="calSettings.event_name && event.eventName" class="truncate text-xs">
                        {{ event.eventName }}
                    </div>
                    <a
                        v-if="event.project && event.project?.id"
                        :href="getEditHref(event.project?.id)"
                        class="block truncate text-xs hover:underline underline-offset-2"
                    >
                        {{ event.project?.name }}
                    </a>
                </div>
            </div>

        </div>

        <!-- Teleport: Vollständiges Event-Div als Tooltip (Info-Icon bei kleinem Zoom bzw. schmaler Kachel in der Tagesansicht) -->
        <Teleport to="body">
            <div
                v-if="showSmallZoomTooltip"
                class="fixed z-[9999]"
                :style="{ top: smallZoomTooltipPosition.top + 'px', left: smallZoomTooltipPosition.left + 'px' }"
            >
                <div
                    class="w-[280px] rounded-lg shadow-xl ring-1 ring-black/10 bg-white"
                    @click.stop
                >
                    <!-- Vollständiges Event-Rendering wie bei normalem Zoom -->
                    <div
                        :style="{
                            backgroundColor: eventBgColor,
                        }"
                        class="rounded-lg border border-black/5"
                    >
                        <!-- Status-Leiste oben -->
                        <div v-if="event.isPlanning && !event.hasVerification" class="w-full rounded-t-lg bg-accent-600 px-2 py-1 text-[10px] font-lexend text-white select-none">
                            {{ $t('Planned Event') }}
                        </div>
                        <div v-else-if="event.hasVerification" class="w-full rounded-t-lg bg-special-orange px-2 py-1 text-[10px] font-lexend text-white select-none">
                            {{ $t('Verification requested') }}
                        </div>

                        <!-- Projektgruppen-Balken -->
                        <div
                            v-if="calSettings.display_project_groups && event.project?.isInGroup && event.project?.group && event.project?.group.length > 0 && !event.project?.isGroup"
                            class="w-full px-2 py-1 border-b border-black/15"
                            :style="{ backgroundColor: event.project.group[0].color ? event.project.group[0].color + '40' : 'transparent' }"
                        >
                            <a
                                :href="getEditHref(event.project.group[0].id)"
                                class="block w-full min-w-0 hover:text-accent-700 hover:underline underline-offset-2"
                                @mouseenter="showProjectGroupTooltipHandler"
                                @mouseleave="hideProjectGroupTooltip"
                            >
                                <span ref="projectGroupNameSpan" class="block w-full truncate font-semibold text-xs text-black">
                                    {{ event.project.group[0].name }}
                                </span>
                            </a>
                        </div>

                        <!-- Projektname-Balken -->
                        <div
                            v-if="event.project?.name && event.project?.id"
                            class="w-full px-2 py-1 border-b border-black/15"
                            :style="{ backgroundColor: event.project?.isGroup && event.project?.color ? event.project.color + '40' : 'transparent' }"
                        >
                            <div class="flex items-center gap-1.5 min-w-0">
                                <div
                                    v-if="calSettings.project_status && event.project?.status"
                                    class="shrink-0 flex-none size-3.5 rounded-full border"
                                    :style="{ backgroundColor: event?.project?.status?.color + '33', borderColor: event?.project?.status?.color }"
                                ></div>
                                <a
                                    :href="getEditHref(event.project?.id)"
                                    class="flex-1 min-w-0 hover:text-accent-700 hover:underline underline-offset-2"
                                >
                                    <span class="block w-full truncate font-semibold text-xs">{{ event.project?.name }}</span>
                                </a>
                            </div>
                        </div>

                        <!-- Content -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-x-3 px-2.5 py-2">
                            <div class="col-span-2">
                                <div class="flex items-start gap-2">
                                    <div
                                        v-if="!calSettings.high_contrast"
                                        class="w-[4px] rounded-sm mt-[2px] self-stretch"
                                        :style="{ backgroundColor: getColorBasedOnUserSettings }"
                                    ></div>
                                    <div
                                        class="min-w-0 flex-1"
                                        :style="{ color: eventTextColor }"
                                    >
                                        <div class="relative space-y-0.5">
                                            <!-- Artists -->
                                            <div v-if="calSettings.project_artists && event.project?.artistNames" class="truncate text-xs/5 font-bold">
                                                <ProjectArtistNames :text="event.project?.artistNames" :linked-artists="event.project?.linkedArtists ?? []" />
                                            </div>
                                            <!-- Eventname -->
                                            <div v-if="calSettings.event_name && event.eventName" class="truncate text-xs/4 font-semibold">
                                                {{ event.eventName }}
                                            </div>
                                            <!-- Terminstatus (Anzeigeeinstellung "Terminstatus ausgeschrieben") -->
                                            <div v-if="showEventStatusName" class="flex items-center gap-1.5 text-xs/5 min-w-0">
                                                <span
                                                    class="size-2.5 shrink-0 rounded-full border"
                                                    :style="{ backgroundColor: event.eventStatus.color + '33', borderColor: event.eventStatus.color }"
                                                ></span>
                                                <span class="truncate subpixel-antialiased opacity-90">{{ event.eventStatus.name }}</span>
                                            </div>
                                            <!-- Eventtyp -->
                                            <div class="flex items-center justify-between">
                                                <div
                                                    class="truncate text-xs/5 opacity-90 min-w-0 flex-1"
                                                    @mouseenter="showEventTypeTooltipHandler"
                                                    @mouseleave="hideEventTypeTooltip"
                                                >
                                                    <span ref="eventTypeSpan" class="block w-full truncate">
                                                        {{ event?.eventType?.name }}
                                                    </span>
                                                </div>
                                                <div v-if="calSettings.project_status && event.projectStateColor" class="ml-2">
                                                    <div :class="[event.projectStateColor, 'border-2']" class="rounded-full"></div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Einlass (Anzeigeeinstellung "Einlass", nur Starttag) -->
                                        <div v-if="showAdmissionTime" class="mt-0.5 flex items-center gap-1.5 text-xs/5">
                                            <component
                                                :is="IconDoorEnter"
                                                class="size-3.5 shrink-0"
                                                stroke-width="2"
                                            />
                                            <span class="subpixel-antialiased">{{ $t('Admission') }} {{ event.admission_time }}</span>
                                        </div>

                                        <!-- Ticketverkauf (Artwork-Tickets) -->
                                        <button
                                            v-if="ticketSales"
                                            type="button"
                                            class="mt-0.5 flex cursor-pointer items-center gap-1.5 text-xs/5 hover:underline underline-offset-2"
                                            @click.stop="showTicketDetails = true"
                                        >
                                            <component
                                                :is="IconTicket"
                                                class="size-3.5 shrink-0"
                                                stroke-width="2"
                                            />
                                            <span class="subpixel-antialiased">{{ ticketSalesLabel }}</span>
                                        </button>

                                        <!-- Zeit -->
                                        <div class="mt-0.5 flex items-center gap-1.5 text-xs/5 flex-wrap">
                                            <component
                                                :is="IconRepeat"
                                                v-if="calSettings.repeating_events && event.is_series"
                                                class="size-3.5 shrink-0"
                                                stroke-width="2"
                                            />
                                            <span v-if="event.processChainId" class="inline-flex shrink-0" :title="chainTitle">
                                                <IconRoute class="size-3.5" stroke-width="2" />
                                            </span>
                                            <component
                                                :is="IconClock"
                                                v-if="!event.allDay && isSameDay"
                                                class="size-3.5 shrink-0"
                                                stroke-width="2"
                                            />
                                            <div class="subpixel-antialiased">
                                                <template v-if="isSameDay">
                                                    <span v-if="event.allDay">{{ $t('Full day') }}</span>
                                                    <span v-else>{{ resolvedFormattedDates.startTime + ' - ' + resolvedFormattedDates.endTime }}</span>
                                                </template>
                                                <template v-else>
                                                    <span v-if="event.allDay">
                                                        {{ $t('Full day') }}, {{ resolvedFormattedDates.start_without_year }} - {{ resolvedFormattedDates.end_without_year }}
                                                    </span>
                                                    <span v-else>
                                                        <span class="text-danger pr-0.5">!</span>
                                                        {{ resolvedFormattedDates.startDateTime_without_year + ' - ' + resolvedFormattedDates.endDateTime_without_year }}
                                                    </span>
                                                </template>
                                            </div>
                                            <div v-if="event.option_string && calSettings.options" class="text-xs/5">
                                                , {{ event.option_string }}
                                            </div>
                                        </div>

                                        <!-- Projektleiter -->
                                        <div v-if="calSettings.project_management && event?.project?.leaders?.length > 0" class="mt-2 -ml-1.5">
                                            <div class="ml-2 flex flex-wrap items-center gap-1">
                                                <span v-if="showCreatorLeaderLabels" class="text-[10px] font-semibold opacity-80">{{ $t('PM:') }}</span>
                                                <UserPopoverTooltip
                                                    v-for="user in event?.project?.leaders?.slice(0,3)"
                                                    :key="'tooltip-leader-'+user.id"
                                                    :user="user"
                                                    lazy-load
                                                    width="5"
                                                    height="5"
                                                />
                                                <div v-if="event?.project?.leaders.length >= 4" class="ml-1 text-xs">
                                                    +{{ event?.project?.leaders.length - 3 }}
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Terminersteller*in (Anzeigeeinstellung "Terminersteller*in") -->
                                        <div v-if="calSettings.show_event_creator && event?.created_by" class="mt-1 ml-0.5 flex flex-wrap items-center gap-1">
                                            <span v-if="showCreatorLeaderLabels" class="text-[10px] font-semibold opacity-80">{{ $t('Creator:') }}</span>
                                            <UserPopoverTooltip
                                                :user="event.created_by"
                                                lazy-load
                                                width="5"
                                                height="5"
                                            />
                                        </div>

                                        <!-- Beschreibung -->
                                        <div v-if="calSettings.description" class="mt-2">
                                            <EventNoteComponent :event="event" />
                                        </div>
                                    </div>

                                </div>
                            </div>

                            <!-- Rechte Spalte: Properties -->
                            <div class="pt-1 flex flex-col justify-start items-end">
                                <div class="grid grid-cols-2 gap-2">
                                    <div v-for="property in event.eventProperties" :key="'tooltip-prop-'+property.id" class="col-span-1">
                                        <PropertyIcon
                                            :name="property.icon"
                                            class="size-3.5 opacity-90"
                                            :style="{ color: eventTextColor }"
                                        />
                                    </div>
                                </div>
                                <!-- Timeline Icon -->
                                <div
                                    v-if="calSettings.show_timeline"
                                    class="mt-2 cursor-pointer"
                                    @click.stop="openTimelineModal"
                                >
                                    <component
                                        :is="IconTimeline"
                                        class="size-5"
                                        stroke-width="1.5"
                                        :class="event.hasTimelines ? '' : 'text-gray-400'"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Schließen-Button -->
                    <button
                        @click.stop="showSmallZoomTooltip = false"
                        class="absolute -top-2 -right-2 bg-white rounded-full p-1 shadow-md hover:bg-gray-100"
                    >
                        <component :is="IconX" class="size-4" />
                    </button>
                </div>
            </div>
        </Teleport>

        <!-- SUB-EVENTS -->
        <div v-if="event.subEvents?.length > 0" class="space-y-1.5 border-t border-black/5 px-2.5 py-2" data-no-edit-click>
            <div v-for="subEvent in event.subEvents" :key="'sub-'+subEvent.id" class="rounded-lg">
                <div
                    class="relative rounded-lg border-l-[6px]"
                    :style="{ borderColor: eventBgColor }"
                >
                    <!-- Hover-Aktionen -->
                    <div class="absolute inset-0 hidden items-center justify-center rounded-lg bg-indigo-500/40 group-hover/singleEvent:flex">
                        <div class="flex items-center gap-1.5">
                            <button
                                @click="$emit('editSubEvent', subEvent, 'edit', event)"
                                type="button"
                                class="rounded-full bg-indigo-600 p-1.5 text-white hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                                aria-label="Edit sub-event"
                            >
                                <IconEdit class="h-4 w-4" stroke-width="1.5" />
                            </button>
                            <button
                                v-if="isRoomAdmin || isCreator || hasAdminRole"
                                @click="$emit('openConfirmModal', subEvent, 'sub')"
                                type="button"
                                class="rounded-full bg-red-600 p-1.5 text-white hover:bg-red-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600"
                                aria-label="Delete sub-event"
                            >
                                <IconTrash class="h-4 w-4" stroke-width="1.5" />
                            </button>
                        </div>
                    </div>

                    <!-- Sub-Event Card -->
                    <div
                        :class="[subEvent.class]"
                        :style="{
              height: (totalHeight - heightSubtraction(subEvent)) * heightZoom + 10 + 'px',
              backgroundColor: backgroundColorWithOpacity(subEvent.type.hex_code, eventBgPercent)
            }"
                        class="rounded-r-lg px-2 py-1.5"
                    >
                        <!-- Kopf -->
                        <div class="flex items-start justify-between gap-2">
                            <div :style="{ lineHeight: innerLineHeight, fontSize: innerFontSize }" class="w-40 min-w-0 md:w-56 font-semibold">
                                <div v-if="subEvent.eventName?.length > 0" class="flex min-w-0">
                                    <div v-if="subEvent.type.abbreviation" class="mr-1 truncate opacity-80">{{ subEvent.type.abbreviation }}:</div>
                                    <div class="truncate">{{ subEvent.eventName }}</div>
                                </div>
                                <div v-else class="truncate">{{ subEvent.type.name }}</div>
                            </div>

                            <!-- Eigenschaften-Icons -->
                            <div class="flex items-center -space-x-1">
                                <div
                                    v-for="property in subEvent.event_properties"
                                    :key="'subp-'+property.id"
                                    class="rounded-full border-2 border-white bg-white/90 p-0.5 group/property relative"
                                >
                                    <PropertyIcon :name="property.icon" class="size-3" stroke-width="1.5" />
                                    <div class="absolute hidden group-hover/property:block bottom-full left-1/2 -translate-x-1/2 mb-1 z-50 whitespace-nowrap">
                                        <div class="rounded-lg bg-surface-inverse px-3 py-1 text-xs text-white">
                                            {{ property.name }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Zeit -->
                        <div :style="{ lineHeight: innerLineHeight, fontSize: innerFontSize }" class="mt-1 text-[0.95em] font-medium subpixel-antialiased">
                            <template v-if="subEvent.formattedDates.is_same_day && !project && !atAGlance">
                                <span v-if="subEvent.allDay">{{ $t('Full day') }}</span>
                                <span v-else>{{ subEvent.formattedDates.start_time }} - {{ subEvent.formattedDates.end_time }}</span>
                            </template>
                            <template v-else>
                <span v-if="subEvent.allDay">
                  <template v-if="atAGlance && subEvent.formattedDates.start_date === subEvent.formattedDates.end_date">
                    {{ $t('Full day') }}, {{ subEvent.formattedDates.start_date }}
                  </template>
                  <template v-else>
                    <span class="text-danger" v-if="subEvent.formattedDates.start_date !== subEvent.formattedDates.end_date">!</span>
                    {{ $t('Full day') }}, {{ subEvent.formattedDates.start_date }} – {{ subEvent.formattedDates.end_date }}
                  </template>
                </span>
                                <span v-else>
                  <span class="text-danger" v-if="subEvent.formattedDates.start_date !== subEvent.formattedDates.end_date">!</span>
                  {{ subEvent.formattedDates.start_date_time }} – {{ subEvent.formattedDates.end_date_time }}
                </span>
                            </template>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <!-- Verifikation ablehnen Modal -->
        <RejectEventVerificationRequestModal
            v-if="showRejectEventVerificationModal"
            @close="showRejectEventVerificationModal = false"
            :event="event"
        />

        <!-- Convert to Planning Modal -->
        <ConvertToPlanningModal
            v-if="showConvertToPlanningModal"
            :is-series="!!(event.is_series || event.series_id)"
            :processing="convertingToPlanning"
            @close="showConvertToPlanningModal = false"
            @convert="convertToPlanning"
        />

        <!-- Delete Series Events Modal -->
        <ConfirmDeleteModal
            v-if="showDeleteSeriesModal"
            :title="$t('Delete all series events')"
            :description="$t('Do you really want to delete all events of this series?')"
            @closed="closeDeleteSeriesModal"
            @delete="confirmDeleteSeriesEvents"
        />

        <!-- Edit Series Events Modal -->
        <EditSeriesEventsModal
            v-if="showEditSeriesModal"
            :event="event"
            :rooms="rooms"
            @close="showEditSeriesModal = false"
        />

        <!-- Timeline Modal -->
        <AddEditTimelineModal
            v-if="showTimelineModal"
            :event="event"
            :timelineToEdit="timelineData"
            @close="closeTimelineModal"
        />

        <!-- Timeline Preset Modals -->
        <CreateTimelinePresetFormEvent
            v-if="showCreateTimelinePresetModal"
            :event="event"
            @close="showCreateTimelinePresetModal = false"
        />

        <SearchTimelinePresetModal
            v-if="showSearchTimelinePresetModal"
            :event="event"
            @close="showSearchTimelinePresetModal = false"
        />

        <TicketingSalesModal
            v-if="showTicketDetails"
            :event-id="event.id"
            :description="ticketDetailsLabel"
            @close="showTicketDetails = false"
        />
    </div>
</template>

<script setup>
import { isRoomAdminOf } from '@/Helper/roomAdminRights.js';
import ProjectArtistNames from '@/Components/Crm/ProjectArtistNames.vue'
import { computed, defineAsyncComponent, inject, onBeforeUnmount, ref, watch } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import { canApproveEvent, isApprovedOnRequest } from "@/Helper/verificationRights.js";
import axios from "axios";
import {
    IconCalendarPlus,
    IconChecks,
    IconCircleX,
    IconClock,
    IconDeviceFloppy,
    IconDoorEnter,
    IconEdit,
    IconRoute,
    IconFileImport,
    IconInfoCircle,
    IconLock,
    IconLockOpen,
    IconRepeat,
    IconSquareCheckFilled,
    IconTicket,
    IconTimeline,
    IconTrash,
    IconUsersGroup,
    IconX,
} from "@tabler/icons-vue";
import { Menu, MenuButton, MenuItem, MenuItems, Popover, PopoverButton, PopoverPanel } from "@headlessui/vue";
import { useI18n } from "vue-i18n";
import { useColorHelper } from "@/Composeables/UseColorHelper.js";
import { isEventTypeHighlighted, NEUTRAL_EVENT_COLOR } from "@/Helper/eventTypeHighlight.js";
import { can } from "laravel-permission-to-vuejs";
import BaseMenu from "@/Components/Menu/BaseMenu.vue";
import ConvertToPlanningModal from "@/Components/Modals/ConvertToPlanningModal.vue";
import EventNoteComponent from "@/Layouts/Components/EventNoteComponent.vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import { Float } from "@headlessui-float/vue";
import UserPopoverTooltip from "@/Layouts/Components/UserPopoverTooltip.vue";
import BaseMenuItem from "@/Components/Menu/BaseMenuItem.vue";
import PropertyIcon from "@/Artwork/Icon/PropertyIcon.vue";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import EditSeriesEventsModal from "@/Components/Calendar/Elements/Events/EditSeriesEventsModal.vue";
import { computeEventFormattedDates } from "@/Composeables/calendarDateUtils.js";
import { useCalendarZoom } from "@/Composeables/useCalendarZoom.js";

const { t } = useI18n(), $t = t;
const pageProps = usePage().props;
const calSettings = computed(() => pageProps.auth.user.calendar_settings);
// Nur wenn Projektleitung UND Terminersteller*in aktiv sind, brauchen die
// Avatar-Reihen ein "PL:"/"Erstell:"-Label zur Unterscheidung.
const showCreatorLeaderLabels = computed(() =>
    calSettings.value.project_management && calSettings.value.show_event_creator
);
const highContrastPercent = computed(() => getHighContrastPercent(calSettings.value));
const currentUserId = computed(() => pageProps.auth.user.id);
// Reaktiv aus dem zentralen Zoom-Store — Zoom-Wechsel kommen ohne Page-Reload an.
const { zoomFactor: zoom_factor } = useCalendarZoom();
// Über 100 % wächst die Karte per CSS zoom: Inhalt layoutet wie bei 100 % und wird
// inkl. Schrift/Icons hochskaliert. Interne px-Berechnungen und die zoom-abhängigen
// Font-Props dürfen dann nicht zusätzlich skalieren (sonst doppelt), daher heightZoom/inner*.
const contentZoom = computed(() => (zoom_factor.value > 1 ? zoom_factor.value : 1));
const heightZoom = computed(() => zoom_factor.value / contentZoom.value);
const expandDays = computed(() => calSettings.value?.expand_days ?? false);
const atAGlance = ref(pageProps.auth.user.at_a_glance ?? false);
const showRejectEventVerificationModal = ref(false);
// Instanz-Setting "Termine immer direkt buchbar": keine Verifizierung, "Zur Verifizierung" übernimmt sofort
const directBookingOnly = computed(() => !!usePage().props.event_direct_booking_only);
const showConvertToPlanningModal = ref(false);
const showDeleteSeriesModal = ref(false);
const showEditSeriesModal = ref(false);
const showTimelineModal = ref(false);
const timelineData = ref([]);
const showCreateTimelinePresetModal = ref(false);
const showSearchTimelinePresetModal = ref(false);

const emits = defineEmits([
    "editEvent",
    "editSubEvent",
    "openAddSubEventModal",
    "openConfirmModal",
    "showDeclineEventModal",
    "acceptRoomRequest",
    "changedMultiEditCheckbox",
]);

const RejectEventVerificationRequestModal = defineAsyncComponent({
    loader: () => import("@/Pages/EventVerification/Components/RejectEventVerificationRequestModal.vue"),
    delay: 200,
    timeout: 3000,
});

const AddEditTimelineModal = defineAsyncComponent({
    loader: () => import("@/Pages/Projects/Components/TimelineComponents/AddEditTimelineModal.vue"),
    delay: 200,
    timeout: 3000,
});

const CreateTimelinePresetFormEvent = defineAsyncComponent({
    loader: () => import("@/Pages/Projects/Components/TimelineComponents/CreateTimelinePresetFormEvent.vue"),
    delay: 200,
    timeout: 3000,
});

const SearchTimelinePresetModal = defineAsyncComponent({
    loader: () => import("@/Pages/Projects/Components/TimelineComponents/SearchTimelinePresetModal.vue"),
    delay: 200,
    timeout: 3000,
});

const TicketingSalesModal = defineAsyncComponent({
    loader: () => import("@/Pages/Projects/Tab/Components/Ticketing/TicketingSalesModal.vue"),
    delay: 200,
    timeout: 3000,
});

const props = defineProps({
    event: { type: Object, required: true },
    multiEdit: { type: Boolean, default: false },
    fontSize: { type: String, default: "0.875rem" },
    lineHeight: { type: String, default: "1.25rem" },
    first_project_tab_id: { type: Number, default: 1 },
    project: { type: Object, default: null },
    hasAdminRole: { type: Boolean, default: false },
    rooms: { type: Object, required: true },
    width: { type: Number, required: true },
    firstProjectShiftTabId: { type: [Number, String], default: null },
    isHeightFull: { type: Boolean, default: false },
    isInDailyView: { type: Boolean, default: false },
    // Kachel reagiert per Container-Query auf ihre Breite (Wochenansicht); nur setzen,
    // wenn der Elternblock eine feste Breite vorgibt — inline-size-Containment lässt
    // Shrink-to-fit-Container sonst auf 0 kollabieren
    adaptToTileWidth: { type: Boolean, default: false },
    verifierForEventTypIds: { type: Array, default: [] },
    isPlanning: { type: Boolean, default: false },
    // "YYYY-MM-DD" der Tageszelle, in der die Kachel gespiegelt wird —
    // ohne Angabe gilt die Kachel als Starttag (z.B. Listen-Ansichten)
    cellDay: { type: String, default: null },
});

// Bei aktivem contentZoom (>100 %) die Basisgrößen verwenden — die per Prop
// hereingereichten Werte skalieren bereits mit dem Zoom-Faktor.
const innerFontSize = computed(() => (contentZoom.value > 1 ? "0.875rem" : props.fontSize));
const innerLineHeight = computed(() => (contentZoom.value > 1 ? "1.25rem" : props.lineHeight));

// In der Tagesansicht ist die Kachel so breit wie die Raumspalte und scrollt vertikal —
// die Zoom-Schwellen (Info-Icon statt Inhalt, ausgeblendete Detailzeilen) greifen dort nicht.
const showFullContent = computed(() => props.isInDailyView || zoom_factor.value > 0.6);
const showDetailRows = computed(() => props.isInDailyView || zoom_factor.value >= 0.8);

// Klick auf die Kachel öffnet den Termin zum Bearbeiten (wie die Kompaktkachel).
// Ausgenommen: Multi-Edit (der Wrapper toggelt die Auswahl), eigene Bedienelemente
// in der Kachel (Links, Buttons, Headless-UI-Menüs/Popover, Timeline, Sub-Termine)
// und Klicks, die eine Textauswahl abschließen.
const TILE_CLICK_IGNORE_SELECTOR = 'a, button, input, select, textarea, label, [role="button"], [id^="headlessui-"], [data-no-edit-click]';

// Terminkette: Symbol mit Herkunft; beim Überfahren heben sich die anderen Termine der Kette hervor.
// Bewusst über das DOM statt über reaktiven Zustand, damit nicht jede Terminkarte neu rechnet.
const chainTitle = computed(() => {
    if (!props.event.processChainId) return '';
    const name = props.event.processRuleName ?? '';
    return Number(props.event.processChainPosition) > 0
        ? t('Follow-up event {position} of event chain "{name}"', { position: props.event.processChainPosition, name })
        : t('Initial event of event chain "{name}"', { name });
});
const highlightChain = (chainId, on) => {
    if (!chainId) return;
    document.querySelectorAll(`[data-chain-id="${chainId}"]`).forEach((element) => {
        element.classList.toggle('event-chain-highlight', on);
    });
};

const onTileClick = (e) => {
    if (props.multiEdit) return;
    if (e.target instanceof Element && e.target.closest(TILE_CLICK_IGNORE_SELECTOR)) return;
    if (window.getSelection()?.toString()) return;
    emits('editEvent', props.event);
};

const resolvedFormattedDates = computed(() =>
    props.event.formattedDates ?? computeEventFormattedDates(props.event.start, props.event.end)
);

// Viele Termine tragen schlicht den Terminartnamen als Terminnamen ("Probe") —
// der wäre neben der Abkürzung doppelt ("P: Probe") und zählt daher nicht als
// eigener Name.
const effectiveEventName = computed(() => {
    const name = props.event.eventName?.trim();
    if (!name) return null;
    const typeName = props.event.eventType?.name?.trim();
    return typeName && name.toLowerCase() === typeName.toLowerCase() ? null : name;
});

// Dynamische Terminart-Anzeige: sobald ein Name (Termin- oder Projektname)
// sichtbar ist, steht die Terminart nur als Abkürzung vor dem Namen;
// ausgeschrieben erscheint sie erst, wenn gar kein Name existiert.
const displaysEventName = computed(() =>
    Boolean(calSettings.value.event_name && effectiveEventName.value)
);

const showFullEventTypeName = computed(() =>
    !displaysEventName.value && !props.event.project?.name
);

const eventNameLabel = computed(() => {
    const abbreviation = props.event.eventType?.abbreviation;
    return abbreviation ? `${abbreviation}: ${effectiveEventName.value}` : effectiveEventName.value;
});

// Projekt und Termin, auch wenn der Termin keinen eigenen Namen hat (dann die Terminart).
const ticketDetailsLabel = computed(() =>
    [...new Set([props.event.title, effectiveEventName.value ?? props.event.eventType?.name].filter(Boolean))].join(' · ')
);

const isSameDay = computed(() => {
    if (!props.event.start || !props.event.end) return false;
    return new Date(props.event.start).toDateString() === new Date(props.event.end).toDateString();
});

// Einlass bezieht sich auf den Starttag — bei mehrtägigen Terminen zeigen ihn
// die Spiegelungen an Folgetagen nicht. Ohne cellDay (z.B. Listen) gilt Starttag.
const isStartDayCell = computed(() => {
    if (!props.cellDay || !props.event.start) return true;
    return String(props.event.start).slice(0, 10) === props.cellDay;
});

const showAdmissionTime = computed(() =>
    Boolean(pageProps.event_admission_module)
    && calSettings.value.show_event_admission !== false
    && Boolean(props.event.admission_time)
    && isStartDayCell.value
);

// Verkauft/Plätze aus Artwork-Tickets; BaseCalendar stellt sie bereit, andere Kalender nicht.
const calendarTicketSales = inject('calendarTicketSales', null);
const calendarRefetchLoadedMonths = inject('calendarRefetchLoadedMonths', null);
// Terminkette nachträglich starten: nur im Kalender (provide in BaseCalendar), nicht für Folgetermine
// einer Kette und nicht für Serientermine
const calendarStartEventChain = inject('calendarStartEventChain', null);
const canStartEventChain = computed(() => !!calendarStartEventChain
    && !!usePage().props.event_chains_active
    && !props.event.processChainPosition
    && !props.event.is_series
    && !props.event.series_id);
const ticketSales = computed(() =>
    isStartDayCell.value ? calendarTicketSales?.get(props.event.id) ?? null : null
);
const showTicketDetails = ref(false);
const ticketSalesLabel = computed(() => {
    if (!ticketSales.value) return '';
    return ticketSales.value.cancelled
        ? $t('Cancelled in Artwork-Tickets')
        : $t('{sold} of {capacity} tickets sold', { sold: ticketSales.value.sold, capacity: ticketSales.value.capacity });
});

// Terminstatus ausgeschrieben: eigene Zeile unter dem Terminnamen (Anzeigeeinstellung, Default AUS)
const showEventStatusName = computed(() =>
    Boolean(pageProps.event_status_module)
    && Boolean(calSettings.value.show_event_status)
    && Boolean(props.event.eventStatus?.name)
);

const isHighlighted = computed(() => {
    const highlightEventId = pageProps.urlParameters.highlightEventId;
    return highlightEventId && parseInt(highlightEventId) === parseInt(props.event.id);
});

// --- Zustandsdarstellung Highlight/Multi-Edit (ersetzt frühere Deckkraft-Dimmung) ---
// HERVORGEHOBEN: Projektzeitraum-Projekt oder highlightEventId-URL-Parameter.
const isEmphasized = computed(() =>
    (!!calSettings.value.time_period_project_id
        && calSettings.value.time_period_project_id === props.event?.project?.id)
    || isHighlighted.value
);

// Ein Highlight-Modus ist aktiv, sobald ein Termin/Projekt hervorgehoben wird —
// alle übrigen Termine gelten dann als "nicht relevant".
const highlightModeActive = computed(() =>
    Boolean(pageProps.urlParameters.highlightEventId)
    || Boolean(calSettings.value.use_project_time_period && calSettings.value.time_period_project_id)
);

// Multi-Edit im Planungskalender: nicht auswählbare Termine (weder Planungs-
// noch Verifizierungstermin) sind nicht relevant.
const isMultiEditIrrelevant = computed(() =>
    props.multiEdit && props.isPlanning && !(props.event.hasVerification || props.event.isPlanning)
);

// NICHT RELEVANT: kein opacity auf dem Container — stattdessen 7%-Fläche,
// gestrichelter Rahmen und fixe Textfarbe (siehe Template/eventTextColor).
const isDimmed = computed(() =>
    !isEmphasized.value && (highlightModeActive.value || isMultiEditIrrelevant.value)
);

// Multi-Edit-Auswahlring (accent-600 + dunkle Außenlinie) und Hervorhebungs-
// Innenring können gleichzeitig auftreten — daher kombiniert.
const containerBoxShadow = computed(() => {
    const shadows = [];
    if (props.multiEdit && props.event.considerOnMultiEdit) {
        shadows.push('0 0 0 2px #276293, 0 0 0 3.5px rgba(0,0,0,0.85)');
    }
    if (isEmphasized.value) {
        shadows.push('inset 0 0 0 2px #276293');
    }
    return shadows.length ? shadows.join(', ') : undefined;
});

// Consider project name long when it exceeds a reasonable character threshold
const isProjectNameLong = computed(() => {
    const name = props.event?.project?.name ?? '';
    return name.length > 24; // threshold can be adjusted if desired
});

// Runtime detection: show tooltip only when text is actually truncated
const projectNameSpan = ref(null);
const isNameTruncated = ref(false);
const showProjectNameTooltip = ref(false);
const tooltipPosition = ref({ top: 0, left: 0 });

// Project group name tooltip
const projectGroupNameSpan = ref(null);
const isProjectGroupNameTruncated = ref(false);
const showProjectGroupNameTooltip = ref(false);
const projectGroupTooltipPosition = ref({ top: 0, left: 0 });

// Event type tooltip
const eventTypeSpan = ref(null);
const isEventTypeTruncated = ref(false);
const showEventTypeTooltipFlag = ref(false);
const eventTypeTooltipPosition = ref({ top: 0, left: 0 });

// Event name tooltip
const eventNameSpan = ref(null);
const isEventNameTruncated = ref(false);
const showEventNameTooltipFlag = ref(false);
const eventNameTooltipPosition = ref({ top: 0, left: 0 });

const checkTruncation = () => {
    const el = projectNameSpan.value;
    if (!el) { isNameTruncated.value = false; return; }
    const truncated = el.scrollWidth > el.clientWidth || el.scrollHeight > el.clientHeight;
    isNameTruncated.value = truncated;
};

const checkProjectGroupNameTruncation = () => {
    const el = projectGroupNameSpan.value;
    if (!el) { isProjectGroupNameTruncated.value = false; return; }
    isProjectGroupNameTruncated.value = el.scrollWidth > el.clientWidth || el.scrollHeight > el.clientHeight;
};

const showProjectGroupTooltipHandler = (e) => {
    checkProjectGroupNameTruncation();
    if (!isProjectGroupNameTruncated.value) return;
    const rect = e.target.getBoundingClientRect();
    projectGroupTooltipPosition.value = { top: rect.bottom + 4, left: rect.left };
    showProjectGroupNameTooltip.value = true;
};

const hideProjectGroupTooltip = () => {
    showProjectGroupNameTooltip.value = false;
};

const checkEventNameTruncation = () => {
    const el = eventNameSpan.value;
    if (!el) { isEventNameTruncated.value = false; return; }
    isEventNameTruncated.value = el.scrollWidth > el.clientWidth || el.scrollHeight > el.clientHeight;
};

const showTooltip = (e) => {
    // Truncation erst beim Hover messen (scrollWidth-Reads beim Mount würden
    // pro Kachel ein forced Layout auslösen — teuer beim Scroll-Mounten)
    checkTruncation();
    if (!isNameTruncated.value) return;
    const rect = e.target.getBoundingClientRect();
    tooltipPosition.value = { top: rect.bottom + 4, left: rect.left };
    showProjectNameTooltip.value = true;
};

const hideTooltip = () => {
    showProjectNameTooltip.value = false;
};

const showEventNameTooltipHandler = (e) => {
    checkEventNameTruncation();
    if (!isEventNameTruncated.value) return;
    const rect = e.target.getBoundingClientRect();
    eventNameTooltipPosition.value = { top: rect.bottom + 4, left: rect.left };
    showEventNameTooltipFlag.value = true;
};

const hideEventNameTooltip = () => {
    showEventNameTooltipFlag.value = false;
};

const checkEventTypeTruncation = () => {
    const el = eventTypeSpan.value;
    if (!el) { isEventTypeTruncated.value = false; return; }
    isEventTypeTruncated.value = el.scrollWidth > el.clientWidth || el.scrollHeight > el.clientHeight;
};

const showEventTypeTooltipHandler = (e) => {
    checkEventTypeTruncation();
    if (!isEventTypeTruncated.value) return;
    const rect = e.target.getBoundingClientRect();
    eventTypeTooltipPosition.value = { top: rect.bottom + 4, left: rect.left };
    showEventTypeTooltipFlag.value = true;
};

const hideEventTypeTooltip = () => {
    showEventTypeTooltipFlag.value = false;
};

// Small zoom tooltip state
const showSmallZoomTooltip = ref(false);
const smallZoomTooltipPosition = ref({ top: 0, left: 0 });

const toggleSmallZoomTooltip = (e) => {
    if (showSmallZoomTooltip.value) {
        showSmallZoomTooltip.value = false;
        return;
    }
    const rect = e.target.getBoundingClientRect();
    // Position tooltip to the right of the icon, or adjust if near edge
    let left = rect.right + 8;
    let top = rect.top;

    // Adjust if tooltip would go off-screen
    if (left + 300 > window.innerWidth) {
        left = rect.left - 300 - 8;
    }
    if (top + 200 > window.innerHeight) {
        top = window.innerHeight - 220;
    }

    smallZoomTooltipPosition.value = { top, left };
    showSmallZoomTooltip.value = true;
};

// Close tooltip when clicking outside — Listener hängt nur, solange der
// Tooltip offen ist. Ein document-Listener PRO gemounteter Kachel (früher
// dauerhaft) summiert sich bei hunderten Karten spürbar.
const handleClickOutside = () => {
    if (showSmallZoomTooltip.value) {
        showSmallZoomTooltip.value = false;
    }
};
watch(showSmallZoomTooltip, (open) => {
    if (open) {
        document.addEventListener('click', handleClickOutside);
    } else {
        document.removeEventListener('click', handleClickOutside);
    }
});
onBeforeUnmount(() => {
    highlightChain(props.event.processChainId, false);
    document.removeEventListener('click', handleClickOutside);
});

// Truncation-Messungen (scrollWidth/clientWidth) laufen bewusst NICHT beim
// Mount oder auf resize/zoom: jede Messung erzwingt Layout — beim Mounten
// vieler Kacheln während des Scrollens war das ein Haupttreiber des Ruckelns.
// Alle vier Hover-Handler messen stattdessen unmittelbar vor dem Anzeigen.

const changeMultiEditCheckbox = (eventId, considerOnMultiEdit, eventRoomId, eventStart, eventEnd) => {
    emits.call(this, "changedMultiEditCheckbox", eventId, considerOnMultiEdit, eventRoomId, eventStart, eventEnd);
};

const isRoomAdmin = computed(() => {
    // admins kommt als ID-Liste (RoomDTO) – admin.id war dort immer undefined
    return isRoomAdminOf(props.rooms, props.event.roomId, currentUserId.value);
});

const checkIfMultiEditIsEnabled = computed(() => {
    const { isPlanning, multiEdit, zoom_factor, event } = props;

    if (multiEdit) {
        if (isPlanning) {
            return event.hasVerification || event.isPlanning;
        }
        if (zoom_factor > 0.4) return true;
        return true;
    }
    return false;
});

// created_by ist null, wenn die anlegende Person gelöscht wurde
const isCreator = computed(() => props.event.created_by?.id === currentUserId.value);

// Prüfung anfragen/zurückziehen: dieselbe Schranke wie EventVerificationController (sonst 403 nach dem Klick)
const canManageVerification = computed(() => props.hasAdminRole || isCreator.value || can('can edit planning calendar'));

// Genehmigen: eigene offene Prüfung, Admins jeden geplanten Termin, alleinige Prüfende auch ohne Anfrage
const canApprove = computed(() => !directBookingOnly.value && canApproveEvent({
    isAdmin: !!props.hasAdminRole,
    canEditPlanning: can('can edit planning calendar'),
    userId: currentUserId.value,
    verifierForEventTypIds: props.verifierForEventTypIds,
    approvedOnRequestEventTypeIds: usePage().props.approvedOnRequestEventTypeIds ?? [],
    event: props.event,
}));

// "Prüfung anfragen" würde den Termin nur sofort genehmigen → im Menü steht stattdessen "Genehmigen"
const requestOnlyApproves = computed(() => !directBookingOnly.value && isApprovedOnRequest({
    event: props.event,
    approvedOnRequestEventTypeIds: usePage().props.approvedOnRequestEventTypeIds ?? [],
}));

const roomCanBeBookedByEveryone = computed(() => {
    return props.rooms?.find((room) => room.id === props.event.roomId)?.everyone_can_book;
});

const { backgroundColorWithOpacity, getHighContrastPercent, getTextColorBasedOnBackground } = useColorHelper();

const textColorWithDarken = computed(() => {
    const percent = 75;
    const color = getColorBasedOnUserSettings.value;
    if (!color) return "rgb(180, 180, 180)";
    return `rgb(${parseInt(color.slice(-6, -4), 16) - percent}, ${parseInt(color.slice(-4, -2), 16) - percent}, ${parseInt(color.slice(-2), 16) - percent})`;
});

const getColorBasedOnUserSettings = computed(() => {
    const settings = calSettings.value;
    if (!isEventTypeHighlighted(props.event?.eventType, usePage().props.highlighted_event_type_ids)) {
        return NEUTRAL_EVENT_COLOR;
    }
    if (settings.use_main_category_color) {
        if (!props.event?.project) {
            return '#9E9E9E'; // grey for events without project
        }
        if (props.event.project.mainCategoryColor) {
            return props.event.project.mainCategoryColor;
        }
        return '#3A3A3A'; // anthracite for project without main category
    }
    if (settings.use_event_status_color) {
        return props.event?.eventStatus?.color ?? props.event.eventType.hex_code;
    }
    return props.event.eventType.hex_code;
});

// Flächensättigung je Zustand: gedimmt 7 %, hervorgehoben 100 %, sonst Setting (15/75)
const eventBgPercent = computed(() => {
    if (isDimmed.value) return 7;
    if (isEmphasized.value) return 100;
    return highContrastPercent.value;
});
const eventBgColor = computed(() =>
    backgroundColorWithOpacity(getColorBasedOnUserSettings.value, eventBgPercent.value)
);
const eventTextColor = computed(() =>
    isDimmed.value ? '#3F424A' : getTextColorBasedOnBackground(eventBgColor.value)
);
const eventTypeBgColor = computed(() =>
    backgroundColorWithOpacity(props.event.event_type_color, eventBgPercent.value)
);
const eventTypeTextColor = computed(() =>
    isDimmed.value ? '#3F424A' : getTextColorBasedOnBackground(eventTypeBgColor.value)
);

const totalHeight = computed(() => {
    let height = 42;
    if (calSettings.value.project_status) height += 0;
    if (calSettings.value.options) height += 0;
    if (calSettings.value.project_management) height += 17;
    if (calSettings.value.show_event_creator) height += 17;
    if (pageProps.event_admission_module && calSettings.value.show_event_admission !== false) height += 17;
    if (pageProps.event_status_module && calSettings.value.show_event_status) height += 17;
    if (calSettings.value.repeating_events) height += 20;
    return height;
});

const heightSubtraction = (event) => {
    let heightSubtraction = 0;
    if (calSettings.value.project_management && (!event.projectLeaders || event.projectLeaders?.length < 1)) {
        heightSubtraction += 17;
    }
    if (calSettings.value.show_event_creator && !event.created_by) {
        heightSubtraction += 17;
    }
    if (
        pageProps.event_admission_module && calSettings.value.show_event_admission !== false &&
        (!event.admission_time || !isStartDayCell.value)
    ) {
        heightSubtraction += 17;
    }
    if (
        pageProps.event_status_module && calSettings.value.show_event_status &&
        !event.eventStatus?.name
    ) {
        heightSubtraction += 17;
    }
    if (calSettings.value.repeating_events && (!event.is_series || event.is_series === false)) {
        heightSubtraction += 20;
    }
    return heightSubtraction;
};

const getEditHref = (projectId) => route("projects.tab", { project: projectId, projectTab: props.first_project_tab_id });

const SendEventToVerification = () => {
    // Optionen erst als drittes Argument – vorher landeten sie als Request-Body und die Seite sprang nach oben
    router.post(route("events.sendToVerification", { event: props.event.id }), {}, {
        preserveScroll: true,
        preserveState: true,
    });
};

const cancelVerification = () => {
    router.post(route("event-verifications.cancel-verification", props.event.id), {}, { preserveScroll: true, preserveState: false });
};

const approveRequest = () => {
    router.post(route("event-verifications.approved-by-event", props.event.id), {}, { preserveScroll: true, preserveState: true });
};

const convertingToPlanning = ref(false);
// scope: single | following | all – bei Serienterminen im Dialog gewählt
const convertToPlanning = (scope = 'single') => {
    if (convertingToPlanning.value) return;
    convertingToPlanning.value = true;
    router.post(route("events.convertToPlanning", props.event.id), { scope }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            showConvertToPlanningModal.value = false;
        },
        onFinish: () => {
            convertingToPlanning.value = false;
        },
    });
};

const deleteSeriesEvents = () => {
    showDeleteSeriesModal.value = true;
};

const confirmDeleteSeriesEvents = () => {
    // JSON-Endpunkt (kein Inertia-Response). Für Serien gibt es kein Live-Update je Termin, daher
    // lädt der Kalender selbst nach; ohne Kalender-Kontext (Schichtplan lädt per axios) die Seite neu laden.
    axios.delete(route("events.series.delete", props.event.id), { data: { scope: "all" } })
        .then(() => {
            if (typeof calendarRefetchLoadedMonths === "function") {
                calendarRefetchLoadedMonths();
            } else {
                window.location.reload();
            }
        })
        .catch(() => {})
        .finally(() => {
            showDeleteSeriesModal.value = false;
        });
};

const closeDeleteSeriesModal = () => {
    showDeleteSeriesModal.value = false;
};

const openTimelineModal = async () => {
    try {
        const response = await axios.get(route('events.timelines', { event: props.event.id }));
        timelineData.value = response.data.timelines || [];
        showTimelineModal.value = true;
    } catch (error) {
        console.error('Error loading timelines:', error);
    }
};

const closeTimelineModal = () => {
    showTimelineModal.value = false;
    timelineData.value = [];
};
</script>

<style scoped>
/* Barrierearme Fokussierung für interaktive Elemente (wenn Tailwind focus:ring nicht überall greift) */
a:focus-visible,
button:focus-visible {
    outline: 2px solid var(--color-accent-600);
    outline-offset: 2px;
}

/* Mini-Fix: verhindert zu harte Text-Überläufe in sehr schmalen Kacheln */
.eventTime,
.eventHeader {
    word-break: break-word;
}
.two-line-clamp {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    line-clamp: 2; /* future-proof */
    -webkit-box-orient: vertical;
    overflow: hidden;
    white-space: normal;
    word-break: break-word;
}
</style>
