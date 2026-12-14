import assert from 'node:assert/strict'
import test from 'node:test'
import {
    describeChainEvent,
    describeReferenceEvent,
    draftMatchesBulkRow,
    describeDraftDerivation,
    formatLocalDate,
    formatLocalTime,
    formatMinutes,
    visibleFields,
    withDefaults,
    wallClockMinutes,
    describeShift,
    nextPlannedStep,
    groupEventsByChain,
    chainFrameClass,
    chainSortAnchors,
    markChainFrames,
    describeChainMember,
    compareKeepingChainsTogether,
} from '../../resources/js/Helper/processChain.js'

// Übersetzung wie vue-i18n: Platzhalter {name} werden ersetzt, der Schlüssel bleibt der Text
const t = (key, values = {}) => key.replace(/\{(\w+)\}/g, (match, name) => values[name] ?? match)

const schema = [
    {key: 'time_mode', default: 'times'},
    {key: 'start_mode', default: 'offset_end', show_if: {field: 'time_mode', in: ['times']}},
    {key: 'start_time', default: '09:00', show_if: {field: 'start_mode', in: ['fixed']}},
    {key: 'start_offset', default: 0, show_if: {field: 'start_mode', in: ['offset_start', 'offset_end']}},
]

test('fields depending on a hidden field stay hidden', () => {
    assert.deepEqual(visibleFields(schema, {time_mode: 'all_day', start_mode: 'fixed'}).map((field) => field.key), ['time_mode'])
    assert.deepEqual(
        visibleFields(schema, {time_mode: 'times', start_mode: 'fixed'}).map((field) => field.key),
        ['time_mode', 'start_mode', 'start_time']
    )
})

test('defaults are filled for visible fields and values of hidden fields are dropped', () => {
    assert.deepEqual(withDefaults(schema, {start_time: '11:00'}), {time_mode: 'times', start_mode: 'offset_end', start_offset: 0})
    assert.deepEqual(withDefaults(schema, {time_mode: 'all_day', start_offset: 30}), {time_mode: 'all_day'})
})

test('local date and time are shown in the german format', () => {
    assert.equal(formatLocalDate('2027-03-12 22:30'), '12.03.2027')
    assert.equal(formatLocalTime('2027-03-12 22:30'), '22:30')
    assert.equal(formatMinutes(150), '2:30')
})

test('the derivation names the reference event and ends with exactly one full stop', () => {
    const draft = {
        start_local: '2027-03-12 22:30',
        end_local: '2027-03-13 00:30',
        reference: {kind: 'previous', event_name: 'Hamlet', start_local: '2027-03-12 19:30', end_local: '2027-03-12 22:30'},
        derivation: {day_offset: 0, time_mode: 'times', start: {mode: 'offset_end', minutes: 0}, end: {mode: 'duration', minutes: 120}},
    }
    const text = describeDraftDerivation(draft, (key, values) => (key === 'after a duration of {duration}' ? `nach einer Dauer von ${values.duration} Std.` : t(key, values)))

    assert.match(text, /^Calculated from the previous event /)
    assert.match(text, /Hamlet/)
    assert.ok(text.endsWith('Std.'))
    assert.ok(!text.endsWith('..'))
    assert.equal(describeDraftDerivation({}, t), '')
})

test('an all-day reference event is described without clock times', () => {
    assert.equal(
        describeReferenceEvent({event_name: 'Sperrtag', event_type_name: 'Blocker', start_local: '2027-03-12 00:00', end_local: '2027-03-12 23:59', all_day: true}, t),
        '„Sperrtag“ (Blocker, 12.03.2027, all day)'
    )
    assert.equal(
        describeReferenceEvent({event_type_name: 'Blocker', start_local: '2027-03-12 00:00', end_local: '2027-03-13 23:59', all_day: true}, t),
        'Blocker (12.03.2027 to 13.03.2027, all day)'
    )
})

