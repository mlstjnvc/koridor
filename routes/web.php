<?php

use App\Http\Controllers\GameController;
use App\Http\Controllers\LobbyController;
use App\Http\Controllers\Matches\ExtensionVoteController;
use App\Http\Controllers\Matches\MatchController;
use App\Http\Controllers\Matches\MoveController;
use Illuminate\Support\Facades\Route;

// Guests are sent to /login by the auth middleware on the lobby.
Route::redirect('/', '/lobby')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('lobby', LobbyController::class)->name('lobby');
    // Kept so old links and the starter kit's post-verification redirects still land somewhere.
    Route::redirect('dashboard', '/lobby')->name('dashboard');

    Route::get('games/{game}', [GameController::class, 'show'])->name('games.show');
    Route::post('games/{game}/matches', [GameController::class, 'startMatch'])->name('games.matches.store');

    Route::get('matches/{match}', [MatchController::class, 'show'])->name('matches.show');
    Route::post('matches/{match}/join', [MatchController::class, 'join'])->name('matches.join');
    Route::post('matches/{match}/abandon', [MatchController::class, 'abandon'])->name('matches.abandon');
    Route::post('matches/{match}/moves', MoveController::class)->name('matches.moves.store');
    Route::post('matches/{match}/extension-votes', ExtensionVoteController::class)->name('matches.extension-votes.store');
});

require __DIR__.'/settings.php';
