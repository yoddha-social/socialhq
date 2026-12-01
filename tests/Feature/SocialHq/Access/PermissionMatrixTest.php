<?php

declare(strict_types=1);

use App\SocialHq\Access\Permission;
use Tests\Feature\SocialHq\Access\Support\PermissionScene;
use Tests\Feature\SocialHq\Access\Support\PermissionTable;

/**
 * Roles audit 2026-12-01, R-6 (exactness): every action that needs a switch,
 * on the web, the REST API and the assistant, from the permission table
 * (tests/fixtures/socialhq/permission-table.php). Each row runs at least
 * twice, each time in a workspace of its own:
 *
 * - a custom role holding just the switches the action needs (and what they
 *   need) gets through: a success, a redirect or a validation error;
 * - a role holding every other switch is refused (a 403, or what the row
 *   names), once per switch the action needs;
 * - an action an agent may never do is refused even with every switch.
 */
test('an action lets through just the switches it needs and refuses every other role', function (string $action) {
    $row = PermissionTable::row($action);
    $failures = [];

    if (! isset($row['never'])) {
        $needs = PermissionTable::withNeeds(PermissionTable::needs($action));
        $outcome = (new PermissionScene($this))->attemptAs($needs, $action, $row);

        if (! $outcome->allowed($row)) {
            $failures[] = 'not let through with '.implode(', ', $needs).': '.$outcome->describe();
        }
    }

    foreach (PermissionTable::refusals($action) as $without) {
        $outcome = (new PermissionScene($this))->attemptAs($without === [] ? Permission::all() : PermissionTable::allBut($without), $action, $row);

        if (! $outcome->refused($row)) {
            $failures[] = ($without === [] ? 'not refused with every switch' : 'not refused without '.implode(' or ', $without)).': '.$outcome->describe();
        }
    }

    expect($failures)->toBe([]);
})->with(PermissionTable::actions());
