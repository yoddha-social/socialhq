<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Plan;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Workspace;
use App\SocialHq\Events\BrandEventCountries;
use App\SocialHq\Events\CalendarEvent;
use App\SocialHq\Events\EventCategory;
use App\SocialHq\Events\EventFlag;
use App\SocialHq\Events\EventGroup;
use App\SocialHq\Events\EventRegion;
use App\SocialHq\Events\EventsForMonth;
use App\SocialHq\Events\ImportOfficialEvents;
use App\SocialHq\Events\Nager\NagerDate;
use App\SocialHq\Events\Nager\NagerDateUnavailable;
use App\SocialHq\Http\Requests\Plan\StoreCalendarEventRequest;
use App\SocialHq\Http\Requests\Plan\UpdateCalendarEventRequest;
use App\SocialHq\Knowledge\Audience\Audience;
use App\SocialHq\Knowledge\BrandKnowledge;
use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanWork;
use App\SocialHq\Plan\PlanItem;
use App\SocialHq\Plan\PlanMonth;
use App\SocialHq\Plan\PlanOptions;
use App\Support\Timezone;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The events page: dated festivals, holidays and days, confirmed by a person.
 * Every member reads them; people who approve posts add, change and delete them.
 */
class EventController extends Controller
{
    public const UPCOMING_DAYS = 90;

