/**
 * Wie viele Termine einer Serie eine Änderung mit Reichweite unverändert lässt, weil die Person sie nicht selbst
 * bearbeiten darf. Gespiegelt aus SeriesEventsService::propagateToSiblings (Backend): betroffen sind die aktiven
 * Geschwister außer dem bearbeiteten Termin, bei „folgende“ nur die mit späterem Start. Entscheiden tut der Server;
 * der Dialog nutzt das nur für den Hinweis vor dem Speichern.
 * Reines JS-Modul (tests/Frontend/seriesEditRights.test.js).
 */

/**
 * @param {Array<{start: string, isTrashed?: boolean, isCurrent?: boolean, canEdit?: boolean}>|null|undefined} occurrences
 * @param {'single'|'following'|'all'|string} scope
 * @returns {number}
 */
export function notEditableSeriesEventsInScope(occurrences, scope) {
    if (!Array.isArray(occurrences) || (scope !== 'following' && scope !== 'all')) return 0
    const current = occurrences.find(o => o.isCurrent)
    return occurrences.filter(o => {
        if (o.isTrashed || o.isCurrent || o.canEdit !== false) return false
        if (scope === 'following') return !!current && String(o.start) > String(current.start)
        return true
    }).length
}
