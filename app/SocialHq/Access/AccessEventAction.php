<?php

declare(strict_types=1);

namespace App\SocialHq\Access;

enum AccessEventAction: string
{
    case RoleCreated = 'role_created';
    case RoleUpdated = 'role_updated';
    case RoleDeleted = 'role_deleted';
    case MemberRoleChanged = 'member_role_changed';
    case InviteSent = 'invite_sent';
    case InviteRoleChanged = 'invite_role_changed';
    case AccessGranted = 'access_granted';
    case MemberRemoved = 'member_removed';
    // Roles audit 2026-12-01 (R-7, R-25, R-27).
    case InviteAccepted = 'invite_accepted';
    case InviteCancelled = 'invite_cancelled';
    case InviteResent = 'invite_resent';
    case InviteExpired = 'invite_expired';
    case MemberAdded = 'member_added';
    case UpgradeRoleGiven = 'upgrade_role_given';
    case UpgradeRolesReviewed = 'upgrade_roles_reviewed';
}
