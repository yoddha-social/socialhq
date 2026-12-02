<?php

declare(strict_types=1);

/*
| Settings › Members, Social HQ side (roles audit 2026-12-01): add a teammate
| from another workspace (R-7), the work a person holds before their access
| changes (R-17), resend an invite (R-1) and the owner's one-time list of the
| roles the upgrade gave (R-25). TryPost's member and invite routes stay in
| routes/app.php.
*/

use App\SocialHq\Http\Controllers\Members\InviteResendController;
use App\SocialHq\Http\Controllers\Members\RoleWorkController;
use App\SocialHq\Http\Controllers\Members\TeamMemberController;
use App\SocialHq\Http\Controllers\Members\UpgradeRolesController;
use Illuminate\Support\Facades\Route;

Route::post('members', [TeamMemberController::class, 'store'])->name('members.store');
Route::get('members/{user}/work', [TeamMemberController::class, 'work'])->whereUuid('user')->name('members.work');
Route::delete('members/upgrade-roles', [UpgradeRolesController::class, 'destroy'])->name('members.upgrade-roles.destroy');
Route::post('invites/{invite}/resend', [InviteResendController::class, 'store'])
    ->whereUuid('invite')
    ->middleware('throttle:10,1')
    ->name('invites.resend');
Route::get('roles/{role}/work', [RoleWorkController::class, 'show'])->whereUuid('role')->name('roles.work');
