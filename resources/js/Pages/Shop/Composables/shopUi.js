/**
 * Kleine, testbare Helfer für die Oberfläche des öffentlichen Shops.
 */

/** Eingabefelder im Shop: auf dem Smartphone 16px Schrift (sonst zoomt iOS beim Fokus) und 44px Höhe. */
export const SHOP_INPUT_CLASSES = 'text-base! h-11! sm:text-sm! sm:h-9!'

/** Eingabefeld auf dem Band: transluzent in der Textfarbe des Bands, wie die Felder der Funktionsleisten in artwork. */
export const SHOP_BAND_INPUT_CLASSES = SHOP_INPUT_CLASSES
    + ' bg-[color-mix(in_srgb,var(--shop-on-primary)_10%,transparent)]!'
    + ' border-[color-mix(in_srgb,var(--shop-on-primary)_18%,transparent)]!'
    + ' text-[var(--shop-on-primary)]!'
    + ' placeholder:text-[color-mix(in_srgb,var(--shop-on-primary)_60%,transparent)]!'

/** Heutiges Datum in der Zeitzone des Geräts als YYYY-MM-DD (toISOString wäre UTC und nachts einen Tag daneben). */
export function localToday(now = new Date()) {
    const pad = (value) => String(value).padStart(2, '0')
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`
}

/**
 * Lesbare Textfarbe (dunkel oder weiß) auf einer frei gewählten Markenfarbe, nach WCAG-Kontrast.
 * @param {string} hexColor sechsstelliger Hex-Farbcode
 */
export function readableTextColor(hexColor) {
    const match = /^#?([0-9a-f]{6})$/i.exec(String(hexColor ?? '').trim())
    if (!match) {
        return '#FFFFFF'
    }
    const channel = (offset) => {
        const value = parseInt(match[1].slice(offset, offset + 2), 16) / 255
        return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
    }
    const luminance = 0.2126 * channel(0) + 0.7152 * channel(2) + 0.0722 * channel(4)
    const contrastWithWhite = 1.05 / (luminance + 0.05)
    const contrastWithDark = (luminance + 0.05) / 0.0623 // #1C1F24 hat eine Leuchtdichte von rund 0,0123

    return contrastWithWhite >= contrastWithDark ? '#FFFFFF' : '#1C1F24'
}

/** Ein gespeicherter Zeitraum, der schon begonnen hat, gilt nicht mehr für eine neue Anfrage. */
export function dropPastPeriod(cart, today = localToday()) {
    if (cart.start_date && cart.start_date < today) {
        return { ...cart, start_date: null, end_date: null }
    }
    return cart
}

/** Anzahl gesetzter Filter für die Zahl am Filter-Knopf (Zeitraum zählt als einer). */
export function activeFilterCount(filters) {
    return (filters.category ? 1 : 0)
        + (filters.start_date ? 1 : 0)
        + Object.keys(filters.properties ?? {}).length
}
