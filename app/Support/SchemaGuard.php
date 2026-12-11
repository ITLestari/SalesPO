<?php

namespace App\Support;

use Illuminate\Console\Events\CommandStarting;
use RuntimeException;

/**
 * Mencegah SalesPO menjalankan DDL atau mengubah isi database milik pengguna lewat artisan
 * (ADR-0007): migrate*, db:seed, db:wipe, dan schema:dump hanya boleh untuk SQLite lokal proyek.
 *
 * Struktur 6 tabel di MySQL/MariaDB dikelola pengguna sendiri; migrasi di repo ini hanya
 * salinan untuk SQLite pengembangan & test.
 */
final class SchemaGuard
{
    /**
     * Perintah yang menjalankan DDL / mengisi data contoh.
     */
    private const GUARDED = ['db:seed', 'db:wipe', 'schema:dump'];

    public static function handle(CommandStarting $event): void
    {
        $connection = $event->input->hasOption('database')
            ? $event->input->getOption('database')
            : $event->input->getParameterOption('--database', null);

        self::assertAllowed((string) $event->command, is_string($connection) && $connection !== '' ? $connection : null);
    }

    public static function isGuarded(string $command): bool
    {
        return $command === 'migrate' || str_starts_with($command, 'migrate:') || in_array($command, self::GUARDED, true);
    }

    /**
     * @throws RuntimeException
     */
    public static function assertAllowed(string $command, ?string $connection = null): void
    {
        if (! self::isGuarded($command)) {
            return;
        }

        $name = $connection ?? (string) config('database.default');
        $driver = (string) config("database.connections.{$name}.driver", '');

        if ($driver !== 'sqlite') {
            throw new RuntimeException(
                "Perintah `{$command}` diblokir untuk koneksi `{$name}` ({$driver}). SalesPO tidak menjalankan DDL "
                .'atau mengisi data contoh di database milik pengguna; struktur 6 tabel dikelola pengguna sendiri '
                .'(ADR-0007). Migrasi & seeder hanya untuk SQLite lokal proyek.'
            );
        }
    }
}
