<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    private const AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    /**
     * Arahkan pengguna ke halaman otorisasi Google OAuth 2.0 (dengan CSRF state & PKCE S256).
     */
    public function redirect(Request $request): RedirectResponse
    {
        $clientId = trim((string) config('services.google.client_id'));
        $clientSecret = trim((string) config('services.google.client_secret'));

        if ($clientId === '' || $clientSecret === '') {
            return redirect('/')->with(
                'error',
                'Login dengan Google belum dikonfigurasi pada server ini. Silakan masuk menggunakan email dan kata sandi.'
            );
        }

        $state = Str::random(40);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $request->session()->put('google_oauth_state', $state);
        $request->session()->put('google_oauth_verifier', $verifier);

        $previousUrl = url()->previous();
        $returnPath = $this->extractSafeInternalPath($previousUrl);
        if ($returnPath !== null && ! str_starts_with($returnPath, '/auth/google')) {
            $request->session()->put('google_oauth_return_to', $returnPath);
        }

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);

        return redirect()->away(self::AUTHORIZE_URL.'?'.$query);
    }

    /**
     * Tangani callback dari Google OAuth 2.0, tautkan atau buat akun, lalu login sesi.
     */
    public function callback(Request $request): RedirectResponse
    {
        $expectedState = (string) $request->session()->pull('google_oauth_state', '');
        $verifier = (string) $request->session()->pull('google_oauth_verifier', '');
        $returnTo = $request->session()->pull('google_oauth_return_to');

        if ($request->filled('error')) {
            return redirect('/')->with('error', 'Proses masuk dengan Google dibatalkan.');
        }

        $receivedState = (string) $request->query('state', '');
        $code = trim((string) $request->query('code', ''));

        if ($expectedState === '' || $verifier === '' || $code === '' || ! hash_equals($expectedState, $receivedState)) {
            return redirect('/')->with('error', 'Sesi otorisasi Google tidak valid atau telah kedaluwarsa. Silakan coba lagi.');
        }

        $clientId = trim((string) config('services.google.client_id'));
        $clientSecret = trim((string) config('services.google.client_secret'));

        if ($clientId === '' || $clientSecret === '') {
            return redirect('/')->with('error', 'Konfigurasi Google OAuth pada server belum lengkap.');
        }

        $tokenResponse = Http::asForm()
            ->acceptJson()
            ->timeout(10)
            ->post(self::TOKEN_URL, [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'code' => $code,
                'code_verifier' => $verifier,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $this->redirectUri(),
            ]);

        $accessToken = (string) $tokenResponse->json('access_token', '');

        if (! $tokenResponse->successful() || $accessToken === '') {
            return redirect('/')->with('error', 'Gagal memverifikasi otorisasi Google. Silakan coba masuk kembali.');
        }

        $profileResponse = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(10)
            ->get(self::USERINFO_URL);

        if (! $profileResponse->successful()) {
            return redirect('/')->with('error', 'Gagal mengambil profil akun Google Anda. Silakan coba lagi.');
        }

        $googleSub = trim((string) $profileResponse->json('sub', ''));
        $rawEmail = trim((string) $profileResponse->json('email', ''));
        $emailVerified = (bool) $profileResponse->json('email_verified', false);
        $rawName = trim((string) $profileResponse->json('name', ''));

        if ($googleSub === '' || $rawEmail === '' || ! filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) {
            return redirect('/')->with('error', 'Data email dari akun Google tidak valid.');
        }

        if (! $emailVerified) {
            return redirect('/')->with('error', 'Alamat email pada akun Google Anda belum terverifikasi oleh Google.');
        }

        $normalizedEmail = mb_strtolower($rawEmail);
        $displayName = Str::limit($rawName !== '' ? $rawName : Str::before($normalizedEmail, '@'), 100, '');

        $user = User::query()
            ->where('google_id', $googleSub)
            ->orWhereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->first();

        $isNewUser = false;

        if ($user) {
            if ($user->isSuspended()) {
                return redirect('/')->with('error', 'Akun Anda sedang ditangguhkan (suspended) oleh Administrator platform.');
            }

            if (! empty($user->google_id) && ! hash_equals((string) $user->google_id, $googleSub)) {
                return redirect('/')->with('error', 'Email ini sudah terhubung dengan akun Google lain. Silakan masuk menggunakan metode akun asli Anda.');
            }

            $updates = [];
            $wasUnverified = $user->email_verified_at === null;

            if (empty($user->google_id)) {
                $updates['google_id'] = $googleSub;
            }

            if ($wasUnverified) {
                $updates['email_verified_at'] = now();
                // Cegah account pre-hijacking: reset kata sandi & remember_token akun yang belum pernah terverifikasi
                $updates['password'] = Hash::make(Str::random(40));
                $updates['remember_token'] = Str::random(60);
            }

            if ($user->terms_accepted_at === null) {
                $updates['terms_accepted_at'] = now();
            }

            if ($updates !== []) {
                $user->forceFill($updates)->save();
            }

            if ($wasUnverified) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        } else {
            $isNewUser = true;
            $user = new User([
                'name' => $displayName,
                'email' => $normalizedEmail,
                'phone' => null,
                'password' => Hash::make(Str::random(40)),
                'role' => 'USER',
            ]);
            $user->forceFill([
                'google_id' => $googleSub,
                'email_verified_at' => now(),
                'terms_accepted_at' => now(),
            ])->save();
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        $flashMessage = $isNewUser
            ? 'Akun Hajirin berhasil dibuat dan masuk melalui Google. Email Anda sudah otomatis terverifikasi!'
            : 'Berhasil masuk menggunakan akun Google.';

        if ($user->isAdmin()) {
            return redirect()->intended('/admin/dashboard')->with('success', $flashMessage);
        }

        if ($user->isEo()) {
            return redirect()->intended('/eo/dashboard')->with('success', $flashMessage);
        }

        $fallbackTarget = is_string($returnTo) && str_starts_with($returnTo, '/') && ! str_starts_with($returnTo, '//')
            ? $returnTo
            : '/dashboard';

        return redirect()->intended($fallbackTarget)->with('success', $flashMessage);
    }

    private function redirectUri(): string
    {
        $configured = trim((string) config('services.google.redirect'));

        return $configured !== '' ? $configured : route('auth.google.callback');
    }

    private function extractSafeInternalPath(string $url): ?string
    {
        $parsed = parse_url($url);
        if (! is_array($parsed)) {
            return null;
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $urlHost = $parsed['host'] ?? null;

        if ($urlHost !== null && $appHost !== null && strcasecmp($urlHost, $appHost) !== 0) {
            return null;
        }

        $path = $parsed['path'] ?? '/';
        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';

        return $path.$query;
    }
}
