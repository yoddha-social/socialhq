<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\InviteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * An invitation to join one or more workspaces of an account.
 *
 * Social HQ (roles audit 2026-12-01, R-1): the link opens by a secret of its
 * own, sent only in the invite email and stored as a SHA-256 hash; the id is
 * never part of a link. An invite lasts LIFETIME_DAYS; "Resend" gives it a new
 * secret and date.
 *
 * @property string|null $token the secret, only on an instance that issued it or was found by it
 */
class Invite extends Model
{
    /** @use HasFactory<InviteFactory> */
    use HasFactory, HasUuids;

    /** How long an invite link works. */
    public const int LIFETIME_DAYS = 14;

    /** Length of the secret in an invite link. */
    public const int TOKEN_LENGTH = 48;

    /** The secret in clear, kept on this instance only (never saved). */
    private ?string $plainToken = null;

    protected $fillable = [
        'account_id',
        'invited_by',
        'email',
        'shq_role_id',
        'is_admin',
        'requires_approval',
        'workspaces',
        'accepted_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
            'requires_approval' => 'boolean',
            'workspaces' => 'array',
            'accepted_at' => 'datetime',
            'expires_at' => 'datetime',
            'expiry_recorded_at' => 'datetime',
        ];
    }

    /**
     * Gives the invite a new secret and a new expiry (not saved). Returns the
     * secret, which goes in the invite email and nowhere else.
     */
    public function issueToken(): string
    {
        $token = Str::random(self::TOKEN_LENGTH);

        $this->forceFill([
            'token_hash' => self::hashToken($token),
            'expires_at' => now()->addDays(self::LIFETIME_DAYS),
            'expiry_recorded_at' => null,
        ]);
        $this->plainToken = $token;

        return $token;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The invite a link's secret opens, whatever its state (accepted,
     * expired); null for anything else. The found instance keeps the secret,
     * so links to it can be built again.
     */
    public static function findByToken(?string $token): ?self
    {
        if (! is_string($token) || ! preg_match('/^[A-Za-z0-9]{'.self::TOKEN_LENGTH.'}$/', $token)) {
            return null;
        }

        $invite = self::query()->where('token_hash', self::hashToken($token))->first();
        $invite?->rememberToken($token);

        return $invite;
    }

    /**
     * An invite a link's secret opens that still lets someone in: not
     * accepted and not expired.
     */
    public static function findOpenByToken(?string $token): ?self
    {
        $invite = self::findByToken($token);

        return $invite?->isOpen() ? $invite : null;
    }

    public function rememberToken(string $token): void
    {
        $this->plainToken = $token;
    }

    /**
     * The link's secret, when this instance knows it.
     */
    protected function token(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->plainToken);
    }

    public function isExpired(): bool
    {
        return $this->accepted_at === null && $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && ! $this->isExpired();
    }

    /**
     * Invites not accepted whose link no longer works.
     *
     * @param  Builder<self>  $query
     */
    public function scopeExpired(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNotNull('expires_at')->where('expires_at', '<=', now());
    }

    /**
     * Links open by their secret (`{invite:token}`); every other route finds an invite by its id.
     */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        if ($field === 'token') {
            return self::findByToken(is_string($value) ? $value : null);
        }

        return parent::resolveRouteBinding($value, $field);
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value === null ? null : Str::lower($value),
        );
    }

    public function scopeForEmail(Builder $query, string $email): void
    {
        $query->where('email', Str::lower($email));
    }

    public function isFor(?string $email): bool
    {
        return $email !== null && Str::lower($this->email) === Str::lower($email);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
