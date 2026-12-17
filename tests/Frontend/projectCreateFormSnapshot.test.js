import assert from 'node:assert/strict'
import test from 'node:test'
import {projectCreateFormSnapshot} from '../../resources/js/Layouts/Components/projectCreateFormSnapshot.js'

const emptyForm = () => ({
    name: '',
    artists: '',
    crm_artist_contact_ids: null,
    assignedSectorIds: [],
    assignedCategoryIds: [],
    assignedGenreIds: [],
    mainCategoryId: null,
    mainGenreId: null,
    mainSectorId: null,
    selectedGroup: null,
    budget_deadline: '',
    cost_center: '',
    icon: null,
    color: null,
    marked_as_done: false,
})

const snapshot = (overrides = {}, form = {}) => projectCreateFormSnapshot({
    form: {...emptyForm(), ...form},
    ...overrides,
})

test('an untouched form equals its initial snapshot', () => {
    assert.equal(snapshot(), snapshot())
})

test('values that only differ in emptiness are not a change', () => {
    assert.equal(snapshot({}, {name: '  ', artists: null, budget_deadline: null, cost_center: undefined}), snapshot())
    assert.equal(snapshot({}, {crm_artist_contact_ids: []}), snapshot())
})

test('every typed field counts as a change', () => {
    const changes = [
        {name: 'Sommerfest'},
        {artists: 'Ensemble'},
        {crm_artist_contact_ids: [4]},
        {assignedSectorIds: [1]},
        {assignedCategoryIds: [1]},
        {assignedGenreIds: [1]},
        {mainCategoryId: 1},
        {budget_deadline: '2026-12-31'},
        {cost_center: '4711'},
        {icon: 'IconStar'},
        {color: '#ff0000'},
        {marked_as_done: true},
    ]

    changes.forEach((change) => {
        assert.notEqual(snapshot({}, change), snapshot(), JSON.stringify(change))
    })
})

test('selections outside the form count as a change', () => {
    assert.notEqual(snapshot({assignedUsers: [{id: 3}]}), snapshot())
    assert.notEqual(snapshot({selectedState: {id: 2}}), snapshot())
    assert.notEqual(snapshot({projectGroupProjects: [{id: 9}]}), snapshot())
    assert.notEqual(snapshot({createProjectGroup: true}), snapshot())
    assert.notEqual(snapshot({addToProjectGroup: true}), snapshot())
})

test('the order of selected entries does not matter', () => {
    assert.equal(
        snapshot({assignedUsers: [{id: 1}, {id: 2}]}, {assignedGenreIds: [5, 6]}),
        snapshot({assignedUsers: [{id: 2}, {id: 1}]}, {assignedGenreIds: [6, 5]}),
    )
})

test('a chosen project group only counts while the assignment is switched on', () => {
    const group = {selectedGroup: {id: 7}}

    assert.notEqual(snapshot({addToProjectGroup: true}, group), snapshot({addToProjectGroup: true}))
    assert.equal(snapshot({addToProjectGroup: false}, group), snapshot({addToProjectGroup: false}))
})
