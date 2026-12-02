<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    IconClock,
    IconLock,
    IconMailForward,
    IconPencil,
    IconTrash,
    IconUserMinus,
} from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import ConfirmDeleteModal from '@/components/ConfirmDeleteModal.vue';
import EditInviteDialog from '@/components/socialhq/members/EditInviteDialog.vue';
import MemberWorkSummary from '@/components/socialhq/members/MemberWorkSummary.vue';
import ChangeRoleDialog from '@/components/socialhq/roles/ChangeRoleDialog.vue';
import InfoPopover from '@/components/socialhq/roles/InfoPopover.vue';
import RolePicker from '@/components/socialhq/roles/RolePicker.vue';
import type {
    CatalogGroup,
    CompanyRole,
} from '@/components/socialhq/roles/roles';
import TransSlots from '@/components/TransSlots.vue';
import { Avatar } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useMemberWork } from '@/composables/members/useMemberWork';
import { useWorkspaceAbilities } from '@/composables/useWorkspaceAbilities';
import date from '@/date';
import { destroy as destroyInvite } from '@/routes/app/invites';
import { remove as removeMemberRoute } from '@/routes/app/members';
import { resend as resendInvite } from '@/routes/socialhq/invites';
import { index as rolesIndex } from '@/routes/socialhq/roles';
import type { WorkspaceInvitation, WorkspaceMember } from '@/types/members';

const props = defineProps<{
    members: WorkspaceMember[];
    invitations: WorkspaceInvitation[];
    roles: CompanyRole[];
    catalog: CatalogGroup[];
    ownerId: string | null;
    workspaceName: string;
}>();

/** How long an invite link works (App\Models\Invite::LIFETIME_DAYS). */
const INVITE_DAYS = 14;

const page = usePage();
const currentUserId = computed(() => page.props.auth.user.id);
const { canManageTeam } = useWorkspaceAbilities();

const removeMemberModal = ref<InstanceType<typeof ConfirmDeleteModal> | null>(
    null,
);
const cancelInvitationModal = ref<InstanceType<
    typeof ConfirmDeleteModal
> | null>(null);

const isOwner = (member: WorkspaceMember): boolean =>
    member.id === props.ownerId;
const isSelf = (member: WorkspaceMember): boolean =>
    member.id === currentUserId.value;

// Locked rows show the role as text with the reason on hover: the owner's,
// your own, and anyone with access you don't hold (the server's `manageable`).
const lockedReasonKey = (member: WorkspaceMember): string | null => {
    if (isOwner(member)) {
        return 'socialhq_roles.members.locked.owner';
    }

    if (isSelf(member)) {
        return 'socialhq_roles.members.locked.self';
    }

    return member.manageable ? null : 'socialhq_roles.members.locked.above';
};

const roleLabelKey = (member: WorkspaceMember): string | null =>
    isOwner(member)
        ? 'socialhq_roles.badges.owner'
        : member.role
          ? null
          : 'socialhq_roles.members.no_role';

// "Owner 1", "Admin 1", "Editor 2": chips in the roles' order (roles audit R-21, UX-14).
const breakdown = computed(() => {
    const counts = new Map<string, number>();

    for (const member of props.members) {
        if (!isOwner(member) && member.role) {
            counts.set(member.role.id, (counts.get(member.role.id) ?? 0) + 1);
        }
    }

    return props.roles
        .filter((role) => counts.has(role.id))
        .map((role) => ({ name: role.name, count: counts.get(role.id) ?? 0 }));
});
const hasOwnerRow = computed(() => props.members.some(isOwner));

const changing = ref<{ member: WorkspaceMember; to: CompanyRole } | null>(null);
const changeOpen = ref(false);

const openChangeRole = (member: WorkspaceMember, to: CompanyRole): void => {
    changing.value = { member, to };
    changeOpen.value = true;
};

// Social HQ (roles audit R-17, UX-8): the remove dialog names the person and
// the workspace, and shows the work they hold here; typing their email confirms.
const removing = ref<WorkspaceMember | null>(null);
const {
    work: removingWork,
    loading: removingWorkLoading,
    failed: removingWorkFailed,
    load: loadRemovingWork,
} = useMemberWork();

