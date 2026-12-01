<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Roles audit 2026-12-01 (R-1, R-7). An invite opens by a secret of its own,
 * sent only in the invite email, and lasts 14 days; one address may hold an
 * invite per brand.
 *
 * - `token_hash`: SHA-256 of the secret. The secret itself is never stored.
 * - `expires_at`: when the link stops working ("Resend" gives a new secret
 *   and a new date).
 * - `expiry_recorded_at`: when the access history noted the expiry
 *   (`socialhq:invites:expired`).
 * - TryPost's unique (email, account) becomes one pending invite per address
 *   and brand (an invite is made for one brand), so someone who joined one
 *   brand, or has an invite waiting there, can be invited to another.
 *
 * Pending invites from before get a secret nobody holds and a fresh expiry:
 * their old links (the invite id) stop working, and whoever manages members
 * resends them from Settings › Members.
 */
return new class extends Migration
{
    private const LIFETIME_DAYS = 14;

    private const PENDING_INDEX = 'invites_pending_email_workspace_unique';

    public function up(): void
    {
        Schema::table('invites', function (Blueprint $table) {
            $table->string('token_hash', 64)->nullable()->unique()->after('email');
            $table->timestamp('expires_at')->nullable()->after('accepted_at');
            $table->timestamp('expiry_recorded_at')->nullable()->after('expires_at');
            $table->dropUnique(['email', 'account_id']);
            $table->index(['account_id', 'email']);
        });

        // An expression index: the query builder has none (PostgreSQL only, AGENTS.md "Database engines").
        DB::statement('CREATE UNIQUE INDEX '.self::PENDING_INDEX.' ON invites (account_id, email, (workspaces->>0)) WHERE accepted_at IS NULL');

        $expiresAt = now()->addDays(self::LIFETIME_DAYS);

        DB::table('invites')->whereNull('accepted_at')->orderBy('id')->select('id')->chunk(200, function ($invites) use ($expiresAt): void {
            foreach ($invites as $invite) {
                DB::table('invites')->where('id', $invite->id)->update([
                    'token_hash' => hash('sha256', Str::random(48)),
                    'expires_at' => $expiresAt,
                ]);
            }
        });
    }

    /**
     * Fails when one address holds invites in two brands of a company, which
     * TryPost's unique rule can't hold: delete one of them first.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::PENDING_INDEX);

        Schema::table('invites', function (Blueprint $table) {
            $table->dropIndex(['account_id', 'email']);
            $table->dropUnique(['token_hash']);
            $table->dropColumn(['token_hash', 'expires_at', 'expiry_recorded_at']);
            $table->unique(['email', 'account_id']);
        });
    }
};
