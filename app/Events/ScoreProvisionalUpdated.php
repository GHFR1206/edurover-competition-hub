<?php

namespace App\Events;

use App\Models\Run;
use App\Models\Score;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The provisional total of a run changed.
 *
 * Deliberately **private**: a provisional value must never reach the public
 * leaderboard (that only shows a category after the Chief Judge publishes it).
 * Only the run's arena staff and the owning coach's school may listen.
 */
class ScoreProvisionalUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Run $run, public Score $score) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel("team.{$this->run->team_id}")];

        if ($this->run->arena_id) {
            $channels[] = new PrivateChannel("arena.{$this->run->arena_id}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'score.provisional';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'run_id' => $this->run->uuid,
            'team_id' => $this->run->team_id,
            'category_id' => $this->run->category_id,
            'total' => $this->score->effectiveTotal(),
            'computed_total' => (int) $this->score->total,
            'updated_at' => now()->toIso8601String(),
        ];
    }
}
