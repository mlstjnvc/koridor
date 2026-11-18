<?php

use App\Enums\EndReason;
use App\Enums\MatchStatus;
use App\Models\GameMatch;
use App\Models\User;
use Database\Seeders\GameSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

test('it frees the game slot and prints three working E2E logins', function () {
    $this->seed(GameSeeder::class);
    $open = GameMatch::factory()->inProgress(2)->create(['game_id' => 1]);
    $player = User::factory()->create(['email' => 'real@player.test']);
    $playerHash = $player->password;

    Artisan::call('e2e:prepare');
    $out = json_decode(trim(Artisan::output()), true);

    expect($out['game'])->toBe('luzeri-pobedjuju')
        ->and($out['users'])->toHaveCount(3)
        ->and($open->refresh()->status)->toBe(MatchStatus::Finished)
        ->and($open->end_reason)->toBe(EndReason::Abandoned)
        ->and($player->refresh()->password)->toBe($playerHash); // real players untouched

    foreach ($out['users'] as ['email' => $email, 'password' => $password]) {
        $user = User::where('email', $email)->sole();
        expect(Hash::check($password, $user->password))->toBeTrue()
            ->and($user->email_verified_at)->not->toBeNull();
    }
});

test('running it again rotates the E2E passwords without duplicating accounts', function () {
    Artisan::call('e2e:prepare');
    $first = json_decode(trim(Artisan::output()), true)['users'][0]['password'];
    Artisan::call('e2e:prepare');
    $second = json_decode(trim(Artisan::output()), true)['users'][0]['password'];

    expect($second)->not->toBe($first)
        ->and(User::where('email', 'like', '%@e2e.test')->count())->toBe(3);
});

test('it refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('e2e:prepare')->assertFailed();

    expect(User::where('email', 'like', '%@e2e.test')->count())->toBe(0);
});
