<?php
declare(strict_types=1);

namespace Tebeb\Config;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;
    private static string $driver = 'sqlite';

    public static function driver(): string
    {
        return self::$driver;
    }

    public static function connection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $rootDir = dirname(__DIR__, 2);
        $driver = strtolower(self::env('DB_DRIVER', 'sqlite'));
        self::$driver = $driver;

        if ($driver === 'mysql') {
            $host = self::env('DB_HOST', '127.0.0.1');
            $port = self::env('DB_PORT', '3306');
            $name = self::env('DB_NAME', 'tibeb_design');
            $user = self::env('DB_USER', 'root');
            $pass = self::env('DB_PASS', '');

            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            self::$pdo = $pdo;
            return self::$pdo;
        }

        if ($driver !== 'sqlite') {
            throw new RuntimeException("Unsupported DB_DRIVER: {$driver}");
        }

        $relativePath = self::env('DB_SQLITE_PATH', 'database/tibeb.sqlite');
        $dbPath = str_starts_with($relativePath, '/')
            ? $relativePath
            : $rootDir . '/' . ltrim($relativePath, '/');

        $dir = dirname($dbPath);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Unable to create database directory: {$dir}");
        }

        $isNew = !file_exists($dbPath) || filesize($dbPath) === 0;
        $pdo = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');

        self::$pdo = $pdo;

        if ($isNew || !self::tableExists($pdo, 'collections')) {
            $schemaSql = file_get_contents($rootDir . '/database/schema.sqlite.sql');
            if ($schemaSql !== false) {
                $pdo->exec($schemaSql);
            }
            require_once $rootDir . '/database/seed.php';
            seedDatabase($pdo);
        }

        return self::$pdo;
    }

    public static function tableExists(PDO $pdo, string $table): bool
    {
        if (self::$driver === 'mysql') {
            $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
            $stmt->execute([$table]);
            return (bool) $stmt->fetchColumn();
        }
        $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=?");
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    }

    public static function env(string $key, string $default = ''): string
    {
        $val = $_ENV[$key] ?? getenv($key);
        if ($val === false || $val === null || $val === '') {
            return $default;
        }
        return (string) $val;
    }
}
