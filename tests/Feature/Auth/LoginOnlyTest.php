<?php

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    // Keep the real storage/app/seeded-credentials.txt untouched.
    $this->storage = sys_get_temp_dir().'/koridor-test-'.uniqid();
    File::ensureDirectoryExists($this->storage.'/app');
    $this->app->useStoragePath($this->storage);
});

afterEach(fn () => File::deleteDirectory($this->storage));

/** @return list<array{0: string, 1: string}> */
function seededCredentials(): array
{
    return array_map(
        fn (string $line) => explode("\t", $line),
        file(UserSeeder::credentialsPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
    );
}

test('registration routes do not exist', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'x', 'email' => 'x@example.com', 'password' => 'password', 'password_confirmation' => 'password',
    ])->assertNotFound();

    expect(User::count())->toBe(0);
});

test('root redirects guests to login', function () {
    $this->get('/')->assertRedirect('/lobby');
    $this->get('/lobby')->assertRedirect(route('login'));
});

test('login page has no sign up link', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('Sign up');
});

test('seeder creates four verified users with unique random credentials', function () {
    $this->seed(UserSeeder::class);

    $credentials = seededCredentials();

    expect(User::count())->toBe(4)
        ->and($credentials)->toHaveCount(4)
        ->and(array_unique(array_column($credentials, 0)))->toHaveCount(4)
        ->and(array_unique(array_column($credentials, 1)))->toHaveCount(4)
        ->and(User::whereNull('email_verified_at')->count())->toBe(0)
        ->and(substr(sprintf('%o', fileperms(UserSeeder::credentialsPath())), -4))->toBe('0600');

    foreach ($credentials as [$email, $password]) {
        expect($email)->toEndWith('@'.UserSeeder::EMAIL_DOMAIN)
            ->and(strlen($password))->toBe(16)
            // stored hashed, never in plain text
            ->and(User::where('email', $email)->value('password'))->not->toBe($password);
    }
});

test('every seeded user can log in and out', function () {
    $this->seed(UserSeeder::class);

    foreach (seededCredentials() as [$email, $password]) {
        $this->post(route('login.store'), ['email' => $email, 'password' => $password])
            ->assertRedirect(route('lobby', absolute: false));
        $this->assertAuthenticatedAs(User::where('email', $email)->first());

        $this->post(route('logout'));
        $this->assertGuest();
    }
});

test('re-running the seeder keeps existing accounts and credentials', function () {
    $this->seed(UserSeeder::class);
    $before = User::orderBy('id')->pluck('password', 'email')->all();

    $this->seed(UserSeeder::class);

    expect(User::orderBy('id')->pluck('password', 'email')->all())->toBe($before)
        ->and(seededCredentials())->toHaveCount(4);
});
