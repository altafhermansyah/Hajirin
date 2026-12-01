<?php

namespace App\Support;

use App\Models\Category;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Seo
{
    public const SITE_NAME = 'Hajirin';

    public const DEFAULT_TITLE = 'Hajirin — Platform Event & E-Ticketing Indonesia';

    public const DEFAULT_DESCRIPTION = 'Temukan, pesan tiket, dan kelola berbagai acara seru di Indonesia bersama Hajirin. E-tiket QR instan, pembayaran mudah, dan manajemen event modern.';

    public const DEFAULT_IMAGE_PATH = '/images/og-hajirin.png';

    /**
     * Daftar nama route publik yang boleh diindeks oleh mesin pencari.
     *
     * @var list<string>
     */
    private const INDEXABLE_ROUTES = [
        'home',
        'kategori.index',
        'event.show',
        'events.nearby',
        'legal.terms',
        'legal.privacy',
    ];

    /**
     * Susun metadata fallback untuk semua halaman (otomatis noindex untuk halaman privat/auth/admin).
     *
     * @return array{
     *     title: string,
     *     og_title: string,
     *     description: string,
     *     robots: string,
     *     canonical: string,
     *     type: string,
     *     image: string,
     *     image_alt: string,
     *     json_ld: list<array<string, mixed>>
     * }
     */
    public static function defaults(?Request $request = null): array
    {
        $routeName = $request?->route()?->getName();
        $isIndexable = is_string($routeName) && in_array($routeName, self::INDEXABLE_ROUTES, true);

        return [
            'title' => self::DEFAULT_TITLE,
            'og_title' => self::DEFAULT_TITLE,
            'description' => self::DEFAULT_DESCRIPTION,
            'robots' => $isIndexable ? 'index, follow' : 'noindex, nofollow',
            'canonical' => self::canonicalFromRequest($request),
            'type' => 'website',
            'image' => self::absoluteUrl(self::DEFAULT_IMAGE_PATH),
            'image_alt' => 'Hajirin — Platform Event & E-Ticketing Indonesia',
            'json_ld' => [],
        ];
    }

    /**
     * Metadata & JSON-LD (Organization, WebSite SearchAction, ItemList) untuk halaman Beranda.
     *
     * @param  Collection<int, array<string, mixed>>  $events
     * @param  Collection<int, object>  $categories
     * @return array<string, mixed>
     */
    public static function forHome(Collection $events, Collection $categories): array
    {
        $baseUrl = rtrim(url('/'), '/');
        $topEvents = $events->take(10)->values();

        $categoryNames = $categories
            ->pluck('name')
            ->filter()
            ->take(4)
            ->implode(', ');

        $description = $categoryNames !== ''
            ? self::trimDescription("Temukan dan pesan e-tiket resmi untuk acara {$categoryNames}, dan lainnya di Indonesia. Check-in QR instan dan manajemen event modern bersama Hajirin.")
            : self::DEFAULT_DESCRIPTION;

        $jsonLd = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => self::SITE_NAME,
                'url' => $baseUrl,
                'logo' => self::absoluteUrl('/hajirin_icon.svg'),
                'description' => self::DEFAULT_DESCRIPTION,
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => self::SITE_NAME,
                'url' => $baseUrl,
                'inLanguage' => 'id-ID',
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => $baseUrl.'/?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ];

        if ($topEvents->isNotEmpty()) {
            $jsonLd[] = [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'name' => 'Event Pilihan di Hajirin',
                'numberOfItems' => $topEvents->count(),
                'itemListElement' => $topEvents->map(fn (array $item, int $index): array => [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'url' => route('event.show', $item['slug']),
                    'name' => (string) $item['title'],
                ])->all(),
            ];
        }

        return [
            'title' => self::DEFAULT_TITLE,
            'og_title' => self::DEFAULT_TITLE,
            'description' => $description,
            'robots' => 'index, follow',
            'canonical' => url('/'),
            'type' => 'website',
            'image' => self::absoluteUrl(self::DEFAULT_IMAGE_PATH),
            'image_alt' => 'Hajirin — Platform Event & E-Ticketing Indonesia',
            'json_ld' => $jsonLd,
        ];
    }

    /**
     * Metadata & JSON-LD lengkap (Event + Offer + BreadcrumbList) untuk halaman Detail Event.
     *
     * @param  Collection<int, array<string, mixed>>  $tickets
     * @return array<string, mixed>
     */
    public static function forEvent(object $event, Collection $tickets, string $formattedDate): array
    {
        $eventUrl = route('event.show', $event->slug);
        $cleanTitle = trim((string) $event->title);
        $pageTitle = Str::limit($cleanTitle, 56, '…').' | '.self::SITE_NAME;

        $isOnline = ($event->event_type ?? 'OFFLINE') === 'ONLINE';
        $locationLabel = $isOnline
            ? 'Online Event'
            : trim((string) ($event->venue_name ?: $event->city ?: 'Indonesia'));

        $minPriceVal = $tickets->whereNotNull('priceId')->min('rawPrice');
        $priceText = $minPriceVal !== null && (float) $minPriceVal > 0
            ? 'Mulai Rp'.number_format((float) $minPriceVal, 0, ',', '.')
            : 'Tiket Gratis';

        $plainDesc = self::cleanText((string) ($event->description ?? ''));
        $lead = "{$formattedDate} di {$locationLabel}. {$priceText}. ";
        $description = self::trimDescription($lead.$plainDesc);

        $imageUrl = self::absoluteUrl((string) ($event->banner_path ?: self::DEFAULT_IMAGE_PATH));
        $tz = config('app.timezone', 'Asia/Jakarta');
        $startIso = Carbon::parse($event->starts_at)->timezone($tz)->toIso8601String();
        $endIso = Carbon::parse($event->ends_at)->timezone($tz)->toIso8601String();

        $eventSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $cleanTitle,
            'description' => Str::limit($plainDesc !== '' ? $plainDesc : $description, 320, '…'),
            'url' => $eventUrl,
            'startDate' => $startIso,
            'endDate' => $endIso,
            'inLanguage' => 'id-ID',
            'eventAttendanceMode' => $isOnline
                ? 'https://schema.org/OnlineEventAttendanceMode'
                : 'https://schema.org/OfflineEventAttendanceMode',
            'eventStatus' => ($event->status ?? 'PUBLISHED') === 'CANCELLED'
                ? 'https://schema.org/EventCancelled'
                : 'https://schema.org/EventScheduled',
            'image' => [$imageUrl],
            'location' => $isOnline
                ? [
                    '@type' => 'VirtualLocation',
                    'url' => $eventUrl,
                ]
                : [
                    '@type' => 'Place',
                    'name' => (string) ($event->venue_name ?: 'Lokasi Acara'),
                    'address' => array_filter([
                        '@type' => 'PostalAddress',
                        'streetAddress' => $event->address ?: null,
                        'addressLocality' => $event->city ?: null,
                        'addressCountry' => 'ID',
                    ], fn ($value): bool => $value !== null && $value !== ''),
                ],
            'organizer' => [
                '@type' => 'Organization',
                'name' => (string) ($event->organizer ?: self::SITE_NAME),
                'url' => url('/'),
            ],
        ];

        $offers = $tickets->map(fn (array $ticket): array => [
            '@type' => 'Offer',
            'name' => (string) $ticket['name'],
            'price' => number_format((float) ($ticket['rawPrice'] ?? 0), 2, '.', ''),
            'priceCurrency' => 'IDR',
            'availability' => ((int) ($ticket['quota'] ?? 0)) > 0
                ? 'https://schema.org/InStock'
                : 'https://schema.org/SoldOut',
            'url' => $eventUrl,
        ])->values()->all();

        if ($offers !== []) {
            $eventSchema['offers'] = $offers;
        }

        $breadcrumbs = [
            ['name' => 'Beranda', 'url' => url('/')],
            [
                'name' => (string) ($event->category_name ?: 'Kategori'),
                'url' => ! empty($event->category_slug)
                    ? route('kategori.index', ['type' => $event->category_slug])
                    : route('kategori.index'),
            ],
            ['name' => $cleanTitle, 'url' => $eventUrl],
        ];

        return [
            'title' => $pageTitle,
            'og_title' => $cleanTitle.' — '.self::SITE_NAME,
            'description' => $description,
            'robots' => 'index, follow',
            'canonical' => $eventUrl,
            'type' => 'website',
            'image' => $imageUrl,
            'image_alt' => $cleanTitle,
            'json_ld' => [
                $eventSchema,
                self::breadcrumbSchema($breadcrumbs),
            ],
        ];
    }

    /**
     * Metadata & JSON-LD (CollectionPage + ItemList + BreadcrumbList) untuk halaman Kategori.
     *
     * @param  Collection<int, array<string, mixed>>  $events
     * @return array<string, mixed>
     */
    public static function forCategory(?Category $category, Collection $events): array
    {
        if ($category !== null) {
            $title = Str::limit("Event {$category->name} Terbaru", 56, '…').' | '.self::SITE_NAME;
            $description = self::trimDescription("Jelajahi daftar acara kategori {$category->name} terbaru di Indonesia. Pesan e-tiket resmi dengan QR instan secara aman melalui Hajirin.");
            $canonical = route('kategori.index', ['type' => $category->slug]);
            $collectionName = "Event Kategori {$category->name}";
            $breadcrumbs = [
                ['name' => 'Beranda', 'url' => url('/')],
                ['name' => 'Kategori', 'url' => route('kategori.index')],
                ['name' => $category->name, 'url' => $canonical],
            ];
        } else {
            $title = 'Semua Kategori Event | '.self::SITE_NAME;
            $description = self::trimDescription('Jelajahi seluruh kategori acara pilihan di Indonesia — seminar, konser musik, workshop, pameran, hingga festival dengan e-tiket QR resmi di Hajirin.');
            $canonical = route('kategori.index');
            $collectionName = 'Semua Kategori Event Hajirin';
            $breadcrumbs = [
                ['name' => 'Beranda', 'url' => url('/')],
                ['name' => 'Kategori', 'url' => $canonical],
            ];
        }

        $topEvents = $events->take(12)->values();

        $jsonLd = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => $collectionName,
                'description' => $description,
                'url' => $canonical,
                'inLanguage' => 'id-ID',
            ],
            self::breadcrumbSchema($breadcrumbs),
        ];

        if ($topEvents->isNotEmpty()) {
            $jsonLd[] = [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'name' => $collectionName,
                'numberOfItems' => $topEvents->count(),
                'itemListElement' => $topEvents->map(fn (array $item, int $index): array => [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'url' => route('event.show', $item['slug']),
                    'name' => (string) $item['title'],
                ])->all(),
            ];
        }

        return [
            'title' => $title,
            'og_title' => $title,
            'description' => $description,
            'robots' => 'index, follow',
            'canonical' => $canonical,
            'type' => 'website',
            'image' => self::absoluteUrl(self::DEFAULT_IMAGE_PATH),
            'image_alt' => $collectionName,
            'json_ld' => $jsonLd,
        ];
    }

    /**
     * Metadata & JSON-LD untuk halaman Event Terdekat.
     *
     * @param  Collection<int, array<string, mixed>>  $events
     * @return array<string, mixed>
     */
    public static function forNearby(string $selectedCity, Collection $events): array
    {
        $isSpecificCity = $selectedCity !== '' && $selectedCity !== 'Semua Kota';

        $title = $isSpecificCity
            ? Str::limit("Event Terdekat di {$selectedCity}", 56, '…').' | '.self::SITE_NAME
            : 'Event Terdekat di Indonesia | '.self::SITE_NAME;

        $description = $isSpecificCity
            ? self::trimDescription("Temukan jadwal acara dan konser terdekat di {$selectedCity}. Pesan e-tiket resmi secara cepat dan aman melalui platform Hajirin.")
            : self::trimDescription('Temukan event, konser, workshop, dan seminar terdekat di kotamu. Filter berdasarkan kota dan pesan e-tiket QR resmi di Hajirin.');

        $canonical = $isSpecificCity
            ? route('events.nearby', ['city' => $selectedCity])
            : route('events.nearby');

        $topEvents = $events->take(12)->values();

        $jsonLd = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => $isSpecificCity ? "Event Terdekat di {$selectedCity}" : 'Event Terdekat di Indonesia',
                'description' => $description,
                'url' => $canonical,
                'inLanguage' => 'id-ID',
            ],
            self::breadcrumbSchema([
                ['name' => 'Beranda', 'url' => url('/')],
                ['name' => 'Event Terdekat', 'url' => route('events.nearby')],
            ]),
        ];

        if ($topEvents->isNotEmpty()) {
            $jsonLd[] = [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'name' => $isSpecificCity ? "Daftar Event di {$selectedCity}" : 'Daftar Event Terdekat',
                'numberOfItems' => $topEvents->count(),
                'itemListElement' => $topEvents->map(fn (array $item, int $index): array => [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'url' => route('event.show', $item['slug']),
                    'name' => (string) $item['title'],
                ])->all(),
            ];
        }

        return [
            'title' => $title,
            'og_title' => $title,
            'description' => $description,
            'robots' => 'index, follow',
            'canonical' => $canonical,
            'type' => 'website',
            'image' => self::absoluteUrl(self::DEFAULT_IMAGE_PATH),
            'image_alt' => $title,
            'json_ld' => $jsonLd,
        ];
    }

    /**
     * Metadata & JSON-LD untuk halaman dokumen legal publik.
     *
     * @return array<string, mixed>
     */
    public static function forLegal(string $pageTitle, string $description, string $canonicalPath): array
    {
        $fullTitle = Str::limit($pageTitle, 56, '…').' | '.self::SITE_NAME;
        $canonical = self::absoluteUrl($canonicalPath);
        $trimmedDesc = self::trimDescription($description);

        return [
            'title' => $fullTitle,
            'og_title' => $fullTitle,
            'description' => $trimmedDesc,
            'robots' => 'index, follow',
            'canonical' => $canonical,
            'type' => 'website',
            'image' => self::absoluteUrl(self::DEFAULT_IMAGE_PATH),
            'image_alt' => $fullTitle,
            'json_ld' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'WebPage',
                    'name' => $pageTitle,
                    'description' => $trimmedDesc,
                    'url' => $canonical,
                    'inLanguage' => 'id-ID',
                ],
                self::breadcrumbSchema([
                    ['name' => 'Beranda', 'url' => url('/')],
                    ['name' => $pageTitle, 'url' => $canonical],
                ]),
            ],
        ];
    }

    /**
     * Enkode array Schema.org JSON-LD secara aman agar tidak dapat memutus tag <script>.
     *
     * @param  array<string, mixed>  $schema
     */
    public static function encodeJsonLd(array $schema): string
    {
        $encoded = json_encode(
            $schema,
            JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT
        );

        return $encoded !== false ? $encoded : '{}';
    }

    /**
     * @param  list<array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    private static function breadcrumbSchema(array $items): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($items)->values()->map(fn (array $item, int $index): array => [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ])->all(),
        ];
    }

    private static function absoluteUrl(string $path): string
    {
        $trimmed = trim($path);

        if ($trimmed === '') {
            return url(self::DEFAULT_IMAGE_PATH);
        }

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        return url('/'.ltrim($trimmed, '/'));
    }

    private static function canonicalFromRequest(?Request $request): string
    {
        if (! $request) {
            return url('/');
        }

        $path = '/'.ltrim($request->path(), '/');

        return $path === '//' ? url('/') : url($path);
    }

    private static function cleanText(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strip_tags($text)));
    }

    private static function trimDescription(string $text): string
    {
        $clean = self::cleanText($text);

        if ($clean === '') {
            return self::DEFAULT_DESCRIPTION;
        }

        return Str::limit($clean, 158, '…');
    }
}
