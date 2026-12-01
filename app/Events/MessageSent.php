<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Str;

/** A chat message, pushed live to the other members' inbox channels (Reverb or the school's own service). */
class MessageSent implements ShouldBroadcastNow
{
    /** @param list<int> $recipients */
    public function __construct(public Message $message, public string $sender, public array $recipients) {}

    public function broadcastOn(): array
    {
        return array_map(fn ($id) => new PrivateChannel('chat.user.'.$id), $this->recipients);
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        $m = $this->message;

        return ['conversation_id' => $m->conversation_id, 'id' => $m->id, 'from' => $this->sender, 'preview' => Str::limit(strtok($m->body, "\n") ?: '', 80), 'time' => $m->created_at->format('M j, g:i A')];
    }
}
