<?php

declare(strict_types=1);

namespace App\SocialHq\Inbox;

use App\Enums\Post\Status as PostStatus;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Events\EventFlag;
use App\SocialHq\Plan\ContentPlan;
use App\SocialHq\Plan\CopyStatus;
use App\SocialHq\Plan\ItemStatus;
use App\SocialHq\Plan\OwnWork;
use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanItem;
use App\SocialHq\Plan\PlanStatus;
use App\SocialHq\Production\Brief;
use App\SocialHq\Production\BriefFile;
use App\SocialHq\Production\BriefStage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * What waits for this person in the current workspace (QA 2026-11-18 P1-1:
 * nobody was told). Whoever approves plan work gets monthly plans, copy,
 * creatives and flagged dates to review; whoever approves posts gets the posts
 * waiting for approval (roles review S2: each follows its own switch).
 * Writers get the copy sent back to them and the items they own whose copy
 * isn't written or sent yet; designers get the creatives sent back to them
 * and the briefs assigned to them that aren't in review yet (roles review L9).
 * Changes requested: copy of an item they own or whose latest version they
 * wrote, a creative assigned to them (or, with nobody assigned, on an item
 * they own).
 *
 * One list for the inbox page, a count for the sidebar, and the months with
 * something waiting for the plan's month picker.
 */
final class WaitingForYou
{
    /** Each section shows at most this many; the count is the full number. */
    public const int LIMIT = 50;

    /**
     * @return array{plans: list<array<string, mixed>>, copy: list<array<string, mixed>>, creatives: list<array<string, mixed>>, posts: list<array<string, mixed>>, event_flags: list<array<string, mixed>>, copy_changes: list<array<string, mixed>>, creative_changes: list<array<string, mixed>>, assigned_copy: list<array<string, mixed>>, assigned_briefs: list<array<string, mixed>>}
     */
    public static function sections(User $user, Workspace $workspace): array
    {
        $approver = PlanAccess::canApprove($user, $workspace);
        $postApprover = self::approvesPosts($user, $workspace);
        $writer = PlanAccess::canWriteCopy($user, $workspace);
        $designer = PlanAccess::canWorkOnCreatives($user, $workspace);

        return [
            'plans' => $approver ? self::plansFor($workspace, $user)->with('submitter')->orderBy('month')->limit(self::LIMIT)->get()
                ->map(fn (ContentPlan $plan): array => [
                    'id' => $plan->id,
                    'month' => $plan->month->format('Y-m'),
                    'by' => $plan->submitter?->name,
                    'at' => $plan->submitted_at?->toIso8601String(),
                ])->values()->all() : [],
            'copy' => $approver ? self::itemRows(self::copyInReviewFor($workspace, $user)) : [],
            'creatives' => $approver ? self::briefRows(self::creativesInReviewFor($workspace, $user)) : [],
            'posts' => $postApprover ? self::pendingPosts($workspace)->with('socialAccount')->orderBy('scheduled_at')->limit(self::LIMIT)->get()
                ->map(fn (Post $post): array => [
                    'id' => $post->id,
                    'excerpt' => Str::limit(Str::squish((string) $post->content), 120),
                    'scheduled_at' => $post->scheduled_at?->toIso8601String(),
                    'channel' => $post->socialAccount?->accountDisplayName(),
                    'platform' => $post->socialAccount?->platform?->value,
                ])->values()->all() : [],
            'event_flags' => $approver ? self::eventFlags($workspace)->with(['event', 'user:id,name'])->latest()->limit(self::LIMIT)->get()
                ->map(fn (EventFlag $flag): array => [
                    'id' => $flag->id,
                    'name' => $flag->event?->name,
                    'starts_on' => $flag->event?->starts_on->toDateString(),
                    'note' => Str::limit(Str::squish($flag->note), 120),
                    'by' => $flag->user?->name,
                ])->values()->all() : [],
            'copy_changes' => $writer ? self::itemRows(self::copyChangesFor($workspace, $user)) : [],
            'creative_changes' => $designer ? self::briefRows(self::creativeChangesFor($workspace, $user)) : [],
            'assigned_copy' => $writer ? self::itemRows(self::copyToWriteFor($workspace, $user)) : [],
            'assigned_briefs' => $designer ? self::briefRows(self::briefsToDoFor($workspace, $user)) : [],
        ];
    }

