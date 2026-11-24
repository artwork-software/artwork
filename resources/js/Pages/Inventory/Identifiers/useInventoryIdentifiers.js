import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import axios from 'axios'

/**
 * Kennungen (Data Matrix …) im Inventar: welche Verfahren eingeschaltet sind, Scans auflösen
 * und Etiketten drucken.
 */
export function useInventoryIdentifiers() {
    const page = usePage()

    const enabledTypes = computed(() => page.props.inventoryIdentifiers?.types ?? [])
    const scanningEnabled = computed(() => enabledTypes.value.length > 0)
    const defaultContentMode = computed(() => page.props.inventoryIdentifiers?.default_content_mode ?? 'url')

    /**
     * Liefert { article, detailed_article, identifier } oder null, wenn kein Stück zum Code gehört.
     */
    const resolveScan = async (content) => {
        try {
            // die Meldung zeigt das Scan-Feld selbst; der allgemeine Hinweis ("Eintrag existiert nicht mehr") wäre irreführend
            const { data } = await axios.post(route('inventory.identifiers.resolve'), { content }, { skipErrorToast: true })
            return data
        } catch (error) {
            if (error?.response?.status === 404) {
                return null
            }
            throw error
        }
    }

    /**
     * Öffnet das Etiketten-PDF in einem neuen Tab. Das Fenster wird vor der Anfrage geöffnet,
     * weil Browser Pop-ups nach einem await blockieren.
     */
    const printLabels = async (payload) => {
        const target = window.open('', '_blank')
        try {
            const { data } = await axios.post(route('inventory.identifiers.labels'), payload, {
                responseType: 'blob',
            })
            const url = URL.createObjectURL(new Blob([data], { type: 'application/pdf' }))
            if (target) {
                target.location.href = url
            } else {
                window.location.href = url
            }
            setTimeout(() => URL.revokeObjectURL(url), 60000)
        } catch (error) {
            target?.close()
            throw error
        }
    }

    return { enabledTypes, scanningEnabled, defaultContentMode, resolveScan, printLabels }
}
