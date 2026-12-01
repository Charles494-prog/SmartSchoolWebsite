<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Each person's own chat inbox: new messages for them arrive here.
Broadcast::channel('chat.user.{id}', fn (User $user, int $id) => $user->id === $id);

// One conversation (typing indicator). Only its members may listen.
Broadcast::channel('conversation.{conversation}', fn (User $user, Conversation $conversation) => $conversation->users()->whereKey($user->id)->exists());