test('a chain event is listed with type, name, period and room', () => {
    assert.equal(
        describeChainEvent({event_type_name: 'Abbau', event_name: 'Hamlet', room_name: 'Saal', start_local: '2027-03-12 22:30', end_local: '2027-03-13 00:30', all_day: false}, t),
        'Abbau · „Hamlet“ · 12.03.2027, 22:30 to 13.03.2027, 00:30 · Saal'
    )
    assert.equal(
        describeChainEvent({event_type_name: 'Probe', event_name: null, room_name: null, start_local: '2027-03-12 10:00', end_local: '2027-03-12 13:00', all_day: false}, t),
        'Probe · 12.03.2027, 10:00 to 13:00 · no room'
    )
})

test('a calculated follow-up is recognised in unsaved bulk rows', () => {
    const draft = {eventTypeId: 8, roomId: 5, allDay: false, start_local: '2027-03-12 22:30', end_local: '2027-03-13 00:30'}
    const row = {type: {id: 8}, room: {id: 5}, day: '2027-03-12', end_day: '2027-03-13', start_time: '22:30', end_time: '00:30'}
    assert.equal(draftMatchesBulkRow(draft, row), true)
    assert.equal(draftMatchesBulkRow(draft, {...row, start_time: '22:00'}), false)
    assert.equal(draftMatchesBulkRow(draft, {...row, room: {id: 6}}), false)
    assert.equal(draftMatchesBulkRow(draft, {...row, start_time: '', end_time: ''}), false)
    assert.equal(
        draftMatchesBulkRow({eventTypeId: 1, roomId: 5, allDay: true, start_local: '2027-03-13 00:00', end_local: '2027-03-13 23:59'},
            {type: {id: 1}, room: {id: 5}, day: '2027-03-13', end_day: '', start_time: '', end_time: ''}),
        true
    )
})

test('wallClockMinutes misst Abstände nach Uhrzeit, auch über Tages- und Monatsgrenzen', () => {
    const before = wallClockMinutes('2027-03-31', '19:30')
    assert.equal(wallClockMinutes('2027-04-07', '19:30') - before, 7 * 1440)
    assert.equal(wallClockMinutes('2027-03-31', '18:00') - before, -90)
    // Zeitumstellung (28.03.2027) zählt nicht mit: derselbe Wandzeit-Abstand
    assert.equal(wallClockMinutes('2027-03-29', '10:00') - wallClockMinutes('2027-03-27', '10:00'), 2 * 1440)
    assert.equal(wallClockMinutes('', '10:00'), null)
    assert.equal(wallClockMinutes('2027-03-29', null), null)
})

test('describeShift nennt Tage, Stunden und Richtung', () => {
    const t = (key, params = {}) => key.replace(/\{(\w+)\}/g, (match, name) => params[name])
    assert.equal(describeShift(7 * 1440, t), '7 day(s) later')
    assert.equal(describeShift(-90, t), '1:30 h earlier')
    assert.equal(describeShift(1440 + 150, t), '1 day(s) and 2:30 h later')
})

test('nextPlannedStep überspringt abgewählte Schritte und merkt sich vorhandene als vorherigen Termin', () => {
    assert.deepEqual(nextPlannedStep(0, 3), { step: 1, previousEventId: null })
    assert.deepEqual(nextPlannedStep(3, 3), { step: null, previousEventId: null })
    assert.deepEqual(nextPlannedStep(0, 3, [false, false, true]), { step: 3, previousEventId: null })
    // Schritt 2 ist abgewählt, weil es ihn schon gibt: Schritt 3 rechnet ab dem vorhandenen Termin
    assert.deepEqual(nextPlannedStep(1, 3, [true, false, true], { 2: 77 }), { step: 3, previousEventId: 77 })
    assert.deepEqual(nextPlannedStep(1, 3, [true, false, false], { 2: 77 }), { step: null, previousEventId: 77 })
    // "Überspringen" ohne Auswahl (plan = null) geht einfach zum nächsten Schritt
    assert.deepEqual(nextPlannedStep(1, 3, null, { 2: 77 }), { step: 2, previousEventId: null })
})

