import test from 'node:test'
import assert from 'node:assert/strict'
import {
    areaErrors,
    cloneArea,
    fileTypesFromSelection,
    parseFileSize,
    selectableFileTypes,
} from '../../resources/js/Pages/System/FileSettings/fileSettings.js'

test('Dateigröße: nur ganze Zahlen von 1 bis 1024, nichts wird gekappt', () => {
    assert.equal(parseFileSize('150'), 150)
    assert.equal(parseFileSize(1), 1)
    assert.equal(parseFileSize(1024), 1024)
    assert.equal(parseFileSize(0), null)
    assert.equal(parseFileSize(1025), null)
    assert.equal(parseFileSize('12.5'), null)
    assert.equal(parseFileSize('-3'), null)
    assert.equal(parseFileSize('abc'), null)
    assert.equal(parseFileSize(''), null)
    assert.equal(parseFileSize(null), null)
})

test('Kopie eines Bereichs ist unabhängig vom Original (Rollback)', () => {
    const area = {name: 'project', fileSize: 150, fileTypes: [{name: 'pdf'}]}
    const copy = cloneArea(area)
    area.fileTypes.push({name: 'png'})
    area.fileSize = 10
    assert.deepEqual(copy, {name: 'project', fileSize: 150, fileTypes: [{name: 'pdf'}]})
})

test('Branding bietet nur Branding-Formate an, andere Bereiche Bilder und übrige Typen', () => {
    const lists = {imageFileTypes: ['*', 'png', 'gif'], otherFileTypes: ['pdf'], brandingFileTypes: ['png', 'webp']}
    assert.deepEqual(
        selectableFileTypes({name: 'branding', fileTypes: []}, lists).map((option) => option.id),
        ['png', 'webp'],
    )
    assert.deepEqual(
        selectableFileTypes({name: 'project', fileTypes: []}, lists).map((option) => option.id),
        ['*', 'png', 'gif', 'pdf'],
    )
})

test('gespeicherte, nicht mehr angebotene Typen bleiben abwählbar', () => {
    const options = selectableFileTypes(
        {name: 'project', fileTypes: [{name: 'css'}, {name: 'pdf'}]},
        {imageFileTypes: ['png'], otherFileTypes: ['pdf'], brandingFileTypes: []},
    )
    assert.deepEqual(options.map((option) => option.id), ['png', 'pdf', 'css'])
    assert.deepEqual(fileTypesFromSelection([options[0], options[2]]), [{name: 'png'}, {name: 'css'}])
})

test('Serverfehler landen am passenden Feld', () => {
    assert.deepEqual(areaErrors({'data.fileSize': ['Zu groß.']}), {fileSize: 'Zu groß.', fileTypes: ''})
    assert.deepEqual(areaErrors({'data.fileTypes.0.name': 'Unbekannter Typ.'}), {fileSize: '', fileTypes: 'Unbekannter Typ.'})
    assert.deepEqual(areaErrors(null), {fileSize: '', fileTypes: ''})
})
