<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\SocialHq\Access\Permission as P;
use Illuminate\Http\UploadedFile;
use Tests\Feature\SocialHq\Access\Support\PermissionScene;

/*
|--------------------------------------------------------------------------
| The permission table (roles audit 2026-12-01, R-6)
|--------------------------------------------------------------------------
|
| Every action that needs a switch, on every surface: a web route (`app.*`,
| `socialhq.*`), an API route (`api.*`, which also needs "Manage API keys",
| added by PermissionTable::needs()) or an MCP tool (`mcp:<name>`, called as
| an agent). `@variant` is a second row of the same action. Each row:
|
| - needs:   the switches it takes (their own needs are added);
| - params:  route parameters (and the query of a GET), or a closure;
| - data:    the body or the tool's arguments, or a closure;
| - refused: the statuses that mean refused (default 403; 404 where the
|            workspace hides the thing from whoever may not see it);
| - allow:   other statuses that still mean "got past who may" (a 404 or
|            502 of a lookup of something the test doesn't have);
| - allow_errors: for a tool, errors that still mean it got past who may;
| - never:   refused even with every switch, and why (agents);
| - before:  set-up the row needs (AI set up, a media source on).
|
| PermissionMatrixTest runs each row at least twice: a role with just what it
| needs gets through, and a role with every other switch is refused, once per
| switch it needs. What needs no
| switch is in permission-allowlist.php; PermissionInventoryTest fails on a
| route or tool that is in neither.
|
*/

$post = fn (string $state = 'draft', bool $actors = false): Closure => fn (PermissionScene $s): array => ['post' => $s->post($state, $actors)];
$draft = fn (PermissionScene $s): array => [
    'status' => 'draft',
    'content' => 'Fresh momos, delivered.',
    'destinations' => [['social_account_id' => $s->channel->id, 'content_type' => 'linkedin_post', 'meta' => []]],
];
$apiDraft = fn (PermissionScene $s): array => ['content' => 'Fresh momos', 'social_account_id' => $s->channel->id, 'content_type' => 'linkedin_post', 'status' => 'draft'];
$item = fn (string $owner = 'mine'): Closure => fn (PermissionScene $s): array => ['item' => $s->item($owner)->id];
$briefOf = fn (string $assignee = 'mine', string $item = 'mine'): Closure => function (PermissionScene $s) use ($assignee, $item): array {
    $s->brief($assignee, $item);

    return ['item' => $s->item($item)->id];
};
$copy = fn (PermissionScene $s): array => ['caption' => 'Dashain is here. Fresh momos, delivered.', 'hashtags' => '#dashain'];
$schedule = fn (PermissionScene $s): array => [
    'timezone' => 'UTC',
    'posting_schedule' => collect(range(0, 6))->map(fn (int $day): array => ['day' => $day, 'enabled' => $day > 0 && $day < 6, 'times' => ['09:00']])->all(),
];
$month = fn (PermissionScene $s): array => ['month' => $s->month()];
$event = fn (bool $brandOnly = true): Closure => fn (PermissionScene $s): array => ['event' => $s->event($brandOnly)->id];
$eventData = fn (PermissionScene $s): array => [
    'name' => 'Momo Day',
    'category' => 'brand',
    'brand_only' => true,
    'starts_on' => now('UTC')->addMonthNoOverflow()->startOfMonth()->addDays(4)->toDateString(),
    'ends_on' => now('UTC')->addMonthNoOverflow()->startOfMonth()->addDays(4)->toDateString(),
];
$sources = fn (PermissionScene $s) => $s->mediaSources();
$connects = fn (PermissionScene $s) => $s->anyNetworkConnects();
$ai = fn (PermissionScene $s) => $s->companyAi();
$entry = fn (PermissionScene $s): array => ['kind' => 'product', 'title' => 'Momo Express', 'body' => 'Delivery in 30 minutes.', 'use_in_ai' => true];