    public function index(Request $request): Response
    {
        $workspace = PlanAccess::workspace($request);
        $today = self::today($request);
        $upcoming = $request->query('view') === 'upcoming';
        $month = PlanMonth::tryParse($request->query('month')) ?? $today->startOfMonth();
        [$from, $to] = self::period($today, $upcoming, $month);
        $country = self::country($request->query('country'));
        $canManageShared = PlanAccess::canApprove($request->user(), $workspace) && PlanAccess::canManageSharedEvents($request->user(), $workspace);
        $canApprove = PlanAccess::canApprove($request->user(), $workspace);
        $profile = PlanOptions::profile($workspace);
        $brandCountries = BrandEventCountries::for($workspace, $profile);
        $rows = EventsForMonth::rows($workspace, $from, $to, $country === null ? null : [$country]);
        $rows->load(['flags' => fn ($query) => $query->where('workspace_id', $workspace->id)->open()->with('user:id,name')->oldest()]);

        return Inertia::render('socialhq/plan/Events', [
            'view' => $upcoming ? 'upcoming' : 'month',
            'month' => $month->format('Y-m'),
            'today' => $today->toDateString(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'country' => $country,
            // One card per event, a row per country (owner decision 2026-11-27): each row keeps its own confirmation and actions.
            'events' => EventsForMonth::group($rows)->map(fn (EventGroup $event): array => [
                'id' => $event->id,
                'starts_on' => $event->startsOn()->toDateString(),
                'rows' => $event->rows->map(fn (CalendarEvent $row): array => self::row($row))->values()->all(),
            ])->values(),
            'hasEvents' => CalendarEvent::query()->visibleTo($workspace)->exists(),
            // The countries whose dates this brand plans around (owner decision 2026-11-24), and whether the brand chose them.
            'brandCountries' => [
                'codes' => $brandCountries,
                'chosen' => BrandEventCountries::chosen($profile) !== null,
            ],
            // The countries the account has dates for, plus Nepal (the official list): what a brand can follow.
            'countries' => CalendarEvent::query()->visibleTo($workspace)->whereNotNull('country_code')->distinct()->pluck('country_code')
                ->push(CalendarEvent::NEPAL)->unique()->sort()->values(),
            // The audience's countries this brand doesn't follow yet (QA 2026-11-18, item 6).
            'audienceCountries' => array_values(array_diff(Audience::countries($profile), $brandCountries)),
            // Shared dates of the period this brand hid, for approvers to show again.
            'hidden' => $canApprove
                ? CalendarEvent::query()->hiddenBy($workspace)->overlapping($from->toDateString(), $to->toDateString())->orderBy('starts_on')->get()->map(fn (CalendarEvent $event): array => self::row($event))->values()
                : [],
            // "Add a country": the countries Nager.Date covers, read when the dialog opens (null when it can't be reached).
            'holidayCountries' => Inertia::optional(fn (): ?array => self::holidayCountries($canManageShared)),
            'holidayYears' => [$today->year, $today->year + 1],
            'maxHolidayCountries' => (int) config('socialhq.events.nager.max_countries', 5),
            'categories' => array_map(fn (EventCategory $category): string => $category->value, EventCategory::cases()),
            'abilities' => [
                ...PlanAccess::abilities($request->user(), $workspace),
                'canChooseCountries' => BrandKnowledge::canEdit($request->user(), $workspace),
            ],
        ]);
    }

    public function store(StoreCalendarEventRequest $request): RedirectResponse
    {
        $workspace = PlanAccess::workspace($request, PlanWork::Approve);
        $brandOnly = $request->boolean('brand_only');
        self::ensureMayChange($request, $workspace, shared: ! $brandOnly);
        $key = ImportOfficialEvents::keyFor($request->validated('name'));

        [$region, $country] = self::place($brandOnly, EventCategory::from($request->validated('category')), null, null, BrandEventCountries::for($workspace));

        self::whileLocked($workspace, function () use ($request, $workspace, $brandOnly, $key, $region, $country): void {
            self::ensureUnique($workspace, $brandOnly, $key, $request->validated('starts_on'), $country);

            CalendarEvent::query()->create([
                ...self::attributes($request->validated()),
                'account_id' => $workspace->account_id,
                'workspace_id' => $brandOnly ? $workspace->id : null,
                'key' => $key,
                'region' => $region,
                'country_code' => $country,
                'created_by' => $request->user()->id,
                // Only approvers add dates, and they typed it in themselves: no second check.
                'verified_at' => now(),
                'verified_by' => $request->user()->id,
            ]);
        });

        return back();
    }

    public function update(UpdateCalendarEventRequest $request, int $event): RedirectResponse
    {
        $workspace = PlanAccess::workspace($request, PlanWork::Approve);
        $found = self::find($workspace, $event);
        $brandOnly = $request->boolean('brand_only');
        self::ensureMayChange($request, $workspace, shared: $found->workspace_id === null || ! $brandOnly);

        [$region, $country] = self::place($brandOnly, EventCategory::from($request->validated('category')), $found->region, $found->country_code, BrandEventCountries::for($workspace));

        self::whileLocked($workspace, function () use ($request, $workspace, $found, $brandOnly, $region, $country): void {
            self::ensureUnique($workspace, $brandOnly, $found->key, $request->validated('starts_on'), $country, $found->id);

            if ($brandOnly && $found->workspace_id === null) {
                // Narrowed to this brand: the other brands' items stop pointing at it.
                PlanItem::query()->where('event_id', $found->id)->where('workspace_id', '!=', $workspace->id)->update(['event_id' => null]);
            }

            // A person's edit makes a date its source dropped the team's own again.
            $found->update([
                ...self::attributes($request->validated()),
                'workspace_id' => $brandOnly ? $workspace->id : null,
                'region' => $region,
                'country_code' => $country,
                'delisted_at' => null,
            ]);
            EventFlag::resolveFor($found->id, $workspace->id, $request->user()->id);
        });

        return back();
    }

    public function destroy(Request $request, int $event): RedirectResponse
    {
        $workspace = PlanAccess::workspace($request, PlanWork::Approve);
        $found = self::find($workspace, $event);
        self::ensureMayChange($request, $workspace, shared: $found->workspace_id === null);

        DB::transaction(function () use ($found): void {
            $found->delete();
            // Items planned around the date keep their day, without pointing at a date that is gone.
            PlanItem::query()->where('event_id', $found->id)->update(['event_id' => null, 'updated_at' => now()]);
        });

        return back();
    }

    /**
     * A date shared by every brand changes for all of them: only the account
     * owner or someone who approves in every brand may change one.
     */
    public static function ensureMayChange(Request $request, Workspace $workspace, bool $shared): void
    {
        abort_if($shared && ! PlanAccess::canManageSharedEvents($request->user(), $workspace), HttpResponse::HTTP_FORBIDDEN);
    }

    /**
     * An event the workspace sees: the account's shared dates and its own.
     * Another account's or another brand's event is not found.
     */
    public static function find(Workspace $workspace, int $id): CalendarEvent
    {
        return CalendarEvent::query()->visibleTo($workspace)->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(CalendarEvent $event): array
    {
        return [
            'id' => $event->id,
            'name' => $event->name,
            'name_ne' => $event->name_ne,
            'category' => $event->category->value,
            'region' => $event->region->value,
            'country_code' => $event->country_code,
            'starts_on' => $event->starts_on->toDateString(),
            'ends_on' => $event->ends_on->toDateString(),
            'bs_date' => $event->bs_date,
            'public_holiday' => $event->public_holiday,
            'description' => $event->description,
            'source_url' => $event->source_url,
            'source_name' => $event->source_name,
            'brand_only' => $event->workspace_id !== null,
            'verified' => $event->isVerified(),
            'verified_by' => $event->verifier?->name,
            'verified_at' => $event->verified_at?->toIso8601String(),
            'delisted' => $event->isDelisted(),
            // The brand's open notes that the date looks wrong.
            'flags' => $event->relationLoaded('flags') ? $event->flags->map(fn (EventFlag $flag): array => [
                'id' => $flag->id,
                'note' => $flag->note,
                'by' => $flag->user?->name,
                'at' => $flag->created_at?->toIso8601String(),
            ])->values()->all() : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private static function attributes(array $validated): array
    {
        return [
            'name' => data_get($validated, 'name'),
            'name_ne' => data_get($validated, 'name_ne'),
            'category' => data_get($validated, 'category'),
            'starts_on' => data_get($validated, 'starts_on'),
            'ends_on' => data_get($validated, 'ends_on'),
            'bs_date' => data_get($validated, 'bs_date'),
            'public_holiday' => (bool) data_get($validated, 'public_holiday'),
            'description' => data_get($validated, 'description'),
            'source_url' => data_get($validated, 'source_url'),
        ];
    }

    /**
     * The region and country of a date. A brand-only date belongs to the
     * brand; a shared one keeps its region and country, or takes what its
     * category suggests: international days and shopping days have no
     * country, other dates are of the first country the brand follows
     * (Nepal's only for a brand that follows Nepal).
     *
     * @param  list<string>  $brandCountries
     * @return array{0: EventRegion, 1: ?string}
     */
    private static function place(bool $brandOnly, EventCategory $category, ?EventRegion $current, ?string $country, array $brandCountries): array
    {
        if ($brandOnly) {
            return [EventRegion::Brand, $country];
        }

        if ($current !== null && $current !== EventRegion::Brand) {
            return [$current, match ($current) {
                EventRegion::Nepal => CalendarEvent::NEPAL,
                EventRegion::International => null,
                default => $country,
            }];
        }

        if ($country !== null) {
            return [$country === CalendarEvent::NEPAL ? EventRegion::Nepal : EventRegion::Country, $country];
        }

        // A shared date is never of the brand kind (the requests refuse it).
        $first = $brandCountries[0] ?? null;

        return match (true) {
            in_array($category, [EventCategory::InternationalDay, EventCategory::Commercial], true), $first === null => [EventRegion::International, null],
            $first === CalendarEvent::NEPAL => [EventRegion::Nepal, CalendarEvent::NEPAL],
            default => [EventRegion::Country, $first],
        };
    }

    /**
     * The countries "Add a country" offers, or null when Nager.Date can't be reached.
     *
     * @return list<array{code: string, name: string}>|null
     */
    private static function holidayCountries(bool $canManageShared): ?array
    {
        if (! $canManageShared) {
            return [];
        }

        try {
            return NagerDate::countries();
        } catch (NagerDateUnavailable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * Runs a duplicate check and its write with the account row locked, so two
     * people adding the same date at once can't both pass the check (no unique
     * index covers account-wide dates, whose workspace_id is null).
     */
    private static function whileLocked(Workspace $workspace, Closure $write): void
    {
        DB::transaction(function () use ($workspace, $write): void {
            Account::query()->whereKey($workspace->account_id)->lockForUpdate()->first();

            $write();
        });
    }

    /**
     * Nepal's dates and the international days are one list; each other
     * country's holidays are their own (the same name may be a holiday in
     * several countries).
     */
    private static function ensureUnique(Workspace $workspace, bool $brandOnly, string $key, string $startsOn, ?string $country, ?int $except = null): void
    {
        $taken = CalendarEvent::query()
            ->where('account_id', $workspace->account_id)
            ->when($brandOnly, fn ($query) => $query->where('workspace_id', $workspace->id), fn ($query) => $query->whereNull('workspace_id'))
            ->when(
                $country === null || $country === CalendarEvent::NEPAL,
                fn ($query) => $query->fromOfficialList(),
                fn ($query) => $query->where('country_code', $country),
            )
            ->where('key', $key)
            ->where('starts_on', $startsOn)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => __('socialhq_events.errors.duplicate')]);
        }
    }

    /**
     * Today in the user's time zone, the day the page's periods start from.
     */
    public static function today(Request $request): CarbonImmutable
    {
        return CarbonImmutable::now(Timezone::normalize($request->user()->timezone))->startOfDay();
    }

    /**
     * The days the page shows: the next 90 days, or the whole month.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function period(CarbonImmutable $today, bool $upcoming, CarbonImmutable $month): array
    {
        return $upcoming ? [$today, $today->addDays(self::UPCOMING_DAYS - 1)] : [$month, $month->endOfMonth()];
    }

    /**
     * The country filter: an ISO 3166-1 alpha-2 code, or null for every country.
     */
    public static function country(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $code = strtoupper(trim($value));

        return preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : null;
    }
}