test('groupEventsByChain stellt Ketten zusammen: Ausgangstermin zuerst, Ketten nach frühestem Termin, Rest am Ende', () => {
    const t = (key, params = {}) => key.replace(/\{(\w+)\}/g, (match, name) => params[name])
    const row = (id, day, time, chain = null, position = null, name = null) => ({
        id, day, start_time: time, process_chain_id: chain, process_chain_position: position, process_rule_name: name,
    })
    const groups = groupEventsByChain([
        row(1, '2027-03-10', '10:00'),
        row(2, '2027-03-13', '08:00', 'b', 2, 'Gastspiel'),
        row(3, '2027-03-12', '19:30', 'b', 0, 'Gastspiel'),
        row(4, '2027-03-11', '09:00', 'a', 1, 'Führung'),
        row(5, '2027-03-12', '22:30', 'b', 1, 'Gastspiel'),
        row(6, '2027-03-11', '08:00', 'a', 0, 'Führung'),
    ], t)

    assert.deepEqual(groups.map((group) => group.key), ['chain_a', 'chain_b', 'no_chain'])
    assert.deepEqual(groups[1].events.map((event) => event.id), [3, 5, 2])
    assert.equal(groups[0].label, 'Event chain "Führung" · 2 event(s) · 11.03.2027')
    assert.equal(groups[1].label, 'Event chain "Gastspiel" · 3 event(s) · 12.03.2027 to 13.03.2027')
    assert.equal(groups[2].label, 'Events without event chain')
    assert.equal(groups[1].chain, true)
    assert.equal(groups[2].chain, false)

    // Ohne Ketten bleibt eine Gruppe ohne Überschrift
    const plain = groupEventsByChain([row(1, '2027-03-10', '10:00')], t)
    assert.deepEqual(plain.map((group) => [group.key, group.label]), [['no_chain', null]])
    assert.deepEqual(groupEventsByChain([], t), [])
})

test('Abschlussübersicht zeigt nur die gerade angelegten Termine in Kettenreihenfolge', async () => {
    const { createdChainEntries } = await import('../../resources/js/Helper/processChain.js');
    const chainEvents = [
        { id: 12, position: 2, start_local: '2027-01-07 15:12' },
        { id: 10, position: 0, start_local: '2027-01-08 11:12' },
        { id: 9, position: 1, start_local: '2027-01-05 10:00' },
        { id: 11, position: 1, start_local: '2027-01-06 13:12' },
    ];

    // Termin 9 gab es in der Kette schon (Nachholen): er gehört nicht zu den angelegten
    assert.deepEqual(createdChainEntries(chainEvents, [10, '11', 12]).map((entry) => entry.id), [10, 11, 12]);
    assert.deepEqual(createdChainEntries(chainEvents, [12, 11]).map((entry) => entry.id), [11, 12]);
    assert.deepEqual(createdChainEntries(null, [1]), []);
    assert.deepEqual(createdChainEntries(chainEvents, null), []);
});

test('Kalender lädt nach einer Terminkette nicht neu, das Terminfenster zeigt die angelegten Termine', async () => {
    const { readFileSync } = await import('node:fs');
    const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

    // Im Projektzeitraum-Modus lud der Kalender nach jeder Kette komplett neu und sprang an den Anfang
    const calendar = read('resources/js/Components/Calendar/BaseCalendar.vue');
    assert.match(calendar, /if \(closedOnPurpose && !options\?\.liveUpdated\)/);

    const eventWindow = read('resources/js/Layouts/Components/EventComponent.vue');
    assert.match(eventWindow, /emit\('closed', true, rooms, days, days, \{ liveUpdated: true \}\)/);
    assert.match(eventWindow, /chainStartState === 'done'/);
    assert.match(eventWindow, /createdChainEntries\(data\?\.process_chain\?\.events, createdIds\)/);
});

