<?php

namespace Lir\Kit\Support;

use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use PDOException;
use Throwable;

/**
 * Database koneksi bawaan yang belum dibuat (berkas SQLite, atau database MySQL/MariaDB/PostgreSQL di servernya).
 * Diperiksa sebelum pemasangan mengubah apa pun, karena `migrate` tanpa interaksi tidak menawarkan untuk membuatnya.
 */
final class MissingDatabase
{
    private const SERVER_DRIVERS = ['mysql', 'mariadb', 'pgsql'];

    /** Kode galat MySQL/MariaDB untuk "Unknown database". */
    private const MYSQL_UNKNOWN_DATABASE = 1049;

    public function __construct(private DatabaseManager $db) {}

    /**
     * Nama database (atau path SQLite) yang belum ada, atau null bila sudah ada atau drivernya tidak diperiksa.
     *
     * @throws Throwable bila server database tidak bisa dihubungi karena alasan lain (mati, kata sandi salah)
     */
    public function name(): ?string
    {
        ['driver' => $driver, 'database' => $database] = $this->target();

        if ($driver === 'sqlite') {
            $inMemory = $database === '' || $database === ':memory:' || str_contains($database, 'mode=memory');

            return $inMemory || is_file($database) ? null : $database;
        }

        if (! in_array($driver, self::SERVER_DRIVERS, true)) {
            return null;
        }

        try {
            $this->db->connection()->getPdo();

            return null;
        } catch (Throwable $e) {
            if ($this->isUnknownDatabase($e, $driver, $database)) {
                return $database;
            }

            throw $e;
        }
    }

    /**
     * Membuat database yang dilaporkan name(), seperti yang dilakukan `migrate` saat dijalankan interaktif. Charset dan
     * collation diambil dari config koneksi.
     */
    public function create(): void
    {
        $connection = $this->db->getDefaultConnection();
        ['driver' => $driver, 'database' => $database] = $this->target();

        if ($driver === 'sqlite') {
            if (! is_dir(dirname($database))) {
                mkdir(dirname($database), 0755, true);
            }

            touch($database);

            return;
        }

        $key = "database.connections.{$connection}.database";

        try {
            // Terhubung ke server tanpa database tujuan (PostgreSQL: database bawaan "postgres").
            config([$key => $driver === 'pgsql' ? 'postgres' : null]);
            $this->db->purge($connection);
            $this->db->connection($connection)->getSchemaBuilder()->createDatabase($database);
        } finally {
            config([$key => $database]);
            $this->db->purge($connection);
        }
    }

    /**
     * @return array{driver: string|null, database: string}
     */
    private function target(): array
    {
        $config = (array) config('database.connections.'.$this->db->getDefaultConnection(), []);

        return [
            'driver' => isset($config['driver']) ? (string) $config['driver'] : null,
            'database' => (string) ($config['database'] ?? ''),
        ];
    }

    private function isUnknownDatabase(Throwable $e, string $driver, string $database): bool
    {
        $pdo = $e instanceof PDOException ? $e : $e->getPrevious();

        if (! $pdo instanceof PDOException) {
            return false;
        }

        if ($driver === 'pgsql') {
            return ($pdo->errorInfo[0] ?? null) === '08006' && Str::contains($pdo->getMessage(), '"'.$database.'"');
        }

        return (int) $pdo->getCode() === self::MYSQL_UNKNOWN_DATABASE
            || (int) ($pdo->errorInfo[1] ?? 0) === self::MYSQL_UNKNOWN_DATABASE;
    }
}
