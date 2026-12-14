import {onBeforeUnmount, onMounted} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'

/**
 * Hält Seitenwechsel und das Schließen des Fensters an, solange `isDirty()` wahr ist
 * (Formulare mit Speichern-Knopf: ungespeicherte Eingaben gehen nicht stillschweigend verloren).
 *
 * @param {() => boolean} isDirty
 */
export function useUnsavedChangesGuard(isDirty) {
    const {t} = useI18n()
    let stopGuard = null

    const warnBeforeUnload = (event) => {
        if (!isDirty()) return
        event.preventDefault()
        event.returnValue = ''
    }

    onMounted(() => {
        stopGuard = router.on('before', (event) => {
            if (isDirty() && event.detail.visit.method === 'get' && !window.confirm(t('You have unsaved changes'))) {
                event.preventDefault()
            }
        })
        window.addEventListener('beforeunload', warnBeforeUnload)
    })

    onBeforeUnmount(() => {
        stopGuard?.()
        window.removeEventListener('beforeunload', warnBeforeUnload)
    })
}
