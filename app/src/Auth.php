<?php
declare(strict_types=1);

namespace DoubleA;

/** Autenticação do painel administrativo. */
final class Auth
{
    public const MIN_PASSWORD_LENGTH = 12;
    private const MAX_FAILS_PER_IP = 10;
    private const MAX_FAILS_PER_EMAIL = 5;
    private const WINDOW = 900; // 15 minutos

    public function __construct(private Database $db, private RateLimiter $limiter)
    {
    }

    /**
     * Devolve o id do administrador, ou uma mensagem de erro genérica
     * (nunca revela se o email existe).
     */
    public function attempt(string $email, string $password, string $ip): int|string
    {
        $email = mb_strtolower(trim($email));
        if ($this->limiter->tooMany('login_ip', $ip, self::MAX_FAILS_PER_IP, self::WINDOW)
            || ($email !== '' && $this->limiter->tooMany('login_email', $email, self::MAX_FAILS_PER_EMAIL, self::WINDOW))) {
            return 'Demasiadas tentativas falhadas. Aguarda 15 minutos antes de tentar novamente.';
        }

        $admin = $email === '' ? null : $this->db->one('SELECT id, password_hash, is_active FROM admins WHERE email = ?', [$email]);
        // Verifica sempre um hash para que o tempo de resposta não revele se a conta existe
        static $dummy = null;
        $dummy ??= password_hash('conta-inexistente', PASSWORD_DEFAULT);
        $hash = $admin['password_hash'] ?? $dummy;
        $ok = password_verify($password, (string) $hash) && $admin !== null && (int) $admin['is_active'] === 1;

        if (!$ok) {
            $this->limiter->hit('login_ip', $ip);
            if ($email !== '') {
                $this->limiter->hit('login_email', $email);
            }
            return 'Email ou palavra-passe incorretos.';
        }

        if (password_needs_rehash((string) $admin['password_hash'], PASSWORD_DEFAULT)) {
            $this->db->update('admins', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], ['id' => (int) $admin['id']]);
        }
        $this->db->update('admins', ['last_login_at' => Clock::nowDb()], ['id' => (int) $admin['id']]);
        $this->limiter->clear('login_email', $email);
        return (int) $admin['id'];
    }

    /** @return array<string,mixed>|null */
    public function current(): ?array
    {
        $id = Session::adminId();
        if ($id === null) {
            return null;
        }
        $admin = $this->db->one('SELECT id, email, name FROM admins WHERE id = ? AND is_active = 1', [$id]);
        if ($admin === null) {
            Session::logout();
        }
        return $admin;
    }

    public static function passwordProblem(string $password): ?string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return sprintf('A palavra-passe deve ter pelo menos %d caracteres.', self::MIN_PASSWORD_LENGTH);
        }
        if (mb_strlen($password) > 200) {
            return 'A palavra-passe é demasiado longa.';
        }
        return null;
    }

    public function createAdmin(string $email, string $name, string $password): int
    {
        $email = mb_strtolower(trim($email));
        if (!Validator::isEmail($email)) {
            throw new ValidationException(['email' => 'Email inválido.']);
        }
        if ($p = self::passwordProblem($password)) {
            throw new ValidationException(['password' => $p]);
        }
        $now = Clock::nowDb();
        $existing = $this->db->value('SELECT id FROM admins WHERE email = ?', [$email]);
        if ($existing !== null) {
            $this->db->update('admins', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'name' => $name, 'is_active' => 1, 'updated_at' => $now], ['id' => (int) $existing]);
            return (int) $existing;
        }
        return $this->db->insert('admins', [
            'email' => $email,
            'name' => $name,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function changePassword(int $adminId, string $current, string $new): ?string
    {
        $hash = $this->db->value('SELECT password_hash FROM admins WHERE id = ?', [$adminId]);
        if (!is_string($hash) || !password_verify($current, $hash)) {
            return 'A palavra-passe atual não está correta.';
        }
        if ($p = self::passwordProblem($new)) {
            return $p;
        }
        $this->db->update('admins', ['password_hash' => password_hash($new, PASSWORD_DEFAULT), 'updated_at' => Clock::nowDb()], ['id' => $adminId]);
        return null;
    }
}
