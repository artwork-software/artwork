import test from 'node:test'
import assert from 'node:assert/strict'
import {
    SHOP_CONTACT_STORAGE_KEY,
    contactFromForm,
    loadContact,
    parseContact,
    storeContact,
} from '../../resources/js/Pages/Shop/Composables/shopContact.js'

const memoryStorage = () => {
    const data = new Map()
    return {
        getItem: (key) => (data.has(key) ? data.get(key) : null),
        setItem: (key, value) => data.set(key, value),
        removeItem: (key) => data.delete(key),
    }
}

test('stored contact details are read back and anything else is ignored', () => {
    assert.deepEqual(parseContact('{"name":"Mara","email":"m@example.test","phone":5,"message":"x"}'), {
        name: 'Mara', email: 'm@example.test', phone: '', organization: '',
    })
    assert.equal(parseContact('{"phone":"0123"}'), null)
    assert.equal(parseContact('kaputt'), null)
    assert.equal(parseContact('[1,2]'), null)
    assert.equal(parseContact(null), null)
    assert.equal(parseContact(JSON.stringify({ name: 'x'.repeat(400) })).name.length, 255)
})

test('only the contact fields of the form are kept', () => {
    const form = { name: ' Mara ', email: 'm@example.test', phone: '', organization: 'Bühne', message: 'geheim', start_date: '2026-12-10' }

    assert.deepEqual(contactFromForm(form), { name: 'Mara', email: 'm@example.test', phone: '', organization: 'Bühne' })
})

test('details are stored on request and removed when remembering is switched off', () => {
    const storage = memoryStorage()
    const form = { name: 'Mara', email: 'm@example.test', phone: '0123', organization: '' }

    storeContact(storage, form, true)
    assert.equal(loadContact(storage).phone, '0123')
    assert.ok(!storage.getItem(SHOP_CONTACT_STORAGE_KEY).includes('message'))

    storeContact(storage, form, false)
    assert.equal(loadContact(storage), null)
})

test('a locked storage does not break the request', () => {
    const locked = {
        getItem: () => { throw new Error('locked') },
        setItem: () => { throw new Error('locked') },
        removeItem: () => { throw new Error('locked') },
    }

    assert.equal(loadContact(locked), null)
    assert.doesNotThrow(() => storeContact(locked, { name: 'Mara' }, true))
})
