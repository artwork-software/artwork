const ids = (list) => (list ?? []).map((entry) => entry?.id ?? entry).filter((id) => id != null);

const sortedIds = (list) => [...ids(list)].sort((a, b) => String(a).localeCompare(String(b)));

const text = (value) => String(value ?? '').trim();

/**
 * Vergleichbarer Stand aller Eingaben des Projekt-Modals. Zwei gleiche Rückgaben bedeuten:
 * seitdem wurde nichts eingegeben, das beim Schließen verloren ginge.
 *
 * @param {{
 *     form: Object,
 *     assignedUsers?: Array,
 *     selectedState?: Object|null,
 *     projectGroupProjects?: Array,
 *     addToProjectGroup?: boolean,
 *     createProjectGroup?: boolean,
 * }} state
 * @returns {string}
 */
export function projectCreateFormSnapshot({
    form,
    assignedUsers = [],
    selectedState = null,
    projectGroupProjects = [],
    addToProjectGroup = false,
    createProjectGroup = false,
}) {
    return JSON.stringify({
        name: text(form.name),
        artists: text(form.artists),
        crmArtistContactIds: sortedIds(form.crm_artist_contact_ids),
        sectorIds: sortedIds(form.assignedSectorIds),
        categoryIds: sortedIds(form.assignedCategoryIds),
        genreIds: sortedIds(form.assignedGenreIds),
        mainCategoryId: form.mainCategoryId ?? null,
        mainGenreId: form.mainGenreId ?? null,
        mainSectorId: form.mainSectorId ?? null,
        selectedGroupId: addToProjectGroup ? (form.selectedGroup?.id ?? null) : null,
        addToProjectGroup: !!addToProjectGroup,
        budgetDeadline: text(form.budget_deadline),
        costCenter: text(form.cost_center),
        icon: form.icon ?? null,
        color: form.color ?? null,
        markedAsDone: !!form.marked_as_done,
        managerIds: sortedIds(assignedUsers),
        stateId: selectedState?.id ?? null,
        groupProjectIds: sortedIds(projectGroupProjects),
        createProjectGroup: !!createProjectGroup,
    });
}
