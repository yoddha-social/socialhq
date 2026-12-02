<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import RoleLine from '@/components/socialhq/roles/RoleLine.vue';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { login, register } from '@/routes';
import { home } from '@/routes/app';
import { accept, decline } from '@/routes/app/invites';
import { type SharedData, type WorkspaceRoleSummary } from '@/types';
import { type MemberAccess } from '@/types/members';

const props = defineProps<{
    expired: boolean;
    /**
     * Social HQ (roles audit R-1): what the link opens. `expired` is past its
     * 14 days, `gone` its workspace was deleted, `unknown` opens nothing.
     */
    state?: 'open' | 'expired' | 'gone' | 'unknown';
    inviter?: string | null;
    workspaceName?: string;
    invite: {
        /** The link's secret, already in the address; never the invite's id. */
        token: string;
        email: string;
        access: MemberAccess;
        /** Social HQ: the role the invite joins with (null before roles). */
        role?: WorkspaceRoleSummary | null;
        workspace: {
            id: string;
            name: string;
        };
    } | null;
    otherAccount?: boolean;
}>();

const page = usePage<SharedData>();

/** How long an invite link works (App\Models\Invite::LIFETIME_DAYS). */
const INVITE_DAYS = 14;

const isLoggedIn = computed(() => Boolean(page.props.auth?.user));
// The role is admin or member; whether a member's posts need approval is its own row.
const roleKey = computed(() =>
    props.invite?.access.is_admin
        ? 'settings.members.roles.admin'
        : 'settings.members.roles.member',
);
const publishingKey = computed(() =>
    props.invite?.access.requires_approval
        ? 'settings.members.access.needs_approval'
        : 'settings.members.access.publishes_directly',
);

// Keys, resolved with $t in the template (.ai/rules/js.md).
const closedTitleKey = computed((): string => {
    if (props.state === 'expired') {
        return 'socialhq_members.invites.link.expired_title';
    }

    if (props.state === 'unknown') {
        return 'socialhq_members.invites.link.unknown_title';
    }

    return 'auth.accept_invite.expired_title';
});

const closedDescription = computed(
    (): { key: string; replace: Record<string, string> } => {
        if (props.state === 'expired') {
            const replace = {
                workspace: props.workspaceName ?? '',
                days: String(INVITE_DAYS),
            };

            return props.inviter
                ? {
                      key: 'socialhq_members.invites.link.expired_description',
                      replace: { ...replace, name: props.inviter },
                  }
                : {
                      key: 'socialhq_members.invites.link.expired_description_anonymous',
                      replace,
                  };
        }

        if (props.state === 'unknown') {
            return {
                key: 'socialhq_members.invites.link.unknown_description',
                replace: {},
            };
        }

        return { key: 'auth.accept_invite.expired_description', replace: {} };
    },
);
</script>

<template>
    <Head :title="$t('auth.accept_invite.page_title')" />

    <AuthLayout
        :title="expired ? $t(closedTitleKey) : $t('auth.accept_invite.title')"
        :description="
            expired
                ? $t(closedDescription.key, closedDescription.replace)
                : $t('auth.accept_invite.description', {
                      workspace: invite?.workspace.name ?? '',
                  })
        "
    >
        <div class="flex flex-col gap-6">
            <template v-if="!expired && invite">
                <dl
                    class="flex flex-col gap-2 rounded-xl border border-border bg-card p-4 text-sm"
                >
                    <div class="flex justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">
                            {{ $t('auth.accept_invite.workspace') }}
                        </dt>
                        <dd class="min-w-0 truncate font-medium">
                            {{ invite.workspace.name }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">
                            {{ $t('auth.accept_invite.your_role') }}
                        </dt>
                        <dd
                            class="min-w-0 truncate font-medium"
                            data-testid="accept-invite-role"
                        >
                            {{ invite.role ? invite.role.name : $t(roleKey) }}
                        </dd>
                    </div>
                    <!-- Social HQ: what the role does (roles audit UX-19). -->
                    <p
                        v-if="invite.role?.permissions"
                        class="-mt-1 text-[13px] text-muted-foreground"
                    >
                        <RoleLine
                            :description="invite.role.description"
                            :permissions="invite.role.permissions"
                            data-testid="accept-invite-role-line"
                        />
                    </p>
                    <div
                        v-if="!invite.role && !invite.access.is_admin"
                        class="flex justify-between gap-3"
                    >
                        <dt class="shrink-0 text-muted-foreground">
                            {{ $t('settings.members.access.publishing') }}
                        </dt>
                        <dd class="min-w-0 truncate font-medium">
                            {{ $t(publishingKey) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">
                            {{ $t('auth.accept_invite.email') }}
                        </dt>
                        <dd class="min-w-0 truncate font-medium">
                            {{ invite.email }}
                        </dd>
                    </div>
                </dl>

                <div v-if="isLoggedIn" class="flex flex-col gap-2">
                    <!-- Social HQ: an account in another company can't move here (PATCHES.md). -->
                    <p
                        v-if="otherAccount"
                        class="text-center text-sm text-muted-foreground"
                        data-testid="accept-invite-other-account"
                    >
                        {{ $t('settings.members.flash.other_account') }}
                    </p>
                    <Button v-else as-child class="w-full">
                        <Link :href="accept.url(invite.token)" method="post">
                            {{ $t('auth.accept_invite.accept') }}
                        </Link>
                    </Button>
                    <Button as-child variant="outline" class="w-full bg-card">
                        <Link :href="decline.url(invite.token)" method="post">
                            {{ $t('auth.accept_invite.decline') }}
                        </Link>
                    </Button>
                </div>

                <div v-else class="flex flex-col gap-2">
                    <p class="text-center text-sm text-muted-foreground">
                        {{ $t('auth.accept_invite.login_prompt') }}
                    </p>
                    <Button as-child class="w-full">
                        <Link
                            :href="
                                login({
                                    query: {
                                        invite: invite.token,
                                        email: invite.email,
                                    },
                                })
                            "
                        >
                            {{ $t('auth.accept_invite.log_in') }}
                        </Link>
                    </Button>
                    <Button as-child variant="outline" class="w-full bg-card">
                        <Link
                            :href="
                                register({
                                    query: {
                                        invite: invite.token,
                                        email: invite.email,
                                    },
                                })
                            "
                        >
                            {{ $t('auth.accept_invite.create_account') }}
                        </Link>
                    </Button>
                </div>
            </template>

            <Button v-else as-child class="w-full">
                <Link :href="home()">
                    {{ $t('auth.accept_invite.expired_action') }}
                </Link>
            </Button>
        </div>
    </AuthLayout>
</template>
