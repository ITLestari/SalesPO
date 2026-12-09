# SalesPO

Aplikasi web progresif (PWA) untuk **Purchase Order** sales lapangan dan MPC. SalesPO menggantikan formulir kertas `DokumenOrder`, tetap bisa dipakai saat offline, dan diteruskan ke ERP lewat konektor (tanpa akses langsung ke database ERP).

- **Sales**: membuat & mengubah PO untuk customer miliknya (online/offline), melihat status hingga diterima ERP.
- **MPC**: menyetujui (Posting) atau membatalkan PO, melihat rekap per produk, mencetak PDF.
- **Admin**: mengelola akun & 2FA, memantau integrasi ERP, membangun ulang katalog.

## Stack

| Lapisan  | Teknologi                                                                                          |
| -------- | -------------------------------------------------------------------------------------------------- |
| Backend  | Laravel 13, PHP ≥ 8.3 (production disarankan 8.4/8.5), Fortify (login username, TOTP 2FA, passkey) |
| Frontend | Inertia v3, Vue 3.5, TypeScript, Tailwind CSS 4, reka-ui, Wayfinder                                |
| Offline  | Service worker Workbox (vite-plugin-pwa), IndexedDB (Dexie)                                        |
| Database | MySQL 8.4 LTS (production), SQLite (pengembangan & test)                                           |
| Lainnya  | dompdf (PDF), Pest, Larastan, Pint, Vite+ (oxlint/oxfmt)                                           |

Alasan pemilihan ada di `docs/research/deep-research.md` dan `docs/adr/`.

## Memulai (pengembangan lokal)

Prasyarat: PHP 8.3+ (ekstensi `gd`, `pdo_sqlite`, `fileinfo`), Composer 2, Node.js 26.

```bash
composer setup        # composer install, .env, APP_KEY, migrate (SQLite), npm install, build
php artisan db:seed   # data contoh ERP + akun demo
composer dev          # server Laravel + worker antrean + Vite
```

Buka <http://localhost:8000>. Akun demo (kata sandi `password`):

| Username               | Peran | Catatan                             |
| ---------------------- | ----- | ----------------------------------- |
| `admin`                | Admin | Diminta mengaktifkan 2FA saat login |
| `mpc`                  | MPC   | Diminta mengaktifkan 2FA saat login |
| `dian`, `jeje`, `yana` | Sales | Tertaut salesman ERP contoh         |

Seeder demo menolak berjalan di production. Akun production dibuat dengan `php artisan salespo:create-user`.

## Perintah penting

| Perintah                                                  | Fungsi                                                                     |
| --------------------------------------------------------- | -------------------------------------------------------------------------- |
| `composer dev`                                            | Menjalankan server, worker antrean, dan Vite                               |
| `composer test`                                           | Pint (cek format) + Larastan + Pest                                        |
| `composer ci:check`                                       | Semua gerbang CI: lint/format frontend, type check, audit dependensi, test |
| `npm run check:fix`                                       | Memperbaiki lint & format frontend dan Markdown `docs/`                    |
| `npm run types:check`                                     | `vue-tsc` + type check service worker                                      |
| `php artisan salespo:create-user <username> --role=admin` | Membuat akun (kata sandi sementara tampil sekali)                          |
| `php artisan salespo:rebuild-catalog`                     | Membangun ulang katalog produk dari tabel cermin ERP                       |

Service worker hanya aktif pada build (`npm run build`), tidak saat `npm run dev`.

## Dokumentasi

| Dokumen                                                                | Isi                                                             |
| ---------------------------------------------------------------------- | --------------------------------------------------------------- |
| [`docs/01-overview.md`](docs/01-overview.md)                           | Tujuan, peran, bentuk dokumen, alur & status, glosarium         |
| [`docs/02-field-mapping.md`](docs/02-field-mapping.md)                 | Pemetaan formulir kertas ↔ SalesPO ↔ ERP                        |
| [`docs/03-architecture.md`](docs/03-architecture.md)                   | Arsitektur backend, frontend, dan offline                       |
| [`docs/04-data-model.md`](docs/04-data-model.md)                       | Model data                                                      |
| [`docs/05-integration.md`](docs/05-integration.md)                     | Kontrak API integrasi untuk konektor ERP                        |
| [`docs/06-security.md`](docs/06-security.md)                           | Kontrol keamanan per bab ASVS 5.0 & risiko residual             |
| [`docs/07-quality-performance.md`](docs/07-quality-performance.md)     | Gerbang kualitas, strategi test, anggaran & hasil ukur performa |
| [`docs/08-deployment-operations.md`](docs/08-deployment-operations.md) | Deployment, rollback, backup, pemantauan, troubleshooting       |
| [`docs/adr/`](docs/adr/README.md)                                      | Catatan keputusan arsitektur                                    |
| [`docs/PROGRESS.md`](docs/PROGRESS.md)                                 | Status fase & milestone                                         |

## Konvensi singkat

- **Bahasa:** UI, pesan error, dan dokumentasi memakai Bahasa Indonesia. Kode, identifier, dan pesan commit memakai Bahasa Inggris ([Conventional Commits](https://www.conventionalcommits.org/)).
- **Backend:** Form Request untuk validasi, Policy untuk otorisasi, Action (`app/Actions`) untuk logika bisnis, controller tipis. ULID di URL, bukan ID numerik.
- **Frontend:** route lewat Wayfinder (`@/routes`, `@/actions`), tanpa URL ditulis tangan. Badge status selalu warna + teks.
- **Test:** setiap fitur & kontrol keamanan memiliki test Pest. Jalankan `composer ci:check` sebelum membuat PR.

Panduan lengkap untuk kontributor (dan asisten AI) ada di [`CLAUDE.md`](CLAUDE.md).

## Keamanan

Jangan pernah meng-commit `.env`, kredensial, atau data ERP. Laporkan dugaan celah keamanan langsung ke tim pengembang internal, jangan lewat issue publik.
