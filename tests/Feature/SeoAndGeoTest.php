<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Event;
use App\Models\TicketPrice;
use App\Models\TicketType;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\EventSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SeoAndGeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('seo:sitemap:xml');
        Cache::forget('seo:llms:txt');
    }

    public function test_home_renders_server_side_meta_open_graph_and_json_ld(): void
    {
        $this->seed([CategorySeeder::class, EventSeeder::class]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $html = $response->getContent();

        $this->assertStringContainsString('<title inertia>Hajirin — Platform Event &amp; E-Ticketing Indonesia</title>', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/').'">', $html);
        $this->assertStringContainsString('property="og:title"', $html);
        $this->assertStringContainsString('property="og:description"', $html);
        $this->assertStringContainsString('property="og:image" content="'.url('/images/og-hajirin.png').'"', $html);
        $this->assertStringContainsString('name="twitter:card" content="summary_large_image"', $html);

        $schemas = $this->extractJsonLd($html);
        $types = array_column($schemas, '@type');

        $this->assertContains('Organization', $types);
        $this->assertContains('WebSite', $types);
        $this->assertContains('ItemList', $types);
    }

    public function test_event_detail_renders_event_schema_offers_breadcrumb_and_escapes_script_tags(): void
    {
        $eo = User::factory()->create(['role' => 'EO', 'name' => 'Komunitas Kreatif']);
        $category = Category::create([
            'name' => 'Seminar',
            'slug' => 'seminar',
            'icon' => 'mic',
        ]);

        $event = Event::create([
            'eo_id' => $eo->id,
            'category_id' => $category->id,
            'title' => 'Konferensi AI </script><script>alert(1)</script> Jakarta',
            'slug' => 'konferensi-ai-jakarta-seo',
            'description' => 'Konferensi praktisi AI dan rekayasa perangkat lunak modern di Jakarta. </script>',
            'event_type' => 'OFFLINE',
            'city' => 'Jakarta',
            'venue_name' => 'JCC Senayan',
            'address' => 'Jl. Gatot Subroto, Senayan, Jakarta Pusat',
            'starts_at' => now()->addDays(10),
            'ends_at' => now()->addDays(10)->addHours(6),
            'banner_path' => '/images/events/tech_hero.webp',
            'status' => 'PUBLISHED',
        ]);

        $ticketType = TicketType::create([
            'event_id' => $event->id,
            'name' => 'Regular Pass',
            'initial_quota' => 50,
            'quota' => 25,
            'max_per_order' => 5,
            'status' => 'ACTIVE',
        ]);

        TicketPrice::create([
            'ticket_type_id' => $ticketType->id,
            'name' => 'Harga Resmi',
            'price' => 150000,
            'status' => 'ACTIVE',
        ]);

        $response = $this->get(route('event.show', $event->slug));
        $response->assertStatus(200);
        $html = $response->getContent();

        $this->assertStringContainsString('<meta name="robots" content="index, follow">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('event.show', $event->slug).'">', $html);
        $this->assertStringContainsString('property="og:image" content="'.url('/images/events/tech_hero.webp').'"', $html);
        $this->assertStringNotContainsString('</script><script>alert(1)</script>', $html);

        $schemas = $this->extractJsonLd($html);
        $eventSchema = collect($schemas)->firstWhere('@type', 'Event');
        $breadcrumb = collect($schemas)->firstWhere('@type', 'BreadcrumbList');

        $this->assertNotNull($eventSchema);
        $this->assertNotNull($breadcrumb);
        $this->assertSame('https://schema.org/OfflineEventAttendanceMode', $eventSchema['eventAttendanceMode']);
        $this->assertSame('https://schema.org/EventScheduled', $eventSchema['eventStatus']);
        $this->assertSame('IDR', $eventSchema['offers'][0]['priceCurrency']);
        $this->assertSame('150000.00', $eventSchema['offers'][0]['price']);
        $this->assertSame('https://schema.org/InStock', $eventSchema['offers'][0]['availability']);
    }

    public function test_private_and_auth_pages_emit_noindex_nofollow(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['role' => 'ADMIN']);

        $this->get('/forgot-password')
            ->assertStatus(200)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertStatus(200)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_robots_sitemap_and_llms_endpoints_expose_only_public_content(): void
    {
        $eo = User::factory()->create(['role' => 'EO']);
        $category = Category::create([
            'name' => 'Musik',
            'slug' => 'musik',
            'icon' => 'music',
        ]);

        Event::create([
            'eo_id' => $eo->id,
            'category_id' => $category->id,
            'title' => 'Konser Publik Hajirin',
            'slug' => 'konser-publik-hajirin',
            'description' => 'Konser musik publik untuk verifikasi sitemap dan llms.',
            'event_type' => 'OFFLINE',
            'city' => 'Bandung',
            'venue_name' => 'Sabuga ITB',
            'address' => 'Jl. Tamansari, Bandung',
            'starts_at' => now()->addDays(14),
            'ends_at' => now()->addDays(14)->addHours(4),
            'status' => 'PUBLISHED',
        ]);

        Event::create([
            'eo_id' => $eo->id,
            'category_id' => $category->id,
            'title' => 'Konser Draft Rahasia',
            'slug' => 'konser-draft-rahasia',
            'description' => 'Tidak boleh muncul di sitemap atau llms.',
            'event_type' => 'OFFLINE',
            'city' => 'Jakarta',
            'venue_name' => 'Studio Internal',
            'address' => 'Jl. Rahasia No. 1',
            'starts_at' => now()->addDays(20),
            'ends_at' => now()->addDays(20)->addHours(2),
            'status' => 'DRAFT',
        ]);

        // 1. /robots.txt
        $robots = $this->get('/robots.txt');
        $robots->assertStatus(200);
        $this->assertStringContainsString('text/plain', (string) $robots->headers->get('Content-Type'));
        $robots->assertSee('Disallow: /admin', false);
        $robots->assertSee('Disallow: /checkout', false);
        $robots->assertSee('User-agent: OAI-SearchBot', false);
        $robots->assertSee('Sitemap: '.route('seo.sitemap'), false);

        // 2. /sitemap.xml
        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertStatus(200);
        $this->assertStringContainsString('application/xml', (string) $sitemap->headers->get('Content-Type'));
        $xml = simplexml_load_string($sitemap->getContent());
        $this->assertNotFalse($xml);
        $sitemap->assertSee(route('event.show', 'konser-publik-hajirin'), false);
        $sitemap->assertSee(route('kategori.index', ['type' => 'musik']), false);
        $sitemap->assertDontSee('konser-draft-rahasia', false);

        // 3. /llms.txt (GEO)
        $llms = $this->get('/llms.txt');
        $llms->assertStatus(200);
        $this->assertStringContainsString('text/plain', (string) $llms->headers->get('Content-Type'));
        $llms->assertSee('# Hajirin', false);
        $llms->assertSee('Konser Publik Hajirin', false);
        $llms->assertSee('Bandung', false);
        $llms->assertDontSee('Konser Draft Rahasia', false);
    }

    public function test_default_open_graph_image_exists_and_is_valid_png(): void
    {
        $path = public_path('images/og-hajirin.png');
        $this->assertFileExists($path);

        $info = @getimagesize($path);
        $this->assertIsArray($info);
        $this->assertSame(IMAGETYPE_PNG, $info[2]);
        $this->assertSame(1200, $info[0]);
        $this->assertSame(630, $info[1]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractJsonLd(string $html): array
    {
        preg_match_all('/<script type="application\/ld\+json">([\s\S]*?)<\/script>/', $html, $matches);
        $decoded = [];

        foreach ($matches[1] ?? [] as $rawJson) {
            $parsed = json_decode($rawJson, true);
            $this->assertIsArray($parsed, 'JSON-LD harus valid JSON.');
            $decoded[] = $parsed;
        }

        return $decoded;
    }
}
