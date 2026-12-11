# SalesPO

Aplikasi web progresif (PWA) untuk **Purchase Order** sales lapangan dan MPC.

## Stack

| Lapisan  | Teknologi                                                                                              |
| -------- | ------------------------------------------------------------------------------------------------------ |
| Backend  | Laravel 13, PHP ≥ 8.3 (production disarankan 8.4/8.5), Fortify (login username saja)                   |
| Frontend | Inertia v3, Vue 3.5, TypeScript, Tailwind CSS 4, reka-ui, Wayfinder                                    |
| Offline  | Service worker Workbox (vite-plugin-pwa), IndexedDB (Dexie)                                            |
| Database | MySQL 8.x milik pengguna (6 tabel, production), SQLite (pengembangan & test)                           |
| Lainnya  | dompdf (PDF), Pest, Larastan, Pint, Vite+ (oxlint/oxfmt); sesi & cache berbasis berkas, antrean `sync` |
