import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";

/**
 * Kalender-Einstellung „Terminkonflikte im Kalender highlighten“ (instanzweit, Standard: aktiv).
 * Die Gruppierung selbst liegt in Components/Calendar/calendarConflicts.js.
 */
export const useEventConflictHighlighting = () => {
    const page = usePage();
    return computed(() => page.props.highlight_event_conflicts !== false);
};
