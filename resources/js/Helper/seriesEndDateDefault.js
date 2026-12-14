/**
 * Vorbelegung des Enddatums einer neuen Serie. Beim Anhaken von „Wiederholungstermin“ soll das Startdatum des Termins
 * im Feld stehen; vorher blieb es leer und die Datumsauswahl öffnete beim heutigen Tag.
 * Reines JS-Modul (tests/Frontend/seriesEndDateDefault.test.js).
 */

const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/

/**
 * @param {boolean} seriesEnabled  Checkbox „Wiederholungstermin“ angehakt
 * @param {string|null|undefined} currentEndDate  aktuelles Enddatum (YYYY-MM-DD) oder leer
 * @param {string|null|undefined} startDate  Startdatum des Termins (YYYY-MM-DD)
 * @returns {string|null} neues Enddatum oder null, wenn nichts zu ändern ist
 */
export function defaultSeriesEndDate(seriesEnabled, currentEndDate, startDate) {
    if (!seriesEnabled || currentEndDate) return null
    return typeof startDate === 'string' && ISO_DATE.test(startDate) ? startDate : null
}

/**
 * Startdatum geändert: Ein vorbelegtes (nicht von Hand gewähltes) Enddatum zieht mit, solange es nicht vor dem neuen
 * Start liegen bliebe. Ein von Hand gesetztes Enddatum bleibt stehen; die Prüfung im Formular meldet dann den Fehler.
 *
 * @param {string|null|undefined} currentEndDate
 * @param {string|null|undefined} previousStartDate
 * @param {string|null|undefined} newStartDate
 * @returns {string|null} neues Enddatum oder null, wenn nichts zu ändern ist
 */
export function followStartDate(currentEndDate, previousStartDate, newStartDate) {
    if (typeof newStartDate !== 'string' || !ISO_DATE.test(newStartDate)) return null
    if (!currentEndDate || currentEndDate === previousStartDate) {
        return currentEndDate === newStartDate ? null : newStartDate
    }
    return null
}
