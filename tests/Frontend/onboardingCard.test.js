import assert from 'node:assert/strict'
import test from 'node:test'
import {
    dismiss,
    dismissalKey,
    isDismissed,
    setupProgress,
    visibleOnboardingCard,
} from '../../resources/js/Artwork/Onboarding/onboardingCard.js'

function memoryStorage() {
    const data = new Map()
    return {getItem: (key) => data.get(key) ?? null, setItem: (key, value) => data.set(key, String(value))}
}

test('setup progress counts required items only', () => {
    const progress = setupProgress([
        {done: true},
        {done: false},
        {done: false, optional: true},
        {done: true, optional: true},
    ])
    assert.deepEqual(progress, {total: 2, done: 1, open: 1, complete: false, percent: 50})
    assert.equal(setupProgress([{done: true}, {done: false, optional: true}]).complete, true)
    assert.deepEqual(setupProgress(null), {total: 0, done: 0, open: 0, complete: false, percent: 0})
})

test('admins see the setup until every required step is done', () => {
    const storage = memoryStorage()
    assert.equal(visibleOnboardingCard({setupChecklist: [{done: false}], firstSteps: null}, storage, 7), 'setup')
    assert.equal(visibleOnboardingCard({setupChecklist: [{done: true}], firstSteps: null}, storage, 7), null)
})

test('new people see their first steps, others nothing', () => {
    const storage = memoryStorage()
    assert.equal(visibleOnboardingCard({setupChecklist: null, firstSteps: [{key: 'profile'}]}, storage, 7), 'first-steps')
    assert.equal(visibleOnboardingCard({setupChecklist: null, firstSteps: null}, storage, 7), null)
    assert.equal(visibleOnboardingCard(null, storage, 7), null)
})

test('hiding a card is remembered per account and card', () => {
    const storage = memoryStorage()
    dismiss(storage, 'first-steps', 7)

    assert.equal(isDismissed(storage, 'first-steps', 7), true)
    assert.equal(isDismissed(storage, 'first-steps', 8), false)
    assert.equal(isDismissed(storage, 'setup', 7), false)
    assert.equal(dismissalKey('setup', 7), 'dashboard.onboarding.setup.dismissed.7')
    assert.equal(visibleOnboardingCard({setupChecklist: null, firstSteps: [{key: 'profile'}]}, storage, 7), null)
})

test('a browser without storage still shows the cards', () => {
    const broken = {getItem() { throw new Error('denied') }, setItem() { throw new Error('denied') }}
    assert.equal(isDismissed(broken, 'setup', 1), false)
    assert.doesNotThrow(() => dismiss(broken, 'setup', 1))
    assert.equal(isDismissed(null, 'setup', 1), false)
})
