<?php
declare(strict_types=1);

namespace DoubleA;

/**
 * Limite de tentativas por janela de tempo, guardado na base de dados
 * (funciona em alojamento partilhado, sem Redis/memcached).
 * Os identificadores (IP, email, telefone) são guardados apenas como HMAC.
 */
final class RateLimiter
{
    public function __construct(private Database $db)
    {
    }

    public static function key(string $value): string
    {
        $secret = Env::get('APP_KEY', '');
        if ($secret === '' || $secret === null) {
            $secret = 'doublea-dev-only';
        }
        return hash_hmac('sha256', mb_strtolower(trim($value)), $secret);
    }

    public function tooMany(string $bucket, string $value, int $max, int $windowSeconds): bool
    {
        $since = Clock::toDb(Clock::now()->modify("-{$windowSeconds} seconds"));
        $count = (int) $this->db->value(
            'SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND key_hash = ? AND created_at >= ?',
            [$bucket, self::key($value), $since]
        );
        return $count >= $max;
    }

    public function hit(string $bucket, string $value): void
    {
        $this->db->insert('rate_limits', [
            'bucket' => $bucket,
            'key_hash' => self::key($value),
            'created_at' => Clock::nowDb(),
        ]);
    }

    public function clear(string $bucket, string $value): void
    {
        $this->db->run('DELETE FROM rate_limits WHERE bucket = ? AND key_hash = ?', [$bucket, self::key($value)]);
    }

    public function purgeOlderThan(int $seconds): int
    {
        $before = Clock::toDb(Clock::now()->modify("-{$seconds} seconds"));
        return $this->db->run('DELETE FROM rate_limits WHERE created_at < ?', [$before])->rowCount();
    }
}
