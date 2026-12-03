<?php

namespace App\Http\Controllers\Eo;

use App\Http\Controllers\Controller;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Requests\Eo\CancelEoEventRequest;
use App\Http\Requests\Eo\StoreEoEventRequest;
use App\Http\Requests\Eo\UpdateEoEventRequest;
use App\Jobs\SendEventCancelledNotificationsJob;
use App\Models\Category;
use App\Models\Event;
use App\Models\TicketPrice;
use App\Models\TicketType;
use App\Support\Format;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EoEventController extends Controller
{
    /**
     * Tampilkan halaman daftar event milik Event Organizer (EO).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $eoId = $user->id;

        $approvedApplication = DB::table('eo_applications')
            ->where('user_id', $eoId)
            ->where('status', 'APPROVED')
            ->first();

        $eventStats = DB::table('events')
            ->where('eo_id', $eoId)
            ->selectRaw('COUNT(*) as total_events')
            ->selectRaw("COUNT(CASE WHEN status = 'PUBLISHED' THEN 1 END) as published_events")
            ->selectRaw("COUNT(CASE WHEN status = 'PENDING_REVIEW' THEN 1 END) as pending_events")
            ->selectRaw("COUNT(CASE WHEN status = 'DRAFT' THEN 1 END) as draft_events")
            ->selectRaw("COUNT(CASE WHEN status = 'REJECTED' THEN 1 END) as rejected_events")
            ->selectRaw("COUNT(CASE WHEN status = 'CANCELLED' THEN 1 END) as cancelled_events")
            ->first();

        $eventRows = DB::table('events')
            ->join('categories', 'categories.id', '=', 'events.category_id')
            ->where('events.eo_id', $eoId)
            ->select(
                'events.id',
                'events.title',
                'events.slug',
                'events.event_type',
                'events.city',
                'events.venue_name',
                'events.starts_at',
                'events.ends_at',
                'events.banner_path',
                'events.status',
                'events.rejection_reason',
                'events.cancellation_reason',
                'categories.name as category_name'
            )
            ->orderByDesc('events.created_at')
            ->limit(100)
            ->get();

        $eventIds = $eventRows->pluck('id')->all();

        $eventQuotaMap = $eventIds !== []
            ? DB::table('ticket_types')
                ->whereIn('event_id', $eventIds)
                ->where('status', 'ACTIVE')
                ->groupBy('event_id')
                ->selectRaw('event_id, COALESCE(SUM(initial_quota), 0) as initial_quota, COALESCE(SUM(quota), 0) as remaining_quota')
                ->get()
                ->keyBy('event_id')
            : collect();

        $eventTicketsSoldMap = $eventIds !== []
            ? DB::table('tickets')
                ->join('orders', 'orders.id', '=', 'tickets.order_id')
                ->whereIn('orders.event_id', $eventIds)
                ->where('orders.status', 'PAID')
                ->whereIn('tickets.status', ['ACTIVE', 'USED'])
                ->groupBy('orders.event_id')
                ->selectRaw('orders.event_id, COUNT(tickets.id) as sold_count')
                ->pluck('sold_count', 'orders.event_id')
            : collect();

        $eventRevenueMap = $eventIds !== []
            ? DB::table('orders')
                ->whereIn('event_id', $eventIds)
                ->where('status', 'PAID')
                ->groupBy('event_id')
                ->selectRaw('event_id, COALESCE(SUM(total_amount), 0) as revenue')
                ->pluck('revenue', 'event_id')
            : collect();

        $myEvents = $eventRows
            ->map(function ($event) use ($eventQuotaMap, $eventTicketsSoldMap, $eventRevenueMap) {
                $quota = $eventQuotaMap->get($event->id);
                $revenue = (float) ($eventRevenueMap[$event->id] ?? 0);

                return [
                    'id' => $event->id,
                    'title' => $event->title,
                    'slug' => $event->slug,
                    'category' => $event->category_name,
                    'eventType' => $event->event_type,
                    'city' => $event->city ?: ($event->event_type === 'ONLINE' ? 'Online' : '-'),
                    'location' => $event->venue_name ?: ($event->event_type === 'ONLINE' ? 'Online Event' : 'Lokasi Diumumkan'),
                    'dateFormatted' => Carbon::parse($event->starts_at)->locale('id')->translatedFormat('d M Y • H:i').' WIB',
                    'banner' => $event->banner_path ?: '/images/events/tech_hero.webp',
                    'status' => $event->status,
                    'rejectionReason' => $event->rejection_reason,
                    'cancellationReason' => $event->cancellation_reason,
                    'initialQuota' => (int) ($quota->initial_quota ?? 0),
                    'remainingQuota' => (int) ($quota->remaining_quota ?? 0),
                    'ticketsSold' => (int) ($eventTicketsSoldMap[$event->id] ?? 0),
                    'revenue' => $revenue,
                    'formattedRevenue' => 'Rp'.number_format($revenue, 0, ',', '.'),
                ];
            });

        return Inertia::render('Eo/Events', [
            'organizerName' => $approvedApplication->organization_name ?? $user->name,
            'stats' => [
                'totalEvents' => (int) ($eventStats->total_events ?? 0),
                'publishedEvents' => (int) ($eventStats->published_events ?? 0),
                'pendingEvents' => (int) ($eventStats->pending_events ?? 0),
                'draftEvents' => (int) ($eventStats->draft_events ?? 0),
                'rejectedEvents' => (int) ($eventStats->rejected_events ?? 0),
                'cancelledEvents' => (int) ($eventStats->cancelled_events ?? 0),
            ],
            'myEvents' => $myEvents,
        ]);
    }

    /**
     * Tampilkan halaman formulir pembuatan event dan jenis tiket baru.
     */
    public function create(Request $request): Response
    {
        $user = $request->user();

        $approvedApplication = DB::table('eo_applications')
            ->where('user_id', $user->id)
            ->where('status', 'APPROVED')
            ->first();

        return Inertia::render('Eo/EventForm', [
            'mode' => 'create',
            'organizerName' => $approvedApplication->organization_name ?? $user->name,
            'categories' => Category::orderBy('name')->get(['id', 'name', 'slug']),
            'event' => null,
        ]);
    }

    /**
     * Simpan event baru beserta daftar jenis tiket dan harga ke database.
     */
    public function store(StoreEoEventRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $bannerPath = '/images/events/tech_hero.webp';
        if ($request->hasFile('banner')) {
            $storedPath = $this->storeOptimizedImage($request->file('banner'), 'banners', 'public', 1600, 80);
            $bannerPath = '/storage/'.$storedPath;
        }

        $baseSlug = Str::slug($validated['title']);
        $slug = $baseSlug ?: 'event-hajirin';
        if (Event::where('slug', $slug)->exists()) {
            $slug = $slug.'-'.strtolower(Str::random(5));
        }

        $isOffline = $validated['event_type'] === 'OFFLINE';

        DB::transaction(function () use ($user, $validated, $bannerPath, $slug, $isOffline): void {
            $event = new Event([
                'eo_id' => $user->id,
                'category_id' => (int) $validated['category_id'],
                'title' => $validated['title'],
                'slug' => $slug,
                'description' => $validated['description'],
                'terms_and_conditions' => $validated['terms_and_conditions'] ?? null,
                'event_type' => $validated['event_type'],
                'city' => $isOffline ? $validated['city'] : null,
                'venue_name' => $isOffline ? $validated['venue_name'] : null,
                'address' => $isOffline ? $validated['address'] : null,
                'online_url' => ! $isOffline ? $validated['online_url'] : null,
                'starts_at' => $validated['starts_at'],
                'ends_at' => $validated['ends_at'],
                'banner_path' => $bannerPath,
            ]);

            $event->forceFill([
                'status' => $validated['submit_action'],
            ])->save();

            foreach ($validated['tickets'] as $tick) {
                $quota = (int) $tick['quota'];

                $ticketType = new TicketType([
                    'event_id' => $event->id,
                    'name' => $tick['name'],
                    'description' => $tick['description'] ?? null,
                    'initial_quota' => $quota,
                    'quota' => $quota,
                    'max_per_order' => (int) $tick['max_per_order'],
                    'sale_start' => ! empty($tick['sale_start']) ? $tick['sale_start'] : null,
                    'sale_end' => ! empty($tick['sale_end']) ? $tick['sale_end'] : null,
                ]);
                $ticketType->forceFill(['status' => 'ACTIVE'])->save();

                $ticketPrice = new TicketPrice([
                    'ticket_type_id' => $ticketType->id,
                    'name' => ! empty($tick['price_tier_name']) ? $tick['price_tier_name'] : 'Harga Resmi',
                    'price' => (float) $tick['price'],
                ]);
                $ticketPrice->forceFill(['status' => 'ACTIVE'])->save();
            }
        });

        $message = $validated['submit_action'] === 'PENDING_REVIEW'
            ? 'Event dan daftar tiket berhasil dibuat serta telah diajukan ke Admin untuk moderasi.'
            : 'Event dan daftar tiket berhasil disimpan sebagai Draft.';

        return redirect()->route('eo.dashboard')->with('success', $message);
    }

    /**
     * Tampilkan halaman edit event dan manajemen jenis tiket.
     */
    public function edit(Request $request, string $id): Response
    {
        $user = $request->user();

        $event = Event::with([
            'ticketTypes' => fn ($query) => $query->where('status', 'ACTIVE')->orderBy('created_at')->with('activePrice'),
        ])->findOrFail($id);

        if ($event->eo_id !== $user->id) {
            abort(403, 'Akses ditolak: Anda bukan penyelenggara event ini.');
        }

        $approvedApplication = DB::table('eo_applications')
            ->where('user_id', $user->id)
            ->where('status', 'APPROVED')
            ->first();

        return Inertia::render('Eo/EventForm', [
            'mode' => 'edit',
            'organizerName' => $approvedApplication->organization_name ?? $user->name,
            'categories' => Category::orderBy('name')->get(['id', 'name', 'slug']),
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'slug' => $event->slug,
                'category_id' => $event->category_id,
                'description' => $event->description,
                'terms_and_conditions' => $event->terms_and_conditions ?? '',
                'event_type' => $event->event_type,
                'city' => $event->city ?? '',
                'venue_name' => $event->venue_name ?? '',
                'address' => $event->address ?? '',
                'online_url' => $event->online_url ?? '',
                'starts_at' => $event->starts_at ? $event->starts_at->format('Y-m-d\TH:i') : '',
                'ends_at' => $event->ends_at ? $event->ends_at->format('Y-m-d\TH:i') : '',
                'banner_path' => $event->banner_path,
                'status' => $event->status,
                'rejection_reason' => $event->rejection_reason,
                'tickets' => $event->ticketTypes->map(function (TicketType $ticket) {
                    $soldCount = max(0, $ticket->initial_quota - $ticket->quota);

                    return [
                        'id' => $ticket->id,
                        'name' => $ticket->name,
                        'description' => $ticket->description ?? '',
                        'quota' => $ticket->initial_quota,
                        'remaining_quota' => $ticket->quota,
                        'sold_count' => $soldCount,
                        'max_per_order' => $ticket->max_per_order,
                        'sale_start' => $ticket->sale_start ? $ticket->sale_start->format('Y-m-d\TH:i') : '',
                        'sale_end' => $ticket->sale_end ? $ticket->sale_end->format('Y-m-d\TH:i') : '',
                        'price' => (float) ($ticket->activePrice?->price ?? 0),
                        'price_tier_name' => $ticket->activePrice?->name ?? 'Harga Resmi',
                    ];
                })->values(),
            ],
        ]);
    }

    /**
     * Perbarui data event beserta konfigurasi jenis tiket dan tier harganya.
     */
    public function update(UpdateEoEventRequest $request, string $id): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $oldBannerToDelete = null;
        $forcedPendingReview = false;
        $finalStatus = null;

        DB::transaction(function () use ($request, $user, $validated, $id, &$oldBannerToDelete, &$forcedPendingReview, &$finalStatus): void {
            $event = Event::where('id', $id)->lockForUpdate()->firstOrFail();

            if ($event->eo_id !== $user->id) {
                abort(403, 'Akses ditolak: Anda bukan penyelenggara event ini.');
            }

            if (in_array($event->status, ['CANCELLED', 'COMPLETED'], true)) {
                throw ValidationException::withMessages([
                    'title' => 'Event yang sudah selesai atau dibatalkan tidak dapat diubah kembali.',
                ]);
            }

            $wasPublished = $event->status === 'PUBLISHED';
            $isActiveLiveOrDone = in_array($event->status, ['ONGOING', 'COMPLETED'], true);
            $hasNewBanner = $request->hasFile('banner');

            $bannerPath = $event->banner_path;
            if ($hasNewBanner) {
                if ($event->banner_path && Str::startsWith($event->banner_path, '/storage/banners/')) {
                    $oldBannerToDelete = str_replace('/storage/', '', $event->banner_path);
                }

                $storedPath = $this->storeOptimizedImage($request->file('banner'), 'banners', 'public', 1600, 80);
                $bannerPath = '/storage/'.$storedPath;
            }

            $isOffline = $validated['event_type'] === 'OFFLINE';
            $nextCity = $isOffline ? $validated['city'] : null;
            $nextVenue = $isOffline ? $validated['venue_name'] : null;
            $nextAddress = $isOffline ? $validated['address'] : null;
            $nextOnlineUrl = ! $isOffline ? $validated['online_url'] : null;

            $startsAtChanged = ! $event->starts_at || ! Carbon::parse($event->starts_at)->equalTo(Carbon::parse($validated['starts_at']));
            $endsAtChanged = ! $event->ends_at || ! Carbon::parse($event->ends_at)->equalTo(Carbon::parse($validated['ends_at']));

            $sensitiveChanged = $hasNewBanner
                || $event->title !== $validated['title']
                || $event->description !== $validated['description']
                || (int) $event->category_id !== (int) $validated['category_id']
                || $event->event_type !== $validated['event_type']
                || $event->city !== $nextCity
                || $event->venue_name !== $nextVenue
                || $event->address !== $nextAddress
                || $event->online_url !== $nextOnlineUrl
                || $startsAtChanged
                || $endsAtChanged;

            $event->fill([
                'category_id' => (int) $validated['category_id'],
                'title' => $validated['title'],
                'description' => $validated['description'],
                'terms_and_conditions' => $validated['terms_and_conditions'] ?? null,
                'event_type' => $validated['event_type'],
                'city' => $nextCity,
                'venue_name' => $nextVenue,
                'address' => $nextAddress,
                'online_url' => $nextOnlineUrl,
                'starts_at' => $validated['starts_at'],
                'ends_at' => $validated['ends_at'],
                'banner_path' => $bannerPath,
            ]);

            $existingTickets = TicketType::where('event_id', $event->id)
                ->lockForUpdate()
                ->get();

            $existingById = $existingTickets->keyBy('id');
            $existingByName = $existingTickets->keyBy('name');
            $keptTicketIds = [];

            foreach ($validated['tickets'] as $index => $tick) {
                $matchedTicket = null;
                if (! empty($tick['id']) && $existingById->has($tick['id'])) {
                    $matchedTicket = $existingById->get($tick['id']);
                } elseif ($existingByName->has($tick['name'])) {
                    $matchedTicket = $existingByName->get($tick['name']);
                }

                $newInitialQuota = (int) $tick['quota'];
                $tierName = ! empty($tick['price_tier_name']) ? $tick['price_tier_name'] : 'Harga Resmi';

                if ($matchedTicket) {
                    $soldCount = max(0, $matchedTicket->initial_quota - $matchedTicket->quota);
                    if ($newInitialQuota < $soldCount) {
                        throw ValidationException::withMessages([
                            "tickets.{$index}.quota" => "Kuota total untuk tiket '{$tick['name']}' tidak boleh kurang dari jumlah tiket yang sudah terjual ({$soldCount} tiket).",
                        ]);
                    }

                    $matchedTicket->fill([
                        'name' => $tick['name'],
                        'description' => $tick['description'] ?? null,
                        'initial_quota' => $newInitialQuota,
                        'quota' => $newInitialQuota - $soldCount,
                        'max_per_order' => (int) $tick['max_per_order'],
                        'sale_start' => ! empty($tick['sale_start']) ? $tick['sale_start'] : null,
                        'sale_end' => ! empty($tick['sale_end']) ? $tick['sale_end'] : null,
                    ]);
                    $matchedTicket->forceFill(['status' => 'ACTIVE'])->save();

                    $activePrice = TicketPrice::where('ticket_type_id', $matchedTicket->id)
                        ->orderByDesc('created_at')
                        ->first();

                    if ($activePrice) {
                        if (abs((float) $activePrice->price - (float) $tick['price']) > 0.001) {
                            $sensitiveChanged = true;
                        }

                        $activePrice->fill([
                            'name' => $tierName,
                            'price' => (float) $tick['price'],
                        ]);
                        $activePrice->forceFill(['status' => 'ACTIVE'])->save();
                    } else {
                        $sensitiveChanged = true;
                        $newPrice = new TicketPrice([
                            'ticket_type_id' => $matchedTicket->id,
                            'name' => $tierName,
                            'price' => (float) $tick['price'],
                        ]);
                        $newPrice->forceFill(['status' => 'ACTIVE'])->save();
                    }

                    $keptTicketIds[] = $matchedTicket->id;
                } else {
                    $sensitiveChanged = true;
                    $ticketType = new TicketType([
                        'event_id' => $event->id,
                        'name' => $tick['name'],
                        'description' => $tick['description'] ?? null,
                        'initial_quota' => $newInitialQuota,
                        'quota' => $newInitialQuota,
                        'max_per_order' => (int) $tick['max_per_order'],
                        'sale_start' => ! empty($tick['sale_start']) ? $tick['sale_start'] : null,
                        'sale_end' => ! empty($tick['sale_end']) ? $tick['sale_end'] : null,
                    ]);
                    $ticketType->forceFill(['status' => 'ACTIVE'])->save();

                    $ticketPrice = new TicketPrice([
                        'ticket_type_id' => $ticketType->id,
                        'name' => $tierName,
                        'price' => (float) $tick['price'],
                    ]);
                    $ticketPrice->forceFill(['status' => 'ACTIVE'])->save();

                    $keptTicketIds[] = $ticketType->id;
                }
            }

            foreach ($existingTickets as $oldTicket) {
                if (! in_array($oldTicket->id, $keptTicketIds, true)) {
                    $sensitiveChanged = true;
                    $hasOrders = DB::table('order_items')
                        ->where('ticket_type_id', $oldTicket->id)
                        ->exists();

                    if ($hasOrders) {
                        $oldTicket->forceFill(['status' => 'INACTIVE'])->save();
                    } else {
                        $oldTicket->delete();
                    }
                }
            }

            $newStatus = $event->status;
            $rejectionReason = $event->rejection_reason;

            if ($wasPublished && $sensitiveChanged) {
                $newStatus = 'PENDING_REVIEW';
                $rejectionReason = null;
                $forcedPendingReview = true;
            } elseif ($validated['submit_action'] === 'PENDING_REVIEW' && ! $isActiveLiveOrDone) {
                $newStatus = 'PENDING_REVIEW';
                $rejectionReason = null;
            } elseif ($validated['submit_action'] === 'DRAFT' && ! $wasPublished && ! $isActiveLiveOrDone) {
                $newStatus = 'DRAFT';
            }

            $event->forceFill([
                'status' => $newStatus,
                'rejection_reason' => $rejectionReason,
            ])->save();

            $finalStatus = $newStatus;
        });

        if ($oldBannerToDelete !== null) {
            Storage::disk('public')->delete($oldBannerToDelete);
        }

        $message = ($finalStatus === 'PENDING_REVIEW' || $forcedPendingReview)
            ? 'Perubahan event & tiket berhasil disimpan dan diajukan ke Admin untuk ditinjau.'
            : 'Perubahan data event dan jenis tiket berhasil diperbarui.';

        return redirect()->route('eo.dashboard')->with('success', $message);
    }

    /**
     * Ajukan event berstatus DRAFT atau REJECTED ke Admin untuk ditinjau (PENDING_REVIEW).
     */
    public function submitForReview(Request $request, string $id): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($user, $id): void {
            $event = Event::where('id', $id)->lockForUpdate()->firstOrFail();

            if ($event->eo_id !== $user->id) {
                abort(403, 'Akses ditolak: Anda bukan penyelenggara event ini.');
            }

            if (! in_array($event->status, ['DRAFT', 'REJECTED'], true)) {
                throw ValidationException::withMessages([
                    'event' => 'Hanya event berstatus Draft atau Ditolak yang dapat diajukan untuk review.',
                ]);
            }

            $activeTicketsCount = TicketType::where('event_id', $event->id)
                ->where('status', 'ACTIVE')
                ->count();

            if ($activeTicketsCount === 0) {
                throw ValidationException::withMessages([
                    'event' => 'Event harus memiliki minimal 1 jenis tiket aktif sebelum diajukan ke Admin.',
                ]);
            }

            $event->forceFill([
                'status' => 'PENDING_REVIEW',
                'rejection_reason' => null,
            ])->save();
        });

        return back()->with('success', 'Event berhasil diajukan ke Tim Moderator Admin untuk ditinjau.');
    }

    /**
     * Batalkan penyelenggaraan event beserta alasan pembatalan resmi.
     */
    public function cancel(CancelEoEventRequest $request, string $id): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        DB::transaction(function () use ($user, $validated, $id): void {
            $event = Event::where('id', $id)->lockForUpdate()->firstOrFail();

            if ($event->eo_id !== $user->id) {
                abort(403, 'Akses ditolak: Anda bukan penyelenggara event ini.');
            }

            if ($event->status === 'CANCELLED') {
                throw ValidationException::withMessages([
                    'cancellation_reason' => 'Event ini sudah dibatalkan sebelumnya.',
                ]);
            }

            $event->forceFill([
                'status' => 'CANCELLED',
                'cancelled_at' => now(),
                'cancellation_reason' => $validated['cancellation_reason'],
            ])->save();

            SendEventCancelledNotificationsJob::dispatch(
                eventId: $event->id,
                eventTitle: $event->title,
                eventDate: Format::wib($event->starts_at),
                cancellationReason: $validated['cancellation_reason'],
            )->afterCommit();
        });

        Cache::forget(HandleInertiaRequests::ADMIN_COUNTS_CACHE_KEY);

        return back()->with('success', 'Penyelenggaraan event telah resmi dibatalkan.');
    }
}
