# CLAUDE.md — Panduan kerja di repo SalesPO

Panduan untuk asisten AI (Claude Code) dan kontributor manusia. Ringkasan produk ada di `README.md` dan `docs/01-overview.md`.

## Batasan keras (jangan dilanggar)

- **ERP read-only.** Folder `D:\Faizin\Project\ERPLMS` hanya boleh dibaca: jangan membuat, mengubah, atau menghapus berkas apa pun di sana, termasuk lewat shell.
- **Jangan membaca, menyalin, atau menampilkan `.env`/kredensial ERP.**
- **SalesPO tidak boleh terhubung langsung ke database ERP.** Integrasi hanya lewat konektor di sisi ERP yang memanggil API SalesPO (ADR-0002).
- **Jangan menjalankan DDL atau mendesain tabel di database milik pengguna** (MySQL lokal/hosting, termasuk ERP). Pengembangan & test hanya memakai SQLite lokal proyek. Dokumen untuk sisi ERP cukup menyatakan kebutuhan, bukan desain tabel ERP.
- **Jangan `git commit` / `git push`.** Pengguna meng-commit sendiri; cukup usulkan pesan commit (Conventional Commits, Bahasa Inggris).
- **Jangan pernah meng-commit `.env` atau kredensial.**
- **Fakta versi/tanggal dukungan wajib diverifikasi dari sumber resmi** dan dicantumkan sumbernya (lihat `docs/research/deep-research.md` §2).

## Bahasa

- UI, pesan error/validasi, dan dokumentasi (`docs/`, README): **Bahasa Indonesia**.
- Kode, identifier, komentar teknis singkat, dan pesan commit: **Bahasa Inggris**. Komentar penjelasan aturan bisnis boleh berbahasa Indonesia, mengikuti gaya kode yang ada.

## Perintah

```bash
composer setup          # instalasi awal (SQLite)
php artisan db:seed     # data ERP contoh + akun demo (sandi "password")
composer dev            # server + worker antrean + Vite
composer test           # Pint --test + Larastan + Pest
composer ci:check       # semua gerbang CI (lint/format frontend & docs, tipe, audit, test)
npm run check:fix       # perbaiki lint/format frontend + Markdown docs
php artisan test --filter=NamaTest
```

Selesaikan pekerjaan hanya bila `composer ci:check` lulus. Paling tidak jalankan `composer test`, `npm run check`, dan `npm run types:check`.

## Peta kode

