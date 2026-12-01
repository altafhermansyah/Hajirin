<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    private function configureGoogleOAuth(): void
    {
        config()->set('services.google.client_id', 'test-google-client-id.apps.googleusercontent.com');
        config()->set('services.google.client_secret', 'test-google-client-secret');
        config()->set('services.google.redirect', 'http://localhost/auth/google/callback');
    }

    public function test_redirect_fails_gracefully_when_google_oauth_is_not_configured(): void
    {
        config()->set('services.google.client_id', null);
        config()->set('services.google.client_secret', null);

        $this->get('/auth/google/redirect')
            ->assertRedirect('/')
            ->assertSessionHas('error');
    }

    public function test_redirect_builds_google_authorize_url_with_state_and_pkce(): void
    {
        $this->configureGoogleOAuth();

        $response = $this->get('/auth/google/redirect');
        $response->assertRedirect();

        $target = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $target);

        parse_str((string) parse_url($target, PHP_URL_QUERY), $query);

        $this->assertSame('test-google-client-id.apps.googleusercontent.com', $query['client_id'] ?? null);
        $this->assertSame('code', $query['response_type'] ?? null);
        $this->assertSame('S256', $query['code_challenge_method'] ?? null);
        $this->assertNotEmpty($query['state'] ?? null);
        $this->assertNotEmpty($query['code_challenge'] ?? null);
        $this->assertSame($query['state'], session('google_oauth_state'));
        $this->assertNotEmpty(session('google_oauth_verifier'));
    }

    public function test_callback_creates_new_verified_user_and_logs_in(): void
    {
        $this->configureGoogleOAuth();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-google-access-token',
                'token_type' => 'Bearer',
            ], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-123456',
                'email' => 'Budi.Santoso@gmail.com',
                'email_verified' => true,
                'name' => 'Budi Santoso',
            ], 200),
        ]);

        $response = $this->withSession([
            'google_oauth_state' => 'valid-state-token',
            'google_oauth_verifier' => 'valid-pkce-verifier-string',
        ])->get('/auth/google/callback?state=valid-state-token&code=valid-auth-code');

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('success');
        $this->assertAuthenticated();

        $user = User::where('email', 'budi.santoso@gmail.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('google-sub-123456', $user->google_id);
        $this->assertSame('USER', $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);
    }

    public function test_callback_links_existing_user_by_email_without_duplicating_account(): void
    {
        $this->configureGoogleOAuth();

        $existing = User::factory()->create([
            'email' => 'peserta.lama@gmail.com',
            'email_verified_at' => null,
            'role' => 'USER',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-google-access-token',
            ], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-existing-999',
                'email' => 'PESERTA.LAMA@gmail.com',
                'email_verified' => true,
                'name' => 'Nama Google Berbeda',
            ], 200),
        ]);

        $this->withSession([
            'google_oauth_state' => 'state-link',
            'google_oauth_verifier' => 'verifier-link',
        ])->get('/auth/google/callback?state=state-link&code=code-link')
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($existing);
        $this->assertSame(1, User::where('email', 'peserta.lama@gmail.com')->count());

        $existing->refresh();
        $this->assertSame('google-sub-existing-999', $existing->google_id);
        $this->assertNotNull($existing->email_verified_at);
    }

    public function test_callback_blocks_suspended_users(): void
    {
        $this->configureGoogleOAuth();

        User::factory()->create([
            'email' => 'blocked@gmail.com',
            'status' => 'SUSPENDED',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-token',
            ], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-blocked',
                'email' => 'blocked@gmail.com',
                'email_verified' => true,
                'name' => 'Blocked User',
            ], 200),
        ]);

        $this->withSession([
            'google_oauth_state' => 'state-blocked',
            'google_oauth_verifier' => 'verifier-blocked',
        ])->get('/auth/google/callback?state=state-blocked&code=code-blocked')
            ->assertRedirect('/')
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_callback_rejects_invalid_state_and_unverified_google_email(): void
    {
        $this->configureGoogleOAuth();

        // 1. State mismatch (CSRF)
        $this->withSession([
            'google_oauth_state' => 'expected-state',
            'google_oauth_verifier' => 'verifier',
        ])->get('/auth/google/callback?state=wrong-state&code=some-code')
            ->assertRedirect('/')
            ->assertSessionHas('error');

        $this->assertGuest();

        // 2. Unverified Google email
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-token',
            ], 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-sub-unverified',
                'email' => 'unverified@gmail.com',
                'email_verified' => false,
                'name' => 'Unverified',
            ], 200),
        ]);

        $this->withSession([
            'google_oauth_state' => 'state-ok',
            'google_oauth_verifier' => 'verifier-ok',
        ])->get('/auth/google/callback?state=state-ok&code=code-ok')
            ->assertRedirect('/')
            ->assertSessionHas('error');

        $this->assertGuest();
    }
}
