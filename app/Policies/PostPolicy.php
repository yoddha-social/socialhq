<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Post\Status;
use App\Models\Post;
use App\Models\User;
use App\SocialHq\Access\WorkspaceAccess;
use Illuminate\Auth\Access\Response;

class PostPolicy
{
    /**
     * Authorize viewing a post. The post must live in the user's current
     * workspace; cross-workspace lookups deny as 404 so we don't leak
     * existence across tenants. Social HQ (roles audit BE-9): the user must
     * still be a member of it, as on every other page of the workspace.
     */
    public function view(User $user, Post $post): bool|Response
    {
        if ($this->isHidden($user, $post)) {
            return Response::denyAsNotFound();
        }

        return $this->isMember($user);
    }

    /**
     * Authorize updating a post: tenancy guard (404 across tenants) then the
     * `createPost` gate (any member). Whether the change needs approval is
     * decided by PostApproval when it is saved.
     */
    public function update(User $user, Post $post): bool|Response
    {
        if ($this->isHidden($user, $post)) {
            return Response::denyAsNotFound();
        }

        return $user->can('createPost', $user->currentWorkspace);
    }

    /**
     * Authorize deleting a post: tenancy guard (404 across tenants), the
     * `createPost` gate, and a member who needs approval may delete only the
     * posts they wrote, or another member's request they made while it is still pending approval.
     */
    public function delete(User $user, Post $post): bool|Response
    {
        if ($this->isHidden($user, $post)) {
            return Response::denyAsNotFound();
        }

        if (! $user->can('createPost', $user->currentWorkspace)) {
            return false;
        }

        return ! $user->requiresApprovalIn($user->currentWorkspace)
            || $post->user_id === $user->id
            || ($post->status === Status::PendingApproval && $post->approval_requested_by === $user->id);
    }

    /**
     * Authorize duplicating a post into the user's current workspace as a
     * fresh draft. The post must live in the user's current workspace
     * (404 otherwise — tenancy guard, see `view()`) AND the user must
     * have permission to create posts there (403 otherwise).
     */
    public function duplicate(User $user, Post $post): bool|Response
    {
        if ($this->isHidden($user, $post)) {
            return Response::denyAsNotFound();
        }

        return $user->can('createPost', $user->currentWorkspace);
    }

    /**
     * Authorize approving a pending post: tenancy guard (404 across tenants),
     * then the approver gate (the role's "Approve posts", which stands on its
     * own). Social HQ (roles audit R-8): nobody approves a request they made,
     * or a post they wrote, unless their role publishes directly anyway.
     */
    public function approve(User $user, Post $post): bool|Response
    {
        $decides = $this->reject($user, $post);

        if ($decides !== true) {
            return $decides;
        }

        $workspace = $user->currentWorkspace;

        if ($post->status === Status::PendingApproval
            && ($post->approvalRequester()?->id === $user->id || $post->user_id === $user->id)
            && ! $user->publishesDirectlyAsPersonIn($workspace)) {
            return Response::deny(__('socialhq_roles.denied.approve_own'));
        }

        return true;
    }

    /**
     * Authorize sending a pending post back: tenancy guard (404 across
     * tenants) then the approver gate. The rule against approving your own
     * request doesn't apply: sending it back only withdraws it.
     */
    public function reject(User $user, Post $post): bool|Response
    {
        if ($post->workspace_id !== $user->current_workspace_id) {
            return Response::denyAsNotFound();
        }

        return $user->can('approvePosts', $user->currentWorkspace);
    }

    /**
     * A post outside the user's current workspace, or another member's pending
     * request seen by someone who cannot approve it, is hidden as not found.
     */
    private function isHidden(User $user, Post $post): bool
    {
        if ($post->workspace_id !== $user->current_workspace_id) {
            return true;
        }

        if ($post->status !== Status::PendingApproval || $user->can('approvePosts', $user->currentWorkspace)) {
            return false;
        }

        return $post->approvalRequester()?->id !== $user->id;
    }

    /**
     * Social HQ: the selected workspace is one the user still belongs to.
     */
    private function isMember(User $user): bool
    {
        $workspace = $user->currentWorkspace;

        return $workspace !== null && WorkspaceAccess::of($user, $workspace)->isMember;
    }
}
