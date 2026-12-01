<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Support\Str;

test('findByToken opens an invite by its link secret only', function () {
    $account = Account::factory()->create();
    $owner = User::factory()->create(['account_id' => $account->id]);
    $invite = Invite::factory()->create([
        'account_id' => $account->id,
        'invited_by' => $owner->id,
    ]);

    expect(Invite::findByToken($invite->token)?->id)->toBe($invite->id)
        ->and(Invite::findByToken($invite->token)?->token)->toBe($invite->token)
        ->and(Invite::findByToken($invite->id))->toBeNull()
        ->and($invite->fresh()->token_hash)->not->toBe($invite->token)
        ->and($invite->fresh()->toArray())->not->toHaveKey('token_hash');
});

test('findByToken returns null for an unknown, malformed or missing secret', function () {
    expect(Invite::findByToken(Str::random(Invite::TOKEN_LENGTH)))->toBeNull()
        ->and(Invite::findByToken('not a secret'))->toBeNull()
        ->and(Invite::findByToken(''))->toBeNull()
        ->and(Invite::findByToken(null))->toBeNull();
});

test('an invite lasts 14 days and a new secret gives it 14 more', function () {
    $invite = Invite::factory()->create();

    expect($invite->expires_at->isSameDay(now()->addDays(Invite::LIFETIME_DAYS)))->toBeTrue()
        ->and($invite->isOpen())->toBeTrue();

    $this->travel(Invite::LIFETIME_DAYS + 1)->days();

    expect($invite->isExpired())->toBeTrue()
        ->and(Invite::findOpenByToken($invite->token))->toBeNull()
        ->and(Invite::findByToken($invite->token)?->id)->toBe($invite->id);

    $old = $invite->token;
    $invite->issueToken();
    $invite->save();

    expect($invite->isOpen())->toBeTrue()
        ->and(Invite::findByToken($old))->toBeNull()
        ->and(Invite::findOpenByToken($invite->token)?->id)->toBe($invite->id);
});
