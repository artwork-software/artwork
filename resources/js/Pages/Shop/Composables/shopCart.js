/**
 * Warenkorb des öffentlichen Shops als reine Funktionen (ohne Vue), damit sie sich testen lassen.
 * Form: { items: { [articleId]: quantity }, pieces: { [articleId]: [{ id, name }] },
 *         start_date: string|null, end_date: string|null }
 * pieces: Einzelstücke, deren Code im Fundus gescannt wurde (je Artikel).
 */

export const SHOP_CART_STORAGE_KEY = 'artwork-shop-cart'
export const MAX_QUANTITY = 999

export const emptyCart = () => ({ items: {}, pieces: {}, start_date: null, end_date: null })

const isDate = (value) => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)

/** Macht aus beliebigem gespeichertem Inhalt einen gültigen Warenkorb. */
export function normalizeCart(raw) {
    const cart = emptyCart()
    if (!raw || typeof raw !== 'object') {
        return cart
    }
    for (const [id, quantity] of Object.entries(raw.items ?? {})) {
        const articleId = Number(id)
        const amount = Math.floor(Number(quantity))
        if (Number.isInteger(articleId) && articleId > 0 && amount > 0) {
            cart.items[articleId] = Math.min(amount, MAX_QUANTITY)
        }
    }
    // gescannte Stücke nur für Artikel im Warenkorb, ohne Doppelte und höchstens so viele wie die Menge
    for (const [id, pieces] of Object.entries(raw.pieces ?? {})) {
        const articleId = Number(id)
        if (!cart.items[articleId] || !Array.isArray(pieces)) {
            continue
        }
        const seen = new Set()
        const valid = pieces
            .filter((piece) => {
                const pieceId = Number(piece?.id)
                if (!Number.isInteger(pieceId) || pieceId <= 0 || seen.has(pieceId)) {
                    return false
                }
                seen.add(pieceId)
                return true
            })
            .map((piece) => ({ id: Number(piece.id), name: String(piece.name ?? '').slice(0, 255) }))
            .slice(0, cart.items[articleId])
        if (valid.length) {
            cart.pieces[articleId] = valid
        }
    }
    cart.start_date = isDate(raw.start_date) ? raw.start_date : null
    cart.end_date = isDate(raw.end_date) && cart.start_date && raw.end_date >= cart.start_date ? raw.end_date : null
    return cart
}

export function parseCart(serialized) {
    try {
        return normalizeCart(JSON.parse(serialized ?? 'null'))
    } catch (error) {
        return emptyCart()
    }
}

export function addToCart(cart, articleId, quantity = 1) {
    const current = cart.items[articleId] ?? 0
    return normalizeCart({ ...cart, items: { ...cart.items, [articleId]: current + Math.max(1, Math.floor(Number(quantity)) || 1) } })
}

export function setQuantity(cart, articleId, quantity) {
    const items = { ...cart.items }
    const amount = Math.floor(Number(quantity))
    if (!Number.isFinite(amount) || amount <= 0) {
        delete items[articleId]
    } else {
        items[articleId] = amount
    }
    return normalizeCart({ ...cart, items })
}

export function removeFromCart(cart, articleId) {
    return setQuantity(cart, articleId, 0)
}

export function cartCount(cart) {
    return Object.values(cart.items).reduce((sum, quantity) => sum + quantity, 0)
}

/**
 * Gescanntes Einzelstück in den Warenkorb legen. Ein neues Stück erhöht die Menge, wenn sie nicht schon
 * für es reicht; dasselbe Stück ein zweites Mal ändert nichts.
 */
export function addPieceToCart(cart, articleId, piece) {
    const pieces = cart.pieces?.[articleId] ?? []
    if (pieces.some((entry) => entry.id === Number(piece.id))) {
        return cart
    }
    const nextPieces = [...pieces, { id: Number(piece.id), name: piece.name }]
    const quantity = Math.max(cart.items[articleId] ?? 0, nextPieces.length)

    return normalizeCart({
        ...cart,
        items: { ...cart.items, [articleId]: quantity },
        pieces: { ...(cart.pieces ?? {}), [articleId]: nextPieces },
    })
}

/** Positionen für die Anfrage: [{ id, quantity, pieces: [id] }] */
export function cartItems(cart) {
    return Object.entries(cart.items).map(([id, quantity]) => ({
        id: Number(id),
        quantity,
        pieces: (cart.pieces?.[id] ?? []).map((piece) => piece.id),
    }))
}

/**
 * Warenkorb als Text für einen Link zum Weitergeben ("12x1,15x2") und zurück. Einzelstücke und Zeitraum
 * wandern nicht mit: wer den Link bekommt, wählt selbst.
 */
export function encodeCartLink(cart) {
    return Object.entries(cart.items).map(([id, quantity]) => `${id}x${quantity}`).join(',')
}

export function decodeCartLink(text) {
    const items = {}
    for (const part of String(text ?? '').split(',').slice(0, 100)) {
        const match = /^(\d{1,9})x(\d{1,3})$/.exec(part.trim())
        if (match && Number(match[1]) > 0 && Number(match[2]) > 0) {
            items[Number(match[1])] = Number(match[2])
        }
    }
    return items
}

/** Übernimmt Artikel aus einem geteilten Link; vorhandene Mengen bleiben, wenn sie größer sind. */
export function mergeCartLink(cart, sharedItems) {
    const items = { ...cart.items }
    for (const [id, quantity] of Object.entries(sharedItems)) {
        items[id] = Math.max(items[id] ?? 0, quantity)
    }
    return normalizeCart({ ...cart, items })
}
