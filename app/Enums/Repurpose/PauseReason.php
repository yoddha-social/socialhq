<?php

declare(strict_types=1);

namespace App\Enums\Repurpose;

enum PauseReason: string
{
    case SourceRemoved = 'source_removed';
    case SourceUnavailable = 'source_unavailable';
    case NoDestinations = 'no_destinations';
    // Social HQ (roles audit R-20): its creator left or lost "Manage repurposes" (AutomationAccess).
    case CreatorAccess = 'creator_access';
}
