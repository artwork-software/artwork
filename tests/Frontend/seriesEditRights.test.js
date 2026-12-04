import test from 'node:test'
import assert from 'node:assert/strict'
import {notEditableSeriesEventsInScope} from '../../resources/js/Helper/seriesEditRights.js'

const occurrences = [
    {start: '2026-12-01 10:00', canEdit: false},
    {start: '2026-12-08 10:00', canEdit: true, isCurrent: true},
    {start: '2026-12-15 10:00', canEdit: false},
    {start: '2026-12-22 10:00', canEdit: false, isTrashed: true},
    {start: '2026-12-29 10:00', canEdit: true},
]

test('nur dieser Termin: nichts bleibt unverändert', () => {
    assert.equal(notEditableSeriesEventsInScope(occurrences, 'single'), 0)
})

test('alle: zählt fremde aktive Termine, nicht den Papierkorb', () => {
    assert.equal(notEditableSeriesEventsInScope(occurrences, 'all'), 2)
})

test('folgende: nur fremde Termine nach dem bearbeiteten', () => {
    assert.equal(notEditableSeriesEventsInScope(occurrences, 'following'), 1)
})

test('ohne Rechte-Angabe (ältere Antwort) oder ohne Daten: kein Hinweis', () => {
    assert.equal(notEditableSeriesEventsInScope([{start: '2026-12-01 10:00'}, {start: '2026-12-02 10:00', isCurrent: true}], 'all'), 0)
    assert.equal(notEditableSeriesEventsInScope(null, 'all'), 0)
})
