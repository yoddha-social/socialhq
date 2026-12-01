import type { WorkspacePermission, WorkspaceRoleSummary } from '@/types';

export interface MemberAccess {
    is_admin: boolean;
    requires_approval: boolean;
}

export interface WorkspaceMember extends MemberAccess {
    id: string;
    name: string;
    email: string;
    photo_url: string | null;
    /** Social HQ: the member's role here (null for a membership from before roles). */
    role?: WorkspaceRoleSummary | null;
    /** Social HQ: what they may do here (the owner: everything). */
    permissions?: WorkspacePermission[];
    /** Social HQ: whether the viewer may change their role or remove them. */
    manageable?: boolean;
}

/**
 * A pending invite on Settings › Members. Social HQ (roles audit R-1): never
 * the link's secret; an invite joining with access above the viewer's comes
 * without its id and shows no action.
 */
export interface WorkspaceInvitation {
    id: string | null;
    email: string;
    /** Social HQ: the role the invite joins with. */
    role?: WorkspaceRoleSummary | null;
    invited_by?: string | null;
    /** When the link stops working (ISO); null for an invite from before expiry. */
    expires_at?: string | null;
    expired?: boolean;
    /** Whether the viewer may change, resend or cancel it. */
    manageable?: boolean;
}

/** Social HQ: a person of the company not in this workspace yet ("Add from your team"). */
export interface Teammate {
    id: string;
    name: string;
    email: string;
    photo_url: string | null;
}

/** Social HQ: the work one person holds in one workspace (App\SocialHq\Members\MemberWork). */
export interface MemberWork {
    owned_items: number;
    assigned_briefs: number;
    requested_posts: number;
    approvals: number;
    api_keys: number;
    other_workspaces: number;
    /** Removing them here deletes their account (their last workspace of the company). */
    deletes_account?: boolean;
    /** Whether the viewer may make a removal that deletes an account: the owner or an Admin. */
    may_delete_account?: boolean;
    items: { id: number; title: string; scheduled_on: string; url: string }[];
    briefs: { id: number; title: string; url: string }[];
    plan_url: string;
    board_url: string;
}

/** Social HQ: the owner's one-time list of the roles the upgrade gave (App\SocialHq\Members\UpgradeRoles). */
export interface UpgradeRolesReview {
    total: number;
    entries: {
        name: string;
        email: string | null;
        invite: boolean;
        role: string | null;
        workspace: string | null;
    }[];
}
