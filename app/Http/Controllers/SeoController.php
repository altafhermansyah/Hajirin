<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SeoController extends Controller
{
    /**
     * Layani robots.txt secara dinamis agar URL sitemap selalu mengikuti APP_URL environment.
     */
    public function robots(): Response
    {
        $sitemapUrl = route('seo.sitemap');

        $disallowPaths = [
            '/admin',
            '/eo',
            '/staff',
            '/dashboard',
            '/profile',
            '/checkout',
            '/orders',
            '/my-tickets',
            '/ticket-transfers',
            '/eo-applications',
            '/forgot-password',
            '/reset-password',
            '/auth/google',
            '/notifications',
            '/webhooks',
        ];

        $lines = [
            'User-agent: *',
            'Allow: /',
            ...array_map(fn (string $path): string => "Disallow: {$path}", $disallowPaths),
            '',
            '# Izinkan crawler pencarian AI (GEO) mengindeks katalog event publik & /llms.txt',
            'User-agent: OAI-SearchBot',
            'Allow: /',
            'Allow: /llms.txt',
            ...array_map(fn (string $path): string => "Disallow: {$path}", $disallowPaths),
            '',
            'User-agent: ChatGPT-User',
            'Allow: /',
            'Allow: /llms.txt',
            ...array_map(fn (string $path): string => "Disallow: {$path}", $disallowPaths),
            '',
            'User-agent: PerplexityBot',
            'Allow: /',
            'Allow: /llms.txt',
            ...array_map(fn (string $path): string => "Disallow: {$path}", $disallowPaths),
            '',
            'User-agent: ClaudeBot',
            'Allow: /',
            'Allow: /llms.txt',
            ...array_map(fn (string $path): string => "Disallow: {$path}", $disallowPaths),
            '',
            "Sitemap: {$sitemapUrl}",
            '',
        ];

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    /**
     * Layani XML Sitemap dinamis untuk seluruh halaman publik, kategori, dan event aktif.
     */
    public function sitemap(): Response
    {
        $xml = Cache::remember('seo:sitemap:xml', now()->addMinutes(15), function (): string {
            $today = now()->toAtomString();
            $urls = [
                ['loc' => url('/'), 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '1.0'],
                ['loc' => route('events.nearby'), 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.9'],
                ['loc' => route('kategori.index'), 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.8'],
                ['loc' => route('legal.terms'), 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.3'],
                ['loc' => route('legal.privacy'), 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.3'],
            ];

            $categories = DB::table('categories')
                ->orderBy('name')
                ->get(['slug', 'updated_at']);

            foreach ($categories as $category) {
                $urls[] = [
                    'loc' => route('kategori.index', ['type' => $category->slug]),
                    'lastmod' => $category->updated_at
                        ? Carbon::parse($category->updated_at)->toAtomString()
                        : $today,
                    'changefreq' => 'daily',
                    'priority' => '0.8',
                ];
            }

            $events = DB::table('events')
                ->whereIn('status', ['PUBLISHED', 'ONGOING'])
                ->orderByDesc('updated_at')
                ->limit(500)
                ->get(['slug', 'updated_at']);

            foreach ($events as $event) {
                $urls[] = [
                    'loc' => route('event.show', $event->slug),
                    'lastmod' => $event->updated_at
                        ? Carbon::parse($event->updated_at)->toAtomString()
                        : $today,
                    'changefreq' => 'daily',
                    'priority' => '0.9',
                ];
            }

            $escape = static fn (string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');

            $chunks = [
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
            ];

            foreach ($urls as $entry) {
                $chunks[] = '  <url>';
                $chunks[] = '    <loc>'.$escape($entry['loc']).'</loc>';
                $chunks[] = '    <lastmod>'.$escape($entry['lastmod']).'</lastmod>';
                $chunks[] = '    <changefreq>'.$escape($entry['changefreq']).'</changefreq>';
                $chunks[] = '    <priority>'.$escape($entry['priority']).'</priority>';
                $chunks[] = '  </url>';
            }

            $chunks[] = '</urlset>';

            return implode("\n", $chunks)."\n";
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    /**
     * Layani /llms.txt (standar GEO llmstxt.org) berisi ringkasan otoritatif platform dan event aktif.
     */
    public function llms(): Response
    {
        $markdown = Cache::remember('seo:llms:txt', now()->addMinutes(15), function (): string {
            $categories = DB::table('categories')
                ->orderBy('name')
                ->get(['name', 'slug']);

            $events = DB::table('events')
                ->join('categories', 'categories.id', '=', 'events.category_id')
                ->join('users', 'users.id', '=', 'events.eo_id')
                ->leftJoin('eo_applications', function ($join): void {
                    $join->on('eo_applications.user_id', '=', 'users.id')
                        ->where('eo_applications.status', '=', 'APPROVED');
                })
                ->whereIn('events.status', ['PUBLISHED', 'ONGOING'])
                ->select(
                    'events.id',
                    'events.title',
                    'events.slug',
                    'events.event_type',
                    'events.city',
                    'events.venue_name',
                    'events.starts_at',
                    'categories.name as category_name',
                    DB::raw('COALESCE(eo_applications.organization_name, users.name) as organizer_name')
                )
                ->orderBy('events.starts_at')
                ->limit(30)
                ->get();

            $eventIds = $events->pluck('id')->all();
            $minPrices = $eventIds !== []
                ? DB::table('ticket_prices')
                    ->join('ticket_types', 'ticket_types.id', '=', 'ticket_prices.ticket_type_id')
                    ->whereIn('ticket_types.event_id', $eventIds)
                    ->where('ticket_types.status', 'ACTIVE')
                    ->where('ticket_prices.status', 'ACTIVE')
                    ->groupBy('ticket_types.event_id')
                    ->selectRaw('ticket_types.event_id, MIN(ticket_prices.price) as min_price')
                    ->pluck('min_price', 'ticket_types.event_id')
                : collect();

            $tz = config('app.timezone', 'Asia/Jakarta');

            $lines = [
                '# Hajirin',
                '',
                '> Hajirin adalah platform manajemen event dan e-ticketing digital di Indonesia. Pengguna dapat menemukan acara berdasarkan kategori atau kota, membeli e-tiket dengan kode QR resmi, mentransfer tiket, serta Event Organizer (EO) dapat mengelola penjualan tiket dan check-in peserta.',
                '',
                '## Halaman Utama',
                '- [Beranda Hajirin]('.url('/').'): Katalog event sorotan, populer, dan pencarian acara di Indonesia.',
                '- [Event Terdekat]('.route('events.nearby').'): Jelajahi acara berdasarkan kota seperti Jakarta, Bandung, Tangerang, Surabaya, Yogyakarta, dan Bali.',
                '- [Semua Kategori Event]('.route('kategori.index').'): Telusuri acara berdasarkan kategori.',
                '- [Sitemap XML]('.route('seo.sitemap').'): Indeks seluruh halaman publik dan event aktif.',
                '',
                '## Kategori Event',
            ];

            foreach ($categories as $category) {
                $url = route('kategori.index', ['type' => $category->slug]);
                $lines[] = "- [{$category->name}]({$url})";
            }

            $lines[] = '';
            $lines[] = '## Event Mendatang & Aktif';

            if ($events->isEmpty()) {
                $lines[] = '- Belum ada event publik aktif saat ini.';
            } else {
                foreach ($events as $event) {
                    $eventUrl = route('event.show', $event->slug);
                    $dateStr = Carbon::parse($event->starts_at)->timezone($tz)->locale('id')->translatedFormat('d M Y, H:i').' WIB';
                    $location = $event->event_type === 'ONLINE'
                        ? 'Online Event'
                        : trim((string) ($event->city ?: $event->venue_name ?: 'Indonesia'));
                    $rawMin = $minPrices[$event->id] ?? null;
                    $priceLabel = $rawMin !== null && (float) $rawMin > 0
                        ? 'Mulai Rp'.number_format((float) $rawMin, 0, ',', '.')
                        : 'Gratis';

                    $lines[] = "- [{$event->title}]({$eventUrl}): {$event->category_name} | {$dateStr} | {$location} | {$priceLabel} | Penyelenggara: {$event->organizer_name}";
                }
            }

            $lines[] = '';
            $lines[] = '## Dokumen Legal';
            $lines[] = '- [Ketentuan Layanan]('.route('legal.terms').'): Syarat dan ketentuan penggunaan platform Hajirin.';
            $lines[] = '- [Kebijakan Privasi]('.route('legal.privacy').'): Kebijakan pengelolaan dan perlindungan data pribadi (UU PDP).';
            $lines[] = '';

            return implode("\n", $lines);
        });

        return response($markdown, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
