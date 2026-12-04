<?php

use App\Http\Controllers\Admin\AdminAuditLogController;
use App\Http\Controllers\Admin\AdminCategoryController;
use App\Http\Controllers\Admin\AdminCheckInController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminEventController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminOrganizerController;
use App\Http\Controllers\Admin\AdminRefundController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminSearchController;
use App\Http\Controllers\Admin\AdminTicketController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationOtpController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BookmarkController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\Eo\EoAttendeeController;
use App\Http\Controllers\Eo\EoBroadcastController;
use App\Http\Controllers\Eo\EoCheckInController;
use App\Http\Controllers\Eo\EoDashboardController;
use App\Http\Controllers\Eo\EoEventController;
use App\Http\Controllers\Eo\EoProfileController;
use App\Http\Controllers\Eo\EoStaffController;
use App\Http\Controllers\EoApplicationController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\StaffCheckInController;
use App\Http\Controllers\TicketTransferController;
use App\Http\Controllers\UserDashboardController;
use App\Http\Controllers\UserOrderController;
use App\Http\Controllers\UserProfileController;
use App\Http\Controllers\UserTicketController;
use App\Support\Seo;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Route Checkout & Pengajuan EO & Bookmark & Profil (Membutuhkan Login & Akun Aktif)
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
    Route::post('/checkout', [CheckoutController::class, 'store'])
        ->middleware('throttle:checkout')
        ->name('checkout.store');

    Route::get('/eo-applications/create', [EoApplicationController::class, 'create'])
        ->name('eo-applications.create');
    Route::post('/eo-applications', [EoApplicationController::class, 'store'])
        ->middleware('throttle:uploads')
        ->name('eo-applications.store');

    // Route Bookmark Event
    Route::post('/events/{event}/bookmark', [BookmarkController::class, 'toggle'])
        ->middleware('throttle:user-actions')
        ->name('events.bookmark');
    Route::get('/bookmarks', fn () => redirect('/dashboard#bookmark'))->name('bookmarks.index');

    // Route Verifikasi Email (OTP 6-Digit)
    Route::post('/email/otp/send', [EmailVerificationOtpController::class, 'send'])
        ->middleware('throttle:otp-send')
        ->name('email.otp.send');
    Route::post('/email/otp/verify', [EmailVerificationOtpController::class, 'verify'])
        ->middleware('throttle:otp-verify')
        ->name('email.otp.verify');

    // Route Profil User, Reset Sandi via Email, Export Data & Hapus Akun
    Route::get('/profile', [UserProfileController::class, 'show'])->name('profile');
    Route::match(['put', 'post'], '/profile', [UserProfileController::class, 'update'])
        ->middleware('throttle:uploads')
        ->name('profile.update');
    Route::post('/profile/password-reset-link', [UserProfileController::class, 'sendPasswordResetLink'])
        ->middleware('throttle:password-reset')
        ->name('profile.password-reset-link');
    Route::get('/profile/export-data', [UserProfileController::class, 'exportData'])
        ->middleware('throttle:5,60')
        ->name('profile.export-data');
    Route::patch('/profile/preferences', [UserProfileController::class, 'updatePreferences'])
        ->middleware('throttle:user-actions')
        ->name('profile.preferences');
    Route::delete('/profile', [UserProfileController::class, 'destroy'])
        ->middleware('throttle:5,60')
        ->name('profile.destroy');

    // Route Halaman Daftar & Detail E-Tiket + Scan QR + Transfer Tiket
    Route::get('/my-tickets', [UserTicketController::class, 'index'])->name('my-tickets.index');
    Route::get('/my-tickets/{orderReference}', [UserTicketController::class, 'show'])->name('my-tickets.show');
    Route::post('/tickets/{ticket}/transfer', [TicketTransferController::class, 'initiate'])
        ->middleware('throttle:user-actions')
        ->name('tickets.transfer');
    Route::delete('/ticket-transfers/{id}', [TicketTransferController::class, 'cancel'])
        ->middleware('throttle:user-actions')
        ->name('ticket-transfers.cancel');
    Route::post('/ticket-transfers/{token}/accept', [TicketTransferController::class, 'accept'])
        ->middleware('throttle:10,1')
        ->name('ticket-transfers.accept');

    // Route Pembayaran (Midtrans Snap / Simulasi) & Detail Pesanan / Invoice & Pengajuan Refund
    Route::get('/orders/{orderReference}/pay', [CheckoutController::class, 'pay'])->name('orders.pay');
    Route::post('/orders/{orderReference}/sync-payment', [CheckoutController::class, 'syncPayment'])
        ->middleware('throttle:checkout')
        ->name('orders.sync-payment');
    Route::post('/orders/{orderReference}/confirm-payment', [CheckoutController::class, 'confirmPayment'])
        ->middleware('throttle:checkout')
        ->name('orders.confirm-payment');
    Route::post('/orders/{orderReference}/cancel', [CheckoutController::class, 'cancelPending'])
        ->middleware('throttle:user-actions')
        ->name('orders.cancel');
    Route::get('/orders/{orderReference}', [UserOrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{orderReference}/refund', [UserOrderController::class, 'requestRefund'])
        ->middleware('throttle:5,1')
        ->name('orders.refund.store');

    // Route Notifikasi Pengguna
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])
        ->middleware('throttle:user-actions')
        ->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])
        ->middleware('throttle:user-actions')
        ->name('notifications.read');

    // Route Portal Check-in Khusus Staff Event
    Route::prefix('staff')->name('staff.')->group(function () {
        Route::get('/check-in', [StaffCheckInController::class, 'index'])->name('check-in.index');
        Route::post('/check-in', [StaffCheckInController::class, 'store'])
            ->middleware('throttle:60,1')
            ->name('check-in.store');
    });
});