test('Kettenübersicht führt zurück zum Ausgangstermin, der dann aktualisiert statt neu angelegt wird', async () => {
    const { readFileSync } = await import('node:fs');
    const eventWindow = readFileSync(new URL('../../resources/js/Layouts/Components/EventComponent.vue', import.meta.url), 'utf8');

    // "Zurück" gibt es nur, solange das Formular noch den Ausgangstermin hält (nach "Speichern und Terminkette")
    assert.match(eventWindow, /v-if="chainTriggerInForm"[\s\S]{0,400}@click="editChainTrigger"/);
    // Die Korrektur darf keinen zweiten Termin anlegen: Update auf den Ausgangstermin, vor dem Anlegen-Zweig
    const update = eventWindow.indexOf('await saveChainTriggerCorrection(data)');
    const create = eventWindow.indexOf("await axios.post('/events', data)");
    assert.ok(update > -1 && update < create);
    assert.match(eventWindow, /axios\.put\(`\/events\/\$\{chain\.value\.triggerEventId\}`, data\)/);
    // Sobald Folgetermine das Formular belegen oder die Kette endet, gibt es kein Zurück mehr
    assert.match(eventWindow, /chain\.value\.mode = mode\n[^\n]*\n\s*chainTriggerInForm\.value = false/);
});

test('Felder einer Gruppe stehen zusammen in einer Karte, Felder ohne Gruppe frei', async () => {
    const { fieldSections } = await import('../../resources/js/Helper/processChain.js');
    const target = { key: 'target', label: 'What kind of event?' };
    const timing = { key: 'timing', label: 'When does it take place?' };
    const sections = fieldSections([
        { key: 'label' },
        { key: 'event_type_mode', group: target },
        { key: 'room_mode', group: target },
        { key: 'day_offset', group: timing },
        { key: 'note' },
    ]);

    assert.deepEqual(sections.map((section) => section.key), [null, 'target', 'timing', null]);
    assert.deepEqual(sections[1].fields.map((field) => field.key), ['event_type_mode', 'room_mode']);
    assert.equal(sections[2].group.label, 'When does it take place?');
    assert.deepEqual(fieldSections(null), []);
});

test('Kettenauswahl im Terminfenster zeigt lange Regelnamen ganz', async () => {
    const { readFileSync } = await import('node:fs');
    const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

    const eventWindow = read('resources/js/Layouts/Components/EventComponent.vue');
    assert.match(eventWindow, /v-if="availableChains\.length > 1" class="w-96 max-w-full"[\s\S]{0,600}wrap-option-labels/);

    // Jede Listbox zeigt den vollen Namen beim Überfahren; mit wrapOptionLabels bricht er um statt abzuschneiden
    const listbox = read('resources/js/Artwork/Listbox/ArtworkBaseListbox.vue');
    assert.match(listbox, /wrapOptionLabels \? 'block whitespace-normal break-words' : 'block truncate'/);
    assert.match(listbox, /:title="useTranslations \? \$t\(getLabel\(item\)\) : getLabel\(item\)"/);
});

