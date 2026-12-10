# Hajirin - Integrated Event Management & E-Ticketing System

**Hajirin** adalah platform manajemen event dan e-ticketing berbasis web yang dibangun menggunakan **Laravel 13**, **PostgreSQL 18**, dan **Inertia.js v3 + React 19**, serta berjalan di production pada **[https://hajirin.com](https://hajirin.com)** menggunakan **Docker Compose** (Google Cloud Compute Engine + Cloudflare).

Aplikasi ini mengintegrasikan katalog event publik (dengan optimasi SEO, Open Graph, dan GEO), autentikasi email OTP & Google OAuth 2.0, pembayaran **Midtrans Snap Sandbox** (QRIS, Virtual Account, E-Wallet, Kartu), e-tiket digital QR Code (cetak PDF & ekspor PNG), struk thermal digital, transfer tiket antar pengguna, manajemen acara & check-in oleh Event Organizer (EO) serta Staff, hingga moderasi, log audit keamanan, dan pelaporan keuangan oleh Administrator.

---

## Stack Teknologi

- **Backend:** Laravel 13 (PHP 8.4 dengan ekstensi `pdo_pgsql`, `pgsql`, `gd` WebP, `intl`, `zip`, `bcmath`, `pcntl`, `opcache`)
- **Database:** PostgreSQL 18+ (memanfaatkan `uuidv7()`, `ENUM`, `CHECK` constraints, partial unique indexes, dan `JSONB`)
- **Frontend:** React 19, Inertia.js v3 (dengan View Transitions API), Tailwind CSS v4, Vite 8, Lucide Icons, `jsqr` (fallback kamera QR)
- **Pembayaran:** Midtrans Snap Sandbox API (QRIS, VA, E-Wallet, Kartu) dengan webhook terverifikasi signature (`POST /webhooks/midtrans`) serta fallback mode simulasi lokal
- **Autentikasi, Email & Keamanan:** Session Auth + Verifikasi OTP 6-Digit, Kebijakan Kata Sandi Kuat, Reset Sandi via Email, Google OAuth 2.0 (PKCE S256), `SecurityHeaders` middleware, Queued Mailables (`database` queue)
- **SEO & GEO:** Server-rendered Meta/Open Graph/Twitter Cards, Schema.org JSON-LD (`Organization`, `WebSite`, `Event`, `Offer`, `BreadcrumbList`), dynamic `/robots.txt`, `/sitemap.xml`, dan `/llms.txt`
- **Containerization & Deployment:** Multi-stage `Dockerfile` (Node 22 -> PHP 8.4-FPM -> Nginx 1.27 Alpine), `docker-compose.yml` (5 service), Google Cloud Compute Engine (Jakarta), Cloudflare Proxy & DNS
- **Testing & Code Quality:** PHPUnit 12, Laravel Pint

---

## Tim Pengembang & Pembagian Peran (Kelompok 3)

Pembagian tanggung jawab utama dilakukan berdasarkan sisi peran (*Admin*, *Event Organizer*, dan *User/Guest*), dengan pemetaan Master (M1-M3) dan Transaksi (T1-T5) yang terkait pada masing-masing sisi:

| Nama | NIM | Peran | Master / Transaksi | Bagian yang Dikerjakan |
| :--- | :--- | :--- | :--- | :--- |
| **Altaf Muhammad Hermansyah** | 434251001 | Ketua - Sisi Admin & Repository | M1 Pengguna, M3 Kategori, T2/T3/T5 (Moderasi) | Pengelolaan repository & RBAC (`roles`), Dashboard Admin, CRUD Pengguna & Kategori, Verifikasi EO, Moderasi Event, Manajemen Pesanan/Tiket/Refund, Check-In Scanner Admin, Log Audit Keamanan, Laporan Keuangan & Export PDF |
| **Shobiburrahmat Al Fahruz Zabad** | 434251003 | Anggota - Sisi Event Organizer (EO) | M2 Event & Tiket, T3/T4/T5 (Operasional EO) | Dashboard EO, CRUD Event & Jenis/Harga Tiket, Pengajuan Review & Pembatalan Event, Broadcast Pengumuman, Manajemen Staff Check-in, Daftar Peserta & Export CSV, Check-In Scanner QR Kamera/Manual, Profil Organisasi EO |
| **Ahmad Maulana Nugroho** | 434251014 | Anggota - Sisi User & Guest | T1 Checkout Tiket, T2 (Pengajuan EO) | Beranda, Katalog & Filter Kategori, Event Terdekat, Detail Event, Checkout Midtrans & E-Tiket QR (`/my-tickets`), Ekspor PNG/PDF & Struk Thermal, Transfer Tiket, Akun & Profil (`/dashboard`), Detail Invoice & Refund, Bookmark, Notifikasi In-App, Pengajuan EO |

---

## Pemetaan Data Master, Transaksi & Fitur Utama

### Tiga Data Master
1. **M1 - Pengguna (`users`, `roles`)**: CRUD lengkap oleh Admin (`/admin/users`), pencarian, filter role/status, pagination, proteksi hapus jika masih terikat transaksi/event, dan fitur tangguhkan (*suspend*) akun dengan pencabutan sesi database.
2. **M2 - Event & Tiket (`events`, `ticket_types`, `ticket_prices`)**: Pengelolaan event oleh EO (`/eo/events`), penugasan staff check-in (`event_staff`), dan moderasi/hapus oleh Admin (`/admin/events`).
3. **M3 - Kategori Event (`categories`)**: CRUD lengkap oleh Admin (`/admin/categories`), auto-slug, pencarian, pengurutan, pagination, dan pencegahan hapus jika masih digunakan oleh `events`.

### Lima Transaksi Inti & Fitur Lanjutan
1. **T1 - Pemesanan / Checkout Tiket (`orders`, `order_items`, `tickets`, `payments`)**: Transaksi atomik dalam `DB::transaction()` dengan `idempotency_key`, penguncian kuota (`lockForUpdate()`), pembayaran via **Midtrans Snap Sandbox** + sinkronisasi/webhook, jendela pembayaran 15 menit (auto-expire via scheduler), struk thermal (`ReceiptPrinter`), dan penerbitan e-tiket QR (`TicketCard`).
2. **T2 - Pengajuan & Verifikasi Akun EO (`eo_applications`)**: Alur dua role (`USER` mengunggah dokumen verifikasi privat -> `ADMIN` meninjau & menyetujui/menolak). Persetujuan memperbarui `users.role` & `users.role_id` menjadi `EO`.
3. **T3 - Pengajuan & Moderasi Publikasi Event (`events`)**: Alur moderasi `DRAFT` -> `PENDING_REVIEW` -> `PUBLISHED`/`REJECTED`, penyembunyian otomatis event yang sudah berakhir dari katalog publik, serta sinkronisasi status `ONGOING`/`COMPLETED` otomatis via scheduler.
4. **T4 - Check-In Tiket Peserta (`tickets`, `event_staff`)**: Validasi kode QR (kamera `BarcodeDetector` + fallback `jsqr`, scanner USB/manual, atau pencarian nama) oleh EO, Staff Event, maupun Admin dalam transaksi atomik.
5. **T5 - Pembatalan Event & Pengembalian Dana (`events`, `refunds`)**: Pembatalan event dengan notifikasi email/in-app otomatis (queued job) dan moderasi pengajuan refund oleh Admin (`APPROVED`/`REJECTED`).
6. **Halaman E-Tiket Khusus & Transfer Tiket (`/my-tickets`, `ticket_transfers`)**: Daftar e-tiket aktif & riwayat bergaya kartu stub perforasi ringkas, halaman detail e-tiket dengan QR Code, cetak **PDF** bergaya boarding pass, unduh gambar **PNG** resolusi tinggi (2x Retina Canvas), serta transfer kepemilikan tiket dengan kode unik 6 karakter dan rotasi QR otomatis.
7. **Pengaturan Akun & Audit Keamanan (`/dashboard`, `audit_logs`)**: Pengaturan profil, riwayat pesanan, event disimpan, ekspor data akun (JSON), hapus akun mandiri, preferensi opt-out email broadcast, dan halaman Log Audit Admin (`/admin/audit-logs`).
8. **Laporan & Rekap (Query Builder)**: Laporan keuangan & komisi platform (`/admin/reports`, cetak PDF) serta laporan penjualan & kehadiran peserta EO (`/eo/dashboard`, `/eo/attendees`, export CSV).

---

## Matriks Hak Akses (RBAC)

Keterangan: **C** = Create, **R** = Read, **U** = Update, **D** = Delete, **-** = Tidak ada akses (respons `403 Forbidden` atau redirect login untuk Guest).

| Fitur | Guest | Peserta (`USER`) | Staff Event (`event_staff`) | Event Organizer (`EO`) | Administrator (`ADMIN`) |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **M1 Pengguna** | - | R U D (akun sendiri) | R U D (akun sendiri) | R U D (akun sendiri) | C R U D |
| **M2 Event & Tiket** | R (published) | R (published) | R (published) | C R U (miliknya) | R U D |
| **M3 Kategori** | R | R | R | R | C R U D |
| **T1 Checkout & E-Tiket** | - | C R (miliknya) | C R (miliknya) | C R (miliknya) | R U |
| **T2 Pengajuan & Verifikasi EO** | - | C R (miliknya) | C R (miliknya) | R (miliknya) | R U |
| **T3 Moderasi Publikasi Event** | - | - | - | C R (ajukan review) | R U (approve/reject) |
| **T4 Check-In Tiket** | - | R (e-tiket miliknya) | C R U (event ditugaskan) | C R U (event miliknya) | C R U |
| **T5 Pembatalan Event & Refund** | - | C R (refund miliknya) | C R (refund miliknya) | U (cancel event miliknya) | R U |
| **Transfer Tiket & Bookmark** | R (halaman klaim) | C R U D (miliknya) | C R U D (miliknya) | C R U D (miliknya) | R |
| **Laporan, Broadcast & Audit Log** | - | - | - | R + CSV + Broadcast | R + PDF + Audit Log |

---

## Skema Database (ERD Aktual)

Skema PostgreSQL 18 terdiri dari **19 tabel domain** (ditambah 5 tabel infrastruktur Laravel: `sessions`, `cache`, `jobs`, `job_batches`, `failed_jobs`). Seluruh primary key tabel domain menggunakan `UUID DEFAULT uuidv7()` kecuali tabel referensi/join `roles`, `categories`, `bookmarks`, dan `password_reset_tokens`.

```mermaid
erDiagram
    roles ||--o{ users : "assigns"
    users ||--o{ eo_applications : "submits"
    users ||--o{ eo_applications : "reviews"
    users ||--o{ events : "organizes"
    users ||--o{ events : "reviews"
    categories ||--o{ events : "categorizes"
    events ||--o{ event_staff : "assigns staff"
    users ||--o{ event_staff : "serves as"
    events ||--o{ ticket_types : "defines"
    ticket_types ||--o{ ticket_prices : "has prices"
    users ||--o{ orders : "places"
    events ||--o{ orders : "receives"
    orders ||--o{ order_items : "contains"
    ticket_types ||--o{ order_items : "referenced by"
    ticket_prices ||--o{ order_items : "priced by"
    orders ||--o{ tickets : "issues"
    order_items ||--o{ tickets : "generates"
    users ||--o{ tickets : "holds"
    users ||--o{ tickets : "checks in"
    tickets ||--o{ ticket_transfers : "transferred via"
    users ||--o{ ticket_transfers : "sends"
    users ||--o{ ticket_transfers : "receives"
    orders ||--o| payments : "paid via"
    orders ||--o{ refunds : "may request"
    users ||--o{ refunds : "requests"
    users ||--o{ refunds : "processes"
    users ||--o{ bookmarks : "saves"
    events ||--o{ bookmarks : "saved by"
    users ||--o{ notifications : "receives"
    users ||--o{ email_verification_codes : "verifies via"
    users ||--o{ audit_logs : "performs"

    roles {
        bigint id PK
        varchar code UK
        varchar name
    }
    users {
        uuid id PK
        bigint role_id FK
        varchar name
        varchar email UK
        varchar google_id UK
        varchar phone
        text avatar_path
        varchar role
        varchar status
        timestamptz email_verified_at
        timestamptz terms_accepted_at
        timestamptz password_changed_at
        boolean broadcast_emails_enabled
    }
    eo_applications {
        uuid id PK
        uuid user_id FK
        varchar organization_name
        varchar contact_phone
        text portfolio_url
        text document_path
        varchar status
        uuid reviewed_by FK
        timestamptz reviewed_at
    }
    categories {
        bigint id PK
        varchar name UK
        varchar slug UK
        varchar icon
    }
    events {
        uuid id PK
        uuid eo_id FK
        bigint category_id FK
        varchar title
        varchar slug UK
        varchar event_type
        varchar city
        varchar venue_name
        timestamptz starts_at
        timestamptz ends_at
        timestamptz reminder_h1_sent_at
        varchar status
        uuid reviewed_by FK
    }
    event_staff {
        uuid id PK
        uuid event_id FK
        uuid user_id FK
        varchar role
    }
    ticket_types {
        uuid id PK
        uuid event_id FK
        varchar name
        int initial_quota
        int quota
        int max_per_order
        varchar status
    }
    ticket_prices {
        uuid id PK
        uuid ticket_type_id FK
        varchar name
        numeric price
        varchar status
    }
    orders {
        uuid id PK
        uuid user_id FK
        uuid event_id FK
        varchar order_reference UK
        varchar idempotency_key
        varchar status
        numeric total_amount
        varchar attendee_name
        varchar attendee_email
        timestamptz expires_at
        timestamptz paid_at
    }
    order_items {
        uuid id PK
        uuid order_id FK
        uuid ticket_type_id FK
        uuid ticket_price_id FK
        int quantity
        numeric unit_price
        numeric subtotal
    }
    tickets {
        uuid id PK
        uuid order_id FK
        uuid order_item_id FK
        uuid holder_user_id FK
        varchar ticket_code UK
        varchar attendee_name
        varchar attendee_email
        varchar status
        timestamptz checked_in_at
        uuid checked_in_by FK
    }
    ticket_transfers {
        uuid id PK
        uuid ticket_id FK
        uuid from_user_id FK
        uuid to_user_id FK
        varchar recipient_name
        varchar recipient_email
        varchar token UK
        varchar status
        smallint attempts
        timestamptz expires_at
        timestamptz accepted_at
    }
    payments {
        uuid id PK
        uuid order_id FK
        varchar payment_reference
        varchar method
        varchar status
        numeric amount
        text snap_token
        text snap_redirect_url
        varchar gateway_transaction_id
        varchar gateway_payment_type
        varchar gateway_status
        timestamptz paid_at
    }
    refunds {
        uuid id PK
        uuid order_id FK
        uuid requested_by FK
        uuid processed_by FK
        numeric amount
        varchar status
        timestamptz requested_at
        timestamptz processed_at
    }
    bookmarks {
        bigint id PK
        uuid user_id FK
        uuid event_id FK
    }
    notifications {
        uuid id PK
        uuid user_id FK
        varchar type
        varchar title
        text action_url
        timestamptz read_at
    }
    email_verification_codes {
        uuid id PK
        uuid user_id FK
        varchar email
        varchar purpose
        varchar code_hash
        smallint attempts
        timestamptz expires_at
    }
    password_reset_tokens {
        varchar email PK
        varchar token
        timestamptz created_at
    }
    audit_logs {
        uuid id PK
        uuid actor_id FK
        varchar action
        varchar subject_type
        varchar subject_id
        varchar ip_address
        jsonb metadata
        timestamptz created_at
    }
```

### Tabel Infrastruktur Laravel
- `sessions`: penyimpanan sesi pengguna (`SESSION_DRIVER=database`, mendukung pencabutan sesi instan saat akun di-suspend)
- `cache` & `cache_locks`: penyimpanan cache bersama (`CACHE_STORE=database`, termasuk cache counter moderasi Admin, sitemap, dan `/llms.txt`)
- `jobs`, `job_batches`, `failed_jobs`: antrean background (`QUEUE_CONNECTION=database`) untuk pengiriman seluruh email transaksional (OTP, e-tiket, pengingat H-1, transfer, refund, broadcast, pembatalan event)

---

## Arsitektur Deployment Production (Docker Compose + GCP)

Produksi Hajirin berjalan di **Google Cloud Compute Engine** (Ubuntu 24.04 LTS, region `asia-southeast2` Jakarta) di belakang **Cloudflare** dengan orkestrasi **Docker Compose** (`Dockerfile` 3-stage + `docker-compose.yml` 5 service):

1. **`hajirin-nginx` (`nginx:1.27-alpine`)**: Web server & reverse proxy (ekspos port `80`), menyajikan aset hasil build Vite (`/build/`) dan file upload (`/storage/` secara read-only), lalu meneruskan request PHP ke `app:9000`.
2. **`hajirin-app` (`php:8.4-fpm-bookworm`)**: Runtime Laravel 13 + OPcache production.
3. **`hajirin-db` (`postgres:18-alpine`)**: Database PostgreSQL 18 dengan volume persisten `hajirin_pgdata` dan healthcheck `pg_isready` (terisolasi di internal bridge network `hajirin`, tidak terekspos ke publik).
4. **`hajirin-queue`**: Worker `php artisan queue:work` untuk memproses antrean email dan notifikasi secara asinkron.
5. **`hajirin-scheduler`**: Menjalankan `php artisan schedule:work` untuk seluruh tugas terjadwal aplikasi.

### Menjalankan dengan Docker Compose

```bash
# 1. Clone repository dan siapkan .env production
git clone https://github.com/altafhermansyah/Hajirin.git
cd Hajirin
cp .env.example .env

# 2. Isi .env (DB_HOST=db, DB_PASSWORD, APP_URL, MAIL_*, GOOGLE_*, MIDTRANS_*)
# 3. Build dan jalankan seluruh container
docker compose up -d --build

# 4. Generate APP_KEY (salin hasil ke APP_KEY di .env lalu docker compose up -d)
docker compose exec app php artisan key:generate --show

# 5. Migrasi, seeding, symlink storage, dan cache production
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --force
docker compose exec app php artisan storage:link
docker compose exec app php artisan optimize
```

---

## Panduan Instalasi Lokal (Development)

### Prasyarat
- PHP >= 8.4 dengan ekstensi `pdo_pgsql`, `pgsql`, `gd` (dukungan WebP & JPEG), `mbstring`, `intl`, `zip`, `bcmath`
- Composer >= 2.x
- Node.js >= 22 & NPM
- PostgreSQL >= 18 (wajib untuk fungsi bawaan `uuidv7()`)

### Langkah Instalasi

```bash
# 1. Clone repository
git clone https://github.com/altafhermansyah/Hajirin.git
cd Hajirin

# 2. Install dependensi backend & frontend
composer install
npm install

# 3. Salin file environment dan generate app key
cp .env.example .env
php artisan key:generate

# 4. Atur koneksi PostgreSQL, SMTP email, Google OAuth, dan Midtrans Sandbox di .env:
#    DB_CONNECTION=pgsql, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD
#    MAIL_MAILER=smtp, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD
#    GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, GOOGLE_REDIRECT_URI
#    MIDTRANS_SERVER_KEY, MIDTRANS_CLIENT_KEY, MIDTRANS_IS_PRODUCTION=false
#    Lalu jalankan migrasi, seeder, dan symlink storage:
php artisan migrate --seed
php artisan storage:link

# 5. Jalankan server development (Laravel + Vite + Queue)
composer run dev

# Atau jalankan terpisah:
# php artisan serve
# npm run dev
# php artisan queue:work
# php artisan schedule:work
```

### Tugas Terjadwal (Scheduler)
Didefinisikan di `routes/console.php` dan aktif otomatis saat `php artisan schedule:work` (atau container `hajirin-scheduler`) berjalan:
- `hajirin:expire-pending-orders` *(setiap menit)*: mengkedaluwarsakan pesanan `PENDING` lewat 15 menit & mengembalikan kuota tiket.
- `hajirin:sync-event-statuses` *(setiap 5 menit)*: menyinkronkan status `PUBLISHED` -> `ONGOING` -> `COMPLETED`.
- `hajirin:send-event-reminders` *(setiap jam)*: mengirim email pengingat H-1 (24 jam sebelum acara) kepada pemegang tiket aktif.
- `hajirin:prune-stale-records` *(harian)*: membersihkan kode OTP, notifikasi lama, token reset sandi, dan transfer tiket yang sudah kedaluwarsa.
- `hajirin:purge-eo-documents` *(harian)*: membersihkan berkas verifikasi EO yang melewati masa retensi & mencatatnya ke `audit_logs`.

### Menjalankan Pengujian Otomatis & Formatter

```bash
php artisan test
php vendor/bin/pint --dirty --format agent
```

---

## Daftar Akun Seeder

Setelah menjalankan `php artisan migrate --seed`, akun berikut siap digunakan untuk demo lokal *(wajib ganti kata sandi segera jika digunakan di server publik)*:

| Peran | Email | Password | Hak Akses |
| :--- | :--- | :--- | :--- |
| **Administrator (`ADMIN`)** | `admin@hajirin.com` | `password` | Dashboard Admin, Pengguna, Kategori, Event, EO, Pesanan, Tiket, Refund, Scanner, Laporan Keuangan, Log Audit |
| **Event Organizer (`EO`)** | `eo@hajirin.com` | `password` | Dashboard EO, Kelola Event & Tiket, Broadcast, Staff Check-in, Daftar Peserta & CSV, Check-In QR, Profil EO |
| **Peserta (`USER`)** | `peserta@hajirin.com` | `password` | Katalog Event, Checkout Midtrans & E-Tiket QR (`/my-tickets`), Transfer Tiket, Refund, Bookmark, Pengaturan Profil & Pengajuan EO |
