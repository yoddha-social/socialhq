<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import { IconAlertTriangle, IconMinus, IconPlus } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';

import InputError from '@/components/InputError.vue';
import RoleChoiceList from '@/components/socialhq/roles/RoleChoiceList.vue';
import {
    type CatalogGroup,
    type CompanyRole,
    peopleCount,
    permissionDiff,
    permissionLabelKey,
} from '@/components/socialhq/roles/roles';
import { Avatar } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import {
    destroy as destroyRole,
    work as roleWork,
} from '@/routes/socialhq/roles';
import type { MemberWork } from '@/types/members';

// Social HQ (roles audit R-17, R-19, UX-9): deleting a role in use moves its
// people to another role. The dialog picks it from the role cards, shows what
// they gain and lose, counts each person once, and shows the work each holds
// and the API keys the move pauses.
const props = defineProps<{
    role: CompanyRole;
    roles: CompanyRole[];
    catalog: CatalogGroup[];
}>();

const open = defineModel<boolean>('open', { default: false });

interface RoleHolder {
    id: string;
    name: string;
    photo_url: string | null;
    workspace_id: string;
    workspace: string;
    work: MemberWork;
}

const people = computed(() => props.role.people ?? []);
const invites = computed(() => props.role.pending_invites ?? 0);
const inUse = computed(() => people.value.length > 0 || invites.value > 0);
const personCount = computed(() => peopleCount(people.value));
const workspaceCount = computed(
    () => new Set(people.value.map((person) => person.workspace_id)).size,
);
const others = computed(() =>
    props.roles.filter((role) => role.id !== props.role.id),
);
const moveTo = ref<string | null>(null);
const target = computed(
    () => others.value.find((role) => role.id === moveTo.value) ?? null,
);
const processing = ref(false);
const error = ref<string | null>(null);

const diff = computed(() =>
    permissionDiff(
        props.catalog,
        props.role.permissions,
        target.value?.permissions ?? props.role.permissions,
    ),
);
const losesPublishing = computed(
    () => target.value !== null && diff.value.losses.includes('posts.publish'),
);

// Who holds it, with their work and keys (owner only, like role changes).
const holdersHttp = useHttp<
    Record<string, never>,
    { people: RoleHolder[]; api_keys: number }
>({});
const holders = ref<RoleHolder[] | null>(null);
const apiKeys = ref(0);
const holdersFailed = ref(false);

const loadHolders = async (): Promise<void> => {
    holders.value = null;
    holdersFailed.value = false;

    try {
        const answer = await holdersHttp.get(roleWork.url(props.role.id));
        holders.value = answer.people;
        apiKeys.value = answer.api_keys;
    } catch {
        holdersFailed.value = true;
    }
};

const pausesKeys = computed(
    () =>
        target.value !== null &&
        diff.value.losses.includes('api_keys.manage') &&
        apiKeys.value > 0,
);

// "Owns 3 plan items · Has 2 briefs assigned": what each person holds where they have the role.
const workLine = (work: MemberWork | null): { key: string; count: number }[] =>
    work === null
        ? []
        : [
              { key: 'socialhq_members.work.items', count: work.owned_items },
              {
                  key: 'socialhq_members.work.briefs',
                  count: work.assigned_briefs,
              },
              {
                  key: 'socialhq_members.work.requested',
                  count: work.requested_posts,
              },
          ].filter((entry) => entry.count > 0);

const rows = computed(
    () =>
        holders.value ??
        people.value.map((person) => ({ ...person, work: null })),
);

const holdsWork = computed(() =>
    (holders.value ?? []).some(
        (holder) => holder.work.owned_items + holder.work.assigned_briefs > 0,
    ),
);

const isAvailable = (): boolean => true;

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    error.value = null;
    moveTo.value =
        others.value.find((role) => role.key === 'editor')?.id ??
        others.value[0]?.id ??
        null;

    if (people.value.length > 0) {
        void loadHolders();
    }
});

const closeDialog = (): void => {
    open.value = false;
};

