<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row per voter per timed-out turn (approve | decline). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('turn_extension_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_match_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('turn');
            $table->string('side', 5);           // the voter's side
            $table->foreignId('user_id')->constrained();
            $table->string('decision', 10);      // VoteDecision
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['game_match_id', 'turn', 'side']); // one vote per voter per timeout
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turn_extension_votes');
    }
};