const firstName = (member: WorkspaceMember | null): string =>
    member?.name.split(' ')[0] || member?.name || '';

// Removing someone from their last workspace deletes their account: only the
// owner or an Admin does that (owner decision 2026-12-01).
const removeBlocked = computed(
    () =>
        removingWork.value?.deletes_account === true &&
        removingWork.value.may_delete_account === false,
);
const removeDescriptionKey = computed(() => {
    if (removeBlocked.value) {
        return 'socialhq_members.remove.last_workspace_admin_only';
    }

    return removingWork.value?.other_workspaces === 0
        ? 'socialhq_members.remove.last_workspace'
        : 'socialhq_members.remove.other_workspaces';
});
const removingKeys = computed(() => removingWork.value?.api_keys ?? 0);

const openRemoveMember = (member: WorkspaceMember): void => {
    removing.value = member;
    void loadRemovingWork(member.id);
    removeMemberModal.value?.open({
        url: removeMemberRoute.url(member.id),
        confirmText: member.email,
    });
};

// A pending invite's role changes until it is accepted, by whoever could
// have sent it: the server says which (`manageable`); the others show no action.
const editingInvitation = ref<WorkspaceInvitation | null>(null);
const editInviteOpen = ref(false);
const resendingId = ref<string | null>(null);

const mayHandle = (invitation: WorkspaceInvitation): boolean =>
    canManageTeam.value &&
    invitation.manageable === true &&
    invitation.id !== null;

const invitationKey = (invitation: WorkspaceInvitation): string =>
    invitation.id ?? `email-${invitation.email}`;

const openEditInvitation = (invitation: WorkspaceInvitation): void => {
    editingInvitation.value = invitation;
    editInviteOpen.value = true;
};

const openCancelInvitation = (invitation: WorkspaceInvitation): void => {
    if (invitation.id === null) {
        return;
    }

    cancelInvitationModal.value?.open({
        url: destroyInvite.url(invitation.id),
        confirmText: invitation.email,
    });
};

const resend = (invitation: WorkspaceInvitation): void => {
    if (invitation.id === null) {
        return;
    }

    resendingId.value = invitation.id;
    router.post(
        resendInvite.url(invitation.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                resendingId.value = null;
            },
        },
    );
};
</script>