const deleteRole = (): void => {
    processing.value = true;
    error.value = null;

    router.delete(destroyRole.url(props.role.id), {
        data: inUse.value ? { move_to: moveTo.value } : {},
        onError: (errors) => {
            error.value =
                errors.move_to ??
                errors.role ??
                Object.values(errors)[0] ??
                null;
        },
        onFinish: () => {
            processing.value = false;
        },
    });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="max-h-[90vh] overflow-y-auto sm:max-w-xl"
            data-testid="delete-role-dialog"
        >
            <DialogHeader>
                <DialogTitle>{{
                    $t('socialhq_roles.delete.title', { name: role.name })
                }}</DialogTitle>
                <DialogDescription data-testid="delete-role-description">
                    <template v-if="people.length">
                        {{
                            $tChoice(
                                'socialhq_members.delete_role.people',
                                personCount,
                                { count: String(personCount) },
                            )
                        }}
                        {{
                            $tChoice(
                                'socialhq_members.delete_role.workspaces',
                                workspaceCount,
                                { count: String(workspaceCount) },
                            )
                        }}
                        <template v-if="invites">{{
                            $tChoice(
                                'socialhq_members.delete_role.invites',
                                invites,
                                { count: String(invites) },
                            )
                        }}</template>
                        {{ $t('socialhq_members.delete_role.choose') }}
                    </template>
                    <template v-else-if="invites">{{
                        $tChoice('socialhq_roles.delete.invites', invites, {
                            count: String(invites),
                        })
                    }}</template>
                    <template v-else>{{
                        $t('socialhq_roles.delete.nobody')
                    }}</template>
                </DialogDescription>
            </DialogHeader>

            <div v-if="inUse" class="flex flex-col gap-4">
                <div
                    v-if="people.length"
                    class="flex flex-col gap-2"
                    data-testid="delete-role-people"
                >
                    <p
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        {{ $t('socialhq_members.delete_role.their_work') }}
                    </p>
                    <div
                        v-if="!holders && !holdersFailed"
                        class="flex flex-col gap-1.5"
                    >
                        <Skeleton
                            v-for="index in Math.min(people.length, 3)"
                            :key="index"
                            class="h-9"
                        />
                    </div>
                    <ul
                        v-else
                        class="flex max-h-56 flex-col gap-2 overflow-y-auto"
                    >
                        <li
                            v-for="person in rows"
                            :key="`${person.id}-${person.workspace_id}`"
                            class="flex items-start gap-2.5 text-[13px]"
                            :data-testid="`delete-role-person-${person.id}-${person.workspace_id}`"
                        >
                            <Avatar
                                :src="person.photo_url"
                                :name="person.name"
                                class="size-7 shrink-0"
                                fallback-class="bg-sidebar-accent text-[10.5px] text-sidebar-accent-foreground"
                            />
                            <span class="flex min-w-0 flex-1 flex-col">
                                <span
                                    class="flex min-w-0 justify-between gap-2"
                                >
                                    <span class="truncate">{{
                                        person.name
                                    }}</span>
                                    <span
                                        class="shrink-0 text-xs text-muted-foreground"
                                        >{{ person.workspace }}</span
                                    >
                                </span>
                                <span
                                    v-if="workLine(person.work).length"
                                    class="text-xs text-muted-foreground"
                                    >{{
                                        workLine(person.work)
                                            .map((entry) =>
                                                $tChoice(
                                                    entry.key,
                                                    entry.count,
                                                    {
                                                        count: String(
                                                            entry.count,
                                                        ),
                                                    },
                                                ),
                                            )
                                            .join(' · ')
                                    }}</span
                                >
                            </span>
                        </li>
                    </ul>
                    <p
                        v-if="holdsWork"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        {{ $t('socialhq_members.work.stays') }}
                    </p>
                </div>

                <div class="grid gap-2">
                    <p
                        id="delete-role-move-to-label"
                        class="text-sm font-medium"
                    >
                        {{ $t('socialhq_members.delete_role.move_to') }}
                    </p>
                    <RoleChoiceList
                        v-model="moveTo"
                        :roles="others"
                        :available="isAvailable"
                        labelled-by="delete-role-move-to-label"
                    />
                </div>

                <div
                    v-if="people.length && target"
                    class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                    data-testid="delete-role-diff"
                >
                    <div
                        v-for="column in [
                            {
                                key: 'gains',
                                items: diff.gains,
                                title: 'socialhq_roles.change.can_now',
                            },
                            {
                                key: 'losses',
                                items: diff.losses,
                                title: 'socialhq_roles.change.can_no_longer',
                            },
                        ]"
                        :key="column.key"
                        class="rounded-xl border border-border p-3"
                        :data-testid="`delete-role-${column.key}`"
                    >
                        <p
                            class="mb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            {{ $t(column.title) }}
                        </p>
                        <ul class="flex flex-col gap-1.5">
                            <li
                                v-for="key in column.items"
                                :key="key"
                                class="flex gap-2 text-[13px]"
                            >
                                <IconPlus
                                    v-if="column.key === 'gains'"
                                    class="mt-0.5 size-3.5 shrink-0 text-success-text"
                                />
                                <IconMinus
                                    v-else
                                    class="mt-0.5 size-3.5 shrink-0 text-destructive-text"
                                />
                                {{ $t(permissionLabelKey(key)) }}
                            </li>
                            <li
                                v-if="column.items.length === 0"
                                class="text-[13px] text-muted-foreground"
                            >
                                {{ $t('socialhq_roles.change.nothing') }}
                            </li>
                        </ul>
                    </div>
                </div>

                <p
                    v-if="people.length && losesPublishing"
                    class="flex gap-2 rounded-lg bg-amber-50 p-3 text-[13px] text-amber-800 dark:bg-amber-950 dark:text-amber-300"
                    data-testid="delete-role-approval-warning"
                >
                    <IconAlertTriangle class="mt-0.5 size-4 shrink-0" />
                    {{ $t('socialhq_roles.change.approval_warning') }}
                </p>
                <p
                    v-if="pausesKeys"
                    class="flex gap-2 rounded-lg bg-amber-50 p-3 text-[13px] text-amber-800 dark:bg-amber-950 dark:text-amber-300"
                    data-testid="delete-role-api-keys"
                >
                    <IconAlertTriangle class="mt-0.5 size-4 shrink-0" />
                    {{
                        $tChoice(
                            'socialhq_members.api_keys.role_paused',
                            apiKeys,
                            {
                                count: String(apiKeys),
                            },
                        )
                    }}
                </p>
            </div>
            <InputError :message="error ?? undefined" />

            <DialogFooter>
                <Button variant="ghost" type="button" @click="closeDialog">
                    {{ $t('settings.members.cancel') }}
                </Button>
                <Button
                    variant="destructive"
                    type="button"
                    :loading="processing"
                    :disabled="inUse && !moveTo"
                    data-testid="delete-role-submit"
                    @click="deleteRole"
                >
                    {{ $t('socialhq_roles.delete.submit') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
