import assert from 'node:assert/strict'
import test from 'node:test'
import {readOnlyContactLine, readOnlyHeadline} from '../../resources/js/Artwork/Feedback/readOnlyNotice.js'

const t = (key, values = {}) => Object.entries(values).reduce((text, [name, value]) => text.replace(`{${name}}`, value), key)

test('read-only notice names the permission that is missing for editing', () => {
    assert.equal(
        readOnlyHeadline(t, {permission: 'Tool settings'}),
        'You can read this page but not change it. Editing needs the permission "Tool settings".',
    )
    assert.equal(readOnlyHeadline(t, {}), 'You can read this page but not change it.')
    assert.equal(readOnlyHeadline(t, {permission: 'Tool settings', reason: 'Locked by the house.'}), 'Locked by the house.')
})

test('read-only notice shows the contact of the house or points to admins', () => {
    assert.equal(readOnlyContactLine(t, ' KBB, Tel. 123 '), 'Contact for permissions: KBB, Tel. 123')
    assert.equal(readOnlyContactLine(t, ''), 'Please ask a person with admin rights.')
    assert.equal(readOnlyContactLine(t, null), 'Please ask a person with admin rights.')
})
