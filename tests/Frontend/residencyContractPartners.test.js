import test from 'node:test';
import assert from 'node:assert/strict';
import {
    groupResidenciesByContractPartner,
    residencyAllowanceTotal,
} from '../../resources/js/Pages/Projects/Components/ArtistResidenciesComponents/residencyContractPartners.js';

const partners = [{id: 7, display_name: 'Compagnie Süd'}, {id: 3, display_name: 'Ensemble Nord'}];

test('each contract partner gets a table in the given order, the rest follows', () => {
    const groups = groupResidenciesByContractPartner([
        {id: 1, contract_partner_crm_contact_id: 3},
        {id: 2, contract_partner_crm_contact_id: null},
        {id: 3, contract_partner_crm_contact_id: 7},
        {id: 4, contract_partner_crm_contact_id: '7'},
    ], partners);

    assert.deepEqual(groups.map((group) => group.key), ['partner-7', 'partner-3', 'without-partner']);
    assert.deepEqual(groups[0].residencies.map((residency) => residency.id), [3, 4]);
    assert.deepEqual(groups[1].residencies.map((residency) => residency.id), [1]);
    assert.deepEqual(groups[2].residencies.map((residency) => residency.id), [2]);
});

test('the table without partner only shows when needed', () => {
    // Alle Aufenthalte zugeordnet: keine Tabelle „ohne“
    assert.deepEqual(
        groupResidenciesByContractPartner([{id: 1, contract_partner_crm_contact_id: 7}], partners)
            .map((group) => group.key),
        ['partner-7', 'partner-3'],
    );
    // Noch keine Vertragspartner*innen: eine Tabelle wie bisher, auch leer
    assert.deepEqual(groupResidenciesByContractPartner([], []).map((group) => group.key), ['without-partner']);
    // Vertragspartner*in gehört nicht mehr zum Projekt: Aufenthalt bleibt sichtbar
    assert.deepEqual(
        groupResidenciesByContractPartner([{id: 1, contract_partner_crm_contact_id: 99}], partners)
            .at(-1).residencies.map((residency) => residency.id),
        [1],
    );
});

test('half additional days count towards the allowance', () => {
    assert.equal(residencyAllowanceTotal({days: 2, additional_daily_allowance: 0.5, daily_allowance: 28}), 70);
    assert.equal(residencyAllowanceTotal({days: 2, additional_daily_allowance: '1.50', daily_allowance: '10.00'}), 35);
    assert.equal(
        residencyAllowanceTotal({
            days: 1, additional_daily_allowance: 0.5, daily_allowance: 20, breakfast_count: 1, breakfast_deduction_per_day: 5.6,
        }),
        24.4,
    );
    assert.equal(residencyAllowanceTotal({}), 0);
});
