<?php

declare(strict_types=1);

namespace App\SocialHq\Access;

use ArrayObject;
use Closure;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\Request;

/**
 * Remembers "what may this person do in this workspace" (WorkspaceAccess)
 * while one web request is being handled, and while one queued job runs
 * (roles audit 2026-12-01, R-28): a plan page asked it 10 to 20 times.
 *
 * Nothing is remembered outside those two scopes (a test's own code between
 * requests, a console command), so a change made there is always seen. A
 * change inside a scope calls forget(): giving a role (Roles::assign), a
 * role's switches changing (Role saved or deleted), a member removed.
 *
 * The scopes are opened and closed by SocialHqServiceProvider: a request's
 * when its route matched until it was handled, a job's from JobProcessing to
 * the job's end (processed, failed or its exception).
 */
final class AccessMemo
{
    private const string REQUEST_KEY = 'socialhq.access-memo';

    /** @var array<string, ArrayObject<string, mixed>> open job scopes, innermost last */
    private static array $jobs = [];

    /**
     * @template T
     *
     * @param  Closure(): T  $resolve
     * @return T
     */
    public static function remember(string $key, Closure $resolve): mixed
    {
        $memo = self::current();

        if ($memo === null) {
            return $resolve();
        }

        if (! $memo->offsetExists($key)) {
            $memo[$key] = $resolve();
        }

        return $memo[$key];
    }

    /**
     * Drops every remembered answer of the open scopes.
     */
    public static function forget(): void
    {
        foreach (self::$jobs as $memo) {
            $memo->exchangeArray([]);
        }

        $memo = request()->attributes->get(self::REQUEST_KEY);

        if ($memo instanceof ArrayObject) {
            $memo->exchangeArray([]);
        }
    }

    public static function openRequest(Request $request): void
    {
        $request->attributes->set(self::REQUEST_KEY, new ArrayObject);
    }

    public static function closeRequest(Request $request): void
    {
        $request->attributes->remove(self::REQUEST_KEY);
    }

    /**
     * The key of a job's scope: its id, else the job object itself.
     */
    public static function jobKey(Job $job): string
    {
        return $job->uuid() ?? 'object:'.spl_object_id($job);
    }

    public static function openJob(string $id): void
    {
        self::$jobs[$id] = new ArrayObject;
    }

    public static function closeJob(string $id): void
    {
        unset(self::$jobs[$id]);
    }

    /**
     * @return ArrayObject<string, mixed>|null
     */
    private static function current(): ?ArrayObject
    {
        if (self::$jobs !== []) {
            return self::$jobs[array_key_last(self::$jobs)];
        }

        $memo = request()->attributes->get(self::REQUEST_KEY);

        return $memo instanceof ArrayObject ? $memo : null;
    }
}
