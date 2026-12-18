export function usePermission(pageProps) {

    const permissions = pageProps?.permissionsArray;
    const rolesArray = pageProps?.rolesArray;

    // Resolve current user from common locations in page props
    const currentUser = (
        pageProps?.user ??
        pageProps?.auth?.user ??
        pageProps?.authUser ??
        null
    );
    const currentUserId = currentUser?.id ?? null;

    // Normalize ID comparison to handle number vs string cases
    function idsEqual(a, b) {
        if (a === undefined || a === null || b === undefined || b === null) return false;
        return String(a) === String(b);
    }

    function isCurrentUserInComponentUsers(users) {
        if (!users || !Array.isArray(users)) {
            return false;
        }
        return users.findIndex((user) => user && currentUserId != null && idsEqual(currentUserId, user.id)) >= 0;
    }

    function isCurrentUserInComponentDepartments(departments) {
        if (!departments || !Array.isArray(departments)) {
            return false;
        }

        let foundUserInDepartment = false;

        departments.forEach((department) => {
            if (department && department.users && Array.isArray(department.users)) {
                department.users.forEach((user) => {
                    if (user && currentUserId != null && idsEqual(user.id, currentUserId)) {
                        foundUserInDepartment = true;
                    }
                });
            }
        });

        return foundUserInDepartment;
    }

    function canSeeComponent(component) {
        if (!component) {
            return false;
        }

        // Spiegel von ProjectComponentVisibilityService::canSeeComponent(): nur Admins sind von
        // "Sehen dürfen nur die Folgenden" ausgenommen ("write projects" bewusst nicht).
        if (
            hasAdminRole() ||
            component.permission_type === null ||
            component.permission_type === 'allSeeAndEdit' ||
            component.permission_type === 'allSeeSomeEdit'
        ) {
            return true;
        }

        if (component.permission_type === 'someSeeSomeEdit') {
            return isCurrentUserInComponentUsers(component.users) ||
                isCurrentUserInComponentDepartments(component.departments);
        }

        return false;
    }

    function canEditComponent(component) {
        if (!component) {
            return false;
        }

        // Spiegel von ProjectPolicy::writeComponent(): globales "write projects" übersteuert die
        // Bearbeiten-Einstellung sichtbarer Komponenten (nicht "Sehen dürfen nur die Folgenden");
        // sonst ist Schreibrecht im Projekt (headerObject.canWriteProject, aus ProjectPolicy::update)
        // Grundvoraussetzung, und die Komponenten-Einstellung kann nur weiter einschränken.
        if (hasAdminRole()) {
            return true;
        }

        if (can('write projects')) {
            return canSeeComponent(component);
        }

        // Bearbeiten-Recht am Reiter oder Nennung an der Komponente mit der Option "auch ohne Schreibrecht
        // im Projekt": der Server liefert die Liste (ProjectComponentEditGrantService), sie gilt unabhängig
        // vom Schreibrecht im Projekt und hebt die Bearbeiten-Einschränkung der Komponente auf.
        const directEditIds = pageProps?.headerObject?.directEditComponentIds;
        if (Array.isArray(directEditIds) && directEditIds.some((id) => idsEqual(id, component.id))) {
            return canSeeComponent(component);
        }

        if (!(pageProps?.headerObject?.canWriteProject ?? false)) {
            return false;
        }

        if (
            component.permission_type === null ||
            component.permission_type === 'allSeeAndEdit'
        ) {
            return true;
        }

        if (component.permission_type === 'allSeeSomeEdit') {
            return isCurrentUserInComponentUsers(component.users) ||
                isCurrentUserInComponentDepartments(component.departments);
        }

        if (component.permission_type === 'someSeeSomeEdit') {
            let foundUserIndex = -1;
            let foundUserCanWrite = false;

            if (component.users && Array.isArray(component.users)) {
                foundUserIndex = component.users.findIndex(
                    (user) => user && currentUserId != null && idsEqual(currentUserId, user.id)
                );

                if (foundUserIndex > -1 && component.users[foundUserIndex] && component.users[foundUserIndex].pivot) {
                    foundUserCanWrite = component.users[foundUserIndex].pivot.can_write;
                }
            }

            let foundUserInDepartmentAndCanWrite = false;
            if (component.departments && Array.isArray(component.departments)) {
                component.departments.forEach((department) => {
                    if (department && department.users && Array.isArray(department.users) && department.pivot) {
                        department.users.forEach((user) => {
                            if (!foundUserInDepartmentAndCanWrite && user && currentUserId != null && idsEqual(user.id, currentUserId)) {
                                foundUserInDepartmentAndCanWrite = department.pivot.can_write;
                            }
                        });
                    }
                });
            }

            return foundUserCanWrite || foundUserInDepartmentAndCanWrite;
        }

        return false;
    }

    function can(permissionName) {
        return Array.isArray(permissions) && permissions.includes(permissionName);
    }

    function role(roleName) {
        return Array.isArray(rolesArray) && rolesArray.includes(roleName);
    }

    function canAny(permissionNames) {
        for (const permission of permissionNames) {
            if (can(permission)) {
                return true;
            }
        }
        return false;
    }

    function roleAny(roleNames) {
        for (const roleName of roleNames) {
            if (role(roleName)) {
                return true;
            }
        }
        return false;
    }

    function hasAdminRole() {
        return role('artwork admin');
    }

    // Sichtregel für den EIGENEN Einsatzplan — Spiegel des Own-Zweigs von
    // UserPolicy::viewOperationPlan() im Backend: "can view own roster" ODER
    // Dienstplan-Sichtrechte (wer fremde Pläne sieht, sieht auch den eigenen).
    function canViewOwnRoster() {
        return hasAdminRole() || can('can view own roster') || canViewForeignRoster();
    }

    // Sichtregel für FREMDE Einsatzpläne (User/Freelancer/Dienstleister) — Spiegel
    // von UserPolicy::canViewForeignRoster() im Backend.
    function canViewForeignRoster() {
        return hasAdminRole() || canAny([
            'can plan shifts',
            'can manage workers',
            'can view shift plan',
        ]);
    }

    // Freelancer-/Dienstleister-PROFILSEITEN öffnen zusätzlich mit "can view private
    // user info" (Nutzer*innenverwaltungs-Verständnis: auch Externe sind "User") —
    // Spiegel von UserPolicy::canViewExternalWorkerProfile() im Backend.
    function canViewExternalWorkerProfile() {
        return canViewForeignRoster() || canAny(['can view private user info', 'can manage external workers']);
    }

    // Eigene individuelle Zeiten — Spiegel von OwnIndividualTimeAccess im Backend:
    // Verwaltungsrechte an jedem Tag, "can enter own individual times" ab heute.
    function canManageOwnIndividualTimesOnAnyDay() {
        return hasAdminRole() || canAny(['can manage availability', 'can plan shifts']);
    }

    function canEnterOwnIndividualTimes() {
        return canManageOwnIndividualTimesOnAnyDay() || can('can enter own individual times');
    }

    // dateString: Y-m-d; vergangene Tage nur mit Verwaltungsrecht
    function canEnterOwnIndividualTimesOn(dateString) {
        if (canManageOwnIndividualTimesOnAnyDay()) {
            return true;
        }
        if (!can('can enter own individual times') || !dateString) {
            return false;
        }
        const now = new Date();
        const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
        return String(dateString).slice(0, 10) >= today;
    }

    return {
        canSeeComponent,
        canEditComponent,
        can,
        role,
        canAny,
        roleAny,
        hasAdminRole,
        canViewOwnRoster,
        canViewForeignRoster,
        canViewExternalWorkerProfile,
        canManageOwnIndividualTimesOnAnyDay,
        canEnterOwnIndividualTimes,
        canEnterOwnIndividualTimesOn
    };
}
