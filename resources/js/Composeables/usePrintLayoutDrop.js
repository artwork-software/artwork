import {ref} from "vue";
import {router} from "@inertiajs/vue3";
import {useI18n} from "vue-i18n";
import {placementErrorKey} from "@/Helper/printLayoutPlacement.js";

/**
 * Ablegen im Drucklayout-Editor: leere Zellen und Einfügelinien teilen sich dieselbe Logik.
 * Komponenten aus der Palette werden angelegt, bereits platzierte verschoben; mit insertRow
 * schiebt der Server an der Zielstelle eine neue Zeile ein.
 *
 * @param {() => object} layout
 * @param {() => {section: string, row: number, col: number, insertRow?: boolean}} target
 */
export function usePrintLayoutDrop(layout, target) {
    const {t} = useI18n();
    const dropOver = ref(false);
    const errorText = ref('');

    const showError = (message) => {
        errorText.value = message;
        setTimeout(() => {
            errorText.value = '';
        }, 3000);
    };

    const requestOptions = {
        preserveState: true,
        preserveScroll: true,
        onError: (errors) => showError(errors.placement ?? Object.values(errors)[0] ?? t('The component could not be added.')),
    };

    const onDragOver = (event) => {
        event.preventDefault();
        dropOver.value = true;
    };

    const onDragLeave = () => {
        dropOver.value = false;
    };

    const onDrop = (event) => {
        event.preventDefault();
        dropOver.value = false;

        let data;
        try {
            data = JSON.parse(event.dataTransfer?.getData('application/json') || 'null');
        } catch (e) {
            data = null;
        }
        if (!data || !['component', 'placed_component'].includes(data.drop_type)) {
            return;
        }

        const {section, row, col, insertRow = false} = target();
        const reason = placementErrorKey(data, section, layout());
        if (reason) {
            showError(t(reason));
            return;
        }

        if (data.drop_type === 'placed_component') {
            router.patch(route('project-print-layout.components.move', {printLayoutComponent: data.id}), {
                type: section, row, col, insert_row: insertRow,
            }, requestOptions);
            return;
        }

        router.post(route('project.print.layout.add.component', {projectPrintLayout: layout().id}), {
            component_id: data.id, type: section, row, col, insert_row: insertRow,
        }, requestOptions);
    };

    return {dropOver, errorText, onDragOver, onDragLeave, onDrop};
}
