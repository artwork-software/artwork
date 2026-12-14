/**
 * Konten und Kostenstellen unterscheiden sich nur in Feldnamen, Routen und Texten.
 * Texte sind Übersetzungsschlüssel.
 */
export const ENTRY_KINDS = {
    account: {
        numberField: 'account_number',
        routeParam: 'budgetManagementAccount',
        storeRoute: 'budget-settings.account-management.store-account',
        updateRoute: 'budget-settings.account-management.update-account',
        destroyRoute: 'budget-settings.account-management.destroy-account',
        trashRoute: 'budget-settings.account-management.trash-accounts',
        hasType: true,
        title: 'Accounts',
        description: 'Accounts can be selected in column 1 of every project budget.',
        numberLabel: 'Account number',
        createLabel: 'Create account',
        editLabel: 'Edit account',
        deleteLabel: 'Delete budget account',
        searchLabel: 'Search accounts',
        emptyText: 'No accounts yet.',
        noMatchText: 'No account matches your search.',
        duplicateText: 'This account number already exists.',
        shownText: '{shown} of {total} accounts',
        deleteText: 'The account "{name}" is moved to the recycle bin and can no longer be selected in budgets.',
    },
    cost_unit: {
        numberField: 'cost_unit_number',
        routeParam: 'budgetManagementCostUnit',
        storeRoute: 'budget-settings.account-management.store-cost-unit',
        updateRoute: 'budget-settings.account-management.update-cost-unit',
        destroyRoute: 'budget-settings.account-management.destroy-cost-unit',
        trashRoute: 'budget-settings.account-management.trash-cost-units',
        hasType: false,
        title: 'Cost units',
        description: 'Cost units can be selected in column 2 of every project budget.',
        numberLabel: 'Cost unit number',
        createLabel: 'Create cost center',
        editLabel: 'Edit cost center',
        deleteLabel: 'Delete cost center',
        searchLabel: 'Search cost units',
        emptyText: 'No cost units yet.',
        noMatchText: 'No cost unit matches your search.',
        duplicateText: 'This cost unit number already exists.',
        shownText: '{shown} of {total} cost units',
        deleteText: 'The cost unit "{name}" is moved to the recycle bin and can no longer be selected in budgets.',
    },
}

/** Zeilen der Liste: nach Nummer sortiert (Ziffernfolgen als Zahl), mit Verwendungszahl */
export function toEntryRows(entries, kind, usage) {
    const field = ENTRY_KINDS[kind].numberField
    return entries
        .map((entry) => ({
            id: entry.id,
            number: String(entry[field] ?? ''),
            title: entry.title ?? '',
            isRevenue: Boolean(entry.is_account_for_revenue),
            rows: Number(usage?.[entry[field]] ?? 0),
            entry,
        }))
        .sort((a, b) => a.number.localeCompare(b.number, undefined, {numeric: true}))
}

/** Suche in Nummer und Bezeichnung, ohne Rücksicht auf Groß- und Kleinschreibung */
export function filterEntryRows(rows, query, type = 'all') {
    const needle = query.trim().toLowerCase()
    return rows.filter((row) => {
        if (type === 'expense' && row.isRevenue) return false
        if (type === 'revenue' && !row.isRevenue) return false
        if (needle === '') return true
        return row.number.toLowerCase().includes(needle) || row.title.toLowerCase().includes(needle)
    })
}

/** Gibt es die Nummer schon an einem anderen Eintrag? */
export function isDuplicateNumber(rows, number, ignoreId = null) {
    const wanted = String(number ?? '').trim().toLowerCase()
    if (wanted === '') return false
    return rows.some((row) => row.id !== ignoreId && row.number.trim().toLowerCase() === wanted)
}
