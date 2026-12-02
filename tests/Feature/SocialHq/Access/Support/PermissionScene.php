<?php

declare(strict_types=1);

namespace Tests\Feature\SocialHq\Access\Support;

use App\Actions\ApiKey\CreateApiKey;
use App\Ai\Agents\IdeaGenerator;
use App\Ai\Agents\MediaAltTextGenerator;
use App\Ai\Agents\PostContentShortener;
use App\Ai\Agents\PostWritingAssistant;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Mcp\Servers\TryPostServer;
use App\Models\AccessToken;
use App\Models\Idea;
use App\Models\IdeaStage;
use App\Models\Invite;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostNote;
use App\Models\PostTemplate;
use App\Models\Repurpose;
use App\Models\RssFeed;
use App\Models\RssFeedCollection;
use App\Models\RssFeedItem;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookLog;
use App\Models\Workspace;
use App\Models\WorkspaceLabel;
use App\Models\WorkspaceSignature;
use App\SocialHq\Access\BuiltInRole;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use App\SocialHq\Access\WorkspaceAccess;
use App\SocialHq\AiGraphics\AiGraphic;
use App\SocialHq\AiGraphics\GraphicSafetyReviewer;
use App\SocialHq\Channels\ConnectInvite;
use App\SocialHq\Companies\Company;
use App\SocialHq\Events\CalendarEvent;
use App\SocialHq\Events\EventFlag;
use App\SocialHq\Knowledge\Calendars\CalendarImport;
use App\SocialHq\Knowledge\Documents\DocumentSource;
use App\SocialHq\Knowledge\Documents\DocumentStatus;
use App\SocialHq\Knowledge\Documents\DocumentStorage;
use App\SocialHq\Knowledge\Documents\KnowledgeDocument;
use App\SocialHq\Knowledge\KnowledgeEntry;
use App\SocialHq\Knowledge\Website\CrawlStatus;
use App\SocialHq\Knowledge\Website\WebsiteCrawl;
use App\SocialHq\Plan\Ai\CopyWriter;
use App\SocialHq\Plan\ContentPlan;
use App\SocialHq\Plan\CopyStatus;
use App\SocialHq\Plan\ItemVersion;
use App\SocialHq\Plan\PlanItem;
use App\SocialHq\Production\Ai\BriefWriter;
use App\SocialHq\Production\Brief;
use App\SocialHq\Production\BriefFile;
use App\SocialHq\Production\BriefStage;
use App\SocialHq\Signup\AccessRequest;
use App\Support\TemplateLibrary;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Server\Testing\TestResponse as McpResponse;
use Laravel\Mcp\Server\Tool;
use Laravel\Passport\AccessToken as PassportToken;
use ReflectionClass;
use Tests\TestCase;

/**
 * One workspace for one row of the permission table (roles audit
 * 2026-12-01, R-6): its owner, a LinkedIn channel, the person acting (a
 * member with a real role) and whatever the row's request needs, made the
 * first time the row asks for it. attempt() sends the row's request as that
 * person on its surface (the app, an API key, or the assistant acting as an
 * agent, as MCP always does) and says whether it was let through or refused.
 */
final class PermissionScene
{
    public User $owner;

    public Workspace $workspace;

    public SocialAccount $channel;

    public User $actor;

    /** @var array<string, mixed> */
    private array $made = [];

