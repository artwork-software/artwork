/**
 * Geteilter Zustand für das Ziehen von Sage-Buchungen in die Budgettabelle.
 *
 * Die Ablagezonen zwischen den Zeilen sind im Ruhezustand nur vier Pixel hoch und liegen unter der
 * Klickfläche "Zeile hinzufügen". Solange eine Buchung gezogen wird, heben sie sich über diese
 * Fläche und werden größer; dafür müssen sie wissen, dass gerade gezogen wird.
 */
import { reactive } from 'vue';

export const sageDragState = reactive({
    active: false,
});

const stopSageDrag = () => {
    sageDragState.active = false;
    if (typeof window !== 'undefined') {
        window.removeEventListener('dragend', stopSageDrag, true);
        window.removeEventListener('drop', stopSageDrag, true);
    }
};

/**
 * Beim dragstart einer Sage-Buchung aufrufen. Das Ende wird am Fenster abgehört: nach einem
 * erfolgreichen Ablegen verschwindet das gezogene Element, sein eigenes dragend käme dann nicht mehr an.
 */
export const startSageDrag = () => {
    sageDragState.active = true;
    if (typeof window !== 'undefined') {
        window.addEventListener('dragend', stopSageDrag, true);
        window.addEventListener('drop', stopSageDrag, true);
    }
};

export const endSageDrag = stopSageDrag;
