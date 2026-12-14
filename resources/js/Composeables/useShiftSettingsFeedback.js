import {onBeforeUnmount, onMounted} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import {showAppToast} from '@/Helper/appToast.js'

/**
 * Meldungen aus einem Flash-Wert: Zeichenkette oder Objekt mit Zeichenketten
 * (z. B. `{shift_qualification: '…'}`).
 *
 * @param {unknown} flashValue
 * @returns {string[]}
 */
export function flashMessages(flashValue) {
    if (typeof flashValue === 'string') {
        return flashValue.trim() === '' ? [] : [flashValue]
    }
    if (flashValue && typeof flashValue === 'object') {
        return Object.values(flashValue).filter((message) => typeof message === 'string' && message.trim() !== '')
    }

    return []
}

/**
 * Zeigt Flash-Meldungen des Servers als Toast, die der globale Flash-Toast nicht anzeigt:
 * Objekt-Flashes immer, Zeichenketten nur mit `includeStrings` (Seiten, die in AppLayout als
 * „Seite zeigt Flash selbst“ geführt sind).
 *
 * @param {{includeStrings?: boolean}} options
 */
export function useFlashToasts({includeStrings = false} = {}) {
    let stop = null

    onMounted(() => {
        stop = router.on('success', (event) => {
            const flash = event.detail.page?.props?.flash ?? {}
            for (const type of ['success', 'error']) {
                if (typeof flash[type] === 'string' && !includeStrings) continue
                flashMessages(flash[type]).forEach((message) => showAppToast(type, message))
            }
        })
    })

    onBeforeUnmount(() => stop?.())
}

/**
 * Schalter und Auswahlfelder, die sofort speichern: Wert sofort anzeigen, Erfolg als Toast, bei
 * Fehler oder abgebrochener Anfrage zurück auf den vorherigen Stand.
 *
 * @returns {{saveInstantly: (options: {
 *   state: import('vue').Ref,
 *   value: unknown,
 *   url: string,
 *   payload: Record<string, unknown>,
 *   saving?: import('vue').Ref<boolean>,
 *   successMessage?: string,
 *   onSaved?: () => void,
 * }) => void}}
 */
export function useInstantSave() {
    const {t} = useI18n()

    function saveInstantly({state, value, url, payload, saving = null, successMessage = 'Setting saved', onSaved = null}) {
        const previous = state.value
        let saved = false
        state.value = value
        router.patch(url, payload, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                if (saving) saving.value = true
            },
            onSuccess: (page) => {
                // Der Server meldet Fehler dieser Routen teils als Flash statt als Validierungsfehler
                if (flashMessages(page?.props?.flash?.error).length > 0) return
                saved = true
                showAppToast('success', t(successMessage))
                onSaved?.()
            },
            onError: (errors) => {
                const first = Object.values(errors ?? {}).flat().find(Boolean)
                showAppToast('error', first || t('The setting could not be saved.'))
            },
            onFinish: () => {
                if (!saved) state.value = previous
                if (saving) saving.value = false
            },
        })
    }

    return {saveInstantly}
}
