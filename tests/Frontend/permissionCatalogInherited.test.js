import test from 'node:test'
import assert from 'node:assert/strict'
import {ref} from 'vue'
import {usePermissionCatalog} from '../../resources/js/Composeables/usePermissionCatalog.js'

const catalog = {
    modules: [{
        key: 'shift_plan',
        tiers: [
            {name: 'view', module: 'shift_plan', implies: []},
            {name: 'plan', module: 'shift_plan', implies: ['view']},
        ],
        extras: [
            {name: 'extra', module: 'shift_plan', requires: [{type: 'permission', value: 'view', hard: true}]},
        ],
        advanced: [],
    }],
    instance: {modules: {}, settings: {}, features: {}},
    user: null,
}

test('über ein Team geerbtes Recht erfüllt die Voraussetzung eines individuellen Rechts', () => {
    const withoutTeam = usePermissionCatalog(ref(catalog), ref(['extra']))
    const withTeam = usePermissionCatalog(ref(catalog), ref(['extra']), ref(['view']))

    assert.equal(withoutTeam.statusOf('extra'), 'missing_requirement')
    assert.equal(withTeam.statusOf('extra'), 'active')
})

test('geerbte Rechte zählen in der Modul-Summe mit, bleiben aber nicht gesetzt', () => {
    const {moduleSummary, selectedSet, effectiveSet, statusOf} = usePermissionCatalog(ref(catalog), ref([]), ref(['view', 'plan']))

    assert.equal(moduleSummary(catalog.modules[0]).granted, 2)
    assert.equal(selectedSet.value.size, 0)
    assert.equal(effectiveSet.value.has('plan'), false)
    assert.equal(statusOf('plan'), 'inactive')
})

test('ohne geerbte Rechte bleibt alles wie bisher', () => {
    const {moduleSummary, statusOf} = usePermissionCatalog(ref(catalog), ref(['plan']))

    assert.equal(moduleSummary(catalog.modules[0]).granted, 2)
    assert.equal(statusOf('view'), 'implied')
})
