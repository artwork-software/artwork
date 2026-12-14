import test from 'node:test'
import assert from 'node:assert/strict'
import {
    BRANDING_IMAGES,
    acceptAttribute,
    allowedMimeTypes,
    brandingFileProblem,
    formatLabel,
} from '../../resources/js/Pages/Branding/brandingUpload.js'

const limits = {maxFileSizeMb: 2, fileTypes: ['png', 'jpeg', 'jpg', 'webp']}
const megabyte = 1048576

test('jpg und jpeg ergeben denselben MIME-Typ nur einmal', () => {
    assert.deepEqual(allowedMimeTypes(['png', 'jpeg', 'jpg']), ['image/png', 'image/jpeg'])
    assert.equal(acceptAttribute(['jpg', 'webp']), 'image/jpeg,image/webp')
    assert.equal(formatLabel(['png', 'jpeg', 'jpg', 'webp']), 'PNG, JPG, WEBP')
})

test('unbekannte Endungen wie svg werden nie zu einem erlaubten Typ', () => {
    assert.deepEqual(allowedMimeTypes(['svg', 'gif', '*']), [])
    assert.equal(brandingFileProblem({type: 'image/svg+xml', size: 10}, {maxFileSizeMb: 2, fileTypes: ['svg']}), 'no-types')
})

test('gültige Datei wird angenommen, auch genau an der Grenze', () => {
    assert.equal(brandingFileProblem({type: 'image/png', size: 2 * megabyte}, limits), null)
    assert.equal(brandingFileProblem({type: 'image/jpeg', size: 1}, {maxFileSizeMb: 2, fileTypes: ['jpg']}), null)
})

test('zu große Datei und falscher Typ werden vor dem Upload erkannt', () => {
    assert.equal(brandingFileProblem({type: 'image/png', size: 2 * megabyte + 1}, limits), 'size')
    assert.equal(brandingFileProblem({type: 'image/gif', size: 10}, limits), 'type')
    assert.equal(brandingFileProblem({type: 'image/webp', size: 10}, {maxFileSizeMb: 2, fileTypes: ['png']}), 'type')
    assert.equal(brandingFileProblem(null, limits), 'missing')
})

test('jedes Bild hat Upload-Feld, Seiten-Prop und Texte', () => {
    assert.deepEqual(BRANDING_IMAGES.map((image) => image.field), ['bigLogo', 'smallLogo', 'banner'])
    BRANDING_IMAGES.forEach((image) => {
        assert.ok(image.pageProp && image.title && image.description && image.removeTitle)
    })
})
