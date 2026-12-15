const pad = (value) => String(value).padStart(2, '0');

// "YYYY-MM-DD HH:mm" als lokale Zeit lesen (ohne "T" parst Safari den String nicht)
const parseLocal = (value) => new Date(String(value ?? '').replace(' ', 'T'));

const clock = (date) => `${pad(date.getHours())}:${pad(date.getMinutes())}`;

/**
 * Tooltip-Text der Kollisions-Uhr im Zuweisungsmenü: eine Zeile je kollidierender Schicht oder
 * individueller Zeit. Zeilen sind per \n getrennt, weil der Tooltip Text und kein HTML rendert.
 *
 * @param {Array<{start: string, end: string, craftAbbreviation?: string, isIndividualTime?: boolean, title?: string, fullDay?: boolean}>} collisions
 * @param {{heading: string, individualTimeLabel: string, allDayLabel: string}} labels
 * @returns {string}
 */
export function buildCollisionTooltip(collisions, labels) {
    const lines = (collisions ?? []).map((collision) => {
        const start = parseLocal(collision.start);
        const end = parseLocal(collision.end);
        const name = collision.isIndividualTime
            ? (collision.title || labels.individualTimeLabel)
            : (collision.craftAbbreviation || '');

        let when;
        if (collision.isIndividualTime && collision.fullDay) {
            when = `${start.toLocaleDateString()} (${labels.allDayLabel})`;
        } else if (start.toDateString() !== end.toDateString()) {
            when = `${start.toLocaleDateString()} ${clock(start)} - ${end.toLocaleDateString()} ${clock(end)}`;
        } else {
            when = `${start.toLocaleDateString()} ${clock(start)} - ${clock(end)}`;
        }

        return [name, when].filter(Boolean).join(' ');
    });

    return [labels.heading, ...lines].join('\n');
}
