<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lir\Kit\Services\Notifier;

/**
 * Lonceng milik orang yang masuk: hanya pemberitahuannya sendiri.
 */
class NotificationController extends Controller
{
    public function __construct(private Notifier $notifier) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'unread' => $this->notifier->unread($request->user()),
            'data' => $this->notifier->latest($request->user()),
        ]);
    }

    public function read(Request $request, ?string $notification = null): JsonResponse
    {
        $this->notifier->markRead($request->user(), $notification);

        return response()->json(['ok' => true]);
    }
}
