import { useHttp } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

import { work as roleWork } from '@/routes/socialhq/roles';

/**
 * Social HQ (roles audit R-19): how many live API keys the people with a role
 * hold, read when an edit is about to switch off "Manage API keys" on it.
 * Those keys pause until the switch comes back. 0 when it can't be read.
 */
export const useRoleApiKeys = (
    roleId: () => string,
    switchingOff: () => boolean,
) => {
    const http = useHttp<Record<string, never>, { api_keys: number }>({});
    const count = ref(0);

    watch(
        [roleId, switchingOff],
        async ([id, off]) => {
            if (!off) {
                return;
            }

            try {
                count.value = (await http.get(roleWork.url(id))).api_keys;
            } catch {
                count.value = 0;
            }
        },
        { immediate: true },
    );

    return count;
};
