<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Members;

use App\Http\Controllers\Controller;
use App\SocialHq\Members\UpgradeRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The owner closes "Who got which role in the upgrade" on Settings › Members
 * (roles audit 2026-12-01, R-25); the access history notes it.
 */
class UpgradeRolesController extends Controller
{
    public function destroy(Request $request): RedirectResponse
    {
        $workspace = $request->user()->currentWorkspace;

        abort_if($workspace === null, Response::HTTP_NOT_FOUND);
        UpgradeRoles::dismiss($request->user(), $workspace);

        return back();
    }
}
