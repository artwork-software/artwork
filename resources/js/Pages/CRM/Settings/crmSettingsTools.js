/**
 * Reine Hilfslogik der CRM-Einstellungen: Löschsperren, Verwendungszahlen, Texte der Löschrückfrage,
 * Reihenfolge und Namensprüfung.
 */

const normalize = (value) => String(value ?? '').trim().toLocaleLowerCase()

/** Der Server liefert je Zeile `can_delete`; fehlt die Angabe, bleibt die Aktion frei und der Server prüft. */
export function canDelete(item) {
    return item?.can_delete !== false
}

const DELETE_ROUTES = {
    type: 'crm.types.destroy',
    group: 'crm.groups.destroy',
    property: 'crm.properties.destroy',
}

export function deleteRouteName(kind) {
    return DELETE_ROUTES[kind]
}

/** Fortlaufende Reihenfolge ab 1 in der Form, die die Reorder-Routen erwarten */
export function orderPayload(items) {
    return (items ?? []).map((item, index) => ({id: item.id, sort_order: index + 1}))
}

/** Namen aller Einträge außer dem bearbeiteten */
export function otherNames(items, editing = null) {
    return (items ?? []).filter((item) => item.id !== editing?.id).map((item) => item.name)
}

/**
 * Gibt es den Namen schon? Ein unveränderter Name gilt nie als Dublette, damit Altbestand mit doppelten
 * Namen bearbeitbar bleibt.
 */
export function isNameTaken(names, name, initialName = '') {
    const wanted = normalize(name)
    if (wanted === '' || wanted === normalize(initialName)) {
        return false
    }
    return (names ?? []).some((other) => normalize(other) === wanted)
}

/** Kontakte mit einem eingetragenen Wert in dieser Eigenschaft oder Gruppe */
export function propertyUsage(item) {
    return Number(item?.filled_contacts_count ?? 0)
}

/** Kontakte eines Typs: sichtbare und solche im Papierkorb */
export function typeUsage(type) {
    return {
        active: Number(type?.contacts_count ?? 0),
        trashed: Number(type?.trashed_contacts_count ?? 0),
    }
}

/**
 * Titel und Sätze der Löschrückfrage als Übersetzungsschlüssel. Sätze mit `count` sind Pluralformen.
 *
 * @param {'type'|'group'|'property'} kind
 * @param {object} item
 * @returns {{title: string, sentences: Array<{key: string, count?: number}>}}
 */
export function deleteDialogTexts(kind, item) {
    if (kind === 'type') {
        return {
            title: 'Delete contact type',
            sentences: [
                {key: 'The contact type “{name}” is deleted.'},
                {key: 'No contacts are assigned to it.'},
            ],
        }
    }

    const filled = propertyUsage(item)

    if (kind === 'group') {
        const properties = Number(item?.properties_count ?? item?.properties?.length ?? 0)
        const sentences = [{key: 'The property group “{name}” is deleted permanently.'}]
        sentences.push(properties > 0
            ? {key: 'Its {count} properties are deleted with it.', count: properties}
            : {key: 'It contains no properties.'})
        if (filled > 0) {
            sentences.push({
                key: '{count} contacts lose the values and files entered there. This cannot be undone.',
                count: filled,
            })
        } else if (properties > 0) {
            sentences.push({key: 'No contact has a value in this group.'})
        }
        return {title: 'Delete property group', sentences}
    }

    return {
        title: 'Delete property',
        sentences: [
            {key: 'The property “{name}” is deleted permanently.'},
            filled > 0
                ? {key: '{count} contacts lose their value for this property. This cannot be undone.', count: filled}
                : {key: 'No contact has a value for it.'},
        ],
    }
}

/**
 * Hat der Server die Aktion wirklich ausgeführt? Eine abgelehnte Aktion kommt als Redirect mit
 * Fehler-Flash zurück und löst deshalb ebenfalls onSuccess aus.
 */
export function succeededWithoutError(page) {
    const error = page?.props?.flash?.error
    return !(typeof error === 'string' && error.trim() !== '')
}