// Route Home (100% dinamis dari database)
Route::get('/', HomeController::class)->name('home');

// Route Dashboard (Membutuhkan Login & Akun Aktif)
Route::get('/dashboard', UserDashboardController::class)
    ->middleware(['auth', 'active'])
    ->name('dashboard');

// Route Kategori Dinamis
Route::get('/kategori/{type?}', [CategoryController::class, 'index'])->name('kategori.index');

// Route Detail Event
Route::get('/event/{slug}', [EventController::class, 'show'])->name('event.show');

// Route Event Terdekat
Route::get('/event-terdekat', [EventController::class, 'nearby'])->name('events.nearby');

// Route Halaman Legal Publik (Ketentuan Layanan & Kebijakan Privasi)
Route::get('/syarat-ketentuan', fn () => Inertia::render('Legal/Terms')->withViewData([
    'seo' => Seo::forLegal(
        'Ketentuan Layanan',
        'Pelajari syarat dan ketentuan penggunaan layanan pemesanan e-tiket, transfer tiket, pengembalian dana, dan penyelenggaraan acara di Hajirin.',
        '/syarat-ketentuan',
    ),
]))->name('legal.terms');

Route::get('/kebijakan-privasi', fn () => Inertia::render('Legal/Privacy')->withViewData([
    'seo' => Seo::forLegal(
        'Kebijakan Privasi',
        'Kebijakan privasi Hajirin mengenai pengumpulan, penyimpanan, ekspor, dan penghapusan data pribadi pengguna sesuai ketentuan UU PDP Indonesia.',
        '/kebijakan-privasi',
    ),
]))->name('legal.privacy');

// Route SEO & GEO (Robots, XML Sitemap, dan /llms.txt)
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/llms.txt', [SeoController::class, 'llms'])->name('seo.llms');

