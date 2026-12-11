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
