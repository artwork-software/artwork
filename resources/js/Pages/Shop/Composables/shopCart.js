/**
 * Warenkorb des öffentlichen Shops als reine Funktionen (ohne Vue), damit sie sich testen lassen.
 * Form: { items: { [articleId]: quantity }, start_date: string|null, end_date: string|null }
 */

export const SHOP_CART_STORAGE_KEY = 'artwork-shop-cart'
export const MAX_QUANTITY = 999

export const emptyCart = () => ({ items: {}, start_date: null, end_date: null })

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

/** Positionen für die Anfrage: [{ id, quantity }] */
export function cartItems(cart) {
    return Object.entries(cart.items).map(([id, quantity]) => ({ id: Number(id), quantity }))
}
