<?php
// Match the PHP session lifetime configured for this deployment.
final class DatabaseSessions implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private ?string $checkedId = null;
    private string|false $checkedPayload = false;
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
        if ($this->checkedId === $id) {
            $this->checkedId = null;
            return base64_decode($this->checkedPayload, true);
        }
        $payload = $this->run('SELECT payload FROM web_sessions WHERE id=? AND expires_at > now()', $id)->fetchColumn();
        return $payload === false ? '' : base64_decode($payload, true);
    }

    public function validateId(string $id): bool
    {
        $this->checkedPayload = $this->run('SELECT payload FROM web_sessions WHERE id=? AND expires_at > now()', $id)->fetchColumn();
        $this->checkedId = $this->checkedPayload === false ? null : $id;
        return $this->checkedId !== null;
    }

    public function write(string $id, string $data): bool
    {
        $this->run("INSERT INTO web_sessions (id, payload, expires_at) VALUES (?, ?, now() + make_interval(secs => CAST(? AS integer)))
            ON CONFLICT (id) DO UPDATE SET payload = excluded.payload, expires_at = excluded.expires_at",
            $id, [base64_encode($data), (int)ini_get('session.gc_maxlifetime')]);
        return true;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $stmt = $this->db->prepare("UPDATE web_sessions SET expires_at = now() + make_interval(secs => CAST(:ttl AS integer)) WHERE id=:id");
        $stmt->execute(['ttl' => (int)ini_get('session.gc_maxlifetime'), 'id' => hash('sha256', $id)]);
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
