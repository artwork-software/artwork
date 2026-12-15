import assert from 'node:assert/strict'
import test from 'node:test'
import {
    isPlanningState,
    planningStateChangePrompt,
} from '../../resources/js/Layouts/Components/projectPlanningStateChange.js'

const planning = {id: 7, is_planning: 1}
const fixed = {id: 3, is_planning: 0}

test('recognizes planning states in every shape the backend sends', () => {
    assert.equal(isPlanningState({is_planning: 1}), true)
    assert.equal(isPlanningState({is_planning: true}), true)
    assert.equal(isPlanningState({is_planning: '1'}), true)
    assert.equal(isPlanningState({is_planning: 0}), false)
    assert.equal(isPlanningState({is_planning: '0'}), false)
    assert.equal(isPlanningState({is_planning: false}), false)
    assert.equal(isPlanningState({is_planning: null}), false)
    assert.equal(isPlanningState(null), false)
    assert.equal(isPlanningState(undefined), false)
})

test('asks to convert events when switching from a fixed to a planning state', () => {
    assert.equal(planningStateChangePrompt(fixed, planning), 'toPlanning')
})

test('asks to convert events when a project without status gets a planning state', () => {
    assert.equal(planningStateChangePrompt(null, planning), 'toPlanning')
    assert.equal(planningStateChangePrompt(undefined, planning), 'toPlanning')
})

test('asks to convert events when the previous state has no planning flag stored', () => {
    assert.equal(planningStateChangePrompt({id: 2, is_planning: null}, planning), 'toPlanning')
})

test('asks to take over planning events when leaving a planning state', () => {
    assert.equal(planningStateChangePrompt(planning, fixed), 'fromPlanning')
    assert.equal(planningStateChangePrompt(planning, {id: 2, is_planning: null}), 'fromPlanning')
    assert.equal(planningStateChangePrompt(planning, null), 'fromPlanning')
})

test('asks nothing when the planning flag does not change', () => {
    assert.equal(planningStateChangePrompt(fixed, fixed), null)
    assert.equal(planningStateChangePrompt(planning, {id: 8, is_planning: true}), null)
    assert.equal(planningStateChangePrompt(null, fixed), null)
    assert.equal(planningStateChangePrompt(null, null), null)
})
