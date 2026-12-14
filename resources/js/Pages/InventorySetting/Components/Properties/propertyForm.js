/**
 * Reine Logik des Eigenschafts-Formulars: Auswahlwerte mit Umbenennen und Entfernen, Schalter je Typ.
 * Ohne Vue, damit sie sich mit node:test prüfen lässt.
 */

let nextKey = 0

const clean = (value) => String(value ?? '').trim()

/**
 * Eine Zeile der Werteliste. `original` ist der gespeicherte Wert der Zeile oder null bei einer neuen:
 * daran erkennt das Formular, ob ein Wert umbenannt wurde.
 */
export const selectRow = (value = '', original = null) => ({key: ++nextKey, value, original})

/**
 * Leere Einträge aus dem Altbestand (null) sind keine Werte. Steht ein Wert doppelt in der gespeicherten
 * Liste, gilt nur sein erstes Vorkommen als gespeichert: wer die Dublette umtippt, legt einen neuen Wert
 * an und benennt nicht die Werte aller Artikel um.
 */
export const toSelectRows = (values) => {
    const seen = new Set()
    return (Array.isArray(values) ? values : [])
        .filter((value) => value !== null && clean(value) !== '')
        .map((value) => {
            const text = String(value)
            const first = !seen.has(text)
            seen.add(text)
            return selectRow(text, first ? text : null)
        })
}

/** Die Werteliste, wie sie gespeichert wird: ohne Leerraum am Rand und ohne leere Zeilen */
export const selectValues = (rows) => rows.map((row) => clean(row.value)).filter((value) => value !== '')

/** Umbenannte Werte: die Werte der Artikel ziehen beim Speichern mit */
export const selectRenames = (rows) => rows
    .filter((row) => row.original !== null && clean(row.value) !== '' && clean(row.value) !== row.original)
    .map((row) => ({from: row.original, to: clean(row.value)}))

/** Werte, die mehrfach in der Liste stehen (Groß- und Kleinschreibung zählt nicht) */
export const duplicateValues = (rows) => {
    const seen = new Set()
    const duplicates = new Set()
    for (const value of selectValues(rows)) {
        const key = value.toLowerCase()
        if (seen.has(key)) {
            duplicates.add(key)
        }
        seen.add(key)
    }
    return duplicates
}

export const isDuplicate = (row, duplicates) => duplicates.has(clean(row.value).toLowerCase())

/**
 * Gespeicherte Werte, die nach dem Speichern nicht mehr in der Liste stehen, mit der Zahl der Artikel,
 * die sie tragen. Ein umbenannter Wert gilt nicht als entfernt.
 *
 * @param {Array<{value: string, original: string|null}>} rows
 * @param {string[]} originalValues
 * @param {Record<string, number>} usage Wert → Anzahl Artikel
 * @returns {Array<{value: string, articles: number}>}
 */
export const removedValues = (rows, originalValues, usage = {}) => {
    const kept = new Set(selectValues(rows))
    const renamed = new Set(selectRenames(rows).map((rename) => rename.from))
    return (originalValues ?? [])
        .map(String)
        .filter((value) => !kept.has(value) && !renamed.has(value))
        .map((value) => ({value, articles: Number(usage?.[value] ?? 0)}))
}

/**
 * Werte, die Artikel tragen, die aber weder in der Liste stehen noch gerade umbenannt oder entfernt
 * werden: Altbestand oder früher entfernte Werte. Häufigste zuerst.
 *
 * @param {Array<{value: string, original: string|null}>} rows
 * @param {string[]} originalValues
 * @param {Record<string, number>} usage Wert → Anzahl Artikel
 * @returns {Array<{value: string, articles: number}>}
 */
export const unlistedValues = (rows, originalValues, usage = {}) => {
    const listed = new Set(selectValues(rows).map((value) => value.toLowerCase()))
    const saved = new Set((originalValues ?? []).map(String))
    return Object.entries(usage ?? {})
        .map(([value, articles]) => ({value, articles: Number(articles)}))
        .filter((entry) => entry.articles > 0 && !saved.has(entry.value) && !listed.has(entry.value.toLowerCase()))
        .sort((a, b) => b.articles - a.articles || a.value.localeCompare(b.value))
}

/** Umbenennungen mit der Zahl der Artikel, deren Wert mitzieht */
export const renamesWithUsage = (rows, usage = {}) => selectRenames(rows)
    .map((rename) => ({...rename, articles: Number(usage?.[rename.from] ?? 0)}))

/** Nach Dateien lässt sich nicht filtern: der Filter hat dafür kein Feld */
export const flagAvailable = (field, type) => !(field === 'is_filterable' && type === 'file')

/**
 * Was dem Speichern im Weg steht, als Übersetzungsschlüssel, oder null.
 */
export const blockingReason = ({name, type, rows}) => {
    if (clean(name) === '') {
        return 'Enter a name.'
    }
    if (type !== 'selection') {
        return null
    }
    if (selectValues(rows).length === 0) {
        return 'A selection needs at least one value.'
    }
    if (duplicateValues(rows).size > 0) {
        return 'Each selection value may only occur once.'
    }
    return null
}

/** Ein leerer Verleihpreis: ohne Betrag gilt für die Antwort kein Preis */
export const emptyPrice = () => ({type: 'amount', amount: ''})

/** Der gespeicherte Verleihpreis einer Antwort oder ein leerer */
export const storedPrice = (rules, value) => {
    const rule = value === null || value === undefined
        ? null
        : (Array.isArray(rules) ? rules : []).find((entry) => String(entry?.value) === String(value))
    return rule ? {type: rule.type, amount: rule.amount} : emptyPrice()
}

const hasAmount = (price) => Boolean(price)
    && price.amount !== ''
    && price.amount !== null
    && price.amount !== undefined
    && !Number.isNaN(Number(price.amount))

/**
 * Die Verleihpreise, wie sie gespeichert werden: je Antwort einer Auswahl (unter ihrem aktuellen Namen)
 * oder eine Regel für die angehakte Checkbox. Andere Typen führen keine Preise.
 *
 * @param {string} type
 * @param {Array<{value: string, price?: {type: string, amount: number|string}}>} rows
 * @param {{type: string, amount: number|string}} checkboxPrice
 * @returns {Array<{value: string, type: string, amount: number}>}
 */
export const valuePrices = (type, rows, checkboxPrice) => {
    if (type === 'checkbox') {
        return hasAmount(checkboxPrice)
            ? [{value: '1', type: checkboxPrice.type, amount: Number(checkboxPrice.amount)}]
            : []
    }
    if (type !== 'selection') {
        return []
    }
    return (rows ?? [])
        .filter((row) => clean(row.value) !== '' && hasAmount(row.price))
        .map((row) => ({value: clean(row.value), type: row.price.type, amount: Number(row.price.amount)}))
}
