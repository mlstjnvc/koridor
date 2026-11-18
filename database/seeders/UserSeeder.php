<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Creates the initial player accounts with random credentials.
 *
 * Passwords are only ever visible here: they are printed once and written to
 * storage/app/seeded-credentials.txt (gitignored, mode 0600). Re-running the
 * seeder never touches existing accounts, so credentials stay stable.
 */
class UserSeeder extends Seeder
{
    public const USER_COUNT = 4;

    public const EMAIL_DOMAIN = 'trio-fantasticus.test';

    public static function credentialsPath(): string
    {
        return storage_path('app/seeded-credentials.txt');
    }

    public function run(): void
    {
        $existing = User::query()->count();

        if ($existing >= self::USER_COUNT) {
            $this->command?->info("Users already seeded ({$existing}); credentials unchanged. See ".self::credentialsPath());

            return;
        }

        $credentials = [];

        for ($i = $existing; $i < self::USER_COUNT; $i++) {
            $email = Str::lower(Str::random(8)).'@'.self::EMAIL_DOMAIN;
            $password = Str::password(16, symbols: false);

            User::query()->forceCreate([
                'name' => 'Player '.($i + 1),
                'email' => $email,
                'password' => $password, // hashed by the model's cast
                'email_verified_at' => now(),
            ]);

            $credentials[] = [$email, $password];
        }

        $this->writeCredentials($credentials);

        $this->command?->warn('Seeded user credentials (shown once, also saved to '.self::credentialsPath().'):');
        $this->command?->table(['Email', 'Password'], $credentials);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $credentials
     */
    private function writeCredentials(array $credentials): void
    {
        $path = self::credentialsPath();
        $lines = array_map(fn (array $c) => "{$c[0]}\t{$c[1]}", $credentials);

        File::append($path, implode(PHP_EOL, $lines).PHP_EOL);
        File::chmod($path, 0600);
    }
}
