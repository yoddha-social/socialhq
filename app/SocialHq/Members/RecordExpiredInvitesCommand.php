<?php

declare(strict_types=1);

namespace App\SocialHq\Members;

use App\Actions\Invite\ResolveInviteWorkspaces;
use App\Models\Invite;
use App\SocialHq\Access\AccessLog;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Notes in the access history each invite whose link stopped working (roles
 * audit 2026-12-01, R-27). Invites last Invite::LIFETIME_DAYS; an expired one
 * stays on Settings › Members, marked, with "Resend". Each expiry is noted
 * once (`expiry_recorded_at`); a resend clears the mark with the new date.
 */
class RecordExpiredInvitesCommand extends Command
{
    protected $signature = 'socialhq:invites:expired';

    protected $description = 'Note expired invites in the access history';

    public function handle(): int
    {
        $count = 0;

        Invite::query()->expired()->whereNull('expiry_recorded_at')->chunkById(200, function (Collection $invites) use (&$count): void {
            foreach ($invites as $invite) {
                $role = InviteAccess::roleOf($invite);

                foreach (ResolveInviteWorkspaces::execute($invite) as $workspace) {
                    AccessLog::inviteExpired($workspace, $invite, $role);
                }

                $invite->forceFill(['expiry_recorded_at' => now()])->save();
                $count++;
            }
        });

        $this->info("Expired invites noted: {$count}.");

        return self::SUCCESS;
    }
}