    public function __construct(public TestCase $test)
    {
        Queue::fake();
        Storage::fake();
        Storage::fake('local');
        Http::fake();

        $this->owner = User::factory()->create(['timezone' => 'UTC']);
        $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id, 'name' => 'Momo House']);
        $this->owner->update(['current_workspace_id' => $this->workspace->id]);
        $this->channel = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedIn, 'timezone' => 'UTC']);
    }

    /**
     * Makes the acting person: a member whose role holds exactly these
     * permissions, or a built-in role.
     *
     * @param  list<string>|BuiltInRole  $role
     */
    public function actAs(array|BuiltInRole $role): User
    {
        $role = $role instanceof BuiltInRole
            ? Roles::builtIn($this->workspace->account_id, $role)
            : Role::factory()->withPermissions(Permission::normalize($role))->create(['account_id' => $this->workspace->account_id, 'name' => 'Matrix '.Str::random(8)]);

        $user = User::factory()->create(['account_id' => $this->workspace->account_id, 'timezone' => 'UTC']);
        $this->workspace->members()->attach($user->id, ['is_admin' => false, 'requires_approval' => true]);
        $user->update(['current_workspace_id' => $this->workspace->id]);
        Roles::assign($this->workspace, $user->id, $role);

        return $this->actor = $user->fresh();
    }

    /**
     * Something the row needs, made once per scene.
     *
     * @template T
     *
     * @param  Closure(): T  $make
     * @return T
     */
    public function once(string $key, Closure $make): mixed
    {
        return $this->made[$key] ??= $make();
    }

    /**
     * Another member (an Editor), who asked for posts and owns plan items.
     */
    public function teammate(): User
    {
        return $this->once('teammate', function (): User {
            $user = User::factory()->create(['account_id' => $this->workspace->account_id, 'timezone' => 'UTC']);
            $this->workspace->members()->attach($user->id, ['is_admin' => false, 'requires_approval' => true]);
            $user->update(['current_workspace_id' => $this->workspace->id]);
            Roles::assign($this->workspace, $user->id, Roles::builtIn($this->workspace->account_id, BuiltInRole::Editor));

            return $user->fresh();
        });
    }

    /**
     * A channel of another network in the workspace.
     */
    public function channelOn(Platform $platform): SocialAccount
    {
        return $this->once("channel:{$platform->value}", fn (): SocialAccount => SocialAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'platform' => $platform,
            'timezone' => 'UTC',
        ]));
    }

    /**
     * A post of the workspace's LinkedIn channel, the owner's unless the
     * actor's is asked for.
     *
     * @param  'draft'|'scheduled'|'published'  $state
     */
    public function post(string $state = 'draft', bool $actors = false): Post
    {
        return $this->once("post:{$state}:".($actors ? 'actor' : 'owner'), function () use ($state, $actors): Post {
            $factory = Post::factory()->forAccount($this->channel, ContentType::LinkedInPost);
            $factory = match ($state) {
                'draft' => $factory->draft(),
                'scheduled' => $factory->scheduled(),
                'published' => $factory->published(),
            };

            return $factory->create(['content' => 'Fresh momos, delivered.', 'user_id' => $actors ? $this->actor->id : $this->owner->id]);
        });
    }

    /**
     * A teammate's post waiting for approval.
     */
    public function pendingPost(): Post
    {
        return $this->once('post:pending', function (): Post {
            $teammate = $this->teammate();

            return Post::factory()->forAccount($this->channel, ContentType::LinkedInPost)->pendingApproval()->create([
                'content' => 'Our new menu is out',
                'user_id' => $teammate->id,
                'approval_requested_by' => $teammate->id,
            ]);
        });
    }

    /**
     * The actor's own note on the owner's draft.
     */
    public function note(): PostNote
    {
        return $this->once('note', fn (): PostNote => PostNote::factory()->create(['post_id' => $this->post()->id, 'user_id' => $this->actor->id]));
    }

    public function label(): WorkspaceLabel
    {
        return $this->once('label', fn (): WorkspaceLabel => WorkspaceLabel::factory()->create(['workspace_id' => $this->workspace->id]));
    }

    public function signature(): WorkspaceSignature
    {
        return $this->once('signature', fn (): WorkspaceSignature => WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id]));
    }

    public function idea(): Idea
    {
        return $this->once('idea', fn (): Idea => Idea::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id]));
    }

    public function ideaStage(): IdeaStage
    {
        return $this->once('idea-stage', fn (): IdeaStage => IdeaStage::factory()->create(['workspace_id' => $this->workspace->id]));
    }

    public function template(): PostTemplate
    {
        return $this->once('template', fn (): PostTemplate => PostTemplate::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id]));
    }

    public function feedCollection(): RssFeedCollection
    {
        return $this->once('feed-collection', fn (): RssFeedCollection => RssFeedCollection::factory()->create(['workspace_id' => $this->workspace->id]));
    }

    public function feed(): RssFeed
    {
        return $this->once('feed', fn (): RssFeed => RssFeed::factory()->create(['workspace_id' => $this->workspace->id]));
    }

    public function feedItem(): RssFeedItem
    {
        return $this->once('feed-item', fn (): RssFeedItem => RssFeedItem::factory()->create(['rss_feed_id' => $this->feed()->id]));
    }

    public function repurpose(): Repurpose
    {
        return $this->once('repurpose', fn (): Repurpose => Repurpose::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->owner->id,
            'source_social_account_id' => $this->channelOn(Platform::Instagram)->id,
        ]));
    }

    public function webhook(): Webhook
    {
        return $this->once('webhook', fn (): Webhook => Webhook::factory()->create(['workspace_id' => $this->workspace->id, 'endpoint' => 'https://hooks.example.com/socialhq']));
    }

    public function webhookLog(): WebhookLog
    {
        return $this->once('webhook-log', fn (): WebhookLog => WebhookLog::factory()->create(['webhook_id' => $this->webhook()->id]));
    }

    /**
     * A pending invite to the workspace with this role, sent by the owner.
     */
    public function invite(Role $role): Invite
    {
        return $this->once("invite:{$role->id}", fn (): Invite => Invite::factory()->create([
            'account_id' => $this->workspace->account_id,
            'invited_by' => $this->owner->id,
            'workspaces' => [$this->workspace->id],
            'is_admin' => false,
            'requires_approval' => true,
            'shq_role_id' => $role->id,
        ]));
    }

    /**
     * An image of the workspace's media library, stored on the default disk.
     */
    public function media(): Media
    {
        return $this->once('media', function (): Media {
            $media = Media::factory()->temporaryUpload($this->workspace)->create();
            Storage::put($media->path, UploadedFile::fake()->image('momo.jpg', 40, 40)->getContent());

            return $media;
        });
    }

    /**
     * An API key of the owner's, in this workspace.
     */
    public function ownerApiKey(): AccessToken
    {
        return $this->once('owner-api-key', fn (): AccessToken => CreateApiKey::execute($this->owner, $this->workspace, ['name' => 'Reporting'])['token']);
    }

    /**
     * Next month's plan.
     */
    public function plan(): ContentPlan
    {
        return $this->once('plan', fn (): ContentPlan => ContentPlan::factory()->create([
            'workspace_id' => $this->workspace->id,
            'month' => now('UTC')->addMonthNoOverflow()->startOfMonth()->toDateString(),
        ]));
    }

    public function month(): string
    {
        return $this->plan()->month->format('Y-m');
    }

    /**
     * A LinkedIn item of next month's plan: the actor's own, a teammate's, or
     * nobody's.
     *
     * @param  'mine'|'theirs'|'nobody'  $owner
     */
    public function item(string $owner = 'mine'): PlanItem
    {
        return $this->once("item:{$owner}", fn (): PlanItem => PlanItem::factory()->for($this->plan(), 'plan')->create([
            'owner_id' => match ($owner) {
                'mine' => $this->actor->id,
                'theirs' => $this->teammate()->id,
                'nobody' => null,
            },
            'social_account_id' => $this->channel->id,
            'platform' => $this->channel->platform->value,
            'content_type' => ContentType::LinkedInPost,
            'title' => "Dashain momo offer ({$owner})",
        ]));
    }

    /**
     * The copy of an item, its version 1 waiting for review.
     */
    public function copyInReview(string $owner = 'mine'): ItemVersion
    {
        return $this->once("copy-in-review:{$owner}", function () use ($owner): ItemVersion {
            $item = $this->item($owner);
            $version = ItemVersion::factory()->for($item, 'item')->create(['number' => 1, 'caption' => 'Momos for Dashain', 'created_by' => $item->owner_id ?? $this->owner->id]);
            $item->update(['copy_status' => CopyStatus::InReview]);

            return $version;
        });
    }

    /**
     * The brief of an item, assigned to the actor, a teammate or nobody.
     *
     * @param  'mine'|'theirs'|'nobody'  $assignee
     */
    public function brief(string $assignee = 'mine', string $item = 'mine'): Brief
    {
        return $this->once("brief:{$assignee}:{$item}", fn (): Brief => Brief::factory()->create([
            'item_id' => $this->item($item)->id,
            'assignee_id' => match ($assignee) {
                'mine' => $this->actor->id,
                'theirs' => $this->teammate()->id,
                'nobody' => null,
            },
        ]));
    }

    /**
     * A date of the account's events list, for every brand or this one only.
     */
    public function event(bool $brandOnly = true): CalendarEvent
    {
        return $this->once('event:'.($brandOnly ? 'brand' : 'shared'), fn (): CalendarEvent => CalendarEvent::factory()->create([
            'account_id' => $this->workspace->account_id,
            'workspace_id' => $brandOnly ? $this->workspace->id : null,
            'country_code' => 'NP',
        ]));
    }

    /**
     * A flag on a shared date, raised by a teammate.
     */
    public function eventFlag(): EventFlag
    {
        return $this->once('event-flag', fn (): EventFlag => EventFlag::query()->create([
            'workspace_id' => $this->workspace->id,
            'event_id' => $this->event(false)->id,
            'user_id' => $this->teammate()->id,
            'note' => 'Wrong year?',
        ]));
    }

    /**
     * Version 1 of an item's copy, in draft.
     */
    public function copyDraft(string $owner = 'mine'): ItemVersion
    {
        return $this->once("copy-draft:{$owner}", function () use ($owner): ItemVersion {
            $item = $this->item($owner);
            $version = ItemVersion::factory()->for($item, 'item')->create(['number' => 1, 'caption' => 'Momos for Dashain', 'created_by' => $item->owner_id ?? $this->owner->id]);
            $item->update(['copy_status' => CopyStatus::Draft]);

            return $version;
        });
    }

    /**
     * A file of round 1 of a brief (assigned to the actor, or to a teammate on
     * the teammate's item).
     */
    public function briefFile(string $assignee = 'mine'): BriefFile
    {
        return $this->once("brief-file:{$assignee}", function () use ($assignee): BriefFile {
            $brief = $this->brief($assignee, $assignee === 'mine' ? 'mine' : 'theirs');
            $upload = UploadedFile::fake()->image('final.png', 120, 150);

            return BriefFile::query()->create([
                'brief_id' => $brief->id,
                'round' => 1,
                'path' => Storage::disk('local')->putFileAs("socialhq/briefs/{$brief->id}", $upload, '1-final.png'),
                'original_name' => 'final.png',
                'mime_type' => 'image/png',
                'size' => $upload->getSize(),
            ]);
        });
    }

    /**
     * A teammate's brief whose round 1 waits for review.
     */
    public function creativeInReview(): Brief
    {
        return $this->once('creative-in-review', function (): Brief {
            $brief = $this->briefFile('theirs')->brief;
            $brief->update(['stage' => BriefStage::InReview]);

            return $brief;
        });
    }

    /**
     * A custom role that grants nothing: what someone who manages members may
     * give, and who they may change.
     */
    public function bareRole(): Role
    {
        return $this->once('bare-role', fn (): Role => Role::factory()->withPermissions([])->create(['account_id' => $this->workspace->account_id, 'name' => 'Guest cook']));
    }

    /**
     * A member whose role grants nothing.
     */
    public function bareMember(): User
    {
        return $this->once('bare-member', function (): User {
            $user = User::factory()->create(['account_id' => $this->workspace->account_id]);
            $this->workspace->members()->attach($user->id, ['is_admin' => false, 'requires_approval' => true]);
            $user->update(['current_workspace_id' => $this->workspace->id]);
            Roles::assign($this->workspace, $user->id, $this->bareRole());

            return $user->fresh();
        });
    }

    /**
     * Someone who signed up and waits to be let in.
     */
    public function accessRequest(): AccessRequest
    {
        return $this->once('access-request', function (): AccessRequest {
            $user = User::factory()->create(['account_id' => $this->workspace->account_id, 'email_verified_at' => now()]);

            return AccessRequest::query()->create(['account_id' => $this->workspace->account_id, 'user_id' => $user->id, 'name' => $user->name, 'email' => $user->email]);
        });
    }

    /**
     * The actor's own API key in this workspace.
     */
    public function actorApiKey(): AccessToken
    {
        return $this->once('actor-api-key', fn (): AccessToken => CreateApiKey::execute($this->actor, $this->workspace, ['name' => 'Reporting'])['token']);
    }

    /**
     * A connect link for X, made by the owner.
     */
    public function connectInvite(): ConnectInvite
    {
        return $this->once('connect-invite', fn (): ConnectInvite => ConnectInvite::query()->create([
            'workspace_id' => $this->workspace->id,
            'created_by' => $this->owner->id,
            'platform' => Platform::X->value,
            'token_hash' => ConnectInvite::hash(Str::random(48)),
            'expires_at' => now()->addHour(),
        ]));
    }

    /**
     * Canva, Google Drive and Google Photos are set up (they 404 otherwise).
     */
    public function mediaSources(): void
    {
        config([
            'trypost.media_sources.canva.enabled' => true,
            'services.canva.client_id' => 'canva-client',
            'services.canva.client_secret' => 'canva-secret',
            'trypost.media_sources.google_photos.enabled' => true,
            'trypost.media_sources.google_drive.enabled' => true,
            'services.google_media.client_id' => 'google-client',
            'services.google_media.client_secret' => 'google-secret',
            'services.google_media.redirect' => 'https://socialhq.test/integrations/google/callback',
            'services.google_media.api_key' => 'google-key',
            'services.google_media.app_id' => 'google-app',
        ]);
    }

    /**
     * Networks connect without their app's credentials (they are "unavailable" otherwise).
     */
    public function anyNetworkConnects(): void
    {
        config(['socialhq.channels.require_credentials' => false]);
    }

    public function libraryTemplateKey(): string
    {
        return TemplateLibrary::keys()[0];
    }

    /**
     * The company may use Social HQ's AI, and every agent answers with made-up
     * data of its schema: AI is set up, so what decides is the role.
     */
    public function companyAi(): void
    {
        config([
            'socialhq.ai.gateway' => 'direct',
            'socialhq.ai.approved_providers' => ['anthropic', 'gemini'],
            'socialhq.ai.routes.write' => 'anthropic',
            'socialhq.ai.routes.structured' => 'anthropic',
            'socialhq.ai.routes.vision' => 'anthropic',
            'socialhq.ai.routes.image' => 'gemini',
            'ai.providers.anthropic.key' => 'test-anthropic-key',
            'ai.providers.gemini.key' => 'test-gemini-key',
        ]);
        Company::forAccount($this->workspace->account)?->forceFill(['uses_platform_ai' => true])->save();

        foreach ([CopyWriter::class, BriefWriter::class, PostWritingAssistant::class, PostContentShortener::class, MediaAltTextGenerator::class, IdeaGenerator::class, GraphicSafetyReviewer::class] as $agent) {
            $agent::fake();
        }
    }

    public function aiGraphicsOn(): void
    {
        $this->companyAi();
        config(['socialhq.ai_graphics.enabled' => true, 'socialhq.ai_graphics.vision_check' => true]);
    }

    /**
     * A graphic the actor generated earlier.
     */
    public function aiGraphic(): AiGraphic
    {
        return $this->once('ai-graphic', fn (): AiGraphic => AiGraphic::query()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->actor->id,
            'import_id' => (string) Str::uuid(),
            'prompt' => 'A marigold background',
            'format' => 'square',
            'provider' => 'gemini',
            'status' => AiGraphic::GENERATED,
        ]));
    }

    public function knowledgeEntry(): KnowledgeEntry
    {
        return $this->once('knowledge-entry', fn (): KnowledgeEntry => KnowledgeEntry::query()->create([
            'workspace_id' => $this->workspace->id,
            'kind' => 'product',
            'title' => 'Momo Express',
            'body' => 'Delivery in 30 minutes inside the Ring Road.',
            'use_in_ai' => true,
        ]));
    }

    /**
     * A ready text document of the brand, uploaded or read from a Google link.
     */
    public function document(bool $google = false): KnowledgeDocument
    {
        return $this->once('document:'.($google ? 'google' : 'upload'), function () use ($google): KnowledgeDocument {
            $path = DocumentStorage::directory($this->workspace->id).'/'.Str::uuid().'.txt';
            DocumentStorage::disk()->put($path, 'Momo and thukpa.');

            return KnowledgeDocument::query()->create([
                'workspace_id' => $this->workspace->id,
                'title' => 'Menu',
                'file_name' => 'menu.txt',
                'mime' => 'text/plain; charset=UTF-8',
                'size' => 16,
                'path' => $path,
                'status' => DocumentStatus::Ready,
                'use_in_ai' => true,
                'chunk_count' => 0,
                ...($google ? ['source' => DocumentSource::GoogleDoc->value, 'source_url' => 'https://docs.google.com/document/d/1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789/edit'] : []),
            ]);
        });
    }

    /**
     * A finished read of the brand's website with an entry suggestion and its pages' text.
     */
    public function crawl(): WebsiteCrawl
    {
        return $this->once('crawl', fn (): WebsiteCrawl => WebsiteCrawl::query()->create([
            'workspace_id' => $this->workspace->id,
            'url' => 'https://momo.example.com/',
            'status' => CrawlStatus::Ready,
            'pages_read' => 1,
            'requested_by' => $this->owner->id,
            'suggestions' => [
                ['key' => 'entry-1', 'type' => 'entry', 'kind' => 'product', 'title' => 'Momo Express', 'body' => 'Delivery in 30 minutes.', 'status' => 'open'],
                ['key' => 'document', 'type' => 'document', 'pages' => 1, 'status' => 'open'],
            ],
        ]));
    }

    public function calendarImport(): CalendarImport
    {
        return $this->once('calendar-import', fn (): CalendarImport => CalendarImport::factory()->create(['workspace_id' => $this->workspace->id]));
    }

    /**
     * Makes the acting person with this role, then sends the row's request.
     *
     * @param  list<string>|BuiltInRole  $role
     * @param  array<string, mixed>  $row
     */
    public function attemptAs(array|BuiltInRole $role, string $action, array $row): Outcome
    {
        $this->actAs($role);

        return $this->attempt($action, $row);
    }

    /**
     * Sends the row's request as $this->actor and says how it went.
     *
     * @param  array<string, mixed>  $row
     */
    public function attempt(string $action, array $row): Outcome
    {
        $surface = PermissionTable::surface($action);

        if (filled($row['before'] ?? null)) {
            ($row['before'])($this);
        }

        $params = $this->value($row['params'] ?? [], []);
        $data = $this->value($row['data'] ?? [], []);

        WorkspaceAccess::forget();

        return match ($surface) {
            'mcp' => $this->callTool(PermissionTable::routeName($action), $data),
            default => $this->callRoute($surface, PermissionTable::routeName($action), $params, $data),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function callRoute(string $surface, string $name, array $params, array $data): Outcome
    {
        $route = Route::getRoutes()->getByName($name);
        $method = collect($route->methods())->reject(fn (string $method): bool => $method === 'HEAD')->first();
        $url = route($name, $params);
        $hasFiles = collect(Arr::dot($data))->contains(fn (mixed $value): bool => $value instanceof UploadedFile);

        $test = $this->test;

        if ($surface === 'api') {
            $key = CreateApiKey::execute($this->actor, $this->workspace, ['name' => 'Matrix'])['plain_token'];
            $test = $test->withToken($key);
        } else {
            $test = $test->actingAs($this->actor);
        }

        /** @var TestResponse $response */
        $response = match (true) {
            $method === 'GET' => $test->getJson($url),
            $hasFiles => $test->{strtolower($method)}($url, $data, ['Accept' => 'application/json']),
            default => $test->json($method, $url, $data),
        };

        $this->forgetRequest();

        return Outcome::fromHttp($response, "{$method} {$name}");
    }

    /**
     * The assistant acting for $this->actor through an MCP grant: an agent.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function callTool(string $name, array $arguments): Outcome
    {
        $tool = PermissionTable::toolClass($name);
        $agent = $this->actor->withAccessToken(new PassportToken(['oauth_access_token_id' => 'matrix-agent', 'oauth_scopes' => ['mcp:use']]));

        /** @var McpResponse $response */
        $response = TryPostServer::actingAs($agent)->tool($tool, $arguments);
        $this->forgetRequest();

        return Outcome::fromMcp($response, $name, $this->workspace);
    }

    /**
     * Leaves nothing of this request to the next scene of the same test: its
     * signed-in user, its headers, and the request itself (an API key made
     * while the container still held an earlier request authenticated as
     * that request's key).
     */
    private function forgetRequest(): void
    {
        app('auth')->forgetGuards();
        $this->test->flushHeaders();
        app()->instance('request', Request::create('/'));
    }

    private function value(mixed $value, mixed $default): mixed
    {
        return $value instanceof Closure ? $value($this) : ($value ?? $default);
    }

    /**
     * Every tool the server can list, hidden ones included.
     *
     * @return list<class-string<Tool>>
     */
    public static function registeredTools(): array
    {
        return (new ReflectionClass(TryPostServer::class))->getProperty('tools')->getDefaultValue();
    }
}
