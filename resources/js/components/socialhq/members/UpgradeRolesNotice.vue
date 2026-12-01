<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { IconUsers } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import { Button } from '@/components/ui/button';
import { destroy as dismissUpgradeRoles } from '@/routes/socialhq/members/upgrade-roles';
import { compare as compareRoles } from '@/routes/socialhq/roles';
import type { UpgradeRolesReview } from '@/types/members';

// Social HQ (roles audit R-25): the account owner's one-time list of the role
// each person got when roles arrived, until they close it.
const props = defineProps<{ review: UpgradeRolesReview }>();

const closing = ref(false);
const more = computed(() => props.review.total - props.review.entries.length);

const dismiss = (): void => {
    closing.value = true;
    router.delete(dismissUpgradeRoles.url(), {
        preserveScroll: true,
        onFinish: () => {
            closing.value = false;
        },
    });
};
</script>

<template>
    <section
        class="mb-6 flex flex-col gap-3 rounded-xl border border-border bg-muted/40 p-4"
        aria-labelledby="upgrade-roles-title"
        data-testid="upgrade-roles-notice"
    >
        <div class="flex items-start gap-2">
            <IconUsers class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <div class="flex flex-col gap-1">
                <h2
                    id="upgrade-roles-title"
                    class="text-sm font-emphasis text-foreground"
                >
                    {{ $t('socialhq_members.upgrade.title') }}
                </h2>
                <p class="text-[13px] text-muted-foreground">
                    {{ $t('socialhq_members.upgrade.description') }}
                </p>
            </div>
        </div>

        <ul
            class="flex max-h-64 flex-col gap-1 overflow-y-auto text-[13px]"
            data-testid="upgrade-roles-list"
        >
            <li
                v-for="(entry, index) in review.entries"
                :key="`${index}-${entry.email}`"
                class="flex flex-col gap-0.5 border-b border-border/60 pb-1 last:border-0 sm:flex-row sm:items-baseline sm:justify-between sm:gap-3"
            >
                <span class="min-w-0 truncate text-foreground">
                    {{ entry.name }}
                    <span
                        v-if="entry.invite"
                        class="ms-1 text-xs text-muted-foreground"
                        >({{ $t('socialhq_members.upgrade.invite') }})</span
                    >
                </span>
                <span class="shrink-0 text-muted-foreground">{{
                    $t('socialhq_members.upgrade.in', {
                        role: entry.role ?? '',
                        workspace: entry.workspace ?? '',
                    })
                }}</span>
            </li>
        </ul>
        <p v-if="more > 0" class="text-[13px] text-muted-foreground">
            {{
                $tChoice('socialhq_members.upgrade.more', more, {
                    count: String(more),
                })
            }}
        </p>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <Button variant="outline" size="sm" as-child>
                <Link :href="compareRoles()" data-testid="upgrade-roles-review">
                    {{ $t('socialhq_members.upgrade.review') }}
                </Link>
            </Button>
            <Button
                size="sm"
                :loading="closing"
                data-testid="upgrade-roles-dismiss"
                @click="dismiss"
            >
                {{ $t('socialhq_members.upgrade.dismiss') }}
            </Button>
        </div>
    </section>
</template>