    public static function count(User $user, Workspace $workspace): int
    {
        $count = 0;

        if (PlanAccess::canApprove($user, $workspace)) {
            $count += self::plansFor($workspace, $user)->count()
                + self::copyInReviewFor($workspace, $user)->count()
                + self::creativesInReviewFor($workspace, $user)->count()
                + self::eventFlags($workspace)->count();
        }

        if (self::approvesPosts($user, $workspace)) {
            $count += self::pendingPosts($workspace)->count();
        }

        if (PlanAccess::canWriteCopy($user, $workspace)) {
            $count += self::copyChangesFor($workspace, $user)->count()
                + self::copyToWriteFor($workspace, $user)->count();
        }

        if (PlanAccess::canWorkOnCreatives($user, $workspace)) {
            $count += self::creativeChangesFor($workspace, $user)->count()
                + self::briefsToDoFor($workspace, $user)->count();
        }

        return $count;
    }

    /**
     * The plan months ("YYYY-MM") with a plan, copy or creative waiting for
     * this person.
     *
     * @return list<string>
     */
    public static function months(User $user, Workspace $workspace): array
    {
        $months = collect();
        // The distinct plan ids only, then their months: never a row per item.
        $planIds = fn (Builder $query, string $column): array => $query->distinct()->pluck($column)->all();
        $itemMonths = fn (Builder $items): array => self::monthsOfPlans($planIds($items, 'plan_id'));
        $briefMonths = fn (Builder $briefs): array => self::monthsOfPlans($planIds(
            PlanItem::query()->whereIn('id', $briefs->select('item_id')),
            'plan_id',
        ));

        if (PlanAccess::canApprove($user, $workspace)) {
            $months->push(...self::plansFor($workspace, $user)->pluck('month')->map(fn ($month): string => $month->format('Y-m'))->all());
            $months->push(...$itemMonths(self::copyInReviewFor($workspace, $user)));
            $months->push(...$briefMonths(self::creativesInReviewFor($workspace, $user)));
        }

        if (PlanAccess::canWriteCopy($user, $workspace)) {
            $months->push(...$itemMonths(self::copyChangesFor($workspace, $user)));
            $months->push(...$itemMonths(self::copyToWriteFor($workspace, $user)));
        }

        if (PlanAccess::canWorkOnCreatives($user, $workspace)) {
            $months->push(...$briefMonths(self::creativeChangesFor($workspace, $user)));
            $months->push(...$briefMonths(self::briefsToDoFor($workspace, $user)));
        }

        return $months->filter()->unique()->sort()->values()->all();
    }

    /**
     * @param  list<int|string>  $planIds
     * @return list<string>
     */
    private static function monthsOfPlans(array $planIds): array
    {
        return $planIds === [] ? [] : ContentPlan::query()->whereIn('id', $planIds)->pluck('month')
            ->map(fn ($month): string => $month->format('Y-m'))->all();
    }

    /**
     * What waits for this approver: work they did themselves waits for someone
     * else (OwnWork, owner decision 2026-12-01), unless they are the owner or an Admin.
     *
     * @return Builder<ContentPlan>
     */
    private static function plansFor(Workspace $workspace, User $user): Builder
    {
        return self::plans($workspace)
            ->unless(OwnWork::exempt($user, $workspace), fn (Builder $query) => $query->where(
                fn (Builder $others) => $others->whereNull('submitted_by')->orWhere('submitted_by', '!=', $user->id),
            ));
    }

    /**
     * @return Builder<PlanItem>
     */
    private static function copyInReviewFor(Workspace $workspace, User $user): Builder
    {
        return self::copyInReview($workspace)
            ->unless(OwnWork::exempt($user, $workspace), fn (Builder $query) => $query->whereRaw(
                '(select created_by from shq_item_versions where shq_item_versions.item_id = shq_plan_items.id order by number desc limit 1) is distinct from ?',
                [$user->id],
            ));
    }

    /**
     * @return Builder<Brief>
     */
    private static function creativesInReviewFor(Workspace $workspace, User $user): Builder
    {
        return self::briefs($workspace, BriefStage::InReview)
            ->unless(OwnWork::exempt($user, $workspace), fn (Builder $query) => $query->whereRaw(
                'not exists (select 1 from shq_brief_files where shq_brief_files.brief_id = shq_briefs.id and shq_brief_files.uploaded_by = ? and shq_brief_files.round = (select max(round) from shq_brief_files latest where latest.brief_id = shq_briefs.id))',
                [$user->id],
            ));
    }

    /**
     * @return Builder<ContentPlan>
     */
    private static function plans(Workspace $workspace): Builder
    {
        return ContentPlan::query()->where('workspace_id', $workspace->id)->where('status', PlanStatus::InReview);
    }

    /**
     * @return Builder<PlanItem>
     */
    private static function items(Workspace $workspace): Builder
    {
        return PlanItem::query()->where('workspace_id', $workspace->id)->where('status', '!=', ItemStatus::Dropped);
    }

