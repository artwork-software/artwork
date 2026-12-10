/**
 * Prozessbaukasten: Hilfen für Parameter-Formulare und die Beschreibung von Terminketten.
 * Die Sichtbarkeitsregeln entsprechen ParameterSchemaValidator (PHP).
 */

/** Felder, die bei den aktuellen Werten gelten (showIf hängt am sichtbaren Elternfeld). */
export function visibleFields(schema, values) {
    const visible = []
    const seen = {}
    for (const field of schema ?? []) {
        const condition = field.show_if
        if (condition && !(seen[condition.field] && condition.in.includes(String(values?.[condition.field])))) {
            continue
        }
        seen[field.key] = true
        visible.push(field)
    }
    return visible
}

/** Ergänzt fehlende Werte sichtbarer Felder um ihren Standard und wirft Werte verborgener Felder weg. */
export function withDefaults(schema, values) {
    const result = {}
    for (const field of schema ?? []) {
        const condition = field.show_if
        if (condition && !(condition.field in result && condition.in.includes(String(result[condition.field])))) {
            continue
        }
        const current = values?.[field.key]
        result[field.key] = current === undefined ? structuredCloneSafe(field.default) : current
    }
    return result
}

function structuredCloneSafe(value) {
    return Array.isArray(value) ? [...value] : value
}

/** 135 → "2:15" */
export function formatMinutes(minutes) {
    const absolute = Math.abs(Number(minutes) || 0)
    return `${Math.floor(absolute / 60)}:${String(absolute % 60).padStart(2, '0')}`
}

/** "2027-03-12 22:30" → "12.03.2027" */
export function formatLocalDate(local) {
    const [date] = String(local ?? '').split(' ')
    const parts = date.split('-')
    return parts.length === 3 ? `${parts[2]}.${parts[1]}.${parts[0]}` : date
}

/** "2027-03-12 22:30" → "22:30" */
export function formatLocalTime(local) {
    return String(local ?? '').split(' ')[1] ?? ''
}

export function formatLocalDateTime(local) {
    return `${formatLocalDate(local)}, ${formatLocalTime(local)}`
}

/** Bezugstermin im Genitiv mit Artikel, passend zu "Abstand zum Beginn {reference}". */
/**
 * Sichtbare Felder in Abschnitte teilen: aufeinanderfolgende Felder derselben Gruppe bilden eine Karte,
 * Felder ohne Gruppe stehen frei davor, dazwischen oder danach.
 */
export function fieldSections(fields) {
    const sections = []
    for (const field of fields ?? []) {
        const key = field.group?.key ?? null
        const last = sections[sections.length - 1]
        if (last && last.key === key) {
            last.fields.push(field)
        } else {
            sections.push({ key, group: field.group ?? null, fields: [field] })
        }
    }
    return sections
}

export function referencePhrase(reference, t) {
    return reference === 'previous' ? t('of the previous event') : t('of the initial event')
}

function dayShiftText(days, reference, t) {
    const number = Number(days) || 0
    if (number === 0) return null
    const params = { days: Math.abs(number), reference: referencePhrase(reference, t) }
    return number > 0
        ? t('{days} day(s) after the day {reference}', params)
        : t('{days} day(s) before the day {reference}', params)
}

function timePointText(mode, minutes, time, reference, t) {
    const params = { duration: formatMinutes(minutes), reference: referencePhrase(reference, t), time }
    const number = Number(minutes) || 0
    if (mode === 'fixed') return t('at {time}', params)
    if (mode === 'duration') return t('after a duration of {duration}', params)
    const edge = mode === 'offset_start' ? 'start' : 'end'
    if (number === 0) return t(`at the ${edge} {reference}`, params)
    return number > 0
        ? t(`{duration} after the ${edge} {reference}`, params)
        : t(`{duration} before the ${edge} {reference}`, params)
}

