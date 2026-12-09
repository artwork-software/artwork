/**
 * Positionstabelle (Komponente „PositionTable“): Zeilen mit Menge und Einzelpreis, Summen werden immer berechnet
 * und nie gespeichert. Gegenstück zu ProjectComponentValueNormalizer::positions().
 * Reines JS-Modul (tests/Frontend/positionTable.test.js).
 */

const round = (value, decimals) => {
    const factor = 10 ** decimals
    // Number.EPSILON gleicht Binärfehler aus (1.005 * 100 = 100.49999…)
    return Math.round((value + Number.EPSILON) * factor) / factor
}

/**
 * Zahl aus einer Eingabe: "1.234,50", "1'234.50", "1 234,5" und "12.5" ergeben dieselbe Zahl.
 * Der letzte Punkt oder das letzte Komma ist das Dezimaltrennzeichen, wenn beide Zeichen vorkommen, wenn
 * Apostroph oder Leerzeichen die Tausender trennen, wenn es das Dezimaltrennzeichen der Instanz ist oder
 * wenn danach nicht genau drei Ziffern stehen. Sonst ist es ein Tausendertrennzeichen ("1.200").
 *
 * @param {string|number|null|undefined} value
 * @param {string} [decimalSeparator] Dezimaltrennzeichen der Instanz (decimalSeparatorOf)
 */
export function parseDecimal(value, decimalSeparator = '') {
    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : 0
    }
    const raw = String(value ?? '').trim()
    let text = raw.replace(/['’\s  ]/g, '')
    const hadOtherGrouping = text.length !== raw.length
    if (text === '') {
        return 0
    }
    const lastComma = text.lastIndexOf(',')
    const lastDot = text.lastIndexOf('.')
    const separatorIndex = Math.max(lastComma, lastDot)
    if (separatorIndex >= 0) {
        const hasBoth = lastComma >= 0 && lastDot >= 0
        const digitsAfter = text.length - separatorIndex - 1
        const separatorCount = text.split(text[separatorIndex]).length - 1
        const isDecimal = hasBoth || (separatorCount === 1
            && (digitsAfter !== 3 || hadOtherGrouping || text[separatorIndex] === decimalSeparator))
        text = isDecimal
            ? text.slice(0, separatorIndex).replace(/[.,]/g, '') + '.' + text.slice(separatorIndex + 1)
            : text.replace(/[.,]/g, '')
    }
    const number = Number(text)

    return Number.isFinite(number) ? number : 0
}

/**
 * Gespeicherte oder eingegebene Zeilen in die Form bringen, die auch der Server speichert.
 * Zeilen ohne Bezeichnung und ohne Preis fallen weg; ohne Mengenangabe zählt die Zeile einmal.
 */
export function normalizePositions(rows, decimalSeparator = '') {
    return (Array.isArray(rows) ? rows : [])
        .map((row) => {
            const quantityRaw = row?.quantity
            const hasQuantity = quantityRaw !== null && quantityRaw !== undefined && String(quantityRaw).trim() !== ''

            return {
                description: String(row?.description ?? '').trim(),
                quantity: hasQuantity ? round(parseDecimal(quantityRaw, decimalSeparator), 3) : 1,
                unit: String(row?.unit ?? '').trim(),
                unit_price: round(parseDecimal(row?.unit_price, decimalSeparator), 2),
            }
        })
        .filter((row) => row.description !== '' || row.unit_price !== 0)
}

export function lineTotal(position) {
    return round(parseDecimal(position?.quantity ?? 1) * parseDecimal(position?.unit_price), 2)
}

/** Steuersatz der Komponente in Prozent; alles außer einer positiven Zahl heißt „ohne Steuerzeile“. */
export function taxRateOf(componentData) {
    const rate = parseDecimal(componentData?.tax_rate)

    return rate > 0 ? rate : 0
}

/**
 * @returns {{net: number, tax: number, gross: number, taxRate: number}}
 */
export function positionTotals(positions, taxRate = 0) {
    const net = round((positions ?? []).reduce((sum, position) => sum + lineTotal(position), 0), 2)
    const rate = taxRate > 0 ? taxRate : 0
    const tax = round(net * rate / 100, 2)

    return { net, tax, gross: round(net + tax, 2), taxRate: rate }
}

/** Positionen des Projekts; ohne eigenen Projektwert gibt es keine. */
export function storedPositions(projectValueData) {
    return normalizePositions(projectValueData?.positions)
}

/**
 * Betrag mit Währungscode davor ("CHF 1’200.00"), Zahl im Zahlenformat der Instanz.
 */
export function formatAmount(value, { locale = 'de-DE', currency = '' } = {}) {
    const number = new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
        .format(parseDecimal(value))

    return currency ? `${currency} ${number}` : number
}

/** Dezimaltrennzeichen eines Zahlenformats ("," für de-DE, "." für de-CH). */
export function decimalSeparatorOf(locale = 'de-DE') {
    return new Intl.NumberFormat(locale).formatToParts(1.1).find((part) => part.type === 'decimal')?.value ?? '.'
}

/** Zahl für ein Eingabefeld: Dezimaltrennzeichen der Instanz, keine Tausendertrennzeichen. */
export function editableNumber(value, locale = 'de-DE', decimals = 3) {
    return new Intl.NumberFormat(locale, { maximumFractionDigits: decimals, useGrouping: false })
        .format(parseDecimal(value))
}

/** Menge ohne überflüssige Nachkommastellen ("2", "1,5"). */
export function formatQuantity(value, locale = 'de-DE') {
    return new Intl.NumberFormat(locale, { maximumFractionDigits: 3 }).format(parseDecimal(value))
}
