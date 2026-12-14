import {computed} from 'vue'
import {usePage} from '@inertiajs/vue3'
import {usePermission} from '@/Composeables/Permission.js'
import {shiftSettingsAreaAccess} from '@/Pages/Settings/Components/shiftSettingTabs.js'

/**
 * Bereichsrechte der Schicht-Einstellungen für Seiten und Karten: Wer nur ansehen darf, bekommt
 * keine Knöpfe zum Anlegen, Bearbeiten und Löschen. Die Angaben liegen bereits in den Shared Props
 * (Rechteliste, Rollen, `shift_settings_access`).
 *
 * @returns {{
 *   canView: (area: string) => boolean,
 *   canEdit: (area: string) => boolean,
 *   isAdmin: import('vue').ComputedRef<boolean>,
 *   has: (permission: string) => boolean,
 * }}
 */
export function useShiftSettingsAccess() {
    const page = usePage()
    const isAdmin = computed(() => usePermission(page.props).hasAdminRole())
    const access = computed(() => shiftSettingsAreaAccess({
        granular: Boolean(page.props.shift_settings_access?.granular_permissions_enabled),
        isAdmin: isAdmin.value,
        can: (permission) => usePermission(page.props).can(permission),
    }))

    return {
        canView: (area) => access.value.canView(area),
        canEdit: (area) => access.value.canEdit(area),
        isAdmin,
        has: (permission) => isAdmin.value || usePermission(page.props).can(permission),
    }
}