test('Kette mit nur einem Folgetermin führt vom Folgetermin zurück zum Ausgangstermin', async () => {
    const { readFileSync } = await import('node:fs');
    const eventWindow = readFileSync(new URL('../../resources/js/Layouts/Components/EventComponent.vue', import.meta.url), 'utf8');

    // Ohne Übersicht überschreibt der Entwurf das Formular: vorher wird der Ausgangstermin festgehalten
    assert.match(eventWindow, /chainTriggerSnapshot\.value = chainTriggerInForm\.value \? snapshotEventForm\(\) : null\n\s*await loadChainStep\(1\)/);
    assert.match(eventWindow, /v-if="canReturnFromDraft"[\s\S]{0,500}@click="editChainTriggerFromDraft"/);
    // Zurück stellt den Ausgangstermin wieder her und speichert danach als Korrektur, nicht als Folgetermin
    assert.match(eventWindow, /chainEditingTrigger\.value = true\n\s*chainDraft\.value = null\n\s*chain\.value\.step = 0\n\s*restoreEventForm\(chainTriggerSnapshot\.value\)/);
    // Der korrigierte Ausgangstermin darf nicht als Konflikt mit sich selbst erscheinen
    assert.match(eventWindow, /return chainEditingTrigger\.value \? \(chain\.value\?\.triggerEventId \?\? null\) : null/);
    assert.equal(eventWindow.match(/currentEventId: collisionEventId\(\)/g)?.length, 2);
    // Nach der Korrektur entscheidet beginChain wieder: Übersicht oder der eine Folgetermin
    assert.match(eventWindow, /async function returnToChainOverview\(\) \{\n\s*chainEditingTrigger\.value = false\n\s*await beginChain\(\)/);
});

test('Massen-Termine: Kettensymbol steht als reines Icon am Zeilenanfang und sortiert nach Ketten', async () => {
    const { readFileSync } = await import('node:fs');
    const dir = '../../resources/js/Pages/Projects/Components/BulkComponents/';
    const row = readFileSync(new URL(dir + 'BulkSingleEvent.vue', import.meta.url), 'utf8');
    const header = readFileSync(new URL(dir + 'BulkHeader.vue', import.meta.url), 'utf8');
    const body = readFileSync(new URL(dir + 'BulkBody.vue', import.meta.url), 'utf8');

    // Symbol steht vor der ersten Spalte (Status), nicht mehr in der Aktionsspalte
    const iconAt = row.indexOf('@click="bulkEventChains.toggleGrouping()"');
    assert.ok(iconAt > -1 && iconAt < row.indexOf('<!-- Status -->'));
    assert.equal(row.split('bulkEventChains.toggleGrouping()').length - 1, 1);
    // kein sichtbarer Button, der Hover-Text nennt die Wirkung des Klicks
    assert.match(row, /toggleGrouping\(\)"\s+:classes-button="isChainInitialEvent/);
    assert.match(row, /: 'text-info hover:text-info\/70 cursor-pointer'"/);
    // der Ausgangstermin hebt sich als gefülltes Symbol von den Folgeterminen ab
    assert.match(row, /\? 'flex size-5 items-center justify-center rounded-full bg-info text-white/);
    assert.match(row, /isChainInitialEvent = computed\(\(\) => !!props\.event\.process_chain_id && !\(Number\(props\.event\.process_chain_position\) > 0\)\)/);
    assert.match(row, /Click: stop grouping event chains\.[\s\S]{0,80}Click: group event chains\./);
    // Kopfzeile und Zeilen halten dieselbe Breite frei, sonst verrutschen die Spalten
    assert.match(row, /bulkEventChains\?\.showColumn\.value" class="flex w-5 shrink-0/);
    assert.match(header, /v-if="showChainColumn" class="w-5 shrink-0/);
    assert.match(body, /:show-chain-column="hasEventChains"/);
    assert.match(body, /isGrouped: groupEventChains,/);
});

test('Terminketten gruppieren behält die Sortierung: Kette steht als Block am Platz ihres Ankers', () => {
    const t = (key, params = {}) => key.replace(/\{(\w+)\}/g, (_, name) => params[name])
    const row = (id, day, time, room, chain = null, position = null) => ({
        id, day, start_time: time, room: { id: room, name: room }, type: { id: 1, name: 'Probe' },
        process_chain_id: chain, process_chain_position: position, process_rule_name: chain ? 'Regel' : null,
    })
    const rows = [
        row(1, '2027-03-12', '10:00', 'Saal'),
        // Kette B: Ausgangstermin im Saal, Folgetermin davor im Foyer und danach in der Werkstatt
        row(2, '2027-03-11', '19:00', 'Saal', 'B', 0),
        row(3, '2027-03-11', '09:00', 'Foyer', 'B', 1),
        row(4, '2027-03-13', '09:00', 'Werkstatt', 'B', 2),
        row(5, '2027-03-10', '08:00', 'Werkstatt'),
        // Kette A beginnt früher als Kette B
        row(6, '2027-03-09', '12:00', 'Foyer', 'A', 0),
        row(7, '2027-03-14', '12:00', 'Foyer', 'A', 1),
    ]
    const anchors = chainSortAnchors(rows, t)
    assert.deepEqual([...anchors.keys()].sort(), ['A', 'B'])
    // Raum vom Ausgangstermin, Zeitpunkt vom frühesten Termin der Kette
    assert.equal(anchors.get('B').room.name, 'Saal')
    assert.equal(`${anchors.get('B').day} ${anchors.get('B').start_time}`, '2027-03-11 09:00')
    assert.match(anchors.get('B').label, /Regel/)

    const byTime = (a, b) => `${a.day} ${a.start_time}`.localeCompare(`${b.day} ${b.start_time}`)
    const ids = (compare) => [...rows].sort(compareKeepingChainsTogether(compare, anchors)).map((entry) => entry.id)

    // chronologisch: die früheste Kette steht oben, Ketten bleiben lückenlos und in Kettenreihenfolge
    assert.deepEqual(ids(byTime), [6, 7, 5, 2, 3, 4, 1])
    // nach Raum: Kette B steht komplett beim Raum des Ausgangstermins, obwohl ihre Termine in drei Räumen liegen
    const byRoom = (a, b) => a.room.name.localeCompare(b.room.name) || byTime(a, b)
    assert.deepEqual(ids(byRoom), [6, 7, 2, 3, 4, 1, 5])
    // ohne Ketten bleibt die Sortierung unverändert
    assert.deepEqual([...rows].sort(compareKeepingChainsTogether(byTime, new Map())).map((entry) => entry.id), [6, 5, 3, 2, 1, 4, 7])
})

test('Massen-Termine: Terminketten gruppieren ist ein eigener Schalter neben der Sortierung', async () => {
    const { readFileSync } = await import('node:fs');
    const body = readFileSync(new URL('../../resources/js/Pages/Projects/Components/BulkComponents/BulkBody.vue', import.meta.url), 'utf8');
    assert.match(body, /v-model="groupEventChains"[\s\S]{0,400}:icon="IconRoute"[\s\S]{0,120}@change="onToggleGroupEventChains"/);
    assert.match(body, /route\('user\.update\.group_event_chains_in_bulk'/);
    // keine eigene Sortierung "4" mehr, die die gewählte Sortierung verdrängt
    assert.doesNotMatch(body, /updateUserSortId\(4\)|bulk_sort_id === 4|sortId === 4/);
    assert.match(body, /groupEventChains\.value \? compareKeepingChainsTogether\(compare, chainAnchors\.value\) : compare/);
    // Gruppen (Raum, Typ, Tag) richten sich nach dem Anker der Kette
    assert.match(body, /groupAnchorOf\(event\)\.room\?\.id/);
    assert.match(body, /groupAnchorOf\(event\)\.day !== currentDay/);
});

test('Regel-Fenster: fehlgeschlagenes Speichern steht als Hinweis am Speichern-Button', async () => {
    const { readFileSync } = await import('node:fs');
    const modal = readFileSync(new URL('../../resources/js/Pages/Settings/ProcessBuilder/ProcessRuleModal.vue', import.meta.url), 'utf8');
    // Hinweis steht im Fuß direkt vor den Buttons
    assert.match(modal, /<template #footer>[\s\S]{0,400}v-if="saveFailed"[\s\S]{0,200}Not saved: not all required fields[\s\S]{0,400}label="Save"/);
    // gesetzt bei Fehlern des Speicherns, beim nächsten Versuch zurückgesetzt; „Regel testen“ setzt ihn nicht
    assert.match(modal, /saving\.value = true\s+saveFailed\.value = false/);
    assert.match(modal, /onError: \(response\) => \{\s+errors\.value = response\s+saveFailed\.value = true/);
    assert.equal(modal.split('saveFailed.value = true').length - 1, 1);
});

test('Kette mitverschieben: Bezeichnung des Folgetermins steht vorne, sonst nur die Termindaten', () => {
    const t = (key, params = {}) => key.replace(/\{(\w+)\}/g, (_, name) => params[name])
    const entry = { event_type_name: 'Aufbau', event_name: 'Hamlet', room_name: 'Saal', start_local: '2027-03-11 09:00', end_local: '2027-03-11 17:00' }
    const plain = describeChainMember(entry, t)
    assert.ok(plain.startsWith('Aufbau · „Hamlet“'))
    assert.doesNotMatch(plain, /Follow-up event/)
    assert.ok(describeChainMember({ ...entry, label: 'Technik' }, t).startsWith('Technik · Aufbau · „Hamlet“'))
})

test('Kette mitverschieben: alle Kettentermine wählbar, der verschobene steht gesondert ohne Auswahl', async () => {
    const { readFileSync } = await import('node:fs');
    const component = readFileSync(new URL('../../resources/js/Layouts/Components/EventComponent.vue', import.meta.url), 'utf8');
    // gesonderter Block ohne Checkbox, mit Kennzeichnung des Ausgangstermins
    assert.match(component, /v-if="!chainShift\.loading && chainShift\.movedEvent"[\s\S]{0,400}describeChainMember\(chainShift\.movedEvent, \$t\)[\s\S]{0,400}Already moved: this is the event you just saved\./);
    // kein "Folgetermin X" mehr vor den Zeilen der Auswahl
    assert.doesNotMatch(component, /number: entry\.position \}\) \}\} · \{\{ describeChainEvent/);
    // angeboten bei jedem weiteren Kettentermin; vorausgewählt nur die späteren
    assert.match(component, /if \(!chainEvents\.value\.some\(\(entry\) => !entry\.current\)\) return 0/);
    assert.match(component, /selected = events\.map\(\(entry\) => !!entry\.can_update && !!entry\.later\)/);
});

test('Massen-Termine: gruppierte Ketten bekommen je Kette einen eigenen, geschlossenen Rahmen', () => {
    const rows = markChainFrames([
        { kind: 'event', inChainBlock: false },
        { kind: 'divider', group: { chain: true } },
        { kind: 'event', inChainBlock: true },
        { kind: 'event', inChainBlock: true },
        { kind: 'divider', group: { chain: true } },
        { kind: 'event', inChainBlock: true },
        { kind: 'divider', group: { label: 'Raum' } },
        { kind: 'event', inChainBlock: false },
        { kind: 'add' },
    ]);
    assert.deepEqual(
        rows.map((row) => row.chainFrame ?? null),
        [null, 'top', 'middle', 'bottom', 'top', 'bottom', null, null, null],
    );
    // zwei Ketten direkt hintereinander: jede schließt unten ab, die nächste beginnt oben neu
    assert.match(chainFrameClass('top'), /border-t rounded-t-xl/);
    assert.match(chainFrameClass('bottom'), /border-b rounded-b-xl/);
    assert.match(chainFrameClass('middle'), /border-x/);
    assert.equal(chainFrameClass(undefined), '');
});

test('Massen-Termine: der Ausgangstermin wird nach dem Anlegen der Kette sofort gekennzeichnet', async () => {
    const { readFileSync } = await import('node:fs');
    const body = readFileSync(new URL('../../resources/js/Pages/Projects/Components/BulkComponents/BulkBody.vue', import.meta.url), 'utf8');
    // die Kennzeichnung steht nicht mehr nur im Zweig für ungespeicherte Zeilen
    assert.match(body, /chainId = origin\.process_chain_id \?\? newChainId\(\);\n    \}\n[\s\S]{0,400}origin\.process_chain_id = chainId;\n    origin\.process_chain_position = origin\.process_chain_position \?\? 0;/);
    assert.match(body, /return markChainFrames\(rows\);/);
});
