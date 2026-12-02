<?php

declare(strict_types=1);

namespace Tests\Feature\SocialHq\Access\Support;

use App\SocialHq\Access\Permission;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Mcp\Server\Tool;

/**
 * The permission table (tests/fixtures/socialhq/permission-table.php) and
 * the actions that need no switch (permission-allowlist.php), with the
 * datasets the three layers of roles audit R-6 run.
 *
 * An action is a route name (`app.*`, `socialhq.*`, `api.*`) or an MCP tool
 * (`mcp:<tool name>`), with `@variant` for a second row of the same action
 * (another fixture, such as someone else's plan item).
 */
final class PermissionTable
{
    private const string FIXTURES = __DIR__.'/../../../../fixtures/socialhq';

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $rows = null;

    /** @var array<string, string>|null */
    private static ?array $allowlist = null;

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function rows(): array
    {
        return self::$rows ??= require self::FIXTURES.'/permission-table.php';
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(string $action): array
    {
        return self::rows()[$action] ?? throw new InvalidArgumentException("No row for {$action} in the permission table.");
    }

    /**
     * What needs no switch, with why.
     *
     * @return array<string, string>
     */
    public static function allowlist(): array
    {
        return self::$allowlist ??= require self::FIXTURES.'/permission-allowlist.php';
    }

    /**
     * @return 'web'|'api'|'mcp'
     */
    public static function surface(string $action): string
    {
        return match (true) {
            str_starts_with($action, 'mcp:') => 'mcp',
            str_starts_with($action, 'api.') => 'api',
            default => 'web',
        };
    }

    /**
     * The route or tool name of an action, without its variant.
     */
    public static function routeName(string $action): string
    {
        return Str::before(Str::after($action, 'mcp:'), '@');
    }

    /**
     * @return class-string<Tool>
     */
    public static function toolClass(string $name): string
    {
        return self::tools()[$name] ?? throw new InvalidArgumentException("No MCP tool is named {$name}.");
    }

    /**
     * Every tool the MCP server has, hidden ones included, by name.
     *
     * @return array<string, class-string<Tool>>
     */
    public static function tools(): array
    {
        static $tools = null;

        return $tools ??= collect(PermissionScene::registeredTools())
            ->mapWithKeys(fn (string $tool): array => [app($tool)->name() => $tool])
            ->all();
    }

    /**
     * The switches an action needs: the row's, and "Manage API keys" for
     * every API key request (LoadWorkspaceFromToken).
     *
     * @return list<string>
     */
    public static function needs(string $action): array
    {
        $needs = self::row($action)['needs'] ?? [];

        if (self::surface($action) === 'api') {
            $needs = [Permission::ApiKeysManage, ...$needs];
        }

        return array_values(array_unique($needs));
    }

    /**
     * A set of switches with everything they need (Permission::needs()).
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function withNeeds(array $permissions): array
    {
        $held = [];
        $queue = $permissions;

        while ($queue !== []) {
            $permission = array_shift($queue);

            if (! in_array($permission, $held, true)) {
                $held[] = $permission;
                $queue = [...$queue, ...Permission::needs($permission)];
            }
        }

        return Permission::normalize($held);
    }

    /**
     * Every switch but these and what needs them.
     *
     * @param  list<string>  $without
     * @return list<string>
     */
    public static function allBut(array $without): array
    {
        $dropped = $without;

        do {
            $before = count($dropped);

            foreach (Permission::all() as $permission) {
                if (! in_array($permission, $dropped, true) && array_intersect(Permission::needs($permission), $dropped) !== []) {
                    $dropped[] = $permission;
                }
            }
        } while (count($dropped) !== $before);

        return array_values(array_diff(Permission::all(), $dropped));
    }

    /**
     * What each refusal case takes away: each switch the action needs, on
     * its own; nothing for an action no agent may do (it is refused even
     * with every switch).
     *
     * @return list<list<string>>
     */
    public static function refusals(string $action): array
    {
        if (isset(self::row($action)['never'])) {
            return [[]];
        }

        return array_map(fn (string $permission): array => [$permission], self::needs($action));
    }

    /**
     * One case per row of the table.
     *
     * @return array<string, array{0: string}>
     */
    public static function actions(): array
    {
        $actions = array_keys(self::rows());

        return array_combine($actions, array_map(fn (string $action): array => [$action], $actions));
    }
}
