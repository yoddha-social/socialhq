<?php

declare(strict_types=1);

namespace Tests\Feature\SocialHq\Access\Support;

use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Server\Testing\TestResponse as McpResponse;

/**
 * How one request of the permission table went: an HTTP status, or the
 * errors of an MCP tool call. "Allowed" is a success, a redirect or a
 * validation error (the request got past every check of who may); "refused"
 * is a 403 (or what the row names, such as a 404 where the workspace hides
 * the thing), or a tool error that says the caller may not.
 */
final readonly class Outcome
{
    /**
     * @param  list<string>  $errors
     */
    private function __construct(
        public string $what,
        public ?int $status,
        public array $errors,
        public string $body,
    ) {}

    public static function fromHttp(TestResponse $response, string $what): self
    {
        return new self($what, $response->getStatusCode(), [], Str::limit((string) $response->getContent(), 400));
    }

    public static function fromMcp(McpResponse $response, string $what, Workspace $workspace): self
    {
        if (! McpResponse::hasMacro('permissionErrors')) {
            McpResponse::macro('permissionErrors', fn (): array => $this->errors());
        }

        /** @var list<string> $errors */
        $errors = $response->permissionErrors();

        return new self($what, null, $errors, implode(' | ', $errors));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function allowed(array $row): bool
    {
        if ($this->status === null) {
            return collect($this->errors)->every(fn (string $error): bool => ! self::isRefusal($error)
                && ! Str::contains($error, 'not found', ignoreCase: true)
                && collect($row['allow_errors'] ?? [true])->contains(fn (mixed $allowed): bool => $allowed === true || Str::contains($error, (string) $allowed)));
        }

        return ($this->status >= 200 && $this->status < 400)
            || $this->status === 422
            || in_array($this->status, $row['allow'] ?? [], true);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function refused(array $row): bool
    {
        if ($this->status === null) {
            return $this->errors !== [] && collect($this->errors)->contains(fn (string $error): bool => self::isRefusal($error));
        }

        return in_array($this->status, $row['refused'] ?? [403], true);
    }

    public function describe(): string
    {
        return $this->status === null
            ? "{$this->what}: ".($this->errors === [] ? 'no error' : "tool error: {$this->body}")
            : "{$this->what}: HTTP {$this->status} {$this->body}";
    }

    /**
     * Whether an MCP tool error says the caller may not: the gate's own
     * message, a role's refusal (socialhq_roles.denied) or an agent's.
     */
    public static function isRefusal(string $error): bool
    {
        static $patterns = null;

        $patterns ??= collect([
            (new AuthorizationException)->getMessage(),
            ...array_values(Arr::dot((array) trans('socialhq_roles.denied'))),
            trans('socialhq.agents.repurposes_read_only'),
            trans('socialhq.agents.admin_settings'),
        ])->filter(fn (mixed $message): bool => is_string($message) && $message !== '')
            ->map(fn (string $message): string => '/^'.preg_replace('/\\\\:[a-z_]+/', '.*', preg_quote($message, '/')).'$/su')
            ->all();

        return collect($patterns)->contains(fn (string $pattern): bool => preg_match($pattern, trim($error)) === 1);
    }
}
