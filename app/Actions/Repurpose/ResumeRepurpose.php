<?php

declare(strict_types=1);

namespace App\Actions\Repurpose;

use App\Enums\Repurpose\PauseReason;
use App\Enums\Repurpose\Status;
use App\Models\Repurpose;
use App\Models\User;
use App\Support\Repurpose\RepurposeTransition;

class ResumeRepurpose
{
    /**
     * Social HQ (roles audit R-20): a repurpose paused because its creator left
     * or lost "Manage repurposes" runs as the person who resumes it ($by).
     */
    public static function execute(Repurpose $repurpose, ?User $by = null): Repurpose
    {
        return RepurposeTransition::apply(
            $repurpose,
            [Status::Paused],
            __('repurposes.errors.only_paused_resumes'),
            function (Repurpose $locked) use ($by): void {
                ActivateRepurpose::assertSourceUsable($locked);
                ActivateRepurpose::assertHasUsableDestination($locked);
                ActivateRepurpose::assertDestinationsCarryRequiredMeta($locked);

                if ($by !== null && $locked->paused_reason === PauseReason::CreatorAccess) {
                    $locked->forceFill(['user_id' => $by->id]);
                }

                $locked->update([
                    'status' => Status::Active,
                    'activated_at' => $locked->paused_reason !== null ? now() : ($locked->activated_at ?? now()),
                    'paused_reason' => null,
                    'next_poll_at' => null,
                ]);
            },
        );
    }
}
