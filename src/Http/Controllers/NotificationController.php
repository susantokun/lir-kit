<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lir\Kit\Services\Notifier;
use Lir\Kit\Services\Realtime;

/**
 * Lonceng milik orang yang masuk: hanya pemberitahuannya sendiri.
 */
class NotificationController extends Controller
{
    public function __construct(private Notifier $notifier) {}

    public function index(Request $request): JsonResponse
    {
        $realtime = app(Realtime::class);
        $user = $request->user();

        return response()->json([
            'unread' => $this->notifier->unread($user),
            'data' => $this->notifier->latest($user),
            // Nama kanal privat yang boleh didengar lonceng; null = realtime mati, lonceng tetap bertanya sendiri.
            'channel' => $realtime->active() ? $realtime->channelFor((string) $user->getAuthIdentifier()) : null,
        ]);
    }

    public function read(Request $request, ?string $notification = null): JsonResponse
    {
        $this->notifier->markRead($request->user(), $notification);

        return response()->json(['ok' => true]);
    }
}
