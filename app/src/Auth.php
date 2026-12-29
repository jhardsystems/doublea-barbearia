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
    public const REMEMBER_DAYS = 10;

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
        $id = Session::adminId() ?? $this->resume();
        if ($id === null) {
            return null;
        }
        $admin = $this->db->one('SELECT id, email, name FROM admins WHERE id = ? AND is_active = 1', [$id]);
        if ($admin === null) {
            Session::logout();
            Session::clearRememberCookie();
        }
        return $admin;
    }

    /**
     * Inicia a sessão depois de a palavra-passe ter sido confirmada. Com $remember, este aparelho fica
     * conectado REMEMBER_DAYS dias a contar de agora; o prazo não se renova com o uso.
     */
    public function login(int $adminId, bool $remember): void
    {
        if (!$remember) {
            Session::clearRememberCookie();
            Session::loginAdmin($adminId);
            return;
        }
        $expires = Clock::now()->getTimestamp() + self::REMEMBER_DAYS * 86400;
        $this->remember($adminId, $expires);
    }

    /** Depois de mudar a palavra-passe: os outros aparelhos saem, este continua com o mesmo prazo. */
    public function renewAfterPasswordChange(int $adminId): void
    {
        $token = Session::rememberCookie();
        $expires = $token === null ? 0 : (int) (explode('.', $token)[1] ?? 0);
        $now = Clock::now()->getTimestamp();
        if ($expires > $now && $expires <= $now + self::REMEMBER_DAYS * 86400) {
            $this->remember($adminId, $expires);
        } else {
            $this->login($adminId, false);
        }
    }

    private function remember(int $adminId, int $expires): void
    {
        $token = $this->rememberToken($adminId, $expires, bin2hex(random_bytes(16)));
        if ($token === null) {
            Session::loginAdmin($adminId);
            return;
        }
        Session::setRememberCookie($token, $expires);
        Session::loginAdmin($adminId, self::csrfFor($token));
    }

    /** Retoma a sessão a partir do cookie "manter conectado", se for autêntico e estiver no prazo. */
    private function resume(): ?int
    {
        $token = Session::rememberCookie();
        if ($token === null) {
            return null;
        }
        if (preg_match('~^(\d{1,10})\.(\d{1,12})\.([a-f0-9]{32})\.[a-f0-9]{64}$~D', $token, $m)
            && (int) $m[2] > Clock::now()->getTimestamp()) {
            $expected = $this->rememberToken((int) $m[1], (int) $m[2], $m[3]);
            if ($expected !== null && hash_equals($expected, $token)) {
                Session::loginAdmin((int) $m[1], self::csrfFor($token));
                return (int) $m[1];
            }
        }
        Session::clearRememberCookie();
        return null;
    }

    /**
     * id.prazo.aleatório.assinatura. A assinatura depende do hash da palavra-passe: mudar a palavra-passe
     * ou desativar a conta anula todos os aparelhos conectados, sem precisar de tabela própria.
     */
    private function rememberToken(int $adminId, int $expires, string $nonce): ?string
    {
        $hash = $this->db->value('SELECT password_hash FROM admins WHERE id = ? AND is_active = 1', [$adminId]);
        if (!is_string($hash) || $hash === '') {
            return null;
        }
        $data = $adminId . '.' . $expires . '.' . $nonce;
        return $data . '.' . hash_hmac('sha256', 'manter-conectado|' . $data, $hash . '|' . Env::get('APP_KEY', ''));
    }

    private static function csrfFor(string $token): string
    {
        return hash_hmac('sha256', 'csrf', $token);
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
