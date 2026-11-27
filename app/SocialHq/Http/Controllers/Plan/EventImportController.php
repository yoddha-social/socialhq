<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Plan;

use App\Http\Controllers\Controller;
use App\SocialHq\Events\BrandEventCountries;
use App\SocialHq\Events\CalendarEvent;
use App\SocialHq\Events\ImportOfficialEvents;
use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanWork;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * "Import official dates": loads the shipped dataset into the account,
 * unconfirmed, keeping confirmations and the team's edits.
 */
class EventImportController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $workspace = PlanAccess::workspace($request, PlanWork::Approve);
        // The official dates are shared by every brand of the account.
        EventController::ensureMayChange($request, $workspace, shared: true);

        // Nepal's dates only for a brand that follows Nepal (owner decision 2026-11-24); the international days always.
        $files = BrandEventCountries::follows($workspace, CalendarEvent::NEPAL)
            ? null
            : [database_path(ImportOfficialEvents::DIRECTORY.'/international.csv')];

        try {
            $counts = ImportOfficialEvents::handle($workspace->account, $files);
        } catch (LockTimeoutException) {
            // Another import for the account is still writing.
            session()->flash('flash.banner', __('socialhq_events.import.busy'));
            session()->flash('flash.bannerStyle', 'danger');

            return back();
        } catch (InvalidArgumentException $exception) {
            report($exception);
            session()->flash('flash.banner', __('socialhq_events.import.failed'));
            session()->flash('flash.bannerStyle', 'danger');

            return back();
        }

        $message = __('socialhq_events.import.done', [
            'created' => $counts['created'],
            'updated' => $counts['updated'],
            'skipped' => $counts['skipped'],
        ]);

        if ($counts['missing'] > 0) {
            $message .= ' '.trans_choice('socialhq_events.import.missing', $counts['missing'], ['count' => $counts['missing']]);
        }

        session()->flash('flash.banner', $message);
        session()->flash('flash.bannerStyle', 'success');

        return back();
    }
}
