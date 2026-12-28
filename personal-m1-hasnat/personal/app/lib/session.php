<?php
// lib/session.php — session disimpan di tabel `sesi` pada database bersama.
//
// Bawaan PHP menyimpan session sebagai file di server yang melayani. Di balik load balancer,
// form bisa ditampilkan server m1 tetapi dikirim ke server m2 yang tidak punya file itu,
// sehingga token CSRF selalu ditolak. Dengan database bersama, server mana pun bisa melanjutkan.

final class SesiDatabase implements SessionHandlerInterface
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
        $stmt = $this->pdo->prepare('SELECT data FROM sesi WHERE id = :id AND diperbarui > :batas');
        $stmt->execute([':id' => $id, ':batas' => time() - (int) ini_get('session.gc_maxlifetime')]);
        return (string) $stmt->fetchColumn();
    }

    public function write(string $id, string $data): bool
    {
        $stmt = $this->pdo->prepare('REPLACE INTO sesi (id, data, diperbarui) VALUES (:id, :data, :waktu)');
        return $stmt->execute([':id' => $id, ':data' => $data, ':waktu' => time()]);
    }

    public function destroy(string $id): bool
    {
        return $this->pdo->prepare('DELETE FROM sesi WHERE id = :id')->execute([':id' => $id]);
    }

    public function gc(int $max_lifetime): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM sesi WHERE diperbarui <= :batas');
        $stmt->execute([':batas' => time() - $max_lifetime]);
        return $stmt->rowCount();
    }
}

function start_session(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    try {
        $pdo = db();
        $pdo->query('SELECT 1 FROM sesi LIMIT 1');
        session_set_save_handler(new SesiDatabase($pdo), true);
    } catch (Throwable $ex) {
        // Database mati atau tabel `sesi` belum ada: pakai file bawaan PHP.
        // Cukup untuk satu server (XAMPP), tetapi form akan ditolak di balik load balancer.
        error_log('[rsvp] session memakai file, bukan database: ' . $ex->getMessage());
    }

    session_name('rsvp_sess');
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        // Ubuntu mematikan pembersihan session bawaan PHP (gc_probability = 0).
        'gc_probability'  => 1,
        'gc_divisor'      => 100,
    ]);
}
