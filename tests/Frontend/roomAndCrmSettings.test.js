import test from 'node:test'
import assert from 'node:assert/strict'
import {
    deleteDialogTexts as roomDeleteTexts,
    orderChanged,
    upcomingEventsIn,
} from '../../resources/js/Pages/Areas/Composables/areaListTools.js'
import {
    canDelete,
    deleteDialogTexts as crmDeleteTexts,
    deleteRouteName,
    isNameTaken,
    orderPayload,
    otherNames,
    propertyUsage,
    succeededWithoutError,
    typeUsage,
} from '../../resources/js/Pages/CRM/Settings/crmSettingsTools.js'

const area = {id: 1, name: 'Haupthaus', rooms: [{id: 10, name: 'Große Bühne'}, {id: 11, name: 'Foyer'}]}
const eventCounts = {10: 4}
const keys = (texts) => texts.sentences.map((sentence) => sentence.key)

test('Termine der Räume werden zusammengezählt, Räume ohne Eintrag zählen als null', () => {
    assert.equal(upcomingEventsIn([10, 11], eventCounts), 4)
    assert.equal(upcomingEventsIn([11], eventCounts), 0)
    assert.equal(upcomingEventsIn([10], []), 0)
    assert.equal(upcomingEventsIn(undefined, undefined), 0)
})

test('Rückfrage zum Raum nennt Namen, Termine und den Papierkorb', () => {
    const texts = roomDeleteTexts('room', area.rooms[0], {eventCounts})

    assert.equal(texts.toTrash, true)
    assert.deepEqual(texts.sentences[0].params, {name: 'Große Bühne'})
    assert.equal(texts.sentences[1].count, 4)
    assert.match(texts.sentences[2].key, /restore the room/)

    const quiet = roomDeleteTexts('room', area.rooms[1], {eventCounts})
    assert.equal(quiet.sentences[1].count, undefined)
    assert.match(quiet.sentences[1].key, /^No current or upcoming events/)
})

test('Rückfrage zum Areal nennt die Zahl der Räume und ihrer Termine', () => {
    const texts = roomDeleteTexts('area', area, {eventCounts})

    assert.equal(texts.toTrash, true)
    assert.deepEqual(texts.sentences[0].params, {name: 'Haupthaus'})
    assert.deepEqual(texts.sentences[1], {key: 'Its {count} rooms are moved with it.', count: 2})
    assert.equal(texts.sentences[2].count, 4)

    const empty = roomDeleteTexts('area', {id: 2, name: 'Leer', rooms: []}, {eventCounts})
    assert.deepEqual(keys(empty), [
        'The area “{name}” is moved to the recycle bin.',
        'It contains no rooms.',
        'You can restore the area and its rooms from the recycle bin.',
    ])
})

test('Sammelaktionen zählen die betroffenen Räume', () => {
    const bulk = roomDeleteTexts('bulk', null, {selectedRoomIds: [10, 11, 20], eventCounts})
    assert.equal(bulk.sentences[0].count, 3)
    assert.equal(bulk.sentences[1].count, 4)

    const allOfArea = roomDeleteTexts('areaRooms', area, {eventCounts: {}})
    assert.equal(allOfArea.sentences[0].count, 2)
    assert.deepEqual(allOfArea.sentences[0].params, {name: 'Haupthaus'})
    assert.equal(allOfArea.sentences[1].count, undefined)
})

test('Kategorien und Eigenschaften werden endgültig gelöscht und nennen ihre Verwendung', () => {
    const used = roomDeleteTexts('category', {id: 5, name: 'Spielstätte'}, {categoryUsage: {5: 3}})
    assert.equal(used.toTrash, false)
    assert.equal(used.title, 'Delete room category')
    assert.deepEqual(used.sentences[1], {key: '{count} rooms lose this assignment.', count: 3})

    const unused = roomDeleteTexts('attribute', {id: 6, name: 'Klimaanlage'}, {attributeUsage: {}})
    assert.equal(unused.title, 'Delete room property')
    assert.deepEqual(unused.sentences[1], {key: 'It is not assigned to any room.'})
})

test('eine unveränderte Reihenfolge wird nicht gespeichert', () => {
    assert.equal(orderChanged([{id: 1}, {id: 2}], [{id: 1}, {id: 2}]), false)
    assert.equal(orderChanged([{id: 1}, {id: 2}], [{id: 2}, {id: 1}]), true)
    assert.equal(orderChanged([{id: 1}], [{id: 1}, {id: 2}]), true)
    assert.equal(orderChanged(undefined, undefined), false)
})

