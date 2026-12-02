<?php

declare(strict_types=1);

namespace App\SocialHq\Signup;

use App\Models\Account;
use App\Models\Invite;
use App\Models\User;
use App\SocialHq\Companies\Company;
use App\SocialHq\Companies\CompanyAccess;
use App\SocialHq\Companies\CompanyRequests;
use App\SocialHq\Companies\CompanyStatus;
use App\SocialHq\Support\PerRequest;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Who may sign up without an invite (config socialhq.signup), and which
 * account they join. Self-hosted only: the SaaS mode keeps upstream's open
 * registration with an account per person.
 */
final class SignupRules
{
    /**
     * Mail providers anyone can get an address at. Listing one as a sign-up
     * domain would open sign-up to everybody, so they are ignored.
     */
    public const PUBLIC_DOMAINS = [
        'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com',
        'yahoo.com', 'ymail.com', 'icloud.com', 'me.com', 'mac.com', 'aol.com', 'proton.me',
        'protonmail.com', 'gmx.com', 'gmx.net', 'mail.com', 'zoho.com', 'yandex.com', 'qq.com',
    ];

    /**
     * @return list<string>
     */
    public static function domains(): array
    {
        return collect(config('socialhq.signup.domains', []))
            ->map(fn (string $domain): string => Str::lower(ltrim(trim($domain), '@')))
            ->filter(fn (string $domain): bool => $domain !== '' && ! in_array($domain, self::PUBLIC_DOMAINS, true))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public static function emails(): array
    {
        return collect(config('socialhq.signup.emails', []))
            ->map(fn (string $email): string => Str::lower(trim($email)))
            ->filter(fn (string $email): bool => $email !== '')
            ->unique()
            ->values()
            ->all();
    }

    public static function isOpen(): bool
    {
        if (! config('trypost.self_hosted') || (self::domains() === [] && self::emails() === [])) {
            return false;
        }

        if (self::account() === null) {
            self::warnNoAccount();

            return false;
        }

        return true;
    }

    public static function allows(?string $email): bool
    {
        if (! self::isOpen() || blank($email)) {
            return false;
        }

        $email = Str::lower(trim($email));

        return in_array($email, self::emails(), true)
            || in_array(Str::after($email, '@'), self::domains(), true);
    }

    /**
     * Validation rule for the register form's email on a self-hosted
     * install: without an open invite, only allowed emails pass. The
     * caller's invite is the one the email is checked against (posted, or
     * kept in the session: RegisterRequest::invite()), never a session
     * invite on its own. Put it before `unique` with `bail`.
     *
     * @param  Closure(): bool  $hasInvite
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    public static function allowListRule(Closure $hasInvite): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($hasInvite): void {
            if (! config('trypost.self_hosted') || $hasInvite()) {
                return;
            }

            if (! self::allows(is_string($value) ? $value : null)) {
                $fail(__('socialhq.signup.not_allowed'));
            }
        };
    }

    /**
     * The account people who sign up join: the account the configured owner
     * owns, or else the oldest account that owns a workspace. Every invited
     * person has an empty account of their own until they accept, so "the
     * only account" rarely exists. With company requests on, several
     * companies may own workspaces, so the owner must be configured. Where
     * companies are required, only an approved company takes sign-ups.
     * Looked up once per web request (never cached in a queue worker or
     * command, where one request object lives for hours).
     */
    public static function account(): ?Account
    {
        $owner = Str::lower(trim((string) config('socialhq.signup.account_owner')));
        $request = request();

        if ($request->route() === null) {
            return self::findAccount($owner);
        }

        $key = "socialhq.signup.account:{$owner}";

        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, self::findAccount($owner));
        }

        return $request->attributes->get($key);
    }

    private static function findAccount(string $owner): ?Account
    {
        if ($owner === '' && CompanyRequests::enabled()) {
            return null;
        }

        return Account::query()
            ->when(
                $owner !== '',
                fn (Builder $accounts) => $accounts->whereIn('owner_id', self::usersWithEmail($owner)->select('id')),
                fn (Builder $accounts) => $accounts->whereHas('workspaces'),
            )
            ->when(CompanyAccess::companiesRequired(), fn (Builder $accounts) => $accounts->whereIn(
                'id',
                Company::query()->where('status', CompanyStatus::Approved)->select('account_id'),
            ))
            ->oldest()
            ->oldest('id')
            ->first();
    }

    /**
     * Whether the session carries an open invite (an invite link opened
     * before signing up). A deleted or already accepted invite does not count.
     */
    public static function hasSessionInvite(): bool
    {
        $request = request();

        if (! $request->hasSession()) {
            return false;
        }

        $token = (string) $request->session()->get('pending_invite_token');

        return PerRequest::remember('session-invite:'.Invite::hashToken($token), fn (): bool => self::isOpenInvite(Invite::findByToken($token)));
    }

    /**
     * An invite that still lets someone in: it exists, nobody accepted it
     * yet and its link hasn't expired.
     */
    public static function isOpenInvite(?Invite $invite): bool
    {
        return $invite !== null && $invite->isOpen();
    }

    /**
     * The account a self sign-up (the register form or Google/GitHub with
     * no invite, as their controllers tell CreateUser) joins instead of
     * getting its own. Never asked for invites or users created by commands.
     */
    public static function accountToJoin(?string $email): ?Account
    {
        return self::allows($email) ? self::account() : null;
    }

    /**
     * Users with this email, whatever its case (Google and GitHub may send
     * capitals). LIKE wildcards in the address are escaped, so "a_b@" never
     * matches "axb@".
     *
     * @return Builder<User>
     */
    private static function usersWithEmail(string $email): Builder
    {
        $pattern = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $email);

        return User::query()->whereLike('email', $pattern);
    }

    /**
     * The sign-up lists are set, but no account can take the people who sign
     * up: sign-up stays closed, and the log says why (at most once an hour).
     */
    private static function warnNoAccount(): void
    {
        if (Cache::add('socialhq:signup:no-account-warning', true, now()->addHour())) {
            Log::warning('Social HQ sign-up is closed: SOCIALHQ_SIGNUP_DOMAINS or SOCIALHQ_SIGNUP_EMAILS is set, but there is no account to join. Set SOCIALHQ_SIGNUP_ACCOUNT_OWNER to the email of the person who owns the account (required while company requests are on; where companies are required, its company must be approved).');
        }
    }
}
