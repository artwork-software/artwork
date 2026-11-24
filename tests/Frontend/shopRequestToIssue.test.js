import test from 'node:test'
import assert from 'node:assert/strict'
import { shopRequestToIssue } from '../../resources/js/Pages/IssueOfMaterial/Components/shopRequestToIssue.js'

const request = {
    id: 12,
    name: 'Mara Lind',
    organization: 'Freie Bühne',
    email: 'mara@example.test',
    phone: '0123',
    start_date: '2027-01-10',
    end_date: '2027-01-14',
    items: [
        { quantity: 2, unit_price: 12.5, is_trashed: false, article: { id: 5, name: 'Frack', pricing: { effective: 20 } } },
        { quantity: 1, unit_price: null, is_trashed: false, article: { id: 6, name: 'Hut', pricing: { effective: 8 } } },
        { quantity: 1, unit_price: 3, is_trashed: true, article: { id: 7, name: 'Stock' } },
    ],
}

test('a shop request pre-fills recipient, period and articles of a new issue', () => {
    const issue = shopRequestToIssue(request, 'Shop-Anfrage')

    assert.equal(issue.shop_request_id, 12)
    assert.equal(issue.id, undefined)
    assert.equal(issue.name, 'Shop-Anfrage: Freie Bühne')
    assert.equal(issue.external_name, 'Freie Bühne (Mara Lind)')
    assert.equal(issue.external_email, 'mara@example.test')
    assert.equal(issue.shop_request_has_email, true)
    assert.equal(shopRequestToIssue({ ...request, email: null }, 'Shop-Anfrage').shop_request_has_email, false)
    assert.equal(issue.issue_date, '2027-01-10')
    assert.equal(issue.return_date, '2027-01-14')
})

test('the requested price wins, otherwise the current article price, and trashed articles are left out', () => {
    const issue = shopRequestToIssue(request, 'Shop-Anfrage')

    assert.deepEqual(issue.articles.map((a) => [a.id, a.pivot.quantity, a.pivot.unit_price]), [[5, 2, 12.5], [6, 1, 8]])
})

test('without an organisation the person is the recipient', () => {
    const issue = shopRequestToIssue({ ...request, organization: null, items: [] }, 'Shop-Anfrage')

    assert.equal(issue.name, 'Shop-Anfrage: Mara Lind')
    assert.equal(issue.external_name, 'Mara Lind')
    assert.deepEqual(issue.articles, [])
})