<template>
    <div class="flex flex-col gap-4">
        <div
            class="flex flex-wrap items-center gap-x-2 gap-y-2 text-[13px] text-muted-foreground"
            data-testid="members-breakdown"
        >
            <span class="me-1 font-medium text-foreground">{{
                $tChoice('socialhq_roles.members.count', members.length, {
                    count: String(members.length),
                })
            }}</span>
            <span
                v-if="hasOwnerRow"
                class="inline-flex h-6 items-center rounded-full border border-border px-2.5 text-xs"
                >{{
                    $t('socialhq_roles.members.breakdown', {
                        role: $t('socialhq_roles.badges.owner'),
                        count: '1',
                    })
                }}</span
            >
            <span
                v-for="item in breakdown"
                :key="item.name"
                class="inline-flex h-6 max-w-full items-center truncate rounded-full border border-border px-2.5 text-xs"
                >{{
                    $t('socialhq_roles.members.breakdown', {
                        role: item.name,
                        count: String(item.count),
                    })
                }}</span
            >
            <Link
                :href="rolesIndex()"
                class="w-full font-medium text-primary-text hover:underline sm:ms-auto sm:w-auto"
                data-testid="members-roles-link"
            >
                {{ $t('socialhq_roles.members.what_roles_do') }} →
            </Link>
        </div>

        <ul class="flex flex-col gap-2">
            <!-- Social HQ (roles audit R-21, UX-7): below `sm` the row stacks, so name and email stay readable. -->
            <li
                v-for="member in members"
                :key="member.id"
                class="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 sm:flex-row sm:items-center sm:gap-4"
                :data-testid="`member-row-${member.id}`"
            >
                <div class="flex min-w-0 flex-1 items-center gap-3 sm:gap-4">
                    <Avatar
                        :src="member.photo_url"
                        :name="member.name"
                        class="size-10 shrink-0 rounded-lg sm:size-12"
                        fallback-class="bg-sidebar-accent text-sidebar-accent-foreground"
                    />
                    <div class="flex min-w-0 flex-1 flex-col gap-1">
                        <p
                            class="truncate text-sm leading-tight font-emphasis text-foreground"
                        >
                            {{ member.name }}
                            <span
                                v-if="isSelf(member)"
                                class="font-normal text-muted-foreground"
                                >{{ $t('socialhq_roles.members.you') }}</span
                            >
                        </p>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ member.email }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 sm:shrink-0">
                    <span
                        v-if="lockedReasonKey(member)"
                        class="inline-flex h-9 min-w-0 flex-1 items-center gap-1.5 px-3 text-[13px] font-medium text-muted-foreground sm:w-[184px] sm:flex-none"
                        :data-testid="`member-badge-${member.id}`"
                    >
                        <IconLock
                            class="size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="truncate">{{
                            roleLabelKey(member)
                                ? $t(roleLabelKey(member) ?? '')
                                : member.role?.name
                        }}</span>
                        <!-- The reason opens on click, tap and keyboard, not on hover only (roles audit UX-12). -->
                        <InfoPopover
                            :label="$t('socialhq_roles.members.why_locked')"
                            :text="$t(lockedReasonKey(member) ?? '')"
                            :test-id="`member-locked-why-${member.id}`"
                        />
                    </span>
                    <div v-else class="min-w-0 flex-1 sm:flex-none">
                        <RolePicker
                            :member-id="member.id"
                            :member-name="member.name"
                            :current="member.role?.id ?? null"
                            :label="
                                member.role
                                    ? member.role.name
                                    : $t('socialhq_roles.members.no_role')
                            "
                            :roles="roles"
                            @pick="openChangeRole(member, $event)"
                        />
                    </div>

                    <span
                        v-if="lockedReasonKey(member)"
                        class="hidden w-9 shrink-0 sm:block"
                    />
                    <Button
                        v-else
                        variant="ghost"
                        size="icon"
                        class="shrink-0 text-muted-foreground"
                        :title="$t('socialhq_roles.members.remove')"
                        :aria-label="$t('socialhq_roles.members.remove')"
                        :data-testid="`member-remove-${member.id}`"
                        @click="openRemoveMember(member)"
                    >
                        <IconUserMinus class="size-4" />
                    </Button>
                </div>
            </li>

            <li
                v-for="invitation in invitations"
                :key="`inv-${invitationKey(invitation)}`"
                class="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 sm:flex-row sm:items-center sm:gap-4"
                :data-testid="`invite-row-${invitationKey(invitation)}`"
            >
                <div class="flex min-w-0 flex-1 items-center gap-3 sm:gap-4">
                    <span
                        class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground sm:size-12"
                    >
                        <IconClock class="size-5" />
                    </span>
                    <div class="flex min-w-0 flex-1 flex-col gap-1">
                        <p
                            class="flex min-w-0 items-center gap-2 text-sm leading-tight font-emphasis text-foreground"
                        >
                            <span class="truncate">{{ invitation.email }}</span>
                            <span
                                v-if="invitation.expired"
                                class="inline-flex h-5 shrink-0 items-center rounded-full bg-amber-100 px-2 text-[11px] font-medium text-amber-800 dark:bg-amber-950 dark:text-amber-300"
                                :data-testid="`invite-expired-${invitationKey(invitation)}`"
                                >{{
                                    $t('socialhq_members.invites.expired')
                                }}</span
                            >
                        </p>
                        <p class="text-sm text-muted-foreground">
                            <TransSlots
                                v-if="invitation.role"
                                :message="
                                    $t('socialhq_roles.members.invite_pending')
                                "
                            >
                                <template #role>
                                    <strong
                                        class="font-medium text-foreground"
                                        :data-testid="`invite-badge-${invitationKey(invitation)}`"
                                        >{{ invitation.role.name }}</strong
                                    >
                                </template>
                            </TransSlots>
                            <template v-else>{{
                                $t('settings.members.pending.title')
                            }}</template>
                        </p>
                        <p
                            v-if="invitation.expires_at"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                invitation.expired
                                    ? $t(
                                          'socialhq_members.invites.expired_line',
                                          {
                                              date: date.formatDate(
                                                  invitation.expires_at,
                                              ),
                                              days: String(INVITE_DAYS),
                                          },
                                      )
                                    : $t('socialhq_members.invites.expires', {
                                          date: date.formatDate(
                                              invitation.expires_at,
                                          ),
                                      })
                            }}
                        </p>
                    </div>
                </div>

                <div
                    v-if="mayHandle(invitation)"
                    class="flex items-center justify-end gap-1 sm:shrink-0"
                >
                    <Button
                        variant="outline"
                        size="sm"
                        class="h-8"
                        :loading="resendingId === invitation.id"
                        :aria-label="
                            $t('socialhq_members.invites.resend_label', {
                                email: invitation.email,
                            })
                        "
                        :data-testid="`invite-resend-${invitation.id}`"
                        @click="resend(invitation)"
                    >
                        <IconMailForward class="size-4" />
                        {{ $t('socialhq_members.invites.resend') }}
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="shrink-0 text-muted-foreground"
                        :title="$t('settings.members.edit.action')"
                        :aria-label="$t('settings.members.edit.action')"
                        :data-testid="`invite-edit-${invitation.id}`"
                        @click="openEditInvitation(invitation)"
                    >
                        <IconPencil class="size-4" />
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="shrink-0 text-destructive-text"
                        :aria-label="
                            $t('settings.members.cancel_invite_modal.action')
                        "
                        :data-testid="`invite-cancel-${invitation.id}`"
                        @click="openCancelInvitation(invitation)"
                    >
                        <IconTrash class="size-4" />
                    </Button>
                </div>
                <p
                    v-else-if="canManageTeam"
                    class="flex items-center gap-1.5 text-xs text-muted-foreground sm:max-w-[220px]"
                    :data-testid="`invite-locked-${invitationKey(invitation)}`"
                >
                    <IconLock class="size-3.5 shrink-0" aria-hidden="true" />
                    {{ $t('socialhq_members.invites.above') }}
                </p>
            </li>
        </ul>

        <ChangeRoleDialog
            v-model:open="changeOpen"
            :member="
                changing
                    ? {
                          id: changing.member.id,
                          name: changing.member.name,
                          permissions: changing.member.permissions ?? [],
                      }
                    : null
            "
            :from-label="
                changing?.member.role?.name ??
                $t('socialhq_roles.members.no_role')
            "
            :to="changing?.to ?? null"
            :catalog="catalog"
            :workspace-name="workspaceName"
        />

        <EditInviteDialog
            v-model:open="editInviteOpen"
            :invitation="editingInvitation"
            :roles="roles"
        />

        <ConfirmDeleteModal
            ref="removeMemberModal"
            :title="
                $t('socialhq_members.remove.title', {
                    name: removing?.name ?? '',
                    workspace: workspaceName,
                })
            "
            :description="
                $t(removeDescriptionKey, {
                    workspace: workspaceName,
                })
            "
            :action="
                $t('socialhq_members.remove.submit', {
                    name: firstName(removing),
                })
            "
            :cancel="$t('settings.members.cancel')"
            :blocked="removeBlocked"
        >
            <div class="flex flex-col gap-3" data-testid="member-remove-work">
                <p
                    v-if="removingKeys > 0"
                    class="text-[13px] text-muted-foreground"
                    data-testid="member-remove-api-keys"
                >
                    {{
                        $tChoice(
                            'socialhq_members.api_keys.removed',
                            removingKeys,
                            {
                                count: String(removingKeys),
                                workspace: workspaceName,
                            },
                        )
                    }}
                </p>
                <MemberWorkSummary
                    :work="removingWork"
                    :loading="removingWorkLoading"
                    :failed="removingWorkFailed"
                    :workspace-name="workspaceName"
                />
            </div>
        </ConfirmDeleteModal>

        <ConfirmDeleteModal
            ref="cancelInvitationModal"
            :title="$t('settings.members.cancel_invite_modal.title')"
            :description="
                $t('settings.members.cancel_invite_modal.description')
            "
            :action="$t('settings.members.cancel_invite_modal.action')"
        />
    </div>
</template>
