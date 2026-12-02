<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Account;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invite>
 */
class InviteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'account_id' => Account::factory(),
            'invited_by' => User::factory(),
            'email' => fake()->unique()->safeEmail(),
            'workspaces' => [],
        ];
    }

    /**
     * Every invite has a link secret, readable as `$invite->token` on the
     * instance the factory returns. An expiry given to the factory stays.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (Invite $invite): void {
            if ($invite->token_hash !== null) {
                return;
            }

            $expiresAt = $invite->expires_at;
            $invite->issueToken();

            if ($expiresAt !== null) {
                $invite->expires_at = $expiresAt;
            }
        });
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subDay()]);
    }
}
