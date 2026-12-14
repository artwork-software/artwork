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

/** Anzahl gesetzter Filter für die Zahl am Filter-Knopf (Zeitraum und ein Bereich von/bis zählen je als einer). */
export function activeFilterCount(filters) {
    return (filters.category ? 1 : 0)
        + (filters.start_date ? 1 : 0)
        + (filters.only_available ? 1 : 0)
        + Object.keys(filters.properties ?? {}).length
        + Object.keys(filters.ranges ?? {}).length
}

/**
 * Eingabe eines Zahlenfilters als Zahl; leer oder unbrauchbar ergibt null. Komma gilt als Dezimaltrenner.
 * @param {string|number|null|undefined} value
 */
export function parseRangeValue(value) {
    const text = String(value ?? '').trim().replace(',', '.')
    if (text === '' || !/^-?\d+(\.\d+)?$/.test(text)) {
        return null
    }
    return Number(text)
}

/**
 * Bereich eines Zahlenfilters für die Adresse: ohne leere Seiten, vertauschte Grenzen gedreht.
 * Liefert null, wenn keine Grenze gesetzt ist (der Filter entfällt dann).
 */
export function normalizeRange(min, max) {
    let lower = parseRangeValue(min)
    let upper = parseRangeValue(max)
    if (lower === null && upper === null) {
        return null
    }
    if (lower !== null && upper !== null && lower > upper) {
        [lower, upper] = [upper, lower]
    }
    return {
        ...(lower !== null ? { min: lower } : {}),
        ...(upper !== null ? { max: upper } : {}),
    }
}

/** Beschriftung eines gesetzten Bereichs, z. B. "90 – 100", "ab 90" oder "bis 100". */
export function rangeLabel(range, formatNumber, labels) {
    const hasMin = range.min !== null && range.min !== undefined
    const hasMax = range.max !== null && range.max !== undefined
    if (hasMin && hasMax) {
        return formatNumber(range.min) + ' – ' + formatNumber(range.max)
    }
    return hasMin ? labels.from + ' ' + formatNumber(range.min) : labels.to + ' ' + formatNumber(range.max)
}

/** Übersetzungsschlüssel der Ansicht eines Artikelbilds. */
export const IMAGE_ROLE_LABELS = {
    front: 'Front view',
    back: 'Back view',
    side: 'Side view',
    detail: 'Detail',
}

/**
 * Stand einer Anfrage für die Statusseite: Marke, Überschrift und ein erklärender Satz (Übersetzungsschlüssel).
 */
export function requestState(request) {
    if (request.status === 'declined') {
        return { variant: 'danger', label: 'Request declined', text: 'Unfortunately we could not accept this request.' }
    }
    if (request.status === 'converted') {
        return request.rental?.returned
            ? { variant: 'neutral', label: 'Returned', text: 'The articles have been returned. Thank you.' }
            : { variant: 'success', label: 'Accepted', text: 'The request has been accepted, the articles are reserved for you.' }
    }
    return { variant: 'accent', label: 'In progress', text: 'We have received the request and are checking the availability. Nothing is reserved yet.' }
}
