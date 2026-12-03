<?php
declare(strict_types=1);

$databaseUrl = getenv('DATABASE_URL');

try {
    if ($databaseUrl) {
        // Production (Render PostgreSQL)
        $parts = parse_url($databaseUrl);
        $host  = $parts['host'] ?? 'localhost';
        $port  = $parts['port'] ?? 5432;
        $db    = ltrim($parts['path'] ?? '', '/');
        $user  = $parts['user'] ?? '';
        $pass  = $parts['pass'] ?? '';

        $dsn = "pgsql:host={$host};port={$port};dbname={$db};sslmode=require";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } else {
        // Local development fallback (no hardcoded password)
        $host   = getenv('DB_HOST') ?: 'localhost';
        $port   = getenv('DB_PORT') ?: '5432';
        $dbname = getenv('DB_NAME') ?: 'home_theater';
        $user   = getenv('DB_USER') ?: 'postgres';
        $pass   = getenv('DB_PASS') ?: '';

        $dsn = "pgsql:host={$host};port={$port};dbname={$dbname}";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    die('Database connection error. Please check server configuration.');
}