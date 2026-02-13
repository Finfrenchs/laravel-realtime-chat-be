<?php

namespace App\Http\Controllers\Api;

use App\Events\ConversationUpdated;
use App\Events\MessageRead;
use App\Events\UserStatusChanged;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConversationController extends Controller
{
    public function createPrivate(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        $authId = auth()->id();
        $otherUserId = $request->user_id;

        if ($authId == $otherUserId) {
            return response()->json(['message' => 'Invalid user'], 422);
        }

        // 🔎 Anti duplicate private conversation
        $existing = Conversation::where('type', 'private')
            ->whereHas('users', fn ($q) => $q->where('user_id', $authId))
            ->whereHas('users', fn ($q) => $q->where('user_id', $otherUserId))
            ->first();

        if ($existing) {
            return response()->json($existing);
        }

        $conversation = DB::transaction(function () use ($authId, $otherUserId) {

            $conversation = Conversation::create([
                'type' => 'private',
            ]);

            $conversation->users()->attach([
                $authId => [
                    'joined_at' => now(),
                    'unread_count' => 0,
                ],
                $otherUserId => [
                    'joined_at' => now(),
                    'unread_count' => 0,
                ],
            ]);

            return $conversation;
        });

        // 🔥 realtime update dashboard per user
        broadcast(new ConversationUpdated($authId));
        broadcast(new ConversationUpdated($otherUserId));

        return response()->json($conversation, 201);
    }

    // 🔥 Dashboard list
    public function index()
    {
        $user = auth()->user();

        $conversations = $user->conversations()
            ->with(['lastMessage.sender', 'users'])
            ->orderByDesc('last_message_id')
            ->get();

        return response()->json($conversations);
    }

    public function markAsRead($conversationId)
    {
        $user = auth()->user();

        // 🔒 Authorization check
        $isMember = $user->conversations()
            ->where('conversation_id', $conversationId)
            ->exists();

        if (! $isMember) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $lastMessageId = DB::table('messages')
            ->where('conversation_id', $conversationId)
            ->max('id');

        DB::transaction(function () use ($conversationId, $user, $lastMessageId) {

            DB::table('conversation_user')
                ->where('conversation_id', $conversationId)
                ->where('user_id', $user->id)
                ->update([
                    'unread_count' => 0,
                    'last_read_message_id' => $lastMessageId,
                ]);
        });

        broadcast(new MessageRead(
            $conversationId,
            $user->id,
            $lastMessageId
        ))->toOthers();

        return response()->json(['status' => 'ok']);
    }

    public function updateStatus(Request $request)
    {
        $request->validate([
            'is_online' => 'required|boolean',
        ]);

        $user = auth()->user();

        $user->update([
            'is_online' => $request->is_online,
            'last_seen_at' => $request->is_online ? null : now(),
        ]);

        broadcast(new UserStatusChanged(
            $user->id,
            $request->is_online
        ))->toOthers();

        return response()->json(['status' => 'updated']);
    }
}
