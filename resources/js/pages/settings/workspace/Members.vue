<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { IconPlus, IconUsersPlus } from '@tabler/icons-vue';
import { ref } from 'vue';

import InviteMemberDialog from '@/components/members/InviteMemberDialog.vue';
import AccessRequestsBanner from '@/components/socialhq/AccessRequestsBanner.vue';
import AddTeamMemberDialog from '@/components/socialhq/members/AddTeamMemberDialog.vue';
import UpgradeRolesNotice from '@/components/socialhq/members/UpgradeRolesNotice.vue';
import MembersList from '@/components/socialhq/roles/MembersList.vue';
import type {
    CatalogGroup,
    CompanyRole,
} from '@/components/socialhq/roles/roles';
import RolesPageShell from '@/components/socialhq/roles/RolesPageShell.vue';
import { Button } from '@/components/ui/button';
import { useWorkspaceAbilities } from '@/composables/useWorkspaceAbilities';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import type {
    Teammate,
    UpgradeRolesReview,
    WorkspaceInvitation,
    WorkspaceMember,
} from '@/types/members';

defineProps<{
    workspace: { id: string; name: string };
    owner: { id: string | null; name: string | null; email: string | null };
    members: WorkspaceMember[];
    invites: WorkspaceInvitation[];
    // Social HQ: the company's roles (with the ones the viewer may give) and the permission catalog.
    roles: CompanyRole[];
    catalog: CatalogGroup[];
    // Social HQ (roles audit R-7, R-25): people of the company not here yet, and the owner's upgrade list.
    teammates: Teammate[];
    upgradeRoles: UpgradeRolesReview | null;
}>();

const { canManageTeam } = useWorkspaceAbilities();
const inviteOpen = ref(false);
const addOpen = ref(false);

const openInviteDialog = (): void => {
    inviteOpen.value = true;
};

const openAddDialog = (): void => {
    addOpen.value = true;
};
</script>

<template>
    <Head :title="$t('settings.members.title')" />

    <!-- Social HQ: members with their role (Settings › Members › Roles, PATCHES.md). -->
    <SettingsLayout>
        <RolesPageShell
            width="members"
            :title="$t('settings.members.title')"
            :description="
                $t('socialhq_roles.members.description', {
                    workspace: workspace.name,
                })
            "
        >
            <template v-if="canManageTeam" #actions>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="teammates.length"
                        variant="outline"
                        data-testid="add-team-member-button"
                        @click="openAddDialog"
                    >
                        <IconUsersPlus class="size-4" />
                        {{ $t('socialhq_members.add.open') }}
                    </Button>
                    <Button
                        data-testid="invite-member-button"
                        @click="openInviteDialog"
                    >
                        <IconPlus class="size-4" />
                        {{ $t('socialhq_members.invite.open') }}
                    </Button>
                </div>
            </template>

            <AccessRequestsBanner />

            <UpgradeRolesNotice v-if="upgradeRoles" :review="upgradeRoles" />

            <MembersList
                :members="members"
                :invitations="invites"
                :roles="roles"
                :catalog="catalog"
                :owner-id="owner.id"
                :workspace-name="workspace.name"
            />

            <InviteMemberDialog v-model:open="inviteOpen" :roles="roles" />
            <AddTeamMemberDialog
                v-model:open="addOpen"
                :teammates="teammates"
                :roles="roles"
                :workspace-name="workspace.name"
            />
        </RolesPageShell>
    </SettingsLayout>
</template>
