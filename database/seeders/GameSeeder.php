<?php

namespace Database\Seeders;

use App\Models\Game;
use Illuminate\Database\Seeder;

/** The single game room for now. Safe to re-run. */
class GameSeeder extends Seeder
{
    public function run(): void
    {
        Game::query()->firstOrCreate(
            ['slug' => 'luzeri-pobedjuju'],
            ['name' => 'Luzeri pobedjuju', 'is_active' => true, 'turn_seconds' => (int) config('game.turn_seconds')],
        );
    }
}
