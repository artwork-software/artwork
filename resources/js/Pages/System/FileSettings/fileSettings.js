/**
 * Logik des Reiters „Datei-Einstellungen“: Auswahl der Dateitypen je Bereich, Prüfung der maximalen
 * Dateigröße und Zuordnung der Serverfehler zu den Feldern.
 */

/** Muss zu UpdateFileSettingsRequest passen */
export const MIN_FILE_SIZE_MB = 1
export const MAX_FILE_SIZE_MB = 1024

/** Unabhängige Kopie eines Bereichs, damit sich ein abgelehnter Stand zurücksetzen lässt */
export function cloneArea(area) {
    return {
        name: area.name,
        fileSize: Number(area.fileSize),
        fileTypes: (area.fileTypes ?? []).map((fileType) => ({name: fileType.name})),
    }
}

/**
 * Ganze Zahl im erlaubten Bereich oder null. Es wird nichts stillschweigend gekappt oder gerundet.
 *
 * @param {unknown} value
 * @returns {number|null}
 */
export function parseFileSize(value) {
    const text = String(value ?? '').trim()
    if (!/^\d+$/.test(text)) {
        return null
    }
    const fileSize = Number(text)
    return fileSize >= MIN_FILE_SIZE_MB && fileSize <= MAX_FILE_SIZE_MB ? fileSize : null
}

/**
 * Dateitypen, die ein Bereich zur Auswahl anbietet. Branding bietet nur die Bildformate an, die der
 * Branding-Upload annimmt; bereits gespeicherte, nicht mehr angebotene Typen bleiben abwählbar.
 *
 * @returns {{id: string, name: string}[]}
 */
export function selectableFileTypes(area, {imageFileTypes = [], otherFileTypes = [], brandingFileTypes = []}) {
    const offered = area.name === 'branding'
        ? Object.values(brandingFileTypes ?? {})
        : [...Object.values(imageFileTypes ?? {}), ...Object.values(otherFileTypes ?? {})]
    const saved = (area.fileTypes ?? []).map((fileType) => fileType.name)

    return [...new Set([...offered, ...saved])].map((fileType) => ({id: fileType, name: fileType}))
}

/** Auswahl der Liste (Optionen) als gespeicherte Form `[{name}]` */
export function fileTypesFromSelection(selection) {
    return (selection ?? []).map((option) => ({name: option.id}))
}

/**
 * @param {Record<string, string|string[]>|null|undefined} serverErrors Schlüssel wie `data.fileSize`
 * @returns {{fileSize: string, fileTypes: string}}
 */
export function areaErrors(serverErrors) {
    const first = (matches) => {
        const entry = Object.entries(serverErrors ?? {}).find(([key]) => matches(key))
        const message = entry?.[1]
        return Array.isArray(message) ? (message[0] ?? '') : (message ?? '')
    }

    return {
        fileSize: first((key) => key === 'data.fileSize'),
        fileTypes: first((key) => key === 'data.fileTypes' || key.startsWith('data.fileTypes.') || key === 'data.name'),
    }
}
