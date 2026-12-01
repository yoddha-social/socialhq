<?php

declare(strict_types=1);

use App\Actions\ApiKey\CreateApiKey;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Idea\CreateIdeaTool;
use App\Mcp\Tools\Idea\GetIdeaTool;
use App\Mcp\Tools\Idea\ListIdeasTool;
use App\Models\Idea;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;

/**
 * Roles audit 2026-12-01, BE-11: every member reads the ideas board, the
 * idea tools and the ideas API; adding, changing and deleting ideas is
 * "Write posts". The page offers no editor to someone who can't save it.
 */
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->owner->account);
    $this->idea = Idea::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'title' => 'Momo week']);
    $this->viewer = memberWithRole($this->workspace, 'viewer');
});

test('a Viewer reads the ideas board and an idea, and gets no editor', function () {
    $this->actingAs($this->viewer)
        ->get(route('app.create.ideas.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('create/Ideas')->where('editor', null));

    $this->actingAs($this->viewer)
        ->get(route('app.create.ideas.show', $this->idea))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('editor.mode', 'edit')->where('editor.idea.title', 'Momo week'));

    // The "new idea" address shows the board instead of an editor they can't save.
    $this->actingAs($this->viewer)
        ->get(route('app.create.ideas.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('editor', null));
});

test('a Viewer adds, changes and deletes no idea', function () {
    $this->actingAs($this->viewer)->post(route('app.create.ideas.store'), ['title' => 'Mine'])->assertForbidden();
    $this->actingAs($this->viewer)->put(route('app.create.ideas.update', $this->idea), ['title' => 'Renamed'])->assertForbidden();
    $this->actingAs($this->viewer)->delete(route('app.create.ideas.destroy', $this->idea))->assertForbidden();

    expect(Idea::query()->sole()->title)->toBe('Momo week');
});

test('the assistant and the API read ideas for every member, and write them only with “Write posts”', function () {
    TryPostServer::actingAs($this->viewer)->tool(ListIdeasTool::class, [])->assertHasNoErrors()->assertSee('Momo week');
    TryPostServer::actingAs($this->viewer)->tool(GetIdeaTool::class, ['idea_id' => $this->idea->id])->assertHasNoErrors()->assertSee('Momo week');
    TryPostServer::actingAs($this->viewer)->tool(CreateIdeaTool::class, ['title' => 'Mine'])->assertHasErrors();

    $reader = memberWithRole($this->workspace, [Permission::ApiKeysManage, Permission::Comment]);
    $key = CreateApiKey::execute($reader, $this->workspace, ['name' => 'Reader'])['plain_token'];

    $this->withToken($key)->getJson(route('api.ideas.index'))->assertOk()->assertJsonFragment(['title' => 'Momo week']);
    $this->withToken($key)->getJson(route('api.ideas.show', $this->idea))->assertOk();
    $this->withToken($key)->postJson(route('api.ideas.store'), ['title' => 'Mine'])->assertForbidden();

    expect(Idea::query()->count())->toBe(1);
});

test('someone outside the workspace reads no idea', function () {
    $outsider = workspaceOutsider($this->workspace);

    $this->actingAs($outsider)->get(route('app.create.ideas.index'))->assertForbidden();
    $this->actingAs($outsider)->get(route('app.create.ideas.show', $this->idea))->assertForbidden();
});
