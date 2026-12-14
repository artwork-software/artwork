import test from 'node:test'
import assert from 'node:assert/strict'
import {
    FORM_FIELDS,
    formValuesFrom,
    invalidFields,
} from '../../resources/js/Pages/CommunicationAndLegal/communicationAndLegal.js'

test('fehlende Seiten-Props werden zu leeren Zeichenketten', () => {
    const values = formValuesFrom({businessName: 'Kulturhaus', emailFooter: null})
    assert.deepEqual(Object.keys(values), FORM_FIELDS)
    assert.equal(values.businessName, 'Kulturhaus')
    assert.equal(values.emailFooter, '')
    assert.equal(values.letterheadCity, '')
})

test('mehrzeiliger Mail-Fuß bleibt unverändert und gilt als gültig', () => {
    const values = formValuesFrom({emailFooter: 'Kulturhaus GmbH\nMusterstraße 1\n22087 Hamburg'})
    assert.equal(values.emailFooter, 'Kulturhaus GmbH\nMusterstraße 1\n22087 Hamburg')
    assert.deepEqual(invalidFields(values), {})
})

test('ungültige Adressen und Links werden am Feld gemeldet', () => {
    assert.deepEqual(invalidFields({
        invitationEmail: 'keine-mail',
        businessEmail: 'ok@example.test',
        letterheadEmail: 'x',
        impressumLink: 'http://example.test',
        privacyLink: 'https://example.test/datenschutz',
    }), {
        invitationEmail: 'Invalid Email Address',
        letterheadEmail: 'Invalid Email Address',
        impressumLink: 'Invalid URL (Example: https://google.com)',
    })
})

test('Spielzeit: Start muss vor dem Ende liegen, einzelne Angabe ist erlaubt', () => {
    assert.deepEqual(invalidFields({playingTimeWindowStart: '2026-08-01', playingTimeWindowEnd: '2026-08-01'}), {
        playingTimeWindowEnd: 'The playing time window start must be before its end.',
    })
    assert.deepEqual(invalidFields({playingTimeWindowStart: '2026-08-01', playingTimeWindowEnd: '2027-07-31'}), {})
    assert.deepEqual(invalidFields({playingTimeWindowStart: '2026-08-01', playingTimeWindowEnd: ''}), {})
})

test('zu langer Mail-Fuß wird gemeldet', () => {
    assert.deepEqual(invalidFields({emailFooter: 'a'.repeat(5001)}), {
        emailFooter: 'The email footer may have at most 5000 characters.',
    })
})
