<?php

declare(strict_types=1);

namespace App\Mail;

use App\Actions\Invite\ResolveInviteWorkspaces;
use App\Models\Invite;
use App\SocialHq\Access\Role;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Social HQ (roles audit 2026-12-01, R-1): the link carries the invite's
 * secret, which this email is the only place to find. The queued job is
 * encrypted so the secret isn't readable in the queue.
 */
class WorkspaceInvite extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Invite $invite,
        public string $token,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('mail.workspace_invite.subject', ['workspace' => $this->workspaceName()]),
        );
    }

    public function content(): Content
    {
        $workspaceName = $this->workspaceName();

        return new Content(
            view: 'mail.workspace-invite',
            with: [
                'title' => __('mail.workspace_invite.title', ['workspace' => $workspaceName]),
                'previewText' => __('mail.workspace_invite.preview', ['workspace' => $workspaceName]),
                'workspaceName' => $workspaceName,
                'inviterName' => (string) $this->invite->invitedBy?->name,
                // Social HQ: the role the invite joins with, by its name in the company.
                'roleName' => (string) Role::query()->whereKey($this->invite->shq_role_id)->value('name'),
                'isAdmin' => (bool) $this->invite->is_admin,
                'requiresApproval' => (bool) $this->invite->requires_approval,
                'url' => route('app.invites.show', ['invite' => $this->token]),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }

    private function workspaceName(): string
    {
        return ResolveInviteWorkspaces::execute($this->invite)->first()?->name ?? '';
    }
}
