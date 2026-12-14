/**
 * Teilt die Aufenthalte eines Projekts in Tabellen je Vertragspartner*in auf (Reihenfolge der
 * Vertragspartner*innen), danach die Aufenthalte ohne Vertragspartner*in. Die Tabelle „ohne“ erscheint,
 * wenn sie Aufenthalte hat oder es noch keine Vertragspartner*innen gibt. Aufenthalte, deren
 * Vertragspartner*in nicht (mehr) zum Projekt gehört, zählen als „ohne“.
 *
 * @param {Array<object>} residencies
 * @param {Array<{id: number, display_name: string}>} partners
 * @returns {Array<{key: string, partner: object|null, residencies: Array<object>}>}
 */
export function groupResidenciesByContractPartner(residencies, partners) {
    const list = residencies ?? [];
    const knownIds = new Set((partners ?? []).map((partner) => Number(partner.id)));
    const groups = (partners ?? []).map((partner) => ({
        key: `partner-${partner.id}`,
        partner,
        residencies: list.filter(
            (residency) => Number(residency.contract_partner_crm_contact_id) === Number(partner.id)
        ),
    }));

    const without = list.filter(
        (residency) => !residency.contract_partner_crm_contact_id
            || !knownIds.has(Number(residency.contract_partner_crm_contact_id))
    );
    if (without.length > 0 || groups.length === 0) {
        groups.push({key: 'without-partner', partner: null, residencies: without});
    }

    return groups;
}

/**
 * Tagegeld eines Aufenthalts: Tagessatz × (Nächte + zusätzliche Tage, halbe Tage erlaubt), abzüglich
 * Frühstück.
 */
export function residencyAllowanceTotal(residency) {
    const days = (Number(residency?.days) || 0) + (Number(residency?.additional_daily_allowance) || 0);
    const allowance = (Number(residency?.daily_allowance) || 0) * days;
    const breakfast = (Number(residency?.breakfast_count) || 0) * (Number(residency?.breakfast_deduction_per_day) || 0);

    return allowance - breakfast;
}
