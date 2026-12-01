import { useHttp } from '@inertiajs/vue3';
import { ref } from 'vue';

import { work as memberWorkRoute } from '@/routes/socialhq/members';
import type { MemberWork } from '@/types/members';

/**
 * Social HQ (roles audit R-17): the work a member holds in the current
 * workspace, read when a dialog that changes their access opens. A failed
 * read leaves `failed` set; the dialog still lets the action go ahead.
 */
export const useMemberWork = () => {
    const http = useHttp<Record<string, never>, MemberWork>({});
    const work = ref<MemberWork | null>(null);
    const loading = ref(false);
    const failed = ref(false);
    let asked = 0;

    const load = async (memberId: string): Promise<void> => {
        const request = ++asked;

        work.value = null;
        failed.value = false;
        loading.value = true;

        try {
            const answer = await http.get(memberWorkRoute.url(memberId));

            if (request === asked) {
                work.value = answer;
            }
        } catch {
            if (request === asked) {
                failed.value = true;
            }
        } finally {
            if (request === asked) {
                loading.value = false;
            }
        }
    };

    return { work, loading, failed, load };
};
