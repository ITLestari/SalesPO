# SalesPO

Aplikasi web progresif (PWA) untuk **Purchase Order** sales lapangan dan MPC. SalesPO menggantikan formulir kertas `DokumenOrder`, tetap bisa dipakai saat offline, dan diteruskan ke ERP lewat konektor (tanpa akses langsung ke database ERP).

- **Sales**: membuat PO untuk customer miliknya (online/offline); mengubah qty atau menghapus PO miliknya pada hari yang sama.
- **MPC**: melihat semua PO, mengisi PO atas nama sales, mengubah/menghapus PO kapan saja, melihat rekap per produk, mencetak PDF. Mendapat notifikasi "PO baru".
- **Admin**: semua akses MPC, ditambah kelola akun (tabel `user`).

Database memakai **6 tabel milik pengguna** (`user`, `permission`, `customer`, `product`, `productorder`, `productorderitem`) **tanpa DDL dan tanpa perubahan struktur** ([ADR-0007](docs/adr/0007-database-enam-tabel-tanpa-ddl.md)). Karena itu 2FA, status/persetujuan PO, dan riwayat status belum tersedia.

## Stack

| Lapisan  | Teknologi                                                                                              |
| -------- | ------------------------------------------------------------------------------------------------------ |
| Backend  | Laravel 13, PHP ≥ 8.3 (production disarankan 8.4/8.5), Fortify (login username saja)                   |
| Frontend | Inertia v3, Vue 3.5, TypeScript, Tailwind CSS 4, reka-ui, Wayfinder                                    |
| Offline  | Service worker Workbox (vite-plugin-pwa), IndexedDB (Dexie)                                            |
| Database | MySQL 8.x milik pengguna (6 tabel, production), SQLite (pengembangan & test)                           |
| Lainnya  | dompdf (PDF), Pest, Larastan, Pint, Vite+ (oxlint/oxfmt); sesi & cache berbasis berkas, antrean `sync` |

Alasan pemilihan ada di `docs/research/deep-research.md` dan `docs/adr/`.

## Memulai (pengembangan lokal, SQLite)

Prasyarat: PHP 8.3+ (ekstensi `gd`, `pdo_sqlite`, `fileinfo`), Composer 2, Node.js 26.

```bash
composer setup        # composer install, .env, APP_KEY, migrate (SQLite lokal), npm install, build
php artisan db:seed   # data contoh + akun demo (hanya SQLite)
composer dev          # server Laravel + Vite
```

Buka <http://localhost:8000>. Akun demo (kata sandi `password`; username tidak membedakan huruf besar/kecil):

| Username               | Peran       | Catatan                               |
| ---------------------- | ----------- | ------------------------------------- |
| `ADMIN`                | Admin       | `permission.Type` = A                 |
| `MPC`                  | MPC         | `permission.Type` = M                 |
| `DIAN`, `JEJE`, `YANA` | Sales       | Masing-masing punya customer contoh   |
| `SIMON`, `THEO`        | Sales       | Tanpa customer (hanya baris STOK)     |
| `GUDANG`               | Tanpa akses | `permission.Type` = X → login ditolak |

## Memakai database MySQL (`marketing`)

SalesPO **tidak membuat tabel**. Database harus sudah berisi 6 tabel sesuai `Doc/StrukturDB.md`.

1. Isi `.env`: `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE=marketing`, `DB_USERNAME`, `DB_PASSWORD`.
2. Periksa (hanya membaca): `php artisan salespo:check-db`.
3. Pastikan tabel `permission` punya baris ber-`Type` `A`, `M`, dan `S`. Buat admin pertama bila belum ada: `php artisan salespo:create-user ADMIN --permission=<ID permission tipe A>`.

`php artisan migrate`, `db:seed`, `db:wipe`, dan `schema:dump` **ditolak** untuk koneksi selain SQLite. Panduan production lengkap ada di [`docs/08-deployment-operations.md`](docs/08-deployment-operations.md).

## Perintah penting

| Perintah                                                       | Fungsi                                                                     |
| -------------------------------------------------------------- | -------------------------------------------------------------------------- |
| `composer dev`                                                 | Menjalankan server dan Vite                                                |
| `composer test`                                                | Pint (cek format) + Larastan + Pest                                        |
| `composer ci:check`                                            | Semua gerbang CI: lint/format frontend, type check, audit dependensi, test |
| `npm run check:fix`                                            | Memperbaiki lint & format frontend dan Markdown `docs/`                    |
| `npm run types:check`                                          | `vue-tsc` + type check service worker                                      |
| `php artisan salespo:check-db`                                 | Memeriksa 6 tabel di database yang dikonfigurasi (hanya membaca)           |
| `php artisan salespo:create-user <username> --permission=<ID>` | Membuat akun di tabel `user` (kata sandi sementara tampil sekali)          |
| `php artisan salespo:prune-cache`                              | Menghapus berkas cache kedaluwarsa (terjadwal harian 02.30)                |

Service worker hanya aktif pada build (`npm run build`), tidak saat `npm run dev`.

## Dokumentasi

| Dokumen                                                                | Isi                                                             |
| ---------------------------------------------------------------------- | --------------------------------------------------------------- |
| [`docs/01-overview.md`](docs/01-overview.md)                           | Tujuan, peran, bentuk dokumen, alur, glosarium                  |
| [`docs/02-field-mapping.md`](docs/02-field-mapping.md)                 | Pemetaan formulir kertas ↔ SalesPO ↔ tabel                      |
| [`docs/03-architecture.md`](docs/03-architecture.md)                   | Arsitektur backend, frontend, dan offline                       |
| [`docs/04-data-model.md`](docs/04-data-model.md)                       | Pemakaian 6 tabel, aturan penulisan PO, data di luar database   |
| [`docs/05-integration.md`](docs/05-integration.md)                     | Kontrak API integrasi untuk konektor ERP                        |
| [`docs/06-security.md`](docs/06-security.md)                           | Kontrol keamanan per bab ASVS 5.0 & risiko residual             |
| [`docs/07-quality-performance.md`](docs/07-quality-performance.md)     | Gerbang kualitas, strategi test, anggaran & hasil ukur performa |
| [`docs/08-deployment-operations.md`](docs/08-deployment-operations.md) | Deployment, rollback, backup, pemantauan, troubleshooting       |
| [`docs/adr/`](docs/adr/README.md)                                      | Catatan keputusan arsitektur                                    |
| [`docs/PROGRESS.md`](docs/PROGRESS.md)                                 | Status fase & milestone                                         |

## Konvensi singkat

- **Bahasa:** UI, pesan error, dan dokumentasi memakai Bahasa Indonesia. Kode, identifier, dan pesan commit memakai Bahasa Inggris ([Conventional Commits](https://www.conventionalcommits.org/)).
- **Backend:** Form Request untuk validasi, Policy untuk otorisasi, Action (`app/Actions`) untuk logika bisnis, controller tipis. Tidak ada DDL: struktur database dikelola pemiliknya.
- **Frontend:** route lewat Wayfinder (`@/routes`, `@/actions`), tanpa URL ditulis tangan.
- **Test:** setiap fitur & kontrol keamanan memiliki test Pest. Jalankan `composer ci:check` sebelum membuat PR.

Panduan lengkap untuk kontributor (dan asisten AI) ada di `CLAUDE.md` (di folder induk proyek).

## Keamanan

Jangan pernah meng-commit `.env`, kredensial, atau data ERP. Laporkan dugaan celah keamanan langsung ke tim pengembang internal, jangan lewat issue publik.
