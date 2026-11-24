// resources/js/app-shop.js
//
// Eigener Vite-Entry-Point für den öffentlichen Shop des Inventars. Bewusst getrennt vom internen
// app.js: keine Rechte, kein Echo/Broadcasting, keine internen Seiten im Bundle.

import axios from 'axios'

// Kein fest eingetragenes X-CSRF-TOKEN: axios liest das Token bei jeder Anfrage frisch aus dem Cookie.
// Ein beim Laden der Seite gemerktes Token wäre nach Ablauf der Sitzung (Seite lange offen) dauerhaft ungültig.
window.axios = axios
window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest'
import '../css/app.css'
import '../css/global.css'

import { createApp, h } from 'vue'
import { createInertiaApp, router } from '@inertiajs/vue3'
import { createI18n } from 'vue-i18n'
import { loadFallbackMessages, resolveInitialLocale } from '@/Helper/appLocale.js'
import PrimeVue from 'primevue/config'
import Aura from '@primeuix/themes/aura'
import Tooltip from 'primevue/tooltip'

const initialLocale = resolveInitialLocale(document.documentElement.lang)

const i18n = createI18n({
    legacy: false,
    globalInjection: true,
    locale: initialLocale,
    fallbackLocale: 'en',
    messages: {},
    missingWarn: false,
    fallbackWarn: false,
    missing: (_l, key) => key,
})

async function loadLocaleMessages(locale) {
    const messages = await import(`../../lang/${locale}.json`)
    return messages.default || messages
}

const pages = import.meta.glob('./Pages/Shop/*.vue')

createInertiaApp({
    title: (title) => `${title}`,
    resolve: (name) => {
        const page = pages[`./Pages/${name}.vue`]
        if (!page) {
            throw new Error(`Shop page not found: ${name}`)
        }
        return page()
    },
    async setup({ el, App: InertiaRoot, props, plugin }) {
        const app = createApp({ render: () => h(InertiaRoot, props) })
        app.use(plugin)

        if (typeof route !== 'undefined') {
            app.mixin({ methods: { route } })
        }

        i18n.global.setLocaleMessage(initialLocale, await loadLocaleMessages(initialLocale))
        loadFallbackMessages(i18n, loadLocaleMessages, i18n.global.fallbackLocale.value)

        // Sprachwahl im Shop: Texte nachladen, umschalten und die Wahl am Server merken (Sitzung und Cookie),
        // ohne die Seite neu zu laden: ein ausgefülltes Anfrageformular bleibt erhalten
        app.provide('shopSwitchLocale', async (locale) => {
            if (!i18n.global.availableLocales.includes(locale)) {
                try {
                    i18n.global.setLocaleMessage(locale, await loadLocaleMessages(locale))
                } catch (error) {
                    return
                }
            }
            i18n.global.locale.value = locale
            document.documentElement.lang = locale
            try {
                await axios.post(route('shop.locale'), { locale })
            } catch (error) {
                // ohne gemerkte Wahl gilt die Sprache bis zum nächsten Laden der Seite
            }
        })

        app.use(i18n)
        app.use(PrimeVue, {
            theme: { preset: Aura, options: { darkModeSelector: '.fake-dark-selector' } },
            ripple: false,
        })
        app.directive('tooltip', Tooltip)

        app.mount(el)
    },
    progress: { color: '#276293', showSpinner: false, includeCss: true },
}).then(() => {
    // Zu viele Anfragen (429): statt der rohen Fehlerseite einen Hinweis im Formular zeigen
    router.on('invalid', (event) => {
        const status = event.detail.response?.status
        if (status === 429) {
            event.preventDefault()
            window.dispatchEvent(new CustomEvent('shop:too-many-requests'))
        }
        // Sitzung abgelaufen (Seite lange offen): im Hintergrund eine neue holen und Bescheid geben,
        // statt neu zu laden und damit ein ausgefülltes Formular zu leeren
        if (status === 419) {
            event.preventDefault()
            fetch(window.location.href, { credentials: 'same-origin' })
                .finally(() => window.dispatchEvent(new CustomEvent('shop:session-renewed')))
        }
    })
})
