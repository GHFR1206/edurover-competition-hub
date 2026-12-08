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
 * A robot reported a physical event. Judges assigned to the arena get it live
 * so the queue on their dashboard fills without a manual refresh.
 */
class AchievementProposed implements ShouldBroadcast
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
        return 'achievement.proposed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'event_id' => $this->event->uuid,
            'run_id' => $this->event->run?->uuid,
            'team' => $this->event->run?->team?->name,
            'label' => $this->event->label,
            'sensor' => $this->event->sensor,
            'value' => $this->event->value,
            'sequence' => $this->event->sequence,
            'status' => $this->event->status->value,
            'received_at' => $this->event->received_at?->toIso8601String(),
        ];
    }
}
