<?php

declare(strict_types=1);

use App\SocialHq\Access\Permission;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\SocialHq\Access\Support\PermissionTable;

/**
 * Roles audit 2026-12-01, R-6 (inventory): every route of the app
 * (`app.*`, `socialhq.*`), of the REST API (`api.*`) and every tool of the
 * MCP server is either in the permission table, which says which switches it
 * needs and proves it (PermissionMatrixTest), or in the allowlist with the
 * reason it needs none. A new route or tool fails here until it is put in
 * one of them.
 */

/**
 * @return list<string>
 */
function inventoryRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->map(fn (RouteDefinition $route): ?string => $route->getName())
        ->filter(fn (?string $name): bool => $name !== null && Str::startsWith($name, ['app.', 'socialhq.', 'api.']))
        ->unique()
        ->values()
        ->all();
}

/**
 * @return list<string>
 */
function inventoryTools(): array
{
    return array_map(fn (string $name): string => "mcp:{$name}", array_keys(PermissionTable::tools()));
}

/**
 * Whether the table or the allowlist covers this route or tool.
 */
function inventoryClassified(string $action): bool
{
    $classified = collect([...array_keys(PermissionTable::rows()), ...array_keys(PermissionTable::allowlist())])
        ->map(fn (string $key): string => Str::before($key, '@'));

    return $classified->contains($action);
}

test('every route and MCP tool is in the permission table or the allowlist', function () {
    $unclassified = collect([...inventoryRoutes(), ...inventoryTools()])
        ->reject(fn (string $action): bool => inventoryClassified($action))
        ->values()
        ->all();

    expect($unclassified)->toBe([], 'Add these to tests/fixtures/socialhq/permission-table.php (the switches they need) or permission-allowlist.php (why they need none): '.implode(', ', $unclassified));
});

test('the table and the allowlist name only routes and tools that exist, each once', function () {
    $known = [...inventoryRoutes(), ...inventoryTools()];
    $rows = array_keys(PermissionTable::rows());
    $allowed = array_keys(PermissionTable::allowlist());

    $stale = collect([...$rows, ...$allowed])
        ->map(fn (string $key): string => Str::before($key, '@'))
        ->reject(fn (string $action): bool => in_array($action, $known, true))
        ->unique()
        ->values()
        ->all();

    expect($stale)->toBe([], 'No longer a route or tool: '.implode(', ', $stale))
        ->and(array_values(array_intersect($rows, $allowed)))->toBe([]);
});

test('every row names real switches and every allowlist entry says why', function () {
    foreach (PermissionTable::rows() as $action => $row) {
        foreach ($row['needs'] ?? [] as $permission) {
            expect(Permission::exists($permission))->toBeTrue("{$action} needs an unknown switch, {$permission}");
        }

        if (PermissionTable::surface($action) !== 'api') {
            expect(filled($row['needs'] ?? null) || filled($row['never'] ?? null))
                ->toBeTrue("{$action} needs no switch: move it to the allowlist with why");
        }
    }

    foreach (PermissionTable::allowlist() as $action => $reason) {
        expect(Str::of($reason)->trim()->length())->toBeGreaterThan(10, "{$action} needs a reason");
    }
});