return [

    /*
    |----------------------------------------------------------------------
    | Posts in the app (TryPost)
    |----------------------------------------------------------------------
    */

    'app.posts.index@compose' => ['needs' => [P::PostsCreate], 'params' => ['compose' => 1]],
    'app.calendar@compose' => ['needs' => [P::PostsCreate], 'params' => ['compose' => 1]],
    'app.posts.create' => ['needs' => [P::PostsCreate]],
    'app.posts.store' => ['needs' => [P::PostsCreate], 'data' => $draft],
    'app.posts.update' => ['needs' => [P::PostsCreate], 'params' => $post(), 'data' => ['status' => 'draft', 'content' => 'Edited momos']],
    'app.posts.destroy' => ['needs' => [P::PostsCreate], 'params' => $post('draft', actors: true)],
    // Someone else's post: only who publishes directly deletes it.
    'app.posts.destroy@others' => ['needs' => [P::PostsPublish], 'params' => $post()],
    'app.posts.duplicate' => ['needs' => [P::PostsCreate], 'params' => $post()],
    'app.posts.labels.update' => ['needs' => [P::PostsCreate], 'params' => $post(), 'data' => ['labels' => []]],
    'app.posts.schedule.update' => ['needs' => [P::PostsCreate], 'params' => $post('scheduled'), 'data' => ['action' => 'draft']],
    // Rescheduling into a queue slot reorders the queue: who publishes directly.
    'app.posts.schedule.update@queue-slot' => ['needs' => [P::PostsPublish], 'params' => $post('scheduled'), 'data' => ['action' => 'reschedule', 'scheduled_at' => now()->addDays(3)->startOfHour()->toIso8601String(), 'queue_slot' => true]],
    'app.posts.recurrence.update' => ['needs' => [P::PostsPublish], 'params' => $post('scheduled'), 'data' => ['interval' => 1, 'frequency' => 'weekly', 'times' => 3]],
    'app.posts.recurrence.destroy' => ['needs' => [P::PostsCreate], 'params' => $post('scheduled')],
    // A teammate's request: who can't approve doesn't see it (404).
    'app.posts.approve' => ['needs' => [P::PostsApprove], 'params' => fn (PermissionScene $s): array => ['post' => $s->pendingPost()], 'refused' => [403, 404]],
    'app.posts.reject' => ['needs' => [P::PostsApprove], 'params' => fn (PermissionScene $s): array => ['post' => $s->pendingPost()], 'data' => ['reason' => 'Not yet'], 'refused' => [403, 404]],
    'app.posts.notes.store' => ['needs' => [P::Comment], 'params' => $post(), 'data' => ['body' => 'Looks good']],
    'app.posts.notes.update' => ['needs' => [P::Comment], 'params' => fn (PermissionScene $s): array => ['post' => $s->post(), 'note' => $s->note()], 'data' => ['body' => 'Edited']],
    'app.posts.notes.destroy' => ['needs' => [P::Comment], 'params' => fn (PermissionScene $s): array => ['post' => $s->post(), 'note' => $s->note()]],
    'app.posts.composer.live' => ['needs' => [P::PostsCreate]],
    'app.posts.composer.account' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::Pinterest)], 'allow' => [404]],
    'app.posts.composer.taken-slots' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel, 'from' => now()->toIso8601String(), 'to' => now()->addWeek()->toIso8601String()]],
    'app.posts.link-preview-media' => ['needs' => [P::PostsCreate], 'data' => ['url' => 'https://momo.example.com/menu']],
    'app.posts.ai.assist' => ['before' => $ai, 'needs' => [P::PostsCreate, P::AiUse], 'data' => ['mode' => 'shorten', 'current_content' => 'Fresh momos are here for Dashain, delivered hot to your door.']],
    'app.posts.ai.alt-text' => ['before' => $ai, 'needs' => [P::PostsCreate, P::AiUse], 'data' => fn (PermissionScene $s): array => ['media_id' => $s->media()->id]],

    /*
    |----------------------------------------------------------------------
    | Labels, signatures, media, ideas, templates and feeds: the composer's
    | tools, which follow "Write posts"
    |----------------------------------------------------------------------
    */

    'app.labels.index' => ['needs' => [P::PostsCreate]],
    'app.labels.store' => ['needs' => [P::PostsCreate], 'data' => ['name' => 'Offers', 'color' => '#112233']],
    'app.labels.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['label' => $s->label()], 'data' => ['name' => 'Renamed', 'color' => '#112233']],
    'app.labels.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['label' => $s->label()]],
    'app.signatures.index' => ['needs' => [P::PostsCreate]],
    'app.signatures.store' => ['needs' => [P::PostsCreate], 'data' => ['name' => 'Sign-off', 'content' => '#momo']],
    'app.signatures.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['signature' => $s->signature()], 'data' => ['name' => 'Renamed', 'content' => '#momo']],
    'app.signatures.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['signature' => $s->signature()]],

    'app.media.store-chunked' => ['needs' => [P::PostsCreate]],
    'app.media.file' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['media' => $s->media()]],
    'app.media.store-from-url' => ['needs' => [P::PostsCreate]],
    'app.media.unsplash.search' => ['needs' => [P::PostsCreate], 'params' => ['query' => 'momo']],
    'app.media.unsplash.trending' => ['needs' => [P::PostsCreate]],
    'app.media.imports.store' => ['needs' => [P::PostsCreate]],
    'app.media.imports.show' => ['needs' => [P::PostsCreate], 'params' => ['import' => '0b1f0c38-7c55-4c8a-9a40-1c0f2f2b9c11'], 'allow' => [404]],
    'app.media.google-photos.sessions.show' => ['before' => $sources, 'needs' => [P::PostsCreate], 'params' => ['session' => 'abcdefghijklmnop1234'], 'allow' => [404]],
    'app.media.google-photos.sessions.destroy' => ['before' => $sources, 'needs' => [P::PostsCreate], 'params' => ['session' => 'abcdefghijklmnop1234'], 'allow' => [404]],
    'app.integrations.google.start' => ['before' => $sources, 'needs' => [P::PostsCreate], 'params' => ['source' => 'google_drive', 'nonce' => 'abcdefghijklmnop1234']],
    'app.integrations.google.callback' => ['before' => $sources, 'needs' => [P::PostsCreate]],
    'app.integrations.google.returns.claim' => ['before' => $sources, 'needs' => [P::PostsCreate], 'params' => ['nonce' => 'abcdefghijklmnop1234'], 'allow' => [404]],
    'app.integrations.canva.designs.create' => ['before' => $sources, 'needs' => [P::PostsCreate], 'params' => ['preset' => 'instagram_post', 'nonce' => 'abcdefghijklmnop1234']],
    'app.integrations.canva.designs.edit' => ['before' => $sources, 'needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['media' => $s->media()->id, 'nonce' => 'abcdefghijklmnop1234']],
    'app.integrations.canva.callback' => ['before' => $sources, 'needs' => [P::PostsCreate]],
    'app.integrations.canva.return' => ['before' => $sources, 'needs' => [P::PostsCreate]],
    'app.integrations.canva.returns.show' => ['before' => $sources, 'needs' => [P::PostsCreate], 'params' => ['nonce' => 'abcdefghijklmnop1234'], 'allow' => [404]],
    'app.pinterest.boards.index' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::Pinterest)], 'allow' => [502]],
    'app.pinterest.boards.store' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::Pinterest)], 'data' => ['name' => 'Momos'], 'allow' => [502]],
    // The composer's Discord lookups: "Write posts", like Pinterest boards and Instagram audio (roles audit R-6 fix).
    'app.discord.channels' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::Discord)], 'allow' => [502]],
    'app.discord.mentions' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::Discord), 'q' => 'mo'], 'allow' => [502]],
    'app.instagram.audio.index' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::InstagramFacebook)], 'allow' => [502]],
    'app.instagram.audio.show' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::InstagramFacebook), 'audioId' => 123], 'allow' => [404, 502]],

    'app.create.ideas.store' => ['needs' => [P::PostsCreate], 'data' => ['title' => 'Momo week']],
    'app.create.ideas.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['idea' => $s->idea()], 'data' => ['title' => 'Renamed']],
    'app.create.ideas.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['idea' => $s->idea()]],
    'app.create.ideas.bulk-destroy' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['idea_ids' => [$s->idea()->id]]],
    'app.create.ideas.duplicate' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['idea' => $s->idea()]],
    'app.create.ideas.move' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['idea' => $s->idea()], 'data' => fn (PermissionScene $s): array => ['idea_stage_id' => null, 'idea_ids' => [$s->idea()->id]]],
    'app.create.ideas.generate' => ['before' => $ai, 'needs' => [P::PostsCreate, P::AiUse], 'data' => ['business' => 'A momo shop in Kathmandu', 'audience' => 'Students']],
    'app.create.idea-stages.store' => ['needs' => [P::PostsCreate], 'data' => ['name' => 'Later']],
    'app.create.idea-stages.reorder' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['stage_ids' => [$s->ideaStage()->id]]],
    'app.create.idea-stages.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['ideaStage' => $s->ideaStage()], 'data' => ['name' => 'Soon']],
    'app.create.idea-stages.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['ideaStage' => $s->ideaStage()]],
    'app.create.templates.index' => ['needs' => [P::PostsCreate]],
    'app.create.templates.picker' => ['needs' => [P::PostsCreate]],
    'app.create.templates.store' => ['needs' => [P::PostsCreate], 'data' => ['title' => 'Offer', 'body' => '• Momos', 'visibility' => 'team']],
    'app.create.templates.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['postTemplate' => $s->template()], 'data' => ['title' => 'Renamed']],
    'app.create.templates.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['postTemplate' => $s->template()]],
    'app.create.templates.duplicate' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['postTemplate' => $s->template()], 'data' => ['visibility' => 'team']],
    'app.create.templates.library.duplicate' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['key' => $s->libraryTemplateKey()], 'data' => ['visibility' => 'team']],
    'app.create.feeds.index' => ['needs' => [P::PostsCreate]],
    'app.create.feeds.show' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['rssFeed' => $s->feed()]],
    'app.create.feeds.collections.show' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['rssFeedCollection' => $s->feedCollection()]],
    'app.create.feeds.store' => ['needs' => [P::PostsCreate], 'data' => ['url' => 'https://momo.example.com/feed.xml']],
    'app.create.feeds.refresh' => ['needs' => [P::PostsCreate]],
    'app.create.feeds.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['rssFeed' => $s->feed()], 'data' => ['custom_title' => 'Renamed']],
    'app.create.feeds.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['rssFeed' => $s->feed()]],
    'app.create.feed-collections.store' => ['needs' => [P::PostsCreate], 'data' => ['name' => 'Food']],
    'app.create.feed-collections.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['rssFeedCollection' => $s->feedCollection()], 'data' => ['name' => 'Renamed']],
    'app.create.feed-collections.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['rssFeedCollection' => $s->feedCollection()]],
    'app.create.feed-items.idea' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['rssFeedItem' => $s->feedItem()]],
    'app.create.feed-items.import-image' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['rssFeedItem' => $s->feedItem()]],

    /*
    |----------------------------------------------------------------------
    | Channels
    |----------------------------------------------------------------------
    */

    'app.channels.publish@compose' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel, 'compose' => 1]],
    'app.channels.calendar@compose' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel, 'compose' => 1]],
    'app.workspace.channels' => ['needs' => [P::ChannelsManage]],
    'app.channels.reorder' => ['needs' => [P::ChannelsManage], 'data' => fn (PermissionScene $s): array => ['social_account_ids' => [$s->channel->id]]],
    'app.channels.settings' => ['needs' => [P::ChannelsManage], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel]],
    'app.channels.posting-schedule.update' => ['needs' => [P::ChannelsManage], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => $schedule],
    'app.channels.posting-schedule.copy' => ['needs' => [P::ChannelsManage], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => fn (PermissionScene $s): array => ['from' => $s->channelOn(Platform::X)->id]],
    'app.channels.posting-schedule.generate' => ['needs' => [P::ChannelsManage], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => ['mode' => 'goal', 'goal' => 3]],
    'app.channels.queue.order' => ['needs' => [P::PostsPublish], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => fn (PermissionScene $s): array => ['post_ids' => [$s->post('scheduled')->id]]],
    'app.channels.queue.slot' => ['needs' => [P::PostsPublish], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post('scheduled')->id, 'slot_at' => now()->addDays(2)->startOfHour()->toIso8601String()]],
    'app.channels.disconnect' => ['needs' => [P::ChannelsDisconnect], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::X)]],
    'socialhq.channels.name.update' => ['needs' => [P::ChannelsManage], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => ['name' => 'Momo House LinkedIn']],
    'socialhq.channels.disconnect-impact.show' => ['needs' => [P::ChannelsDisconnect], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel]],
    'socialhq.channels.connect-invites.store' => ['needs' => [P::ChannelsManage], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::X)]],
    'socialhq.connect-invites.destroy' => ['needs' => [P::ChannelsManage], 'params' => fn (PermissionScene $s): array => ['invite' => $s->connectInvite()->id]],
    'app.social.linkedin.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.x.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.tiktok.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.youtube.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.facebook.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.instagram.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.instagram-facebook.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.threads.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.pinterest.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.bluesky.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.bluesky.store' => ['needs' => [P::ChannelsManage], 'data' => ['identifier' => 'momohouse.bsky.social', 'password' => 'abcd-efgh-ijkl-mnop']],
    'app.social.mastodon.connect' => ['needs' => [P::ChannelsManage]],
    'app.social.mastodon.authorize' => ['needs' => [P::ChannelsManage], 'data' => ['instance' => 'https://mastodon.social']],
    'app.social.telegram.connect' => ['before' => $connects, 'needs' => [P::ChannelsManage]],
    'app.social.discord.connect' => ['before' => $connects, 'needs' => [P::ChannelsManage]],
    'app.social.google-business.connect' => ['before' => $connects, 'needs' => [P::ChannelsManage]],

    /*
    |----------------------------------------------------------------------
    | Repurposes
    |----------------------------------------------------------------------
    */

    'app.repurposes.index' => ['needs' => [P::RepurposeManage]],
    'app.repurposes.show' => ['needs' => [P::RepurposeManage], 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'app.repurposes.store' => ['needs' => [P::RepurposeManage]],
    'app.repurposes.update' => ['needs' => [P::RepurposeManage], 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'app.repurposes.activate' => ['needs' => [P::RepurposeManage], 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'app.repurposes.pause' => ['needs' => [P::RepurposeManage], 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'app.repurposes.resume' => ['needs' => [P::RepurposeManage], 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'app.repurposes.disable' => ['needs' => [P::RepurposeManage], 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'app.repurposes.destroy' => ['needs' => [P::RepurposeManage], 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],

    /*
    |----------------------------------------------------------------------
    | Workspace settings, members, API keys and webhooks
    |----------------------------------------------------------------------
    */

    'app.workspace.settings' => ['needs' => [P::WorkspaceSettings]],
    'app.workspace.settings.update' => ['needs' => [P::WorkspaceSettings], 'data' => ['name' => 'Momo House Lalitpur']],
    'app.workspace.upload-logo' => ['needs' => [P::WorkspaceSettings], 'data' => fn (PermissionScene $s): array => ['photo' => UploadedFile::fake()->image('logo.png', 40, 40)]],
    'app.workspace.delete-logo' => ['needs' => [P::WorkspaceSettings]],
    'app.members' => ['needs' => [P::TeamManage]],
    'app.invites.store' => ['needs' => [P::TeamManage], 'data' => fn (PermissionScene $s): array => ['email' => 'new.cook@momo.test', 'role_id' => $s->bareRole()->id]],
    'app.invites.update' => ['needs' => [P::TeamManage], 'params' => fn (PermissionScene $s): array => ['invite' => $s->invite($s->bareRole())], 'data' => fn (PermissionScene $s): array => ['role_id' => $s->bareRole()->id]],
    'app.invites.destroy' => ['needs' => [P::TeamManage], 'params' => fn (PermissionScene $s): array => ['invite' => $s->invite($s->bareRole())]],
    'app.members.update' => ['needs' => [P::TeamManage], 'params' => fn (PermissionScene $s): array => ['user' => $s->bareMember()], 'data' => fn (PermissionScene $s): array => ['role_id' => $s->bareRole()->id]],
    'app.members.remove' => ['needs' => [P::TeamManage], 'params' => fn (PermissionScene $s): array => ['user' => $s->bareMember()]],
    'socialhq.members.store' => ['needs' => [P::TeamManage]],
    'socialhq.members.work' => ['needs' => [P::TeamManage], 'params' => fn (PermissionScene $s): array => ['user' => $s->teammate()->id]],
    'socialhq.invites.resend' => ['needs' => [P::TeamManage], 'params' => fn (PermissionScene $s): array => ['invite' => $s->invite($s->bareRole())]],
    'socialhq.roles.index' => ['needs' => [P::TeamManage]],
    'socialhq.roles.compare' => ['needs' => [P::TeamManage]],
    'socialhq.roles.show' => ['needs' => [P::TeamManage], 'params' => fn (PermissionScene $s): array => ['role' => $s->bareRole()->id]],
    'socialhq.roles.assignable' => ['needs' => [P::TeamManage]],
    // Approving a sign-up's request: who manages members in a workspace of the account.
    'socialhq.access-requests.index' => ['needs' => [P::TeamManage]],
    // The workspaces offered are the ones you manage members of, so a request without them is invalid (422).
    'socialhq.access-requests.approve' => ['needs' => [P::TeamManage], 'params' => fn (PermissionScene $s): array => ['accessRequest' => $s->accessRequest()->id], 'data' => fn (PermissionScene $s): array => ['workspaces' => [$s->workspace->id], 'role_id' => $s->bareRole()->id], 'refused' => [403, 422]],

    'app.api-keys.index' => ['needs' => [P::ApiKeysManage]],
    'app.api-keys.store' => ['needs' => [P::ApiKeysManage], 'data' => ['name' => 'Reporting']],
    'app.api-keys.regenerate' => ['needs' => [P::ApiKeysManage], 'params' => fn (PermissionScene $s): array => ['tokenId' => $s->actorApiKey()->id]],
    'app.api-keys.destroy' => ['needs' => [P::ApiKeysManage], 'params' => fn (PermissionScene $s): array => ['tokenId' => $s->actorApiKey()->id]],
    'app.webhooks.index' => ['needs' => [P::WebhooksManage]],
    'app.webhooks.store' => ['needs' => [P::WebhooksManage], 'data' => ['endpoint' => 'https://hooks.example.com/new', 'events' => ['post.published']]],
    'app.webhooks.show' => ['needs' => [P::WebhooksManage], 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()]],
    'app.webhooks.update' => ['needs' => [P::WebhooksManage], 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()], 'data' => ['status' => 'disabled']],
    'app.webhooks.destroy' => ['needs' => [P::WebhooksManage], 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()]],
    'app.webhooks.send-test' => ['needs' => [P::WebhooksManage], 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()]],
    'app.webhooks.rotate-secret' => ['needs' => [P::WebhooksManage], 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()]],
    'app.webhooks.replay' => ['needs' => [P::WebhooksManage], 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook(), 'webhookLog' => $s->webhookLog()]],

    /*
    |----------------------------------------------------------------------
    | AI graphics
    |----------------------------------------------------------------------
    */

    'socialhq.ai-graphics.store' => ['needs' => [P::PostsCreate, P::AiUse], 'before' => fn (PermissionScene $s) => $s->aiGraphicsOn(), 'data' => ['prompt' => 'Momos on a marigold background', 'format' => 'square']],
    'socialhq.ai-graphics.index' => ['needs' => [P::PostsCreate, P::AiUse], 'before' => fn (PermissionScene $s) => $s->aiGraphicsOn()],
    'socialhq.ai-graphics.attach' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['import' => $s->aiGraphic()->import_id], 'allow' => [404, 410]],

    /*
    |----------------------------------------------------------------------
    | Brand knowledge (Social HQ)
    |----------------------------------------------------------------------
    */

    'socialhq.brand.profile.update' => ['needs' => [P::BrandEdit], 'data' => ['about' => 'Momos since 1998.']],
    'socialhq.brand.entries.store' => ['needs' => [P::BrandEdit], 'data' => $entry],
    'socialhq.brand.entries.update' => ['needs' => [P::BrandEdit], 'params' => fn (PermissionScene $s): array => ['entry' => $s->knowledgeEntry()->id], 'data' => $entry],
    'socialhq.brand.entries.destroy' => ['needs' => [P::BrandEdit], 'params' => fn (PermissionScene $s): array => ['entry' => $s->knowledgeEntry()->id]],
    'socialhq.brand.documents.store' => ['needs' => [P::BrandEdit], 'data' => fn (PermissionScene $s): array => ['file' => UploadedFile::fake()->createWithContent('menu.txt', 'Momo and thukpa.')]],
    'socialhq.brand.documents.update' => ['needs' => [P::BrandEdit], 'params' => fn (PermissionScene $s): array => ['document' => $s->document()->id], 'data' => ['title' => 'Menu']],
    'socialhq.brand.documents.destroy' => ['needs' => [P::BrandEdit], 'params' => fn (PermissionScene $s): array => ['document' => $s->document()->id]],
    'socialhq.brand.documents.refresh' => ['needs' => [P::BrandEdit], 'params' => fn (PermissionScene $s): array => ['document' => $s->document(google: true)->id]],
    'socialhq.brand.links.store' => ['needs' => [P::BrandEdit], 'data' => ['url' => 'https://docs.google.com/document/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/edit']],
    'socialhq.brand.keywords.update' => ['needs' => [P::BrandEdit], 'data' => ['keywords' => [['text' => 'momo delivery', 'main' => true]]]],
    'socialhq.brand.keywords.check' => ['needs' => [P::BrandEdit], 'data' => ['keywords' => ['momo delivery']]],
    'socialhq.brand.look.update' => ['needs' => [P::BrandEdit], 'data' => ['colours' => [['name' => 'Navy', 'hex' => '#112233']]]],
    'socialhq.brand.look.logo.store' => ['needs' => [P::BrandEdit], 'data' => fn (PermissionScene $s): array => ['logo' => UploadedFile::fake()->image('logo.png', 64, 64)]],
    'socialhq.brand.look.logo.destroy' => ['needs' => [P::BrandEdit]],
    'socialhq.brand.website.store' => ['before' => $ai, 'needs' => [P::BrandEdit, P::AiUse], 'data' => ['url' => 'https://momo.example.com']],
    'socialhq.brand.website.accept' => ['needs' => [P::BrandEdit], 'params' => fn (PermissionScene $s): array => ['crawl' => $s->crawl()->id, 'suggestion' => 'entry-1']],
    'socialhq.brand.website.skip' => ['needs' => [P::BrandEdit], 'params' => fn (PermissionScene $s): array => ['crawl' => $s->crawl()->id, 'suggestion' => 'entry-1']],
    'socialhq.brand.website.preview' => ['needs' => [P::BrandEdit], 'params' => fn (PermissionScene $s): array => ['crawl' => $s->crawl()->id, 'suggestion' => 'document'], 'allow' => [404]],
    'socialhq.brand.calendars.store' => ['needs' => [P::BrandEdit], 'data' => fn (PermissionScene $s): array => ['file' => UploadedFile::fake()->createWithContent('calendar.csv', "date,caption\n2025-01-05,Momo day\n")]],
    'socialhq.brand.calendars.update' => ['needs' => [P::BrandEdit], 'params' => fn (PermissionScene $s): array => ['import' => $s->calendarImport()->id]],
    'socialhq.brand.calendars.destroy' => ['needs' => [P::BrandEdit], 'params' => fn (PermissionScene $s): array => ['import' => $s->calendarImport()->id]],
    'socialhq.plan.brand-settings.update' => ['needs' => [P::BrandEdit], 'data' => ['pillars' => ['Food'], 'cadence' => []]],
    'socialhq.plan.audience.update' => ['needs' => [P::BrandEdit], 'data' => ['locations' => [['country' => 'NP', 'city' => null, 'timezone' => 'Asia/Kathmandu', 'share' => 100]]]],
    'socialhq.plan.events.brand-countries.update' => ['needs' => [P::BrandEdit], 'data' => ['countries' => ['NP']]],

    /*
    |----------------------------------------------------------------------
    | The plan (Social HQ, PlanAccess)
    |----------------------------------------------------------------------
    */

    'socialhq.plan.items.store' => ['needs' => [P::PlanManage], 'params' => $month, 'data' => fn (PermissionScene $s): array => [
        'scheduled_on' => $s->plan()->month->addDays(9)->toDateString(),
        'social_account_id' => $s->channel->id,
        'content_type' => 'linkedin_post',
        'creative' => 'image',
        'title' => 'Momo Friday',
    ]],
    'socialhq.plan.items.update' => ['needs' => [P::PlanManage], 'params' => $item('theirs'), 'data' => fn (PermissionScene $s): array => [
        'scheduled_on' => $s->plan()->month->addDays(10)->toDateString(),
        'social_account_id' => $s->channel->id,
        'content_type' => 'linkedin_post',
        'creative' => 'image',
        'title' => 'Momo Saturday',
    ]],
    'socialhq.plan.items.move' => ['needs' => [P::PlanManage], 'params' => $item('theirs'), 'data' => fn (PermissionScene $s): array => ['scheduled_on' => $s->plan()->month->addDays(11)->toDateString()]],
    'socialhq.plan.items.accept' => ['needs' => [P::PlanManage], 'params' => $item('theirs')],
    'socialhq.plan.items.drop' => ['needs' => [P::PlanManage], 'params' => $item('theirs')],
    'socialhq.plan.items.restore' => ['needs' => [P::PlanManage], 'params' => $item('theirs')],
    'socialhq.plan.items.destroy' => ['needs' => [P::PlanManage], 'params' => $item('theirs')],
    'socialhq.plan.items.post.follow' => ['needs' => [P::PlanManage], 'params' => $item('theirs')],
    'socialhq.plan.items.brief.store' => ['needs' => [P::PlanManage], 'params' => $item('theirs')],
    'socialhq.plan.suggestions.accept' => ['needs' => [P::PlanManage], 'params' => $month],
    'socialhq.plan.goals.update' => ['needs' => [P::PlanManage], 'params' => $month, 'data' => ['goals' => 'Sell more momos']],
    'socialhq.plan.submit' => ['needs' => [P::PlanManage], 'params' => $month],
    // A role without "Use AI" is told so on the form (422), like any reason the plan can't be drafted.
    'socialhq.plan.generate' => ['before' => $ai, 'needs' => [P::PlanManage, P::AiUse], 'params' => $month, 'refused' => [403, 422]],
    'socialhq.plan.approve' => ['needs' => [P::PlanApprove], 'params' => $month],

    // Copy: the items you own, or every item with "Manage the plan".
    'socialhq.plan.items.versions.store' => ['needs' => [P::PlanCopy], 'params' => $item(), 'data' => $copy],
    'socialhq.plan.items.versions.store@theirs' => ['needs' => [P::PlanCopy, P::PlanManage], 'params' => $item('theirs'), 'data' => $copy],
    'socialhq.plan.items.keywords.update' => ['needs' => [P::PlanCopy], 'params' => $item(), 'data' => ['keywords' => null]],
    'socialhq.plan.items.keywords.update@theirs' => ['needs' => [P::PlanCopy, P::PlanManage], 'params' => $item('theirs'), 'data' => ['keywords' => null]],
    'socialhq.plan.items.copy.submit' => ['needs' => [P::PlanCopy], 'params' => fn (PermissionScene $s): array => ['item' => $s->copyDraft()->item_id]],
    'socialhq.plan.items.copy.submit@theirs' => ['needs' => [P::PlanCopy, P::PlanManage], 'params' => fn (PermissionScene $s): array => ['item' => $s->copyDraft('theirs')->item_id]],
    'socialhq.plan.items.copy.ai' => ['before' => $ai, 'needs' => [P::PlanCopy, P::AiUse], 'params' => $item()],
    'socialhq.plan.items.copy.ai@theirs' => ['before' => $ai, 'needs' => [P::PlanCopy, P::PlanManage, P::AiUse], 'params' => $item('theirs')],
    'socialhq.plan.items.post.store' => ['needs' => [P::PlanCopy, P::PostsCreate], 'params' => $item()],
    'socialhq.plan.items.copy.approve' => ['needs' => [P::PlanApprove], 'params' => fn (PermissionScene $s): array => ['item' => $s->copyInReview('theirs')->item_id], 'data' => fn (PermissionScene $s): array => ['version_id' => $s->copyInReview('theirs')->id]],
    'socialhq.plan.items.copy.request-changes' => ['needs' => [P::PlanApprove], 'params' => fn (PermissionScene $s): array => ['item' => $s->copyInReview('theirs')->item_id], 'data' => fn (PermissionScene $s): array => ['version_id' => $s->copyInReview('theirs')->id, 'note' => 'Add the price']],
    'socialhq.plan.items.post.text-only.store' => ['needs' => [P::PlanApprove], 'params' => $item('theirs')],
    'socialhq.plan.items.post.text-only.destroy' => ['needs' => [P::PlanApprove], 'params' => $item('theirs')],
    'socialhq.plan.items.comments.store' => ['needs' => [P::Comment], 'params' => $item('theirs'), 'data' => ['body' => 'Love it']],

    // Creatives: the briefs assigned to you, or every brief with "Manage the plan".
    'socialhq.plan.items.brief.update' => ['needs' => [P::PlanCreative], 'params' => $briefOf(), 'data' => ['direction' => 'Steam rising off the momos']],
    'socialhq.plan.items.brief.update@theirs' => ['needs' => [P::PlanCreative, P::PlanManage], 'params' => $briefOf('theirs', 'theirs'), 'data' => ['direction' => 'Steam rising off the momos']],
    'socialhq.plan.items.brief.files.store' => ['needs' => [P::PlanCreative], 'params' => $briefOf(), 'data' => fn (PermissionScene $s): array => ['file' => UploadedFile::fake()->image('final.png', 120, 150)]],
    'socialhq.plan.items.brief.files.store@theirs' => ['needs' => [P::PlanCreative, P::PlanManage], 'params' => $briefOf('theirs', 'theirs'), 'data' => fn (PermissionScene $s): array => ['file' => UploadedFile::fake()->image('final.png', 120, 150)]],
    'socialhq.plan.items.brief.files.destroy' => ['needs' => [P::PlanCreative], 'params' => fn (PermissionScene $s): array => ['item' => $s->item()->id, 'file' => $s->briefFile()->id]],
    'socialhq.plan.items.brief.submit' => ['needs' => [P::PlanCreative], 'params' => fn (PermissionScene $s): array => ['item' => $s->briefFile()->brief->item_id]],
    'socialhq.plan.items.brief.submit@theirs' => ['needs' => [P::PlanCreative, P::PlanManage], 'params' => fn (PermissionScene $s): array => ['item' => $s->briefFile('theirs')->brief->item_id]],
    'socialhq.plan.items.brief.ai' => ['before' => $ai, 'needs' => [P::PlanCreative, P::AiUse], 'params' => $briefOf()],
    'socialhq.plan.items.brief.approve' => ['needs' => [P::PlanApprove], 'params' => fn (PermissionScene $s): array => ['item' => $s->creativeInReview()->item_id], 'data' => ['round' => 1]],
    'socialhq.plan.items.brief.request-changes' => ['needs' => [P::PlanApprove], 'params' => fn (PermissionScene $s): array => ['item' => $s->creativeInReview()->item_id], 'data' => ['round' => 1, 'note' => 'Brighter']],
    'socialhq.plan.items.brief.reopen' => ['needs' => [P::PlanApprove], 'params' => $briefOf('theirs', 'theirs')],
    // Moving a card is creative work on its brief (yours, or any with "Manage the plan")...
    'socialhq.plan.board.move' => ['needs' => [P::PlanCreative], 'params' => fn (PermissionScene $s): array => ['brief' => $s->brief()->id], 'data' => fn (PermissionScene $s): array => ['stage' => 'in_progress', 'ordered_ids' => [$s->brief()->id]]],
    'socialhq.plan.board.move@theirs' => ['needs' => [P::PlanCreative, P::PlanManage], 'params' => fn (PermissionScene $s): array => ['brief' => $s->brief('theirs', 'theirs')->id], 'data' => fn (PermissionScene $s): array => ['stage' => 'in_progress', 'ordered_ids' => [$s->brief('theirs', 'theirs')->id]]],
    // ...except a decision (into or out of Changes requested and Approved, or out of review): approvers only.
    'socialhq.plan.board.move@decide' => ['needs' => [P::PlanApprove], 'params' => fn (PermissionScene $s): array => ['brief' => $s->creativeInReview()->id], 'data' => fn (PermissionScene $s): array => ['stage' => 'changes_requested', 'ordered_ids' => [$s->creativeInReview()->id], 'round' => 1]],

    // Events: approvers add and confirm dates; anyone working on copy flags one.
    'socialhq.plan.events.store' => ['needs' => [P::PlanApprove], 'data' => $eventData],
    'socialhq.plan.events.update' => ['needs' => [P::PlanApprove], 'params' => $event(), 'data' => $eventData],
    'socialhq.plan.events.destroy' => ['needs' => [P::PlanApprove], 'params' => $event()],
    'socialhq.plan.events.verify' => ['needs' => [P::PlanApprove], 'params' => $event(), 'data' => fn (PermissionScene $s): array => $s->event()->only(['name']) + ['starts_on' => $s->event()->starts_on->toDateString(), 'ends_on' => $s->event()->ends_on->toDateString()]],
    'socialhq.plan.events.unverify' => ['needs' => [P::PlanApprove], 'params' => $event()],
    'socialhq.plan.events.hide' => ['needs' => [P::PlanApprove], 'params' => $event(false)],
    'socialhq.plan.events.unhide' => ['needs' => [P::PlanApprove], 'params' => $event(false)],
    'socialhq.plan.events.import' => ['needs' => [P::PlanApprove]],
    'socialhq.plan.events.countries.store' => ['needs' => [P::PlanApprove], 'data' => ['countries' => ['AU'], 'years' => [now()->year]]],
    'socialhq.plan.events.verify-shown' => ['needs' => [P::PlanApprove], 'data' => ['view' => 'upcoming', 'filter' => 'all']],
    'socialhq.plan.events.verify-shown.undo' => ['needs' => [P::PlanApprove], 'data' => fn (PermissionScene $s): array => ['ids' => [$s->event()->id], 'at' => now()->toIso8601String()]],
    'socialhq.plan.events.flags.store' => ['needs' => [P::PlanCopy], 'params' => $event(false), 'data' => ['note' => 'Wrong year?']],
    'socialhq.plan.events.flags.destroy' => ['needs' => [P::PlanApprove], 'params' => fn (PermissionScene $s): array => ['flag' => $s->eventFlag()->id]],

    /*
    |----------------------------------------------------------------------
    | The REST API (each also needs "Manage API keys")
    |----------------------------------------------------------------------
    */

    'api.workspace.show' => [],
    'api.content-types' => [],
    'api.social-accounts.index' => [],
    'api.posts.index' => [],
    'api.posts.show' => ['params' => $post()],
    'api.posts.preview' => ['params' => $post()],
    'api.posts.metrics' => ['params' => $post('published')],
    'api.posts.store' => ['needs' => [P::PostsCreate], 'data' => $apiDraft],
    'api.posts.batch.store' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['posts' => [$apiDraft($s)]]],
    'api.posts.update' => ['needs' => [P::PostsCreate], 'params' => $post(), 'data' => ['content' => 'Edited momos']],
    'api.posts.destroy' => ['needs' => [P::PostsCreate], 'params' => $post('draft', actors: true)],
    'api.posts.store-media' => ['needs' => [P::PostsCreate], 'params' => $post(), 'data' => fn (PermissionScene $s): array => ['file' => UploadedFile::fake()->image('momo.jpg', 40, 40)]],
    'api.posts.attach-media-from-upload' => ['needs' => [P::PostsCreate], 'params' => $post()],
    'api.posts.attach-media-from-url' => ['needs' => [P::PostsCreate], 'params' => $post()],
    'api.posts.recurrence.update' => ['never' => 'an agent never publishes directly, so it never sets a post to repeat', 'params' => $post('scheduled'), 'data' => ['interval' => 1, 'frequency' => 'weekly', 'times' => 3]],
    'api.posts.recurrence.destroy' => ['needs' => [P::PostsCreate], 'params' => $post('scheduled')],
    'api.posts.approve' => ['never' => 'an agent never approves (ApprovalRules)', 'params' => fn (PermissionScene $s): array => ['post' => $s->pendingPost()], 'refused' => [403, 404]],
    'api.posts.reject' => ['never' => 'an agent never approves or rejects (ApprovalRules)', 'params' => fn (PermissionScene $s): array => ['post' => $s->pendingPost()], 'refused' => [403, 404]],
    'api.posts.notes.index' => ['params' => $post()],
    'api.posts.notes.store' => ['needs' => [P::Comment], 'params' => $post(), 'data' => ['body' => 'Looks good']],
    'api.posts.notes.update' => ['needs' => [P::Comment], 'params' => fn (PermissionScene $s): array => ['post' => $s->post(), 'note' => $s->note()], 'data' => ['body' => 'Edited']],
    'api.posts.notes.destroy' => ['needs' => [P::Comment], 'params' => fn (PermissionScene $s): array => ['post' => $s->post(), 'note' => $s->note()]],
    'api.uploads.create' => ['needs' => [P::PostsCreate]],
    'api.analytics.index' => [],
    'api.analytics.publications.show' => ['params' => ['publication' => '0b1f0c38-7c55-4c8a-9a40-1c0f2f2b9c11'], 'allow' => [404]],
    'api.channels.insights.show' => ['params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::Facebook)]],
    'api.channels.insights.publications' => ['params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::Facebook)]],
    'api.channels.posting-schedule.show' => ['params' => fn (PermissionScene $s): array => ['account' => $s->channel]],
    'api.channels.posting-schedule.update' => ['needs' => [P::ChannelsManage], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => $schedule],
    'api.channels.posting-schedule.generate' => ['needs' => [P::ChannelsManage], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => ['mode' => 'goal', 'goal' => 3]],
    'api.channels.posting-schedule.copy' => ['needs' => [P::ChannelsManage], 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => fn (PermissionScene $s): array => ['from' => $s->channelOn(Platform::X)->id]],
    'api.channels.queue.slots' => ['params' => fn (PermissionScene $s): array => ['account' => $s->channel]],
    'api.channels.queue.order' => ['never' => 'an agent never publishes directly, so it never reorders the queue', 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => fn (PermissionScene $s): array => ['post_ids' => [$s->post('scheduled')->id]]],
    'api.channels.queue.slot' => ['never' => 'an agent never publishes directly, so it never moves a post in the queue', 'params' => fn (PermissionScene $s): array => ['account' => $s->channel], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post('scheduled')->id, 'slot_at' => now()->addDays(2)->startOfHour()->toIso8601String()]],
    // Composer lookups: "Write posts", as in the app (roles audit R-6 fix).
    'api.social-accounts.boards' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::Pinterest)], 'allow' => [502]],
    'api.social-accounts.boards.store' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::Pinterest)], 'data' => ['name' => 'Momos'], 'allow' => [502]],
    'api.social-accounts.channels' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::Discord)], 'allow' => [502]],
    'api.social-accounts.instagram-audio' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::InstagramFacebook)], 'allow' => [502]],
    'api.social-accounts.instagram-audio.show' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::InstagramFacebook), 'audioId' => 123], 'allow' => [404, 502]],
    'api.social-accounts.tiktok-creator-info' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['account' => $s->channelOn(Platform::TikTok)], 'allow' => [502]],
    'api.labels.index' => [],
    'api.labels.store' => ['needs' => [P::PostsCreate], 'data' => ['name' => 'Offers', 'color' => '#112233']],
    'api.labels.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['label' => $s->label()], 'data' => ['name' => 'Renamed', 'color' => '#112233']],
    'api.labels.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['label' => $s->label()]],
    'api.signatures.index' => [],
    'api.signatures.store' => ['needs' => [P::PostsCreate], 'data' => ['name' => 'Sign-off', 'content' => '#momo']],
    'api.signatures.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['signature' => $s->signature()], 'data' => ['name' => 'Renamed', 'content' => '#momo']],
    'api.signatures.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['signature' => $s->signature()]],
    'api.ideas.index' => [],
    'api.ideas.show' => ['params' => fn (PermissionScene $s): array => ['idea' => $s->idea()]],
    'api.ideas.store' => ['needs' => [P::PostsCreate], 'data' => ['title' => 'Momo week']],
    'api.ideas.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['idea' => $s->idea()], 'data' => ['title' => 'Renamed']],
    'api.ideas.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['idea' => $s->idea()]],
    'api.ideas.bulk-destroy' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['idea_ids' => [$s->idea()->id]]],
    'api.ideas.duplicate' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['idea' => $s->idea()]],
    'api.ideas.move' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['idea' => $s->idea()], 'data' => fn (PermissionScene $s): array => ['idea_stage_id' => null, 'idea_ids' => [$s->idea()->id]]],
    'api.idea-stages.index' => [],
    'api.idea-stages.store' => ['needs' => [P::PostsCreate], 'data' => ['name' => 'Later']],
    'api.idea-stages.reorder' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['stage_ids' => [$s->ideaStage()->id]]],
    'api.idea-stages.update' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['ideaStage' => $s->ideaStage()], 'data' => ['name' => 'Soon']],
    'api.idea-stages.destroy' => ['needs' => [P::PostsCreate], 'params' => fn (PermissionScene $s): array => ['ideaStage' => $s->ideaStage()]],
    'api.repurposes.index' => ['needs' => [P::RepurposeManage]],
    'api.repurposes.show' => ['needs' => [P::RepurposeManage], 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'api.repurposes.items' => ['needs' => [P::RepurposeManage], 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'api.repurpose-source-formats.index' => ['needs' => [P::RepurposeManage]],
    'api.repurposes.store' => ['never' => 'repurposes are read only for agents: their posts publish without review', 'data' => fn (PermissionScene $s): array => ['source_social_account_id' => $s->channelOn(Platform::Instagram)->id, 'source_format' => 'reel', 'publish_mode' => 'publish', 'destinations' => [['social_account_id' => $s->channelOn(Platform::YouTube)->id, 'content_type' => 'youtube_short']]]],
    'api.repurposes.update' => ['never' => 'repurposes are read only for agents', 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'api.repurposes.activate' => ['never' => 'repurposes are read only for agents', 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'api.repurposes.pause' => ['never' => 'repurposes are read only for agents', 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'api.repurposes.resume' => ['never' => 'repurposes are read only for agents', 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'api.repurposes.disable' => ['never' => 'repurposes are read only for agents', 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'api.repurposes.destroy' => ['never' => 'repurposes are read only for agents', 'params' => fn (PermissionScene $s): array => ['repurpose' => $s->repurpose()]],
    'api.webhooks.index' => ['never' => 'agents never manage webhooks (AdminSettings)'],
    'api.webhooks.store' => ['never' => 'agents never manage webhooks (AdminSettings)', 'data' => ['endpoint' => 'https://hooks.example.com/new', 'events' => ['post.published']]],
    'api.webhooks.show' => ['never' => 'agents never manage webhooks (AdminSettings)', 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()]],
    'api.webhooks.update' => ['never' => 'agents never manage webhooks (AdminSettings)', 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()]],
    'api.webhooks.destroy' => ['never' => 'agents never manage webhooks (AdminSettings)', 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()]],
    'api.webhooks.logs' => ['never' => 'agents never manage webhooks (AdminSettings)', 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()]],
    'api.webhooks.replay' => ['never' => 'agents never manage webhooks (AdminSettings)', 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook(), 'webhookLog' => $s->webhookLog()]],
    'api.webhooks.rotate-secret' => ['never' => 'agents never manage webhooks (AdminSettings)', 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()]],
    'api.webhooks.send-test' => ['never' => 'agents never manage webhooks (AdminSettings)', 'params' => fn (PermissionScene $s): array => ['webhook' => $s->webhook()]],
    'api.api-keys.index' => ['never' => 'agents never manage API keys (AdminSettings)'],
    'api.api-keys.store' => ['never' => 'agents never manage API keys (AdminSettings)', 'data' => ['name' => 'Another']],
    'api.api-keys.destroy' => ['never' => 'agents never manage API keys (AdminSettings)', 'params' => fn (PermissionScene $s): array => ['apiToken' => $s->ownerApiKey()->id]],

    /*
    |----------------------------------------------------------------------
    | The assistant (MCP), always as an agent
    |----------------------------------------------------------------------
    */

    'mcp:create-post-tool' => ['needs' => [P::PostsCreate], 'data' => $apiDraft],
    'mcp:create-posts-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['status' => 'draft', 'content' => 'Fresh momos', 'destinations' => [['social_account_id' => $s->channel->id, 'content_type' => 'linkedin_post']]]],
    'mcp:update-post-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post()->id, 'content' => 'Edited momos']],
    'mcp:publish-post-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post()->id]],
    'mcp:delete-post-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post('draft', actors: true)->id]],
    'mcp:attach-media-from-url-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post()->id, 'urls' => [['url' => 'https://momo.example.com/momo.jpg']]]],
    'mcp:request-media-upload-tool' => ['needs' => [P::PostsCreate], 'data' => ['filename' => 'momo.jpg', 'mime_type' => 'image/jpeg', 'size' => 1000]],
    'mcp:attach-media-from-upload-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post()->id, 'upload_token' => 'missing']],
    'mcp:clear-post-recurrence-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post('scheduled')->id]],
    'mcp:set-post-recurrence-tool' => ['never' => 'an agent never publishes directly, so it never sets a post to repeat', 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post('scheduled')->id, 'interval' => 1, 'frequency' => 'weekly', 'times' => 3]],
    'mcp:approve-post-tool' => ['never' => 'an agent never approves (ApprovalRules)', 'data' => fn (PermissionScene $s): array => ['post_id' => $s->pendingPost()->id]],
    'mcp:reject-post-tool' => ['never' => 'an agent never approves or rejects (ApprovalRules)', 'data' => fn (PermissionScene $s): array => ['post_id' => $s->pendingPost()->id]],
    'mcp:create-post-note-tool' => ['needs' => [P::Comment], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post()->id, 'body' => 'Looks good']],
    'mcp:update-post-note-tool' => ['needs' => [P::Comment], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post()->id, 'note_id' => $s->note()->id, 'body' => 'Edited']],
    'mcp:delete-post-note-tool' => ['needs' => [P::Comment], 'data' => fn (PermissionScene $s): array => ['post_id' => $s->post()->id, 'note_id' => $s->note()->id]],
    'mcp:list-content-types-tool' => ['needs' => [P::PostsCreate]],
    'mcp:list-social-accounts-tool' => ['needs' => [P::PostsCreate]],
    'mcp:list-labels-tool' => ['needs' => [P::PostsCreate]],
    'mcp:create-label-tool' => ['needs' => [P::PostsCreate], 'data' => ['name' => 'Offers', 'color' => '#112233']],
    'mcp:update-label-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['label_id' => $s->label()->id, 'name' => 'Renamed', 'color' => '#112233']],
    'mcp:delete-label-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['label_id' => $s->label()->id]],
    'mcp:list-signatures-tool' => ['needs' => [P::PostsCreate]],
    'mcp:create-signature-tool' => ['needs' => [P::PostsCreate], 'data' => ['name' => 'Sign-off', 'content' => '#momo']],
    'mcp:update-signature-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['signature_id' => $s->signature()->id, 'name' => 'Renamed', 'content' => '#momo']],
    'mcp:delete-signature-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['signature_id' => $s->signature()->id]],
    'mcp:create-idea-tool' => ['needs' => [P::PostsCreate], 'data' => ['title' => 'Momo week']],
    'mcp:update-idea-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['idea_id' => $s->idea()->id, 'title' => 'Renamed']],
    'mcp:delete-ideas-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['idea_ids' => [$s->idea()->id]]],
    'mcp:duplicate-idea-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['idea_id' => $s->idea()->id]],
    'mcp:move-ideas-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['idea_id' => $s->idea()->id, 'idea_ids' => [$s->idea()->id]]],
    'mcp:create-idea-stage-tool' => ['needs' => [P::PostsCreate], 'data' => ['name' => 'Later']],
    'mcp:update-idea-stage-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['idea_stage_id' => $s->ideaStage()->id, 'name' => 'Soon']],
    'mcp:delete-idea-stage-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['idea_stage_id' => $s->ideaStage()->id]],
    'mcp:reorder-idea-stages-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['stage_ids' => [$s->ideaStage()->id]]],
    'mcp:get-posting-schedule-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channel->id]],
    'mcp:list-free-slots-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channel->id]],
    'mcp:update-posting-schedule-tool' => ['needs' => [P::ChannelsManage], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channel->id, ...$schedule($s)]],
    'mcp:generate-posting-schedule-tool' => ['needs' => [P::ChannelsManage], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channel->id, 'mode' => 'goal', 'goal' => 3]],
    'mcp:copy-posting-schedule-tool' => ['needs' => [P::ChannelsManage], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channel->id, 'from' => $s->channelOn(Platform::X)->id]],
    'mcp:reorder-queue-tool' => ['never' => 'an agent never publishes directly, so it never reorders the queue', 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channel->id, 'post_ids' => [$s->post('scheduled')->id]]],
    'mcp:move-post-to-slot-tool' => ['never' => 'an agent never publishes directly, so it never moves a post in the queue', 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channel->id, 'post_id' => $s->post('scheduled')->id, 'slot_at' => now()->addDays(2)->startOfHour()->toIso8601String()]],
    // A composer lookup: "Write posts", as on the web and the API (roles audit R-6 fix).
    'mcp:list-discord-channels-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channelOn(Platform::Discord)->id], 'allow_errors' => ['Discord']],
    'mcp:list-pinterest-boards-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channelOn(Platform::Pinterest)->id], 'allow_errors' => ['Pinterest']],
    'mcp:create-pinterest-board-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channelOn(Platform::Pinterest)->id, 'name' => 'Momos'], 'allow_errors' => ['Pinterest']],
    'mcp:search-instagram-audio-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channelOn(Platform::InstagramFacebook)->id], 'allow_errors' => ['Instagram']],
    'mcp:get-instagram-audio-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channelOn(Platform::InstagramFacebook)->id, 'audio_id' => '123'], 'allow_errors' => ['Instagram']],
    'mcp:get-tiktok-creator-info-tool' => ['needs' => [P::PostsCreate], 'data' => fn (PermissionScene $s): array => ['account_id' => $s->channelOn(Platform::TikTok)->id], 'allow_errors' => ['TikTok']],
    'mcp:list-repurposes-tool' => ['needs' => [P::RepurposeManage]],
    'mcp:get-repurpose-tool' => ['needs' => [P::RepurposeManage], 'data' => fn (PermissionScene $s): array => ['repurpose_id' => $s->repurpose()->id]],
    'mcp:list-repurpose-items-tool' => ['needs' => [P::RepurposeManage], 'data' => fn (PermissionScene $s): array => ['repurpose_id' => $s->repurpose()->id]],
    'mcp:list-repurpose-source-formats-tool' => ['needs' => [P::RepurposeManage]],
    'mcp:create-repurpose-tool' => ['never' => 'repurposes are read only for agents: their posts publish without review', 'data' => fn (PermissionScene $s): array => ['source_social_account_id' => $s->channelOn(Platform::Instagram)->id, 'destinations' => [['social_account_id' => $s->channel->id, 'content_type' => 'linkedin_post']]]],
    'mcp:update-repurpose-tool' => ['never' => 'repurposes are read only for agents', 'data' => fn (PermissionScene $s): array => ['repurpose_id' => $s->repurpose()->id]],
    'mcp:activate-repurpose-tool' => ['never' => 'repurposes are read only for agents', 'data' => fn (PermissionScene $s): array => ['repurpose_id' => $s->repurpose()->id]],
    'mcp:pause-repurpose-tool' => ['never' => 'repurposes are read only for agents', 'data' => fn (PermissionScene $s): array => ['repurpose_id' => $s->repurpose()->id]],
    'mcp:resume-repurpose-tool' => ['never' => 'repurposes are read only for agents', 'data' => fn (PermissionScene $s): array => ['repurpose_id' => $s->repurpose()->id]],
    'mcp:disable-repurpose-tool' => ['never' => 'repurposes are read only for agents', 'data' => fn (PermissionScene $s): array => ['repurpose_id' => $s->repurpose()->id]],
    'mcp:delete-repurpose-tool' => ['never' => 'repurposes are read only for agents', 'data' => fn (PermissionScene $s): array => ['repurpose_id' => $s->repurpose()->id]],
    'mcp:save-plan-item-copy-tool' => ['needs' => [P::PlanCopy], 'data' => fn (PermissionScene $s): array => ['item_id' => $s->item()->id, 'caption' => 'Momos for Dashain']],
    'mcp:save-plan-item-copy-tool@theirs' => ['needs' => [P::PlanCopy, P::PlanManage], 'data' => fn (PermissionScene $s): array => ['item_id' => $s->item('theirs')->id, 'caption' => 'Momos for Dashain']],
    'mcp:submit-plan-item-copy-tool' => ['needs' => [P::PlanCopy], 'data' => fn (PermissionScene $s): array => ['item_id' => $s->copyDraft()->item_id]],
    'mcp:submit-plan-item-copy-tool@theirs' => ['needs' => [P::PlanCopy, P::PlanManage], 'data' => fn (PermissionScene $s): array => ['item_id' => $s->copyDraft('theirs')->item_id]],
];
