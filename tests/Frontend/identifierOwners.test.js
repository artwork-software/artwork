import test from 'node:test'
import assert from 'node:assert/strict'
import { identifierOwners, nextOwnerWithoutCode } from '../../resources/js/Pages/Inventory/Identifiers/identifierOwners.js'

const article = { id: 4, name: 'Gehrock', inventory_number: 'INV-4', is_detailed_quantity: false }

test('an article without single pieces carries its codes itself', () => {
    const owners = identifierOwners(article, { article: [{ id: 1, value: 'A-1' }], detailed_articles: [] })

    assert.deepEqual(owners, [{
        key: 'article-4',
        ownerType: 'article',
        ownerId: 4,
        label: 'Gehrock',
        inventoryNumber: 'INV-4',
        identifiers: [{ id: 1, value: 'A-1' }],
    }])
    assert.deepEqual(identifierOwners(article, null)[0].identifiers, [])
})

test('with single pieces every piece carries its own codes', () => {
    const owners = identifierOwners({ ...article, is_detailed_quantity: true }, {
        article: [{ id: 1, value: 'A-1' }],
        detailed_articles: [
            { id: 10, name: 'Gehrock 1', inventory_number: 'INV-4-1', identifiers: [] },
            { id: 11, name: '', inventory_number: 'INV-4-2', identifiers: [{ id: 2, value: 'B-2' }] },
        ],
    })

    assert.deepEqual(owners.map((owner) => owner.key), ['detailed_article-10', 'detailed_article-11'])
    assert.equal(owners[1].label, 'Gehrock')
    assert.equal(owners[1].ownerId, 11)
    assert.deepEqual(owners[1].identifiers, [{ id: 2, value: 'B-2' }])
})

test('an article marked for single pieces but without any falls back to itself', () => {
    const owners = identifierOwners({ ...article, is_detailed_quantity: true }, { article: [], detailed_articles: [] })

    assert.equal(owners.length, 1)
    assert.equal(owners[0].ownerType, 'article')
})

test('the next piece without a code is found from a position on', () => {
    const owners = [{ identifiers: [1] }, { identifiers: [] }, { identifiers: [1] }, { identifiers: [] }]

    assert.equal(nextOwnerWithoutCode(owners), 1)
    assert.equal(nextOwnerWithoutCode(owners, 2), 3)
    assert.equal(nextOwnerWithoutCode(owners, 4), -1)
    assert.equal(nextOwnerWithoutCode([{ identifiers: [1] }]), -1)
    assert.equal(nextOwnerWithoutCode(owners, -3), 1)
})
