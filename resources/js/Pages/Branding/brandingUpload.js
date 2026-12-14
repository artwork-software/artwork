/**
 * Prüfung der Branding-Uploads im Browser, bevor die Datei zum Server geht. Die Grenzen kommen aus den
 * Datei-Einstellungen (Bereich Branding); der Server prüft dieselben Grenzen noch einmal.
 */

const MIME_TYPES = {
    png: 'image/png',
    jpg: 'image/jpeg',
    jpeg: 'image/jpeg',
    webp: 'image/webp',
}

/** Bilder der Seite: Upload-Feld, geteilte Inertia-Prop mit der Bildadresse und Texte (Sprachschlüssel) */
export const BRANDING_IMAGES = [
    {
        field: 'bigLogo',
        pageProp: 'big_logo',
        title: 'Big logo',
        description: 'Shown on the login page and in all emails.',
        removeTitle: 'Remove big logo',
    },
    {
        field: 'smallLogo',
        pageProp: 'small_logo',
        title: 'Small logo',
        description: 'Shown in the header of the application.',
        removeTitle: 'Remove small logo',
    },
    {
        field: 'banner',
        pageProp: 'banner',
        title: 'Login illustration',
        description: 'Shown as illustration on the login page.',
        removeTitle: 'Remove login illustration',
    },
]

/**
 * MIME-Typen, die zu den freigegebenen Endungen gehören (jpg und jpeg meinen dasselbe Format).
 *
 * @param {string[]} fileTypes
 * @returns {string[]}
 */
export function allowedMimeTypes(fileTypes) {
    const mimeTypes = (fileTypes ?? []).map((fileType) => MIME_TYPES[String(fileType).toLowerCase()]).filter(Boolean)
    return [...new Set(mimeTypes)]
}

/** Wert für das accept-Attribut der Dateiauswahl */
export function acceptAttribute(fileTypes) {
    return allowedMimeTypes(fileTypes).join(',')
}

/** Anzeige der freigegebenen Formate, z. B. „PNG, JPG, WEBP“ (jpeg und jpg nur einmal) */
export function formatLabel(fileTypes) {
    const labels = (fileTypes ?? []).map((fileType) => {
        const normalized = String(fileType).toLowerCase()
        return (normalized === 'jpeg' ? 'jpg' : normalized).toUpperCase()
    })
    return [...new Set(labels)].join(', ')
}

/**
 * @param {{type?: string, size?: number}|null|undefined} file
 * @param {{maxFileSizeMb: number, fileTypes: string[]}} limits
 * @returns {null|'missing'|'no-types'|'type'|'size'} null, wenn die Datei hochgeladen werden darf
 */
export function brandingFileProblem(file, limits) {
    if (!file) {
        return 'missing'
    }
    const mimeTypes = allowedMimeTypes(limits?.fileTypes)
    if (mimeTypes.length === 0) {
        return 'no-types'
    }
    if (!mimeTypes.includes(file.type)) {
        return 'type'
    }
    const maxBytes = Number(limits?.maxFileSizeMb ?? 0) * 1048576
    if (maxBytes > 0 && Number(file.size ?? 0) > maxBytes) {
        return 'size'
    }
    return null
}
