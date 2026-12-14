import test from 'node:test'
import assert from 'node:assert/strict'
import {
    buildContainers,
    changesGroup,
    isFiltered,
    isRestrictedWithoutPermitted,
    kindCounts,
    movePayload,
    restrictionIsIncomplete,
    visibleTags,
} from '../../resources/js/Pages/InventorySetting/Components/Tags/tagList.js'

const groups = [
    {id: 2, name: 'Ton', position: 2},
    {id: 1, name: 'Licht', position: 1},
]

const tags = [
    {id: 10, name: 'Scheinwerfer', inventory_tag_group_id: 1, position: 2},
    {id: 11, name: 'Dimmer', inventory_tag_group_id: 1, position: 1},
    {id: 12, name: 'Mikrofon', inventory_tag_group_id: 2, position: 1, has_restricted_permissions: true, allowed_users: [{id: 5}]},
    {id: 13, name: 'Lager', inventory_tag_group_id: null, position: 1, has_restricted_permissions: true, allowed_users: [], allowed_departments: []},
    {id: 14, name: 'Verwaist', inventory_tag_group_id: 99, position: 2},
]

test('Tags werden nach Position in ihre Gruppen einsortiert, verwaiste landen ohne Gruppe', () => {
    const {groups: containers, ungrouped} = buildContainers(groups, tags)

    assert.deepEqual(containers.map((container) => container.name), ['Licht', 'Ton'])
    assert.deepEqual(containers[0].tags.map((tag) => tag.id), [11, 10])
    assert.deepEqual(containers[1].tags.map((tag) => tag.id), [12])
    assert.deepEqual(ungrouped.tags.map((tag) => tag.id), [13, 14])
})

test('die Behälter arbeiten auf Kopien, die Ausgangsdaten bleiben unverändert', () => {
    const {groups: containers} = buildContainers(groups, tags)
    containers[0].tags[0].name = 'geändert'

    assert.equal(tags[1].name, 'Dimmer')
})

test('eingeschränkt ohne Berechtigte gilt als ungültig', () => {
    assert.equal(isRestrictedWithoutPermitted(tags[3]), true)
    assert.equal(isRestrictedWithoutPermitted(tags[2]), false)
    assert.equal(isRestrictedWithoutPermitted(tags[0]), false)
    assert.equal(isRestrictedWithoutPermitted({has_restricted_permissions: true, allowed_departments: [{id: 1}]}), false)

    assert.equal(restrictionIsIncomplete(true, [], []), true)
    assert.equal(restrictionIsIncomplete(true, [], [{id: 1}]), false)
    assert.equal(restrictionIsIncomplete(false, [], []), false)
})

test('die Suche findet Tags über alle Gruppen, ein passender Gruppenname zeigt die ganze Gruppe', () => {
    const {groups: containers, ungrouped} = buildContainers(groups, tags)

    assert.deepEqual(visibleTags(containers[0], {query: 'dim', kind: 'all'}).map((tag) => tag.id), [11])
    assert.deepEqual(visibleTags(containers[1], {query: 'dim', kind: 'all'}), [])
    assert.deepEqual(visibleTags(containers[0], {query: ' LICHT ', kind: 'all'}).map((tag) => tag.id), [11, 10])
    assert.deepEqual(visibleTags(ungrouped, {query: '', kind: 'invalid'}).map((tag) => tag.id), [13])
    assert.deepEqual(visibleTags(containers[1], {query: '', kind: 'restricted'}).map((tag) => tag.id), [12])
})

test('Filterzustand und Zähler', () => {
    assert.equal(isFiltered({query: '', kind: 'all'}), false)
    assert.equal(isFiltered({query: ' ', kind: 'all'}), false)
    assert.equal(isFiltered({query: 'a', kind: 'all'}), true)
    assert.equal(isFiltered({query: '', kind: 'invalid'}), true)
    assert.deepEqual(kindCounts(tags), {all: 5, restricted: 2, invalid: 1})
})

test('Verschieben liefert Zielgruppe und Reihenfolge des Ziels', () => {
    const {groups: containers, ungrouped} = buildContainers(groups, tags)
    const moved = containers[0].tags.shift()
    containers[1].tags.unshift(moved)

    assert.deepEqual(movePayload(moved, containers[1]), {
        tag_id: 11,
        inventory_tag_group_id: 2,
        ordered_ids: [11, 12],
    })
    assert.equal(changesGroup(moved, containers[1]), true)
    assert.equal(changesGroup(containers[1].tags[1], containers[1]), false)
    assert.equal(changesGroup(ungrouped.tags[0], ungrouped), false)
    assert.equal(movePayload(moved, ungrouped).inventory_tag_group_id, null)
})
