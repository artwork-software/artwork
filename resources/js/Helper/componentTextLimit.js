/**
 * Zeichenbegrenzung von Text-Komponenten (Textfeld, Textbereich): `data.max_length` der Komponente.
 * Gegenstück zu Artwork\\Modules\\Project\\Support\\ComponentTextLimit.
 */

/** Eingestellte Grenze als Zahl, sonst null (keine Begrenzung). */
export function componentTextLimit(componentData) {
    const limit = Number.parseInt(componentData?.max_length, 10)
    return Number.isInteger(limit) && limit > 0 ? limit : null
}

/** Zeichen zählen wie der Server: ein Zeilenumbruch und ein Emoji zählen je als ein Zeichen. */
export function componentTextLength(text) {
    return Array.from(String(text ?? '').replace(/\r\n/g, '\n')).length
}

/** Zählerstand "n / max" samt Überschreitung (Altbestand kann länger sein als eine später gesetzte Grenze). */
export function componentTextCounter(text, componentData) {
    const limit = componentTextLimit(componentData)
    if (limit === null) {
        return null
    }
    const length = componentTextLength(text)
    return { length, limit, exceeded: length > limit, label: `${length} / ${limit}` }
}
