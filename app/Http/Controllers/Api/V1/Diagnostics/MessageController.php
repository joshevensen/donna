<?php

namespace App\Http\Controllers\Api\V1\Diagnostics;

use App\Diagnostics\MessageReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\IndexDiagnosticMessagesRequest;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class MessageController extends Controller
{
    /**
     * Messages, newest first, narrowed by date and by words in the body.
     * Pass `next_before` as `before` for the next page.
     */
    public function index(IndexDiagnosticMessagesRequest $request): JsonResponse
    {
        $limit = $request->integer('limit', 20);
        $timezone = config('donna.timezone');

        $messages = Message::query()
            ->select('messages.*')
            // Whether a reply (this one, or the one this message got) kept what retrieval considered.
            ->selectRaw('exists (select 1 from retrieval_snapshots where retrieval_snapshots.message_id = messages.id or retrieval_snapshots.message_id in (select replies.id from messages as replies where replies.in_reply_to_id = messages.id)) as has_snapshot')
            ->when($request->date('from', null, $timezone), fn (Builder $query, $from) => $query->where('messages.created_at', '>=', $from->startOfDay()->utc()))
            ->when($request->date('to', null, $timezone), fn (Builder $query, $to) => $query->where('messages.created_at', '<=', $to->endOfDay()->utc()))
            ->when($request->filled('q'), fn (Builder $query) => $query->where('messages.body', 'ilike', '%'.addcslashes($request->string('q')->value(), '%_\\').'%'))
            ->when($request->has('before'), fn (Builder $query) => $query->where('messages.id', '<', $request->integer('before')))
            ->latest('messages.id')
            ->limit($limit + 1)
            ->get();

        $page = $messages->take($limit);

        return response()->json([
            'data' => $page->map(fn (Message $message): array => [
                'id' => $message->id,
                'author' => $message->author->value,
                'body' => $message->body,
                'status' => $message->status->value,
                'created_at' => $message->created_at?->toIso8601String(),
                'has_snapshot' => (bool) $message->getAttribute('has_snapshot'),
            ])->all(),
            'meta' => ['next_before' => $messages->count() > $limit ? $page->last()->id : null],
        ]);
    }

    /**
     * How one reply came to be: what she was given, what retrieval left out,
     * the tools she called, what she wrote, what she did, and what it cost.
     */
    public function show(Message $message, MessageReport $report): JsonResponse
    {
        return response()->json(['data' => $report->for($message)]);
    }
}