/**
 * Zeitvorgabe einer Folgetermin-Aktion als Satz, z. B.
 * "beginnt 0:00 nach Ende des Ausgangstermins, endet nach einer Dauer von 2:00".
 */
export function describeFollowUpTiming(params, reference, t) {
    const parts = []
    const shift = dayShiftText(params?.day_offset, reference, t)
    if (shift) parts.push(shift)

    if (params?.time_mode === 'all_day') {
        parts.push(t('all day'))
    } else if (params?.time_mode === 'times') {
        parts.push(t('starts {point}', {
            point: timePointText(params.start_mode, params.start_offset, params.start_time, reference, t),
        }))
        const endMinutes = params.end_mode === 'duration' ? params.duration : params.end_offset
        parts.push(t('ends {point}', {
            point: timePointText(params.end_mode, endMinutes, params.end_time, reference, t),
        }))
    } else {
        parts.push(t('time as in every new event window'))
    }

    return parts.join(', ')
}

/** Bezugstermin eines berechneten Folgetermins, z. B. "‚Hamlet‘ (Veranstaltung, 12.03.2027, 19:30 bis 22:30)". */
export function describeReferenceEvent(reference, t) {
    if (!reference) return ''
    const name = reference.event_name ? `„${reference.event_name}“` : (reference.event_type_name ?? t('Event'))
    const details = [
        reference.event_name ? reference.event_type_name : null,
        ...localPeriod(reference, t),
    ].filter(Boolean).join(', ')
    return `${name} (${details})`
}

/** Datum und Zeit eines Termins als Textteile; ganztägige Termine ohne Uhrzeit, mehrtägige mit Enddatum. */
function localPeriod(event, t) {
    const startDay = formatLocalDate(event.start_local)
    const endDay = formatLocalDate(event.end_local)
    if (event.all_day) {
        return [startDay === endDay ? startDay : t('{start} to {end}', { start: startDay, end: endDay }), t('all day')]
    }
    if (startDay !== endDay) {
        return [t('{start} to {end}', {
            start: formatLocalDateTime(event.start_local),
            end: formatLocalDateTime(event.end_local),
        })]
    }
    return [startDay, t('{start} to {end}', {
        start: formatLocalTime(event.start_local),
        end: formatLocalTime(event.end_local),
    })]
}

/** Datum und Zeit eines Termins als Text, z. B. "12.03.2027, 22:30 bis 13.03.2027, 00:30". */
export function describeChainPeriod(event, t) {
    return localPeriod(event, t).join(', ')
}

/** Minuten seit 1970 nach Uhrzeit (ohne Zeitzone und Zeitumstellung), für Abstände zwischen zwei Eingaben. */
export function wallClockMinutes(date, time) {
    const [year, month, day] = String(date ?? '').split('-').map(Number)
    const [hour, minute] = String(time ?? '').split(':').map(Number)
    if (![year, month, day, hour, minute].every(Number.isFinite)) return null
    return Date.UTC(year, month - 1, day, hour, minute) / 60000
}

/** Verschiebung als Text, z. B. "7 Tag(e) später" oder "1 Tag(e) und 2:30 Std. früher". */
export function describeShift(minutes, t) {
    const absolute = Math.abs(Number(minutes) || 0)
    const days = Math.floor(absolute / 1440)
    const rest = absolute % 1440
    const parts = []
    if (days > 0) parts.push(t('{days} day(s)', { days }))
    if (rest > 0) parts.push(t('{duration} h', { duration: formatMinutes(rest) }))
    return `${parts.join(` ${t('and')} `)} ${minutes < 0 ? t('earlier') : t('later')}`
}

/**
 * Nächster Folgetermin, der angelegt werden soll. Ausgelassene Schritte, die es in der Kette schon gibt,
 * liefern den vorhandenen Termin als "vorherigen Termin".
 *
 * @param {number} afterStep zuletzt behandelter Schritt (0 = Beginn)
 * @param {number} total Anzahl der Folgetermine der Regel
 * @param {boolean[]|null} plan Auswahl je Schritt; null = alle
 * @param {Object<string, number>} existing Position → Termin-ID vorhandener Folgetermine
 * @returns {{step: number|null, previousEventId: number|null}}
 */
