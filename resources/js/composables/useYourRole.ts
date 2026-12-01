import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import type { WorkspacePermission } from '@/types';

/**
 * The signed-in person's role in the current workspace and who changes it
 * (roles audit UX-1): the workspace menu, Settings › Profile and the "you
 * don't have access" page read it. The owner holds no role; a membership
 * from before roles has none either (`role` null, not owner).
 */
export const useYourRole = () => {
    const page = usePage();

    const workspace = computed(() => page.props.auth?.currentWorkspace ?? null);
    const isOwner = computed(() => workspace.value?.is_owner === true);
    const role = computed(() => workspace.value?.role ?? null);
    const permissions = computed<WorkspacePermission[]>(
        () => workspace.value?.permissions ?? [],
    );
    /** The account owner's name, or null when it isn't known. */
    const ownerName = computed(
        () => page.props.auth?.account?.owner?.name ?? null,
    );

    return {
        workspace,
        isOwner,
        role,
        permissions,
        ownerName,
        /** Whether there is a role to show: the owner's, or a member's. */
        shown: computed(() => isOwner.value || role.value !== null),
    };
};
