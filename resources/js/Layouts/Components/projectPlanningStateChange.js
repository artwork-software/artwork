/**
 * Ob ein Projektstatus als „in Planung“ zählt. Die Spalte ist nullable und kommt je nach Quelle
 * als 0/1, true/false oder null; kein Status zählt als nicht in Planung.
 */
export function isPlanningState(state) {
    const isPlanning = state?.is_planning;

    return isPlanning === true || isPlanning === 1 || isPlanning === '1';
}

/**
 * Welche Abfrage nach dem Speichern eines Statuswechsels kommt:
 * 'toPlanning' (Termine in Planungstermine umwandeln), 'fromPlanning' (Planungstermine übernehmen
 * bzw. prüfen lassen) oder null. Früher fehlte die Abfrage, wenn das Projekt vorher keinen Status
 * hatte, weil null nicht als „nicht in Planung“ galt.
 */
export function planningStateChangePrompt(previousState, newState) {
    const wasPlanning = isPlanningState(previousState);
    const isPlanning = isPlanningState(newState);

    if (wasPlanning && !isPlanning) {
        return 'fromPlanning';
    }

    if (!wasPlanning && isPlanning) {
        return 'toPlanning';
    }

    return null;
}
