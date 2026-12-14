import { reactive } from "vue";

/**
 * "Zuletzt geändert" im Projektkopf. Der Kopf kommt über die Seiten-Props und lädt nicht neu, wenn
 * ein Reiter per axios speichert: Reiter melden die letzte Änderung deshalb hier.
 */
export const latestChangeState = reactive({ projectId: null, entry: null });

export function setLatestChange(projectId, entry) {
    if (!projectId || !entry) {
        return;
    }
    latestChangeState.projectId = Number(projectId);
    latestChangeState.entry = entry;
}

/** Gemeldete Änderung des Projekts, sonst der Stand aus den Seiten-Props. */
export function latestChangeFor(projectId, fallback = null) {
    return latestChangeState.projectId === Number(projectId) && latestChangeState.entry
        ? latestChangeState.entry
        : fallback;
}
