import { computed, ref, watch } from 'vue'
import {
    SHOP_CART_STORAGE_KEY,
    addPieceToCart,
    addToCart,
    cartCount,
    cartItems,
    emptyCart,
    mergeCartLink,
    parseCart,
    removeFromCart,
    setQuantity,
} from './shopCart.js'
import { dropPastPeriod } from './shopUi.js'

const readStoredCart = () => {
    try {
        return dropPastPeriod(parseCart(window.localStorage.getItem(SHOP_CART_STORAGE_KEY)))
    } catch (error) {
        // localStorage gesperrt (privater Modus): der Warenkorb lebt dann nur bis zum Schließen der Seite
        return emptyCart()
    }
}

// Ein Warenkorb für alle Seiten des Shops; Inertia wechselt Seiten ohne Neuladen
const cart = ref(readStoredCart())

watch(cart, (value) => {
    try {
        window.localStorage.setItem(SHOP_CART_STORAGE_KEY, JSON.stringify(value))
    } catch (error) {
        // siehe oben
    }
}, { deep: true })

export function useShopCart() {
    return {
        cart,
        count: computed(() => cartCount(cart.value)),
        items: computed(() => cartItems(cart.value)),
        quantityOf: (articleId) => cart.value.items[articleId] ?? 0,
        add: (articleId, quantity = 1) => { cart.value = addToCart(cart.value, articleId, quantity) },
        // im Fundus gescanntes Einzelstück: wandert mit der Anfrage an die Kasse
        addPiece: (articleId, piece) => { cart.value = addPieceToCart(cart.value, articleId, piece) },
        piecesOf: (articleId) => cart.value.pieces?.[articleId] ?? [],
        mergeShared: (sharedItems) => { cart.value = mergeCartLink(cart.value, sharedItems) },
        setQuantity: (articleId, quantity) => { cart.value = setQuantity(cart.value, articleId, quantity) },
        remove: (articleId) => { cart.value = removeFromCart(cart.value, articleId) },
        setPeriod: (startDate, endDate) => {
            cart.value = { ...cart.value, start_date: startDate || null, end_date: endDate || null }
        },
        clear: () => { cart.value = emptyCart() },
    }
}