export function nextPlannedStep(afterStep, total, plan = null, existing = {}) {
    let previousEventId = null
    for (let step = afterStep + 1; step <= total; step++) {
        if (!plan || plan[step - 1]) return { step, previousEventId }
        if (existing?.[step]) previousEventId = Number(existing[step])
    }
    return { step: null, previousEventId }
}

/**
 * Massen-Termine nach Terminkette gruppieren: je Kette eine Gruppe (Ausgangstermin zuerst, dann die
 * Folgetermine in ihrer Reihenfolge), Ketten nach ihrem frühesten Termin, zum Schluss alles ohne Kette.
 *
 * @param {Array<Object>} rows Zeilen mit process_chain_id, process_chain_position, process_rule_name, day, start_time
 * @returns {Array<{key: string, label: string, chain: boolean, events: Array<Object>}>}
 */
export function groupEventsByChain(rows, t) {
    const moment = (row) => `${row.day || ''} ${row.start_time || ''}`
    const chains = new Map()
    const rest = []
    for (const row of rows ?? []) {
        if (!row.process_chain_id) {
            rest.push(row)
            continue
        }
        if (!chains.has(row.process_chain_id)) chains.set(row.process_chain_id, [])
        chains.get(row.process_chain_id).push(row)
    }
    const groups = [...chains.entries()].map(([chainId, events]) => {
        events.sort((a, b) => (Number(a.process_chain_position) || 0) - (Number(b.process_chain_position) || 0)
            || moment(a).localeCompare(moment(b)))
        const days = events.map((row) => row.day).filter(Boolean).sort()
        const first = formatLocalDate(days[0])
        const last = formatLocalDate(days[days.length - 1])
        const name = events.find((row) => row.process_rule_name)?.process_rule_name ?? ''
        const parts = [
            t('Event chain "{name}"', { name }),
            t('{count} event(s)', { count: events.length }),
        ]
        if (first) parts.push(first === last ? first : t('{start} to {end}', { start: first, end: last }))
        return { key: `chain_${chainId}`, label: parts.join(' · '), chain: true, events, start: [...events].map(moment).sort()[0] }
    })
    groups.sort((a, b) => a.start.localeCompare(b.start))
    if (rest.length) {
        groups.push({ key: 'no_chain', label: groups.length ? t('Events without event chain') : null, chain: false, events: rest })
    }
    return groups
}

/**
 * Terminketten gruppieren, ohne die gewählte Sortierung aufzugeben: jede Kette wird als ein Block einsortiert.
 * Der Anker einer Kette sagt, wo der Block steht: Raum und Termintyp kommen vom Ausgangstermin, Tag und Uhrzeit
 * vom frühesten Termin der Kette. So bleibt eine Kette auch dann zusammen, wenn ihre Termine in verschiedenen
 * Räumen oder an verschiedenen Tagen liegen.
 *
 * @param {Array<Object>} rows Zeilen mit process_chain_id, process_chain_position, room, type, day, start_time
 * @returns {Map<string, {room: Object, type: Object, day: string, start_time: string, label: string}>}
 */
export function chainSortAnchors(rows, t) {
    const anchors = new Map()
    for (const group of groupEventsByChain(rows, t)) {
        if (!group.chain) continue
        const initial = group.events[0]
        const earliest = [...group.events].sort((a, b) =>
            `${a.day || ''} ${a.start_time || ''}`.localeCompare(`${b.day || ''} ${b.start_time || ''}`))[0]
        anchors.set(initial.process_chain_id, {
            room: initial.room,
            type: initial.type,
            day: earliest.day,
            start_time: earliest.start_time,
            label: group.label,
        })
    }
    return anchors
}

