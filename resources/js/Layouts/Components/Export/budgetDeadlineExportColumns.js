// Spalten des Budget-Exports nach Stichtag in Standardreihenfolge (Key => Übersetzungsschlüssel).
// Die Keys müssen availableColumns()/availableColumnKeys() der Exportklassen entsprechen
// (BudgetsByBudgetDeadlineExport / DetailedBudgetsByBudgetDeadlineExport).
export const aggregatedColumns = {
    cost_center: 'KTR',
    premiere: 'Premiere',
    project_name: 'Project name original language',
    artist_or_group: 'Artists',
    project_state: 'Project status',
    forecast_costs: 'Preview costs',
    forecast_earnings: 'Preview earnings',
    forecast_outcome: 'Preview outcome',
    sage: 'Actual costs',
    sage_revenue: 'Actual earnings',
    sage_result: 'Actual outcome',
    variance_costs: 'Variance costs',
    variance_earnings: 'Variance earnings',
    variance_outcome: 'Variance outcome',
};

export const detailedColumns = {
    cost_center: 'KTR',
    premiere: 'Premiere',
    project_name: 'Project name original language',
    artist_or_group: 'Artists',
    project_state: 'Project status',
    kst: 'Kst',
    kst_name: 'Kst name',
    real_account: 'General ledger account',
    kto_name: 'General ledger account name',
    position: 'Position',
    forecast_costs: 'Preview costs',
    forecast_earnings: 'Preview earnings',
    forecast_outcome: 'Preview outcome',
    sage: 'Actual costs',
    sage_revenue: 'Actual earnings',
    sage_result: 'Actual outcome',
    variance_costs: 'Variance costs',
    variance_earnings: 'Variance earnings',
    variance_outcome: 'Variance outcome',
    source: 'Source (column name in budget)',
    booking_text: 'Booking text',
};

/** Alle Spalten einer Variante als sortierbare Liste, anfangs alle angehakt. */
export function initialColumnList(columns) {
    return Object.keys(columns).map((key) => ({ key, label: columns[key], checked: true }));
}

/** Angehakte Spalten-Keys in der eingestellten Reihenfolge (so gehen sie in den Export). */
export function selectedColumnKeys(columnList) {
    return columnList.filter((column) => column.checked).map((column) => column.key);
}

/**
 * Vorlage anwenden: gespeicherte Spalten zuerst (in ihrer Reihenfolge, angehakt), danach alle
 * übrigen bekannten Spalten in Standardreihenfolge (abgehakt). Unbekannte Keys der Vorlage entfallen.
 */
export function columnListFromTemplate(columns, templateColumnKeys) {
    const known = (templateColumnKeys ?? []).filter((key, index, all) => key in columns && all.indexOf(key) === index);
    const rest = Object.keys(columns).filter((key) => !known.includes(key));

    return [
        ...known.map((key) => ({ key, label: columns[key], checked: true })),
        ...rest.map((key) => ({ key, label: columns[key], checked: false })),
    ];
}
