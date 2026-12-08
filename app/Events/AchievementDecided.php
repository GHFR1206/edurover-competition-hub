<?php

namespace App\Events;

use App\Models\AchievementEvent;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An achievement event changed status (majority reached, tied, or decided by
 * the Chief Judge). The judge dashboard and the arena staff reload on it.
 */
class AchievementDecided implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AchievementEvent $event) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("arena.{$this->event->arena_id}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'achievement.decided';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'event_id' => $this->event->uuid,
            'run_id' => $this->event->run?->uuid,
            'status' => $this->event->status->value,
            'label' => $this->event->status->label(),
            'score_object_id' => $this->event->score_object_id,
            'decided_at' => $this->event->decided_at?->toIso8601String(),
        ];
    }
}
