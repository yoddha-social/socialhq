<?php

declare(strict_types=1);

namespace App\SocialHq\Plan;

/**
 * What someone wants to do in planning, each one check in PlanAccess:
 *
 * - View: open the plan, items, the production board, events and creative
 *   files. Comes with membership.
 * - Manage: "Manage the plan" (add, move, drop and delete items, accept AI
 *   suggestions, the AI month draft, goals, sending the plan for review,
 *   assigning owners and designers, starting a brief). Covers every item.
 * - Copy: "Write copy" on an item: on any item with Manage, else only on
 *   items the person owns.
 * - Creative: "Work on creatives" on an item's brief: on any brief with
 *   Manage, else only on briefs assigned to the person.
 * - Approve: "Approve plan work" (the plan, copy, creatives, event dates),
 *   never through an agent.
 * - Comment: "Comment" on an item's thread.
 */
enum PlanWork: string
{
    case View = 'view';
    case Manage = 'manage';
    case Copy = 'copy';
    case Creative = 'creative';
    case Approve = 'approve';
    case Comment = 'comment';
}
