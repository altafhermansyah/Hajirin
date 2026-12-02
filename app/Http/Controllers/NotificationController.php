<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    /**
     * Tampilkan halaman arsip seluruh notifikasi milik pengguna yang sedang login.
     */
    public function index(Request $request): Response
    {
        $userId = $request->user()->id;
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';
        $tz = config('app.timezone', 'Asia/Jakarta');

        $counts = DB::table('notifications')
            ->where('user_id', $userId)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COUNT(CASE WHEN read_at IS NULL THEN 1 END) as unread')
            ->first();

        $notificationsPage = DB::table('notifications')
            ->where('user_id', $userId)
            ->when($filter === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(function (object $item) use ($tz): array {
                $createdAt = Carbon::parse($item->created_at)->timezone($tz)->locale('id');

                return [
                    'id' => $item->id,
                    'type' => $item->type,
                    'title' => $item->title,
                    'message' => $item->message,
                    'actionUrl' => $item->action_url,
                    'isRead' => $item->read_at !== null,
                    'timeAgo' => $createdAt->diffForHumans(),
                    'createdAtFormatted' => $createdAt->translatedFormat('d M Y, H:i').' WIB',
                ];
            });

        return Inertia::render('Notifications/Index', [
            'notificationsPage' => $notificationsPage,
            'filter' => $filter,
            'stats' => [
                'total' => (int) ($counts->total ?? 0),
                'unread' => (int) ($counts->unread ?? 0),
            ],
        ]);
    }

    /**
     * Tandai satu notifikasi milik pengguna sebagai telah dibaca dan arahkan ke tautan terkait bila ada.
     */
    public function markAsRead(Request $request, string $id): RedirectResponse
    {
        if (! Str::isUuid($id)) {
            abort(404);
        }

        $userId = $request->user()->id;

        $notification = DB::table('notifications')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first(['id', 'action_url', 'read_at']);

        if (! $notification) {
            abort(404);
        }

        if ($notification->read_at === null) {
            DB::table('notifications')
                ->where('id', $id)
                ->where('user_id', $userId)
                ->update(['read_at' => now()]);
        }

        if ($request->boolean('stay')) {
            return back();
        }

        $actionUrl = is_string($notification->action_url) ? trim($notification->action_url) : '';

        if ($actionUrl !== '' && str_starts_with($actionUrl, '/') && ! str_starts_with($actionUrl, '//')) {
            return redirect($actionUrl);
        }

        return back();
    }

    /**
     * Tandai seluruh notifikasi belum dibaca milik pengguna sebagai telah dibaca.
     */
    public function markAllAsRead(Request $request): RedirectResponse
    {
        DB::table('notifications')
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back();
    }
}