| Lokasi                                                                                  | Isi                                                                                                                                                                                                  |
| --------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Actions/`                                                                          | Logika bisnis (Orders, Integration, MasterData, Users). Controller memanggil action.                                                                                                                 |
| `app/Http/Controllers/`                                                                 | Controller tipis (Inertia render / JSON). `Integration/` = API konektor ERP.                                                                                                                         |
| `app/Http/Requests/`                                                                    | Form Request (validasi + pesan Indonesia)                                                                                                                                                            |
| `app/Policies/`                                                                         | Otorisasi (`PurchaseOrderPolicy`, `UserPolicy`)                                                                                                                                                      |
| `app/Http/Middleware/`                                                                  | `SecurityHeaders` (CSP, HSTS, no-store), `VerifyIntegrationSignature` (HMAC), `EnsureTwoFactorEnrolled`, `EnsureUserIsActive`, `EnsureUserHasRole`                                                   |
| `app/Models/Erp/`                                                                       | Model tabel cermin master ERP (nama & kolom sama dengan ERP)                                                                                                                                         |
| `app/Support/`                                                                          | `DocumentNumber`, `AuditTrail`, `ProductPhotos`, `OrderCarats`, `ReferenceData`, dll.                                                                                                                |
| `config/salespo.php`, `config/integration.php`, `config/security.php`                   | Aturan bisnis, integrasi, keamanan (semua lewat env)                                                                                                                                                 |
| `routes/web.php`, `routes/settings.php`, `routes/integration.php`, `routes/console.php` | Route aplikasi, pengaturan akun, API integrasi (`/api/integration/v1`), perintah artisan & jadwal                                                                                                    |
| `resources/js/pages/`                                                                   | Halaman Inertia (Vue + TS)                                                                                                                                                                           |
| `resources/js/lib/`                                                                     | `db.ts` (Dexie), `sync.ts` (antrean & sinkron), `session.ts` (pembersihan data saat logout/sesi berakhir), `pwa.ts`, `api.ts`, `orderForm.ts` (grid customer × kadar), `labels.ts` (label Indonesia) |
| `resources/sw/sw.ts`                                                                    | Service worker (Workbox, injectManifest)                                                                                                                                                             |
| `tests/Pest.php`                                                                        | Konstanta fixture ERP & helper (`seedErp`, `salesUser`, `mpcUser`, `adminUser`, `orderPayload`, `createOrder`, `integrationCall`, …)                                                                 |

`resources/js/actions`, `resources/js/routes`, dan `resources/js/wayfinder` di-generate Wayfinder (di-gitignore). Jangan diedit manual.

## Konvensi backend

- Form Request + Policy + Action + controller tipis. Jangan menaruh logika bisnis di controller atau komponen Vue.
- Perubahan status/isi PO: di dalam `DB::transaction`, `lockForUpdate()`, dan cek `version` (optimistic lock → 409). Nomor dokumen lewat `DocumentNumber::next()` **di dalam transaksi**.
- Event penting dicatat dengan `AuditTrail::record(...)`. Event ke ERP ditulis ke tabel `integration_outbox` dalam transaksi yang sama.
- URL publik memakai ULID (`Route::pattern` di `AppServiceProvider`); jangan mengekspos ID numerik.
- Sales hanya boleh melihat datanya sendiri: query daftar memakai scope `visibleTo`; PO milik orang lain → 404, bukan 403 (`Response::denyAsNotFound()` di `PurchaseOrderPolicy`).
- Konfigurasi baru: tambahkan ke `config/*.php` + `.env.example` (dengan komentar Indonesia). Jangan memakai `env()` di luar folder `config/`.
- `Model::shouldBeStrict()` aktif di luar production: eager-load relasi; lazy loading akan gagal di test.

## Konvensi frontend

- Route & URL lewat Wayfinder (`@/routes/...`, `@/actions/...`). Tidak ada URL string yang ditulis tangan.
- Prop halaman **tidak boleh** memakai nama prop bersama Inertia (`name`, `auth`, `notifications`, `sidebarOpen`), karena prop halaman menimpa prop bersama secara dangkal.
- Label mengikuti formulir kertas `DokumenOrder`. Badge status selalu warna + teks. Targetkan WCAG 2.1 AA (label form, fokus terlihat, kontras).
- Data offline: semua record IndexedDB milik pengguna diberi `userId` (ULID). Jangan menyimpan token/kata sandi di storage. Pembersihan saat logout/sesi berakhir ada di `lib/session.ts`.
- Halaman yang tersedia offline hanya `/dashboard`, `/orders/create`, `/orders/drafts` (lihat `resources/sw/sw.ts`). Menambah halaman offline berarti memperbarui allowlist SW dan `docs/03-architecture.md` §5.

## Konvensi test

- Pest, SQLite in-memory + `RefreshDatabase`. Nama test berbahasa Indonesia dan menjelaskan perilaku.
- Setiap fitur baru: test fitur (HTTP) + test otorisasi. Setiap kontrol keamanan baru: test + baris di `docs/06-security.md`.
- Halaman daftar baru: tambahkan ke `tests/Feature/Performance/QueryBudgetTest.php`.
- API integrasi diuji lewat `integrationCall()` (tanda tangan HMAC otomatis).

## Jebakan yang sudah diketahui

- Test berjalan di dalam transaksi (`RefreshDatabase`), jadi `DocumentNumber` versi "di luar transaksi" tidak dapat diuji.
- `time()` tidak terpengaruh `travel()` Carbon. Verifikasi timestamp HMAC memakai `time()`.
- Pelanggaran lazy loading hanya terpicu bila query menghidrasi lebih dari satu model.
- Di production: 2FA MPC/Admin dipaksa aktif; cookie sesi otomatis `__Host-` + `Secure` (`config/session.php`); `migrate:rollback/fresh/reset` & `db:wipe` diblokir.
- `npm install` memakai `ignore-scripts=true` (`.npmrc`). `package.json` punya override `glob` untuk advisory `workbox-build`; hapus bila vite-plugin-pwa sudah memperbaruinya.
- `vp check` juga memformat Markdown di `docs/`. Jalankan `npm run check:fix` setelah mengedit dokumen.
- Build frontend menjalankan Wayfinder, sehingga membutuhkan PHP + `vendor/`.
- SSR Inertia sengaja dimatikan (`config/inertia.php`). Bila dinyalakan, plugin Vite menjalankan SSR hanya di dev dan memicu _hydration mismatch_, sementara production tetap render di klien.
- Vite dev memakai `server.host: 'localhost'` (`vite.config.ts`). Jangan diganti alamat IP IPv6: alamat seperti `[::1]` tidak sah di CSP, sehingga CSS, font, dan HMR akan diblokir.
- `npm run build` menampilkan `WARN inlineDynamicImports option is deprecated` saat membangun service worker. Peringatan ini berasal dari vite-plugin-pwa, bukan dari `vite.config.ts`; abaikan.

## Dokumentasi yang harus dijaga

- Perubahan perilaku → perbarui dokumen terkait di `docs/` dan `docs/PROGRESS.md`.
- Keputusan arsitektur baru → ADR baru di `docs/adr/`. ADR lama tidak diedit; tandai "Digantikan oleh".
- Perubahan kontrak API integrasi → `docs/05-integration.md` (dan beri tahu tim ERP; kontrak berversi `/v1`).
