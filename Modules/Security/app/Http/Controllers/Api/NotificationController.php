<?php

namespace Modules\Security\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Security\Services\NotificationService;

class NotificationController extends Controller
{
    public function __construct(protected NotificationService $notifications) {}

    public function index(Request $request)
    {
        $perPage = (int) $request->integer('per_page', 20);
        $perPage = max(1, min($perPage, 100));

        $paginator = $this->notifications->paginateForUser($request->user()->id, $perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar notifikasi ditemukan.',
            'data' => collect($paginator->items())->map(fn ($n) => $this->transform($n))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function unreadCount(Request $request)
    {
        return response()->json([
            'success' => true,
            'message' => 'Jumlah notifikasi belum dibaca ditemukan.',
            'data' => [
                'unread_count' => $this->notifications->unreadCount($request->user()->id),
            ],
        ]);
    }

    public function markRead(Request $request, int $notification)
    {
        $item = $this->notifications->markRead($request->user()->id, $notification);

        if (! $item) {
            return response()->json([
                'success' => false,
                'message' => 'Notifikasi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi ditandai sudah dibaca.',
            'data' => $this->transform($item),
        ]);
    }

    public function markAllRead(Request $request)
    {
        $count = $this->notifications->markAllRead($request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Semua notifikasi ditandai sudah dibaca.',
            'data' => ['updated_count' => $count],
        ]);
    }

    public function destroy(Request $request, int $notification)
    {
        $deleted = $this->notifications->deleteOne($request->user()->id, $notification);

        if (! $deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Notifikasi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi berhasil dihapus.',
            'data' => null,
        ]);
    }

    public function destroyAll(Request $request)
    {
        $count = $this->notifications->deleteAll($request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Semua notifikasi berhasil dihapus.',
            'data' => ['deleted_count' => $count],
        ]);
    }

    protected function transform($n): array
    {
        return [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'message' => $n->message,
            'reference_id' => $n->reference_id,
            'data' => $n->data ?? (object) [],
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }
}
