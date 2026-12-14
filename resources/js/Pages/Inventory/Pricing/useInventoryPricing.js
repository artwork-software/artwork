import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'

/** Geteilte Preis-Einstellungen des Inventars: Schalter, Standard-Preisart und Rabattvorlagen. */
export function useInventoryPricing() {
    const page = usePage()

    const pricingEnabled = computed(() => page.props.inventoryPricing?.enabled ?? false)
    const defaultPriceMode = computed(() => page.props.inventoryPricing?.price_mode ?? 'flat')
    const discountTemplates = computed(() => page.props.inventoryPricing?.discount_templates ?? [])

    return { pricingEnabled, defaultPriceMode, discountTemplates }
}
