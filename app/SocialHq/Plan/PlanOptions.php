<?php

declare(strict_types=1);

namespace App\SocialHq\Plan;

use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Roles;
use App\SocialHq\Access\WorkspaceAccess;
use App\SocialHq\Events\CalendarEvent;
use App\SocialHq\Events\EventGroup;
use App\SocialHq\Events\EventsForMonth;
use App\SocialHq\Knowledge\BrandProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a brand's plan can be made of: its connected channels, the people who
 * may own an item, the events of a month, and the pillars and posting cadence
 * on the brand profile. Shared by the month page, the item checks and the
 * AI planner, so all three agree.
 */
final class PlanOptions
{
    public const MAX_PILLARS = 8;

    public const MAX_PILLAR_LENGTH = 40;

    /** One post per channel per day at most (the planner refuses a second one), so 7 a week. */
    public const MAX_POSTS_PER_WEEK = 7;

    /**
     * Channels a new item can go to: the workspace's connected accounts, in the sidebar's order.
     *
     * @return Collection<int, SocialAccount>
     */
    public static function channels(Workspace $workspace): Collection
    {
        return $workspace->socialAccounts()->connected()->get();
    }

    /**
     * Who may own an item: the brand's people whose role writes copy (an
     * item's owner writes its copy, PlanAccess).
     *
     * @return Collection<int, User>
     */
    public static function owners(Workspace $workspace): Collection
    {
        return self::holding($workspace, Permission::PlanCopy);
    }

    /**
     * Everyone in the brand: its members plus the account owner (as
     * Workspace::approvers() unions them), by name.
     *
     * @return Collection<int, User>
     */
    public static function people(Workspace $workspace): Collection
    {
        $people = $workspace->members()->with('avatarMedia')->get();
        $owner = $workspace->account?->owner?->loadMissing('avatarMedia');

        return $people
            ->when($owner !== null, fn (Collection $users) => $users->push($owner))
            ->unique('id')
            ->sortBy(fn (User $user): string => mb_strtolower((string) $user->name))
            ->values();
    }

    /**
     * The brand's people whose role holds the permission here (roles review
     * L9: work is only assigned to someone who can do it). One read of the
     * company's roles for the whole list.
     *
     * @return Collection<int, User>
     */
    public static function holding(Workspace $workspace, string $permission): Collection
    {
        $roles = Roles::forAccount($workspace->account_id)->keyBy('id');

        return self::people($workspace)
            ->filter(fn (User $person): bool => WorkspaceAccess::through($person, $workspace, $person->pivot ?? null, $roles)->allows($permission))
            ->values();
    }

    /**
     * Events the brand sees that overlap the days given, confirmed or not, in
     * date order, one per holiday and day (the same holiday in several
     * countries is one event), without dates their source no longer lists
     * (the source corrected or dropped them). With countries, only the
     * events of those countries and the international ones (no country).
     *
     * @param  list<string>|null  $countries  ISO 3166-1 alpha-2 codes, or null for every event
     * @return Collection<int, EventGroup>
     */
    public static function events(Workspace $workspace, CarbonImmutable $from, CarbonImmutable $to, ?array $countries = null): Collection
    {
        // The audience's countries plus every event without one (international, brand-only).
        return EventsForMonth::group(EventsForMonth::rows($workspace, $from, $to, $countries)
            ->reject(fn (CalendarEvent $event): bool => $event->isDelisted()));
    }

    public static function profile(Workspace $workspace): ?BrandProfile
    {
        return BrandProfile::query()->where('workspace_id', $workspace->id)->first();
    }

    /**
     * The brand's pillars, at most MAX_PILLARS (the settings form enforces it; this keeps the prompt bounded too).
     *
     * @return list<string>
     */
    public static function pillars(?BrandProfile $profile): array
    {
        return array_slice(array_values(array_filter(
            array_map(fn (mixed $pillar): string => trim((string) $pillar), (array) ($profile?->pillars ?? [])),
            fn (string $pillar): bool => $pillar !== '' && mb_strlen($pillar) <= self::MAX_PILLAR_LENGTH,
        )), 0, self::MAX_PILLARS);
    }

    /**
     * Posts per week per channel id, for the given channels only: null when
     * the brand hasn't set it, 0 when the channel should get no posts.
     *
     * @param  Collection<int, SocialAccount>  $channels
     * @return array<string, int|null>
     */
    public static function cadence(?BrandProfile $profile, Collection $channels): array
    {
        $saved = (array) ($profile?->cadence ?? []);

        return $channels->mapWithKeys(function (SocialAccount $channel) use ($saved): array {
            $count = data_get($saved, $channel->id);

            return [$channel->id => is_numeric($count) ? max(0, min(self::MAX_POSTS_PER_WEEK, (int) $count)) : null];
        })->all();
    }

    /**
     * The formats a channel's platform offers (Instagram through Facebook gets Instagram's).
     *
     * @return list<ContentType>
     */
    public static function contentTypesFor(Platform $platform): array
    {
        return array_values(ContentType::forPlatform($platform));
    }

    public static function fitsChannel(ContentType $contentType, Platform $platform): bool
    {
        return in_array($contentType, ContentType::forPlatform($platform), true);
    }

    /**
     * Whether what has to be made can go out in this format: a video needs a
     * format that takes video, an image or a carousel one that takes images
     * (a carousel several), a document one that takes documents, and "none"
     * a format that publishes without media.
     */
    public static function creativeFits(CreativeKind $creative, ContentType $contentType): bool
    {
        return match ($creative) {
            CreativeKind::Video => $contentType->supportsVideo(),
            CreativeKind::Image => $contentType->supportsImage(),
            CreativeKind::Carousel => $contentType->supportsImage() && $contentType->maxMediaCount() > 1,
            CreativeKind::Document => $contentType->supportsDocument(),
            CreativeKind::None => ! $contentType->requiresMedia(),
        };
    }
}