/**
 * Vergleich für die Zeilenliste mit gruppierten Ketten: sortiert wird nach dem Anker (siehe chainSortAnchors),
 * Termine derselben Kette bleiben lückenlos beieinander und stehen in der Reihenfolge der Kette.
 *
 * @param {(a: Object, b: Object) => number} compare Vergleich der gewählten Sortierung
 * @param {Map<string, Object>} anchors Ergebnis von chainSortAnchors
 */
export function compareKeepingChainsTogether(compare, anchors) {
    const anchorOf = (row) => anchors.get(row.process_chain_id) ?? row
    const blockOf = (row) => (anchors.has(row.process_chain_id) ? `chain_${row.process_chain_id}` : `row_${row.id ?? row.localUid ?? ''}`)
    const moment = (row) => `${row.day || ''} ${row.start_time || ''}`
    return (a, b) => {
        if (blockOf(a) === blockOf(b)) {
            return (Number(a.process_chain_position) || 0) - (Number(b.process_chain_position) || 0)
                || moment(a).localeCompare(moment(b))
        }
        return compare(anchorOf(a), anchorOf(b)) || blockOf(a).localeCompare(blockOf(b))
    }
}

/** Zeile der Kettenübersicht im Terminfenster, z. B. "Aufbau · Hamlet · 11.03.2027, 09:00 bis 17:00 · Saal". */
export function describeChainEvent(entry, t) {
    return [
        entry.event_type_name,
        entry.event_name ? `„${entry.event_name}“` : null,
        localPeriod(entry, t).join(', '),
        entry.room_name ?? t('no room'),
    ].filter(Boolean).join(' · ')
}

/**
 * Markiert in den Zeilen der Massen-Termine, wo ein Kettenblock beginnt und endet (nur bei aktiver
 * Gruppierung gibt es Kettenüberschriften). Die Überschrift ist der Kopf des Rahmens ('top'), die Termine
 * darunter sind 'middle', der letzte Termin des Blocks ist 'bottom'. Die Liste ist virtualisiert, deshalb
 * trägt jede Zeile ihr eigenes Rahmenstück; zusammen ergeben sie einen durchgehenden Rahmen je Kette.
 */
export function markChainFrames(rows) {
    let open = null
    const close = () => {
        if (open) open.chainFrame = 'bottom'
        open = null
    }
    rows.forEach((row) => {
        if (row.kind === 'divider' && row.group?.chain) {
            close()
            row.chainFrame = 'top'
        } else if (row.kind === 'event' && row.inChainBlock) {
            row.chainFrame = 'middle'
            open = row
        } else {
            close()
        }
    })
    close()
    return rows
}

/** Rahmenstück einer Zeile; der Inhalt bleibt auf der gemeinsamen Ankerlinie (Rand + Innenabstand = Außenabstand). */
export function chainFrameClass(frame) {
    if (!frame) return ''
    const sides = '-mx-1 px-[3px] border-x border-info/50 bg-info/5'
    if (frame === 'top') return `${sides} border-t rounded-t-xl pt-2`
    if (frame === 'bottom') return `${sides} border-b rounded-b-xl pb-2`
    return `${sides} pb-2`
}

/**
 * Ein Termin im Fenster "Kette mitverschieben": die Bezeichnung des Folgetermins aus der Regel steht vorne,
 * wenn eine vergeben ist (z. B. "Aufbau"), danach die Termindaten. Ohne Bezeichnung nur die Termindaten.
 */
export function describeChainMember(entry, t) {
    return [entry.label || null, describeChainEvent(entry, t)].filter(Boolean).join(' · ')
}

/**
 * Abschlussübersicht einer Terminkette: nur die Termine, die in diesem Durchlauf angelegt wurden, in der
 * Reihenfolge der Kette (Ausgangstermin zuerst).
 */
