<?php

namespace App\Http\Controllers\Api;

use App\Events\ConversationUpdated;
use App\Events\MessageSent;
use App\Events\UnreadUpdated;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MessageController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'conversation_id' => 'required|exists:conversations,id',
            'body' => 'required|string',
        ]);

        $user = $request->user();

        $conversation = Conversation::with('users')
            ->findOrFail($request->conversation_id);

        if (! $conversation->users->contains($user->id)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $message = DB::transaction(function () use ($conversation, $user, $request) {

            $message = Message::create([
                'conversation_id' => $conversation->id,
                'user_id' => $user->id,
                'body' => $request->body,
                'type' => 'text',
            ]);

            $conversation->update([
                'last_message_id' => $message->id,
            ]);

            DB::table('conversation_user')
                ->where('conversation_id', $conversation->id)
                ->where('user_id', '!=', $user->id)
                ->increment('unread_count');

            return $message;
        });

        broadcast(new MessageSent($message))->toOthers();

        // 🔥 Update unread per user
        $members = DB::table('conversation_user')
            ->where('conversation_id', $conversation->id)
            ->get();

        foreach ($members as $member) {
            if ($member->user_id !== $user->id) {

                broadcast(new UnreadUpdated(
                    $member->user_id,
                    $conversation->id,
                    $member->unread_count
                ));

                broadcast(new ConversationUpdated($member->user_id));
            }
        }

        return response()->json([
            'message' => $message,
        ], 201);
    }
}
