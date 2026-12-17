/**
 * Reine Hilfsfunktionen der Budgettabelle (Suche, Zellauswahl), bewusst ohne Vue,
 * damit sie sich isoliert testen lassen.
 */

/** Zellwerte liegen als Text mit Dezimalkomma vor ("1200,00"), Sage-Werte als Zahl. */
export function budgetCellAmount(cell) {
    const raw = cell?.column?.type === 'sage' ? cell?.sage_value : cell?.value;
    if (typeof raw === 'number') {
        return Number.isFinite(raw) ? raw : 0;
    }
    const parsed = parseFloat(String(raw ?? '').replace(/\s/g, '').replace(',', '.'));
    return Number.isFinite(parsed) ? parsed : 0;
}

function contains(value, needle) {
    return String(value ?? '').toLowerCase().includes(needle);
}

/**
 * Treffer der Tabellensuche in Anzeige-Reihenfolge (erst Ausgaben, dann Einnahmen).
 * Durchsucht Namen der Haupt- und Unterpositionen sowie KTO, KST und Position jeder Zeile.
 */
export function findBudgetSearchMatches(mainPositions, term) {
    const needle = String(term ?? '').trim().toLowerCase();
    if (needle === '') {
        return [];
    }

    const ordered = [
        ...(mainPositions ?? []).filter(mainPosition => mainPosition.type === 'BUDGET_TYPE_COST'),
        ...(mainPositions ?? []).filter(mainPosition => mainPosition.type !== 'BUDGET_TYPE_COST'),
    ];
    const matches = [];

    for (const mainPosition of ordered) {
        const section = mainPosition.type === 'BUDGET_TYPE_COST' ? 'cost' : 'earning';
        if (contains(mainPosition.name, needle)) {
            matches.push({type: 'main', id: mainPosition.id, mainPositionId: mainPosition.id, subPositionId: null, section});
        }
        for (const subPosition of mainPosition.sub_positions ?? []) {
            if (contains(subPosition.name, needle)) {
                matches.push({
                    type: 'sub',
                    id: subPosition.id,
                    mainPositionId: mainPosition.id,
                    subPositionId: subPosition.id,
                    section,
                });
            }
            for (const row of subPosition.sub_position_rows ?? []) {
                const hit = (row.cells ?? []).slice(0, 3).some(
                    cell => contains(cell.display_value, needle) || contains(cell.value, needle)
                );
                if (hit) {
                    matches.push({
                        type: 'row',
                        id: row.id,
                        mainPositionId: mainPosition.id,
                        subPositionId: subPosition.id,
                        section,
                    });
                }
            }
        }
    }

    return matches;
}

/**
 * Zellen im Rechteck zwischen zwei Zellen derselben Unterposition (Umschalt-Klick).
 * Liegt eine der beiden Zellen nicht in den Zeilen, bleibt es bei der Zielzelle.
 */
export function budgetCellRange(rows, anchorCellId, targetCellId, isSelectable = () => true) {
    const locate = (cellId) => {
        for (let rowIndex = 0; rowIndex < (rows ?? []).length; rowIndex++) {
            const cellIndex = (rows[rowIndex].cells ?? []).findIndex(cell => cell.id === cellId);
            if (cellIndex !== -1) {
                return {rowIndex, cellIndex};
            }
        }
        return null;
    };

    const anchor = locate(anchorCellId);
    const target = locate(targetCellId);
    if (!anchor || !target) {
        return [targetCellId];
    }

    const ids = [];
    for (let rowIndex = Math.min(anchor.rowIndex, target.rowIndex); rowIndex <= Math.max(anchor.rowIndex, target.rowIndex); rowIndex++) {
        const cells = rows[rowIndex].cells ?? [];
        for (let cellIndex = Math.min(anchor.cellIndex, target.cellIndex); cellIndex <= Math.max(anchor.cellIndex, target.cellIndex); cellIndex++) {
            if (cells[cellIndex] && isSelectable(cells[cellIndex], cellIndex)) {
                ids.push(cells[cellIndex].id);
            }
        }
    }
    return ids;
}

/** Anzahl, Summe und Durchschnitt der ausgewählten Zellen. */
export function summarizeBudgetSelection(mainPositions, selectedIds) {
    let count = 0;
    let sum = 0;

    for (const mainPosition of mainPositions ?? []) {
        for (const subPosition of mainPosition.sub_positions ?? []) {
            for (const row of subPosition.sub_position_rows ?? []) {
                for (const cell of row.cells ?? []) {
                    if (selectedIds[cell.id]) {
                        count++;
                        sum += budgetCellAmount(cell);
                    }
                }
            }
        }
    }

    return {count, sum, average: count > 0 ? sum / count : 0};
}

/**
 * Anzeige von Sachkonto und Kostenstelle gemäß persönlicher Einstellung, Gegenstück zu
 * BudgetService::formatAccountDisplayValue: „Nummer – Name“ (both), nur Name (name) oder nur Nummer
 * (number). null bedeutet: Rohnummer anzeigen.
 */
export function formatAccountDisplay(number, title, mode = 'both') {
    if (mode === 'number' || title === null || title === undefined || String(title).trim() === '') {
        return null;
    }

    return mode === 'name' ? String(title) : `${number} – ${title}`;
}

/**
 * Stellt alle Sachkonto-/Kostenstellen-Zellen der geladenen Tabelle auf einen Anzeigemodus um.
 * Betrifft nur Zellen, denen der Server einen Kontonamen (`account_title`) mitgegeben hat.
 */
export function applyAccountDisplayMode(table, mode) {
    for (const mainPosition of table?.main_positions ?? []) {
        for (const subPosition of mainPosition.sub_positions ?? []) {
            for (const row of subPosition.sub_position_rows ?? []) {
                for (const cell of row.cells ?? []) {
                    if (cell.account_title === undefined) {
                        continue;
                    }
                    cell.display_value = formatAccountDisplay(cell.value, cell.account_title, mode);
                }
            }
        }
    }
}

/**
 * Scrollt ein Element der Budgettabelle nur senkrecht in den Sichtbereich und nur, wenn es
 * nicht schon zu sehen ist. scrollIntoView würde die breite Tabelle auch quer verschieben.
 */
export function scrollBudgetElementIntoView(elementId) {
    const element = document.getElementById(elementId);
    if (!element) {
        return;
    }
    const rect = element.getBoundingClientRect();
    if (rect.top >= 220 && rect.top <= window.innerHeight - 120) {
        return;
    }
    const top = rect.top + window.scrollY - window.innerHeight / 2;
    window.scrollTo({top: Math.max(0, top), behavior: 'smooth'});
}
