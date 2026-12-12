<?php
date_default_timezone_set('Asia/Kolkata');
$dbUrl = getenv('POSTGRES_URL') ?: getenv('DATABASE_URL') ?: getenv('POSTGRES_URL_NON_POOLING');
$dbReady = false;
$conn = null;

function connectFurniTrack(string $url): PDO
{
    $db = parse_url($url);
    if (!$db || !in_array($db['scheme'] ?? '', ['postgres', 'postgresql'], true)
        || empty($db['host']) || !isset($db['user'], $db['pass'])) {
        throw new RuntimeException('Check the Postgres connection string.');
    }
    $host = $db['host'];
    $port = (int)($db['port'] ?? 5432);
    // Supavisor session mode keeps the time zone, schema and lastval() bound to one connection.
    if (str_ends_with($host, '.pooler.supabase.com') && $port === 6543) $port = 5432;
    $database = ltrim($db['path'] ?? '/postgres', '/');
    if (!preg_match('/^[a-zA-Z0-9_.-]+$/D', $host) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $database)) {
        throw new RuntimeException('Invalid Postgres host or database.');
    }
    $ssl = !getenv('VERCEL') && in_array($host,['localhost', '127.0.0.1'],true) ? 'prefer' : 'require';
    $pdo = new PDO(
        "pgsql:host=$host;port=$port;dbname=$database;sslmode=$ssl;connect_timeout=7",
        rawurldecode($db['user']), rawurldecode($db['pass']),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES => true, PDO::ATTR_PERSISTENT => false]
    );
    $pdo->exec("SET TIME ZONE 'Asia/Kolkata'; SET search_path = furnitrack, pg_catalog");
    if (!$pdo->query("SELECT to_regnamespace('furnitrack')")->fetchColumn()) {
        $pdo->beginTransaction();
        $pdo->exec('SELECT pg_advisory_xact_lock(501721337)');
        if (!$pdo->query("SELECT to_regnamespace('furnitrack')")->fetchColumn()) {
            $pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
        }
        $pdo->commit();
    }
    $pdo->query('SELECT 1 FROM web_sessions LIMIT 0');
    return $pdo;
}

if ($dbUrl) {
    try {
        $conn = connectFurniTrack($dbUrl);
        $dbReady = true;
    } catch (Throwable $exception) {
        error_log('FurniTrack database initialization failed. Code ' . $exception->getCode());
    }
}
unset($dbUrl, $exception);
