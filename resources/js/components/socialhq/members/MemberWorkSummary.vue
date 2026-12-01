<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconBriefcase } from '@tabler/icons-vue';
import { computed } from 'vue';

import { Skeleton } from '@/components/ui/skeleton';
import type { MemberWork } from '@/types/members';

// Social HQ (roles audit R-17): the work a person holds in a workspace, shown
// before their role changes, they're removed or their role is deleted. The
// work stays assigned to them; the links lead to where it is reassigned.
const props = defineProps<{
    work: MemberWork | null;
    loading?: boolean;
    failed?: boolean;
    workspaceName: string;
    /** Leave out the title (a list of people already names the workspace). */
    compact?: boolean;
}>();

const lines = computed(() => {
    const work = props.work;

    if (!work) {
        return [];
    }

    return [
        {
            key: 'items',
            count: work.owned_items,
            text: 'socialhq_members.work.items',
        },
        {
            key: 'briefs',
            count: work.assigned_briefs,
            text: 'socialhq_members.work.briefs',
        },
        {
            key: 'requested',
            count: work.requested_posts,
            text: 'socialhq_members.work.requested',
        },
        {
            key: 'approvals',
            count: work.approvals,
            text: 'socialhq_members.work.approvals',
        },
    ].filter((line) => line.count > 0);
});

// Items and briefs held beyond the ones listed by name.
const unlisted = computed(() =>
    props.work
        ? props.work.owned_items +
          props.work.assigned_briefs -
          props.work.items.length -
          props.work.briefs.length
        : 0,
);

const holdsPlanWork = computed(
    () =>
        (props.work?.owned_items ?? 0) + (props.work?.assigned_briefs ?? 0) > 0,
);
</script>

<template>
    <div
        class="flex flex-col gap-2 rounded-xl border border-border p-3 text-[13px]"
        data-testid="member-work"
    >
        <p
            v-if="!compact"
            class="flex items-center gap-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase"
        >
            <IconBriefcase class="size-3.5" aria-hidden="true" />
            {{
                $t('socialhq_members.work.title', {
                    workspace: workspaceName,
                })
            }}
        </p>

        <div v-if="loading" class="flex flex-col gap-1.5" role="status">
            <span class="sr-only">{{
                $t('socialhq_members.work.loading')
            }}</span>
            <Skeleton class="h-4 w-2/3" />
            <Skeleton class="h-4 w-1/2" />
        </div>
        <p
            v-else-if="failed"
            class="text-muted-foreground"
            data-testid="member-work-failed"
        >
            {{ $t('socialhq_members.work.failed') }}
        </p>
        <template v-else-if="work">
            <p
                v-if="lines.length === 0"
                class="text-muted-foreground"
                data-testid="member-work-none"
            >
                {{ $t('socialhq_members.work.none') }}
            </p>
            <ul v-else class="flex flex-col gap-1">
                <li
                    v-for="line in lines"
                    :key="line.key"
                    :data-testid="`member-work-${line.key}`"
                >
                    {{
                        $tChoice(line.text, line.count, {
                            count: String(line.count),
                        })
                    }}
                </li>
            </ul>

            <ul
                v-if="work.items.length || work.briefs.length"
                class="flex flex-wrap gap-x-3 gap-y-1"
            >
                <li
                    v-for="item in [...work.items, ...work.briefs]"
                    :key="item.url + item.title"
                    class="max-w-full min-w-0"
                >
                    <Link
                        :href="item.url"
                        class="block truncate font-medium text-primary-text hover:underline"
                        >{{ item.title }}</Link
                    >
                </li>
                <li v-if="unlisted > 0" class="text-muted-foreground">
                    {{
                        $tChoice('socialhq_members.work.more', unlisted, {
                            count: String(unlisted),
                        })
                    }}
                </li>
            </ul>

            <template v-if="holdsPlanWork">
                <p class="text-muted-foreground">
                    {{ $t('socialhq_members.work.stays') }}
                </p>
                <p class="flex flex-wrap gap-x-3 gap-y-1">
                    <Link
                        :href="work.plan_url"
                        class="font-medium text-primary-text hover:underline"
                        data-testid="member-work-plan-link"
                        >{{ $t('socialhq_members.work.plan') }}</Link
                    >
                    <Link
                        v-if="work.assigned_briefs > 0"
                        :href="work.board_url"
                        class="font-medium text-primary-text hover:underline"
                        data-testid="member-work-board-link"
                        >{{ $t('socialhq_members.work.board') }}</Link
                    >
                </p>
            </template>
        </template>
    </div>
</template>
