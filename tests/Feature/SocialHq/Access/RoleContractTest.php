<?php

declare(strict_types=1);

use App\SocialHq\Access\BuiltInRole;
use Tests\Feature\SocialHq\Access\Support\PermissionScene;
use Tests\Feature\SocialHq\Access\Support\PermissionTable;

/**
 * Roles audit 2026-12-01, R-6 (contract): what each built-in role may do, as
 * the product promises it, over the headline actions. Each line names the
 * roles that may do it in the app and, where the action exists there, the
 * same request through an API key and through the assistant (an agent):
 *
 * - through an API key, only roles with "Manage API keys" get anywhere, and
 *   of the built-in roles only Admin has it;
 * - the assistant follows the role, but never approves or publishes
 *   directly (those actions are not listed for it).
 *
 * The requests are the permission table's rows. A role's switches changing
 * (BuiltInRole::defaultPermissions()) shows up here as a broken promise.
 */

/**
 * @return array<string, array{web?: string, api?: string, mcp?: string, may: string}>
 */
function roleContract(): array
{
    return [
        // Posts
        'write a post' => ['web' => 'app.posts.store', 'api' => 'api.posts.store', 'mcp' => 'mcp:create-post-tool', 'may' => 'admin manager editor'],
        'change a post' => ['web' => 'app.posts.update', 'api' => 'api.posts.update', 'mcp' => 'mcp:update-post-tool', 'may' => 'admin manager editor'],
        'delete someone else\'s post' => ['web' => 'app.posts.destroy@others', 'may' => 'admin manager'],
        'reorder a channel\'s queue' => ['web' => 'app.channels.queue.order', 'may' => 'admin manager'],
        'make a post repeat' => ['web' => 'app.posts.recurrence.update', 'may' => 'admin manager'],
        'approve a post' => ['web' => 'app.posts.approve', 'may' => 'admin manager approver'],
        'send a post back' => ['web' => 'app.posts.reject', 'may' => 'admin manager approver'],
        'comment on a post' => ['web' => 'app.posts.notes.store', 'api' => 'api.posts.notes.store', 'mcp' => 'mcp:create-post-note-tool', 'may' => 'admin manager editor designer approver viewer'],
        'add a label' => ['web' => 'app.labels.store', 'api' => 'api.labels.store', 'mcp' => 'mcp:create-label-tool', 'may' => 'admin manager editor'],
        'add an idea' => ['web' => 'app.create.ideas.store', 'api' => 'api.ideas.store', 'mcp' => 'mcp:create-idea-tool', 'may' => 'admin manager editor'],
        'upload media' => ['web' => 'app.media.store-chunked', 'may' => 'admin manager editor'],
        'see repurposes' => ['web' => 'app.repurposes.index', 'api' => 'api.repurposes.index', 'mcp' => 'mcp:list-repurposes-tool', 'may' => 'admin manager'],
        'ask AI for a caption' => ['web' => 'app.posts.ai.assist', 'may' => 'admin manager editor'],
        'generate ideas with AI' => ['web' => 'app.create.ideas.generate', 'may' => 'admin manager editor'],
        'make an AI graphic' => ['web' => 'socialhq.ai-graphics.store', 'may' => 'admin manager editor'],

        // The plan
        'add a plan item' => ['web' => 'socialhq.plan.items.store', 'may' => 'admin manager'],
        'change someone\'s plan item' => ['web' => 'socialhq.plan.items.update', 'may' => 'admin manager'],
        'draft the month with AI' => ['web' => 'socialhq.plan.generate', 'may' => 'admin manager'],
        'approve the plan' => ['web' => 'socialhq.plan.approve', 'may' => 'admin manager approver'],
        'write the copy of your own item' => ['web' => 'socialhq.plan.items.versions.store', 'mcp' => 'mcp:save-plan-item-copy-tool', 'may' => 'admin manager editor'],
        'write the copy of someone else\'s item' => ['web' => 'socialhq.plan.items.versions.store@theirs', 'mcp' => 'mcp:save-plan-item-copy-tool@theirs', 'may' => 'admin manager'],
        'send your copy for review' => ['web' => 'socialhq.plan.items.copy.submit', 'mcp' => 'mcp:submit-plan-item-copy-tool', 'may' => 'admin manager editor'],
        'write copy with AI' => ['web' => 'socialhq.plan.items.copy.ai', 'may' => 'admin manager editor'],
        'approve copy' => ['web' => 'socialhq.plan.items.copy.approve', 'may' => 'admin manager approver'],
        'work on a brief assigned to you' => ['web' => 'socialhq.plan.items.brief.update', 'may' => 'admin manager designer'],
        'work on someone else\'s brief' => ['web' => 'socialhq.plan.items.brief.update@theirs', 'may' => 'admin manager'],
        'upload a creative' => ['web' => 'socialhq.plan.items.brief.files.store', 'may' => 'admin manager designer'],
        'approve a creative' => ['web' => 'socialhq.plan.items.brief.approve', 'may' => 'admin manager approver'],
        'move your card on the production board' => ['web' => 'socialhq.plan.board.move', 'may' => 'admin manager designer'],
        'send a creative back from the production board' => ['web' => 'socialhq.plan.board.move@decide', 'may' => 'admin manager approver'],
        'comment on a plan item' => ['web' => 'socialhq.plan.items.comments.store', 'may' => 'admin manager editor designer approver viewer'],
        'confirm an event date' => ['web' => 'socialhq.plan.events.verify', 'may' => 'admin manager approver'],
        'flag an event date' => ['web' => 'socialhq.plan.events.flags.store', 'may' => 'admin manager editor'],

        // Brand knowledge
        'edit brand knowledge' => ['web' => 'socialhq.brand.entries.store', 'may' => 'admin manager'],
        'read the website with AI' => ['web' => 'socialhq.brand.website.store', 'may' => 'admin manager'],

        // The workspace
        'set a channel\'s posting times' => ['web' => 'app.channels.posting-schedule.update', 'api' => 'api.channels.posting-schedule.update', 'mcp' => 'mcp:update-posting-schedule-tool', 'may' => 'admin manager'],
        'connect a channel' => ['web' => 'app.social.linkedin.connect', 'may' => 'admin manager'],
        'disconnect a channel' => ['web' => 'app.channels.disconnect', 'may' => 'admin'],
        'invite a member' => ['web' => 'app.invites.store', 'may' => 'admin'],
        'change the workspace\'s settings' => ['web' => 'app.workspace.settings.update', 'may' => 'admin'],
        'manage API keys' => ['web' => 'app.api-keys.store', 'may' => 'admin'],
        'manage webhooks' => ['web' => 'app.webhooks.store', 'may' => 'admin'],
    ];
}

/**
 * @return array<string, array{0: string}>
 */
function roleContractLines(): array
{
    $lines = array_keys(roleContract());

    return array_combine($lines, array_map(fn (string $line): array => [$line], $lines));
}

test('the built-in roles do what they promise', function (string $line) {
    $promise = roleContract()[$line];
    $may = explode(' ', $promise['may']);
    $broken = [];

    foreach (['web', 'api', 'mcp'] as $surface) {
        if (! isset($promise[$surface])) {
            continue;
        }

        $action = $promise[$surface];
        $row = PermissionTable::row($action);

        foreach (BuiltInRole::cases() as $role) {
            // Through an API key only Admin, the one built-in role with "Manage API keys", gets anywhere.
            $allowed = in_array($role->value, $may, true) && ($surface !== 'api' || $role === BuiltInRole::Admin);
            $outcome = (new PermissionScene($this))->attemptAs($role, $action, $row);

            if ($allowed ? ! $outcome->allowed($row) : ! $outcome->refused($row)) {
                $broken[] = "{$role->defaultName()} ".($allowed ? 'may' : 'may not')." {$line} ({$surface}): ".$outcome->describe();
            }
        }
    }

    expect($broken)->toBe([]);
})->with(roleContractLines());
