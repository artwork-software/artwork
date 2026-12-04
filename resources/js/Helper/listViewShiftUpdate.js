/**
 * Schicht der Dienstplan-Listenansicht mit einem Broadcast bzw. einer Speicher-Antwort (ShiftDTO, camelCase)
 * zusammenführen.
 *
 * Liefert immer ein NEUES Objekt: nachgeladene Tagesblöcke kommen per axios und sind keine reaktiven Proxys.
 * Ein Ändern in place erreicht SingleShiftInDailyShiftView dann nie (gleiche Prop-Referenz, keine Abhängigkeit),
 * die neu eingeteilte Person blieb unsichtbar, bis der Block neu geladen wurde.
 *
 * @param {Object} existing Schicht aus dem Listen-Payload (snake_case)
 * @param {Object} shiftData Schicht aus Broadcast/Antwort
 * @param {Array<Object>} crafts Gewerke der Seite, falls der Broadcast nur die craftId trägt
 * @returns {Object}
 */
export function mergeShiftUpdate(existing, shiftData, crafts = []) {
    const updated = { ...existing };

    updated.workers = shiftData.workers ?? existing.workers;
    updated.shifts_qualifications = shiftData.shifts_qualifications ?? existing.shifts_qualifications;
    updated.globalQualifications = shiftData.globalQualifications ?? existing.globalQualifications;
    // 'in' statt ??: eine geleerte Beschreibung (null) muss ankommen
    updated.description = 'description' in shiftData ? shiftData.description : existing.description;
    updated.start = shiftData.start ?? existing.start;
    updated.end = shiftData.end ?? existing.end;
    updated.end_date = shiftData.endDate ?? existing.end_date;
    updated.is_committed = shiftData.isCommitted ?? shiftData.is_committed ?? existing.is_committed;
    updated.break_minutes = shiftData.break_minutes ?? existing.break_minutes;

    if (shiftData.craftId != null) {
        updated.craft_id = shiftData.craftId;
        updated.craftId = shiftData.craftId;
    }
    if (shiftData.craft) {
        updated.craft = shiftData.craft;
    } else if (shiftData.craftId != null && shiftData.craftId !== (existing.craft?.id ?? existing.craft_id)) {
        const craftFromProps = (crafts || []).find((craft) => craft.id === shiftData.craftId);
        if (craftFromProps) {
            updated.craft = {
                id: craftFromProps.id,
                name: craftFromProps.name,
                abbreviation: craftFromProps.abbreviation,
                color: craftFromProps.color,
            };
        }
    }

    if (shiftData.shiftGroupId !== undefined) {
        updated.shift_group_id = shiftData.shiftGroupId;
        updated.shiftGroupId = shiftData.shiftGroupId;
    }

    return updated;
}
