/**
 * Verleihpreise einer externen Ausgabe. Rechnet wie der Server
 * (ExternalIssuePriceCalculator), damit das Formular dieselben Summen zeigt wie der Leihschein.
 */

const round = (value) => Math.round((Number(value) + Number.EPSILON) * 100) / 100

const toNumber = (value) => {
    if (value === null || value === undefined || value === '') {
        return null
    }
    const number = Number(String(value).replace(',', '.'))
    return Number.isFinite(number) ? number : null
}

/** Ausleihtage einschließlich Abhol- und Rückgabetag; pauschal zählt immer als 1. */
export function rentalDays(priceMode, issueDate, returnDate) {
    if (priceMode !== 'per_day' || !issueDate || !returnDate) {
        return 1
    }
    const start = Date.parse(String(issueDate).slice(0, 10) + 'T00:00:00Z')
    const end = Date.parse(String(returnDate).slice(0, 10) + 'T00:00:00Z')
    if (Number.isNaN(start) || Number.isNaN(end)) {
        return 1
    }
    return Math.max(1, Math.round((end - start) / 86400000) + 1)
}

/** Ein Rabatt senkt die Basis höchstens auf null. */
export function discountAmount(base, discount) {
    const value = toNumber(discount?.value)
    if (!discount || value === null || value <= 0 || base <= 0) {
        return 0
    }
    const amount = discount.type === 'amount' ? value : base * Math.min(100, value) / 100
    return round(Math.min(base, amount))
}

/**
 * @param {Array<{quantity: number|string, unit_price: number|string|null, discount: object|null}>} positions
 * @param {{priceMode: string, issueDate: string, returnDate: string, discount: object|null}} issue
 */
export function issueTotals(positions, issue) {
    const days = rentalDays(issue.priceMode, issue.issueDate, issue.returnDate)
    let subtotal = 0
    const lines = (positions ?? []).map((position) => {
        const typedPrice = toNumber(position.unit_price)
        if (typedPrice === null) {
            return { priced: false, gross: 0, discount: 0, total: 0 }
        }
        // wie der Server: der Einzelpreis wird auf Cent gerundet gespeichert, erst dann multipliziert
        const unitPrice = round(typedPrice)
        const gross = round(unitPrice * (Number(position.quantity) || 0) * days)
        const discount = discountAmount(gross, position.discount)
        subtotal += gross - discount
        return { priced: true, gross, discount, total: round(gross - discount) }
    })
    subtotal = round(subtotal)
    const discount = discountAmount(subtotal, issue.discount)
    // freie Positionen (Reinigung, Verspätung …) kommen ohne Rabatt hinzu; unvollständige Zeilen zählen nicht
    const chargesTotal = round((issue.charges ?? []).reduce((sum, charge) => {
        const amount = toNumber(charge?.amount)
        return sum + (amount !== null && amount > 0 ? round(amount) : 0)
    }, 0))

    return {
        days,
        lines,
        hasPrices: lines.some((line) => line.priced) || chargesTotal > 0,
        subtotal,
        discount,
        chargesTotal,
        total: round(subtotal - discount + chargesTotal),
    }
}

/** Weicht der eingetragene Preis vom Preis aus den Eigenschaften ab? */
export function deviatesFromSuggestion(unitPrice, suggestedPrice) {
    const price = toNumber(unitPrice)
    const suggestion = toNumber(suggestedPrice)
    return price !== null && suggestion !== null && Math.abs(price - suggestion) >= 0.005
}

/** Rabattvorlage als Rabatt einer Position oder Ausgabe. */
export function discountFromTemplate(template) {
    return template ? { name: template.name, type: template.type, value: template.value } : null
}

export function isSameDiscount(discount, template) {
    return !!discount && !!template
        && discount.name === template.name
        && discount.type === template.type
        && Number(discount.value) === Number(template.value)
}
