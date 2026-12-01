<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Repurpose\PublishMode;
use App\Enums\Repurpose\SourceFormat;
use App\Enums\Repurpose\Status;
use App\Models\Repurpose;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Repurpose>
 */
class RepurposeFactory extends Factory
{
    protected $model = Repurpose::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            // Social HQ: made by the workspace's owner, a member who may run it (a repurpose of
            // someone outside its workspace pauses, roles audit R-20).
            'user_id' => fn (array $attributes): ?string => Workspace::query()->find($attributes['workspace_id'])?->user_id,
            'source_social_account_id' => SocialAccount::factory(),
            'source_format' => SourceFormat::Reel,
            'publish_mode' => PublishMode::Publish,
            'destinations' => [],
            'status' => Status::Draft,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Status::Active,
            'activated_at' => now(),
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Status::Paused,
            'activated_at' => now()->subDay(),
        ]);
    }

    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Status::Disabled,
        ]);
    }
}
