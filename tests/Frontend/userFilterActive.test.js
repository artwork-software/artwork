import assert from 'node:assert/strict'
import test from 'node:test'
import { hasActiveUserFilter } from '../../resources/js/Helper/userFilterActive.js'

// Frisch angelegter Eintrag, wie ihn die Datenbank liefert: nichts gewählt, Freie Mitarbeitende sichtbar
const untouched = {
    id: 1, user_id: 1, filter_type: 'calendar_filter', start_date: '2027-01-01', end_date: '2027-12-31',
    event_type_ids: null, room_ids: null, area_ids: null, room_attribute_ids: null, room_category_ids: null,
    event_property_ids: null, craft_ids: null, project_state_ids: null,
    show_only_users_with_open_violations: false, show_freelancers: true,
    created_at: '2026-03-19', updated_at: '2026-11-02',
}

test('ohne gewählten Filter zeigt das Filter-Symbol keinen Punkt', () => {
    assert.equal(hasActiveUserFilter(untouched), false)
    assert.equal(hasActiveUserFilter({ ...untouched, room_ids: [], show_freelancers: 1 }), false)
    assert.equal(hasActiveUserFilter(null), false)
    assert.equal(hasActiveUserFilter(undefined), false)
})

test('der Anzeige-Schalter für freie Mitarbeitende zählt nicht als Filter', () => {
    assert.equal(hasActiveUserFilter({ ...untouched, show_freelancers: false }), false)
})

test('gewählte Filter schalten den Punkt ein', () => {
    assert.equal(hasActiveUserFilter({ ...untouched, room_ids: [3] }), true)
    assert.equal(hasActiveUserFilter({ ...untouched, project_state_ids: [1, 2] }), true)
    assert.equal(hasActiveUserFilter({ ...untouched, show_only_users_with_open_violations: true }), true)
    assert.equal(hasActiveUserFilter({ ...untouched, show_only_users_with_open_violations: 1 }), true)
})
