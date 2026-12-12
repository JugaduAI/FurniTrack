<?php
// IDs are hashed before storage. Authenticated sessions expire after two idle hours.
final class DatabaseSessions implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(private PDO $db) {}
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    private function run(string $sql, string $id, array $extra = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute([hash('sha256', $id), ...$extra]);
        return $stmt;
    }

    public function read(string $id): string|false
    {
        $payload = $this->run('SELECT payload FROM web_sessions WHERE id=? AND expires_at > now()', $id)->fetchColumn();
        return $payload === false ? '' : base64_decode($payload, true);
    }

    public function validateId(string $id): bool
    {
        return (bool)$this->run('SELECT 1 FROM web_sessions WHERE id=? AND expires_at > now()', $id)->fetchColumn();
    }

    public function write(string $id, string $data): bool
    {
        $this->run("INSERT INTO web_sessions (id, payload, expires_at) VALUES (?, ?, now() + interval '2 hours')
            ON CONFLICT (id) DO UPDATE SET payload = excluded.payload, expires_at = excluded.expires_at",
            $id, [base64_encode($data)]);
        return true;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $this->run("UPDATE web_sessions SET expires_at = now() + interval '2 hours' WHERE id=?", $id);
        return true;
    }

    public function destroy(string $id): bool
    {
        $this->run('DELETE FROM web_sessions WHERE id=?', $id);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return $this->db->exec('DELETE FROM web_sessions WHERE expires_at <= now()');
    }
}
session_name('FTSESSION');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_probability', '1');
ini_set('session.gc_divisor', '100');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
    'secure' => getenv('VERCEL') || !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
]);
session_set_save_handler(new DatabaseSessions($conn), true);
session_start();