// Webhook Notifikasi Pembayaran Midtrans (tanpa CSRF, diverifikasi dengan SHA-512 signature)
Route::post('/webhooks/midtrans', MidtransWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('webhooks.midtrans');

// Route Event Organizer (EO) Dashboard & Manajemen Event/Tiket
Route::middleware(['auth', 'active', 'eo'])->prefix('eo')->name('eo.')->group(function () {
    Route::get('/', fn () => redirect()->route('eo.dashboard'));
    Route::get('/dashboard', [EoDashboardController::class, 'index'])->name('dashboard');

    Route::get('/events', [EoEventController::class, 'index'])->name('events.index');
    Route::get('/events/create', [EoEventController::class, 'create'])->name('events.create');
    Route::post('/events', [EoEventController::class, 'store'])
        ->middleware('throttle:uploads')
        ->name('events.store');
    Route::get('/events/{id}/edit', [EoEventController::class, 'edit'])->whereUuid('id')->name('events.edit');
    Route::put('/events/{id}', [EoEventController::class, 'update'])
        ->whereUuid('id')
        ->middleware('throttle:uploads')
        ->name('events.update');
    Route::post('/events/{id}/submit', [EoEventController::class, 'submitForReview'])->whereUuid('id')->name('events.submit');
    Route::post('/events/{id}/cancel', [EoEventController::class, 'cancel'])->whereUuid('id')->name('events.cancel');

    Route::get('/attendees', [EoAttendeeController::class, 'index'])->name('attendees.index');
    Route::get('/attendees/export', [EoAttendeeController::class, 'export'])->name('attendees.export');
    Route::post('/broadcasts', [EoBroadcastController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('broadcasts.store');

    Route::get('/check-in', [EoCheckInController::class, 'index'])->name('check-in.index');
    Route::post('/check-in', [EoCheckInController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('check-in.store');

    Route::get('/staff', [EoStaffController::class, 'index'])->name('staff.index');
    Route::post('/staff', [EoStaffController::class, 'store'])->name('staff.store');
    Route::delete('/staff/{id}', [EoStaffController::class, 'destroy'])->name('staff.destroy');

    Route::get('/profile', [EoProfileController::class, 'show'])->name('profile.show');
    Route::match(['put', 'post'], '/profile', [EoProfileController::class, 'update'])
        ->middleware('throttle:uploads')
        ->name('profile.update');
});

// Route Admin Dashboard & Moderasi EO + Event
Route::middleware(['auth', 'active', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', fn () => redirect()->route('admin.dashboard'));
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::post('/eo-applications/{id}/approve', [AdminDashboardController::class, 'approveEoApplication'])
        ->name('eo-applications.approve');
    Route::post('/eo-applications/{id}/reject', [AdminDashboardController::class, 'rejectEoApplication'])
        ->name('eo-applications.reject');

    // Kelola Event Platform
    Route::get('/events', [AdminEventController::class, 'index'])->name('events.index');
    Route::post('/events/{id}/approve', [AdminEventController::class, 'approve'])->whereUuid('id')->name('events.approve');
    Route::post('/events/{id}/reject', [AdminEventController::class, 'reject'])->whereUuid('id')->name('events.reject');
    Route::post('/events/{id}/cancel', [AdminEventController::class, 'cancel'])->whereUuid('id')->name('events.cancel');
    Route::delete('/events/{id}', [AdminEventController::class, 'destroy'])->whereUuid('id')->name('events.destroy');

    // Manajemen Organizer (EO) & Verifikasi Dokumen
    Route::get('/organizers', [AdminOrganizerController::class, 'index'])->name('organizers.index');
    Route::get('/organizers/applications', [AdminOrganizerController::class, 'applications'])->name('organizers.applications');
    Route::get('/organizers/applications/{id}/document', [AdminOrganizerController::class, 'showDocument'])->whereUuid('id')->name('organizers.document');
    Route::post('/organizers/applications/{id}/approve', [AdminOrganizerController::class, 'approveApplication'])->whereUuid('id')->name('organizers.approve');
    Route::post('/organizers/applications/{id}/reject', [AdminOrganizerController::class, 'rejectApplication'])->whereUuid('id')->name('organizers.reject');
    Route::patch('/organizers/{id}/toggle-status', [AdminOrganizerController::class, 'toggleStatus'])->whereUuid('id')->name('organizers.toggle-status');
    Route::post('/organizers/{id}/revoke', [AdminOrganizerController::class, 'revoke'])->whereUuid('id')->name('organizers.revoke');

    // Kelola Kategori Event (Data Master Kategori - Resource Controller)
    Route::resource('categories', AdminCategoryController::class)
        ->only(['index', 'store', 'update', 'destroy']);

    // Kelola Pengguna (User Management)
    Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
    Route::put('/users/{id}', [AdminUserController::class, 'update'])->whereUuid('id')->name('users.update');
    Route::patch('/users/{id}/toggle-status', [AdminUserController::class, 'toggleStatus'])->whereUuid('id')->name('users.toggle-status');
    Route::delete('/users/{id}', [AdminUserController::class, 'destroy'])->whereUuid('id')->name('users.destroy');

    // Manajemen Pesanan & Transaksi Tiket
    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::patch('/orders/{id}/mark-as-paid', [AdminOrderController::class, 'markAsPaid'])->whereUuid('id')->name('orders.mark-as-paid');

    // Manajemen E-Tiket Individu
    Route::get('/tickets', [AdminTicketController::class, 'index'])->name('tickets.index');
    Route::post('/tickets/{id}/check-in', [AdminTicketController::class, 'checkIn'])->whereUuid('id')->name('tickets.check-in');

    // Manajemen Pengembalian Dana (Refund)
    Route::get('/refunds', [AdminRefundController::class, 'index'])->name('refunds.index');
    Route::post('/refunds/{id}/approve', [AdminRefundController::class, 'approve'])->whereUuid('id')->name('refunds.approve');
    Route::post('/refunds/{id}/reject', [AdminRefundController::class, 'reject'])->whereUuid('id')->name('refunds.reject');

    // Check-in Scanner Platform
    Route::get('/scanner', [AdminCheckInController::class, 'index'])->name('scanner.index');
    Route::post('/scanner', [AdminCheckInController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('scanner.store');

    // Pencarian Cepat Global Topbar Admin

    Route::get('/search', AdminSearchController::class)->name('search');

    // Laporan & Keuangan Platform (Financial Reporting & Settlements)
    Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export-pdf', [AdminReportController::class, 'exportPdf'])->name('reports.export-pdf');

    // Log Audit Keamanan & Akses Data Pribadi
    Route::get('/audit-logs', AdminAuditLogController::class)->name('audit-logs.index');
});

// Route Klaim Transfer Tiket (dapat dibuka publik untuk melihat detail & instruksi masuk/daftar)
Route::get('/ticket-transfers/{token}', [TicketTransferController::class, 'show'])
    ->name('ticket-transfers.show');

// Route Atur Ulang Kata Sandi via Token Email (dapat diakses guest maupun pengguna yang sedang login)
Route::get('/reset-password/{token}', [PasswordResetController::class, 'createReset'])
    ->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'resetPassword'])
    ->middleware('throttle:password-reset')
    ->name('password.store');

// Route Autentikasi & Lupa Kata Sandi (Guest)
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [PasswordResetController::class, 'createForgot'])
        ->name('password.request');

    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:auth-login')
        ->name('login');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:auth-register')
        ->name('register');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:password-reset')
        ->name('password.email');

    // Login & Daftar via Google OAuth 2.0
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->middleware('throttle:auth-login')
        ->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->middleware('throttle:auth-login')
        ->name('auth.google.callback');
});

// Route Keluar Akun (Logout)
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');
