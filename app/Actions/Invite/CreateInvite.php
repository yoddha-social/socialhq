<?php

declare(strict_types=1);

namespace App\Actions\Invite;

use App\Enums\PostHog\WorkspaceEvent;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Mail\WorkspaceInvite as WorkspaceInviteMail;
use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PostHogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class CreateInvite
{
    public static function execute(Workspace $workspace, array $data): Invite
    {
        $inviter = auth()->user();

        $invite = new Invite([
            'account_id' => $workspace->account_id,
            'invited_by' => $inviter->id,
            'email' => data_get($data, 'email'),
            // Social HQ: the role the person joins with (Roles::membershipColumns()).
            'shq_role_id' => data_get($data, 'shq_role_id'),
            'is_admin' => (bool) data_get($data, 'is_admin'),
            'requires_approval' => (bool) data_get($data, 'requires_approval'),
            'workspaces' => [$workspace->id],
        ]);
        // Social HQ: the link's secret goes in the email only (roles audit R-1).
        // Saved in its own transaction (a savepoint inside another), so a
        // second pending invite for the address and workspace fails alone.
        $token = $invite->issueToken();
        DB::transaction(fn (): bool => $invite->save());

        self::send($invite, $token, $inviter);

        rescue(function () use ($workspace, $invite, $inviter): void {
            CaptureAccountEvent::dispatchIf(
                PostHogService::isEnabled(),
                (string) $inviter->id,
                (string) $workspace->account_id,
                WorkspaceEvent::MemberInvited,
                [
                    'is_admin' => $invite->is_admin,
                    'requires_approval' => $invite->requires_approval,
                ],
            );
        });

        return $invite;
    }

    /**
     * Social HQ: "Resend" gives the invite a new secret and 14 more days, and
     * sends it again; the old link stops working.
     */
    public static function resend(Invite $invite, User $sender): void
    {
        $token = $invite->issueToken();
        $invite->save();

        self::send($invite, $token, $sender);
    }

    /**
     * The invitee has no account yet, so the email speaks the sender's language.
     */
    private static function send(Invite $invite, string $token, User $sender): void
    {
        Mail::to($invite->email)
            ->locale($sender->preferredLocale())
            ->send(new WorkspaceInviteMail($invite, $token));
    }
}