test('Löschen ist nur gesperrt, wenn der Server es ausdrücklich meldet', () => {
    assert.equal(canDelete({can_delete: false, delete_blocked_reason: 'System'}), false)
    assert.equal(canDelete({can_delete: true}), true)
    assert.equal(canDelete({}), true)
})

test('jede Art hat ihre Löschroute', () => {
    assert.equal(deleteRouteName('type'), 'crm.types.destroy')
    assert.equal(deleteRouteName('group'), 'crm.groups.destroy')
    assert.equal(deleteRouteName('property'), 'crm.properties.destroy')
})

test('Reihenfolge wird fortlaufend ab 1 übertragen', () => {
    assert.deepEqual(orderPayload([{id: 7, name: 'B'}, {id: 3, name: 'A'}]), [
        {id: 7, sort_order: 1},
        {id: 3, sort_order: 2},
    ])
    assert.deepEqual(orderPayload(undefined), [])
})

test('Dublettenprüfung ignoriert Schreibweise und den unveränderten eigenen Namen', () => {
    const items = [{id: 1, name: 'Adresse'}, {id: 2, name: 'Konditionen'}]

    assert.deepEqual(otherNames(items, items[0]), ['Konditionen'])
    assert.deepEqual(otherNames(items), ['Adresse', 'Konditionen'])
    assert.equal(isNameTaken(['Konditionen'], ' konditionen '), true)
    assert.equal(isNameTaken(['Konditionen'], 'Honorar'), false)
    assert.equal(isNameTaken(['Konditionen'], ''), false)
    // Altbestand mit doppeltem Namen bleibt bearbeitbar, solange der Name nicht geändert wird
    assert.equal(isNameTaken(['Adresse'], 'Adresse', 'Adresse'), false)
})

test('Verwendungszahlen fallen ohne Angabe auf null zurück', () => {
    assert.equal(propertyUsage({filled_contacts_count: 4}), 4)
    assert.equal(propertyUsage({}), 0)
    assert.deepEqual(typeUsage({contacts_count: 3, trashed_contacts_count: 1}), {active: 3, trashed: 1})
    assert.deepEqual(typeUsage({}), {active: 0, trashed: 0})
})

test('Rückfrage zur Eigenschaft nennt die Kontakte mit Wert', () => {
    const used = crmDeleteTexts('property', {name: 'Gage', filled_contacts_count: 12})
    assert.equal(used.title, 'Delete property')
    assert.equal(used.sentences[1].count, 12)
    assert.match(used.sentences[1].key, /cannot be undone/)

    const unused = crmDeleteTexts('property', {name: 'Gage', filled_contacts_count: 0})
    assert.deepEqual(unused.sentences[1], {key: 'No contact has a value for it.'})
})

test('Rückfrage zur Gruppe nennt Eigenschaften und betroffene Kontakte', () => {
    const used = crmDeleteTexts('group', {name: 'Adresse', properties_count: 3, filled_contacts_count: 8})
    assert.equal(used.title, 'Delete property group')
    assert.deepEqual(used.sentences[1], {key: 'Its {count} properties are deleted with it.', count: 3})
    assert.equal(used.sentences[2].count, 8)

    const unused = crmDeleteTexts('group', {name: 'Adresse', properties: [{id: 1}], filled_contacts_count: 0})
    assert.equal(unused.sentences[1].count, 1)
    assert.deepEqual(unused.sentences[2], {key: 'No contact has a value in this group.'})

    const empty = crmDeleteTexts('group', {name: 'Leer', properties: []})
    assert.deepEqual(keys(empty), [
        'The property group “{name}” is deleted permanently.',
        'It contains no properties.',
    ])
})

test('ein Kontakttyp lässt sich nur ohne Kontakte löschen, die Rückfrage sagt das', () => {
    assert.deepEqual(keys(crmDeleteTexts('type', {name: 'Agentur'})), [
        'The contact type “{name}” is deleted.',
        'No contacts are assigned to it.',
    ])
})

test('Erfolg gilt nur ohne Fehler-Flash des Servers', () => {
    assert.equal(succeededWithoutError({props: {flash: {success: 'Gelöscht', error: null}}}), true)
    assert.equal(succeededWithoutError({props: {flash: {error: 'Systemeigenschaften können nicht gelöscht werden.'}}}), false)
    assert.equal(succeededWithoutError({props: {}}), true)
    assert.equal(succeededWithoutError(undefined), true)
})