    /**
     * @return Builder<PlanItem>
     */
    private static function copyInReview(Workspace $workspace): Builder
    {
        return self::items($workspace)->where('copy_status', CopyStatus::InReview);
    }

    /**
     * Copy sent back with changes requested, on an item the person owns or
     * whose latest version they wrote.
     *
     * @return Builder<PlanItem>
     */
    private static function copyChangesFor(Workspace $workspace, User $user): Builder
    {
        return self::items($workspace)
            ->where('copy_status', CopyStatus::ChangesRequested)
            ->where(fn (Builder $query) => $query
                ->where('owner_id', $user->id)
                ->orWhereHas('latestVersion', fn (Builder $version) => $version->where('created_by', $user->id)));
    }

    /**
     * Planned items the person owns whose copy isn't written or sent yet.
     *
     * @return Builder<PlanItem>
     */
    private static function copyToWriteFor(Workspace $workspace, User $user): Builder
    {
        return self::items($workspace)
            ->where('status', ItemStatus::Planned)
            ->where('owner_id', $user->id)
            ->whereIn('copy_status', [CopyStatus::None, CopyStatus::Draft]);
    }

    /**
     * Briefs assigned to the person that are still to do or in progress.
     *
     * @return Builder<Brief>
     */
    private static function briefsToDoFor(Workspace $workspace, User $user): Builder
    {
        return Brief::query()
            ->where('workspace_id', $workspace->id)
            ->whereIn('stage', [BriefStage::Todo, BriefStage::InProgress])
            ->where('assignee_id', $user->id)
            ->whereHas('item', fn (Builder $item) => $item->where('status', ItemStatus::Planned));
    }

    /**
     * Whether the person approves posts here ("Approve posts", never an agent).
     */
    private static function approvesPosts(User $user, Workspace $workspace): bool
    {
        return $user->can('approvePosts', $workspace);
    }

    /**
     * Creatives sent back with changes: assigned to the person, or with
     * nobody assigned on an item they own.
     *
     * @return Builder<Brief>
     */
    private static function creativeChangesFor(Workspace $workspace, User $user): Builder
    {
        return self::briefs($workspace, BriefStage::ChangesRequested)
            ->where(fn (Builder $query) => $query
                ->where('assignee_id', $user->id)
                ->orWhere(fn (Builder $unassigned) => $unassigned
                    ->whereNull('assignee_id')
                    ->whereHas('item', fn (Builder $item) => $item->where('owner_id', $user->id))));
    }

    /**
     * @return Builder<Brief>
     */
    private static function briefs(Workspace $workspace, BriefStage $stage): Builder
    {
        return Brief::query()
            ->where('workspace_id', $workspace->id)
            ->where('stage', $stage)
            ->whereHas('item', fn (Builder $item) => $item->where('status', '!=', ItemStatus::Dropped));
    }

    /**
     * Dates the team flagged for this brand's approvers (owner decision 2026-11-24).
     *
     * @return Builder<EventFlag>
     */
    private static function eventFlags(Workspace $workspace): Builder
    {
        return EventFlag::query()->where('workspace_id', $workspace->id)->open()->whereHas('event');
    }

    /**
     * @return Builder<Post>
     */
    private static function pendingPosts(Workspace $workspace): Builder
    {
        return Post::query()->where('workspace_id', $workspace->id)->where('status', PostStatus::PendingApproval);
    }

    /**
     * @param  Builder<PlanItem>  $items
     * @return list<array<string, mixed>>
     */
    private static function itemRows(Builder $items): array
    {
        return $items->with('plan:id,month')->orderBy('scheduled_on')->orderBy('id')->limit(self::LIMIT)->get()
            ->map(fn (PlanItem $item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'scheduled_on' => $item->scheduled_on->toDateString(),
                'month' => $item->plan?->month->format('Y-m'),
                'platform' => $item->platform,
            ])->values()->all();
    }

    /**
     * @param  Builder<Brief>  $briefs
     * @return list<array<string, mixed>>
     */
    private static function briefRows(Builder $briefs): array
    {
        return $briefs->with(['item:id,title,scheduled_on', 'assignee:id,name'])->addSelect(['latest_round' => BriefFile::query()->selectRaw('max(round)')->whereColumn('brief_id', 'shq_briefs.id')])->orderBy('updated_at')->orderBy('id')->limit(self::LIMIT)->get()
            ->map(fn (Brief $brief): array => [
                'id' => $brief->id,
                'item_id' => $brief->item_id,
                'title' => $brief->item?->title,
                'kind' => $brief->kind->value,
                'round' => (int) $brief->latest_round,
                'scheduled_on' => $brief->item?->scheduled_on->toDateString(),
                'assignee' => $brief->assignee?->name,
            ])->values()->all();
    }
}
