/**
 * Reine Hilfsfunktionen der Vertragsübersicht (Suche, Sortierwerte), ohne Vue.
 */

/** Suche über Vertragspartner:in, Projekt, Dateiname, Vertragsart, Rechtsform, Beschreibung und Status. */
export function matchesContractSearch(contract, term) {
    const needle = String(term ?? '').trim().toLowerCase();
    if (needle === '') {
        return true;
    }
    return [
        contract?.partner,
        contract?.project?.name,
        contract?.name,
        contract?.contract_type?.name,
        contract?.company_type?.name,
        contract?.description,
        contract?.contract_state,
    ].some(value => String(value ?? '').toLowerCase().includes(needle));
}

/** Sortierwerte je Spalte: Text kleingeschrieben, Betrag als Zahl, leere Werte als null. */
export const contractSortAccessors = {
    partner: contract => textOrNull(contract?.partner),
    project: contract => textOrNull(contract?.project?.name),
    contractType: contract => textOrNull(contract?.contract_type?.name),
    filename: contract => textOrNull(contract?.name),
    status: contract => textOrNull(contract?.contract_state),
    openTasks: contract => Number(contract?.open_tasks_count) || 0,
    deadline: contract => contract?.deadline_date ? String(contract.deadline_date).substring(0, 10) : null,
    amount: (contract) => {
        if (contract?.amount === null || contract?.amount === undefined || contract?.amount === '') {
            return null;
        }
        const amount = Number(String(contract.amount).replace(',', '.'));
        return Number.isFinite(amount) ? amount : null;
    },
};

function textOrNull(value) {
    const text = String(value ?? '').trim().toLowerCase();
    return text === '' ? null : text;
}

/** Datum als YYYY-MM-DD in Ortszeit (für den Vergleich mit Kalenderdaten). */
export function todayDateString(today = new Date()) {
    const month = String(today.getMonth() + 1).padStart(2, '0');
    const day = String(today.getDate()).padStart(2, '0');
    return `${today.getFullYear()}-${month}-${day}`;
}

/**
 * Schnellfilter für „Letzte Bearbeitung“ (Tag des letzten Datei-Uploads): 'week' (Montag dieser Woche
 * bis heute), 'month' (Monatserster bis heute). Ohne Filter passt jeder Vertrag, ohne Datum keiner.
 */
export function matchesDeadlineFilter(contract, filter, today = new Date()) {
    if (!filter) {
        return true;
    }
    const lastEdited = contract?.deadline_date ? String(contract.deadline_date).substring(0, 10) : null;
    if (!lastEdited) {
        return false;
    }

    const start = new Date(today.getFullYear(), today.getMonth(), today.getDate());
    if (filter === 'week') {
        // Montag ist Wochenbeginn
        start.setDate(start.getDate() - ((start.getDay() + 6) % 7));
    } else if (filter === 'month') {
        start.setDate(1);
    } else {
        return true;
    }
    return lastEdited >= todayDateString(start) && lastEdited <= todayDateString(today);
}

/** Vorhandene Statuswerte (Freitext) alphabetisch und ohne Dubletten, für den Status-Filter. */
export function distinctContractStates(contracts) {
    const states = new Map();
    for (const contract of contracts ?? []) {
        const state = String(contract?.contract_state ?? '').trim();
        if (state !== '' && !states.has(state.toLowerCase())) {
            states.set(state.toLowerCase(), state);
        }
    }
    return [...states.values()].sort((a, b) => a.localeCompare(b));
}