export function createdChainEntries(chainEvents, createdIds) {
    const created = new Set((createdIds ?? []).map(Number))
    return (chainEvents ?? [])
        .filter((entry) => created.has(Number(entry.id)))
        .sort((a, b) => (a.position - b.position) || String(a.start_local).localeCompare(String(b.start_local)))
}

/**
 * Entspricht ein berechneter Folgetermin einer Zeile der Massen-Termine (gleicher Typ, Raum und Zeitraum)?
 * Damit erkennt die Vorschau auch noch nicht gespeicherte Zeilen als "gibt es schon".
 */
export function draftMatchesBulkRow(draft, row) {
    if (!draft || !row) return false
    const [startDay, startClock = ''] = String(draft.start_local ?? '').split(' ')
    const [endDay, endClock = ''] = String(draft.end_local ?? '').split(' ')
    const rowAllDay = !(row.start_time && row.end_time)
    if (Number(row.type?.id) !== Number(draft.eventTypeId)) return false
    if (Number(row.room?.id ?? 0) !== Number(draft.roomId ?? 0)) return false
    if (row.day !== startDay || (row.end_day || row.day) !== endDay) return false
    if (rowAllDay !== !!draft.allDay) return false
    return rowAllDay || (String(row.start_time).slice(0, 5) === startClock.slice(0, 5)
        && String(row.end_time).slice(0, 5) === endClock.slice(0, 5))
}

/**
 * Herleitung der vorbelegten Zeiten eines berechneten Folgetermins, z. B.
 * "Berechnet aus dem Ausgangstermin „Hamlet“ (…): beginnt 0:00 nach Ende des Ausgangstermins, …".
 */
export function describeDraftDerivation(draft, t) {
    if (!draft?.derivation) return ''
    const kind = draft.reference?.kind === 'previous' ? 'previous' : 'trigger'
    const derivation = draft.derivation
    const timing = describeFollowUpTiming({
        day_offset: derivation.day_offset,
        time_mode: derivation.time_mode,
        start_mode: derivation.start?.mode,
        start_offset: derivation.start?.minutes,
        start_time: formatLocalTime(draft.start_local),
        end_mode: derivation.end?.mode,
        end_offset: derivation.end?.minutes,
        duration: derivation.end?.minutes,
        end_time: formatLocalTime(draft.end_local),
    }, kind, t)
    const origin = kind === 'previous'
        ? t('Calculated from the previous event {event}', { event: describeReferenceEvent(draft.reference, t) })
        : t('Calculated from the initial event {event}', { event: describeReferenceEvent(draft.reference, t) })
    return `${origin}: ${timing.replace(/\.$/, '')}.`
}

/** Kurzname eines Folgetermins für Listen: Bezeichnung, sonst Termintyp, sonst "Folgetermin n". */
export function followUpTitle(params, index, eventTypes, t) {
    if (params?.label) return params.label
    if (params?.event_type_mode === 'specific') {
        const type = (eventTypes ?? []).find((entry) => Number(entry.id) === Number(params.event_type_id))
        if (type) return type.name
    }
    return t('Follow-up event {number}', { number: index + 1 })
}

/** Bedingung als Kurztext, z. B. "Termintyp: Probe, Veranstaltung" oder "Alle Räume". */
export function describeCondition(condition, definition, entities, t) {
    const modeField = definition?.schema?.find((field) => field.key === 'mode')
    const idsField = definition?.schema?.find((field) => field.key === 'ids')
    if (!modeField) return definition ? t(definition.label) : ''
    if (condition?.params?.mode !== 'selected') {
        return t(modeField.options.find((option) => option.value === 'all')?.label ?? definition.label)
    }
    const list = entities?.[idsField?.entity] ?? []
    const names = (condition.params.ids ?? []).map(
        (id) => list.find((entry) => Number(entry.id) === Number(id))?.name ?? t('deleted entry')
    )
    return `${t(definition.label)}: ${names.join(', ')}`
}
