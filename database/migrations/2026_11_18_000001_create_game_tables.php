<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * games         — persistent rooms (e.g. "Luzeri pobedjuju"); listed in the lobby when active.
 * game_matches  — one play-through of a game; holds the engine state as JSON.
 * match_players — who sits on which side. Pass-and-play: one user on every side.
 * match_moves   — append-only log, one row per turn (moves and passes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('turn_seconds')->default(30);
            $table->timestamps();
        });

        Schema::create('game_matches', function (Blueprint $table) {
            $table->id();
            // RESTRICT, not CASCADE: MySQL forbids cascading FKs on a base column of a stored
            // generated column (open_game_id below). Games are permanent rooms anyway.
            $table->foreignId('game_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->string('mode', 20);                 // MatchMode
            $table->string('status', 20)->index();      // MatchStatus
            $table->unsignedTinyInteger('player_count');
            $table->json('state')->nullable();          // GameState::toArray(); null until started
            $table->unsignedInteger('version')->default(0);
            $table->string('current_side', 5)->nullable();
            $table->string('winner_side', 5)->nullable();
            $table->timestamp('turn_deadline_at')->nullable();
            $table->timestamp('vote_deadline_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            // At most one unfinished match per game, enforced by the database:
            // the column holds game_id while unfinished and NULL afterwards (NULLs never collide).
            $table->unsignedBigInteger('open_game_id')
                ->nullable()
                ->storedAs("CASE WHEN status <> 'finished' THEN game_id END")
                ->unique();
        });

        Schema::create('match_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_match_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('side', 5);                  // Side
            $table->timestamps();

            $table->unique(['game_match_id', 'side']);
            $table->index('user_id');
        });

        Schema::create('match_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_match_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('turn');
            $table->string('side', 5);
            $table->string('type', 10);                 // MoveType: pawn | wall | pass
            $table->string('notation', 4)->nullable();  // "e5" or "e3h"; null for passes
            $table->string('reason', 30)->nullable();   // why a pass happened
            $table->foreignId('user_id')->nullable()->constrained(); // null for automatic passes
            $table->timestamp('created_at')->useCurrent();

            // One entry per turn: a second write for the same turn is a bug or a race.
            $table->unique(['game_match_id', 'turn']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_moves');
        Schema::dropIfExists('match_players');
        Schema::dropIfExists('game_matches');
        Schema::dropIfExists('games');
    }
};
