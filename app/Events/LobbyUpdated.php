<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something the lobby or a waiting room shows has changed (match opened, seat taken,
 * match started or finished). Clients reload their page props; no data is sent.
 */
class LobbyUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public readonly string $gameSlug) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('lobby')];
    }

    public function broadcastAs(): string
    {
        return 'lobby.updated';
    }

    /** @return array{game: string} */
    public function broadcastWith(): array
    {
        return ['game' => $this->gameSlug];
    }
}
