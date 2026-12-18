/**
 * Logik der Einstiegskarte im Dashboard (DashboardOnboardingCard.vue), ohne Browser testbar.
 */

/** Schlüssel in localStorage: je Person und Karte, damit „Ausblenden“ pro Gerät und Konto gilt */
export function dismissalKey(kind, userId) {
    return `dashboard.onboarding.${kind}.dismissed.${userId ?? 'anonymous'}`
}

/**
 * @param {Storage|null|undefined} storage
 * @returns {boolean}
 */
export function isDismissed(storage, kind, userId) {
    try {
        return storage?.getItem(dismissalKey(kind, userId)) === '1'
    } catch {
        return false
    }
}

export function dismiss(storage, kind, userId) {
    try {
        storage?.setItem(dismissalKey(kind, userId), '1')
    } catch {
        // Privater Modus ohne Speicher: die Karte bleibt dann bis zum nächsten Laden ausgeblendet
    }
}

/**
 * Fortschritt der Einrichtung: Pflichtpunkte zählen, freiwillige nicht.
 *
 * @param {Array<{done: boolean, optional?: boolean}>|null|undefined} items
 * @returns {{total: number, done: number, open: number, complete: boolean, percent: number}}
 */
export function setupProgress(items) {
    const required = (items ?? []).filter((item) => !item.optional)
    const done = required.filter((item) => item.done).length
    const total = required.length

    return {
        total,
        done,
        open: total - done,
        complete: total > 0 && done === total,
        percent: total === 0 ? 0 : Math.round((done / total) * 100),
    }
}

/**
 * Welche Karte das Dashboard zeigt: Einrichtung für Admins, solange Pflichtpunkte offen sind;
 * sonst die ersten Schritte neuer Personen. Ausgeblendete Karten erscheinen nicht.
 *
 * @returns {'setup'|'first-steps'|null}
 */
export function visibleOnboardingCard(onboarding, storage, userId) {
    const checklist = onboarding?.setupChecklist
    if (Array.isArray(checklist) && checklist.length && !setupProgress(checklist).complete
        && !isDismissed(storage, 'setup', userId)) {
        return 'setup'
    }
    const steps = onboarding?.firstSteps
    if (Array.isArray(steps) && steps.length && !isDismissed(storage, 'first-steps', userId)) {
        return 'first-steps'
    }
    return null
}
