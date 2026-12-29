<?php
declare(strict_types=1);

namespace DoubleA;

/**
 * Sessão PHP com cookies seguros. O cookie de sessão é estritamente necessário
 * (proteção CSRF do formulário de marcação e autenticação do painel) — não exige consentimento.
 */
final class Session
{
    private const ADMIN_IDLE_SECONDS = 7200;      // 2 h sem atividade
    private const ADMIN_ABSOLUTE_SECONDS = 43200; // 12 h no máximo

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = self::isHttps();
        session_name($secure ? '__Host-doublea' : 'doublea_sess');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) self::ADMIN_ABSOLUTE_SECONDS);
        $path = Env::get('SESSION_SAVE_PATH');
        if ($path) {
            if (!preg_match('~^([a-zA-Z]:)?[\\\\/]~', $path)) {
                $path = APP_ROOT . '/' . $path;
            }
            if (!is_dir($path)) {
                @mkdir($path, 0700, true);
            }
            session_save_path($path);
        }
        session_start();
    }

    public static function isHttps(): bool
    {
        $forced = Env::get('SESSION_SECURE', 'auto');
        if ($forced === 'true' || $forced === '1') {
            return true;
        }
        if ($forced === 'false' || $forced === '0') {
            return false;
        }
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }
        // Atrás de um proxy de confiança (ex.: Cloudflare/HostGator), apenas se ativado no .env
        return Env::bool('TRUST_PROXY') && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::start();
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        self::start();
        unset($_SESSION[$key]);
    }

    public static function flash(string $type, string $message): void
    {
        self::start();
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type:string,message:string}> */
    public static function takeFlash(): array
    {
        self::start();
        $f = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $f;
    }

    /** @param ?string $csrf token a usar (o "manter conectado" repete-o, para as páginas já abertas continuarem válidas) */
    public static function loginAdmin(int $adminId, ?string $csrf = null): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $adminId;
        $_SESSION['admin_since'] = time();
        $_SESSION['admin_seen'] = time();
        $_SESSION['_csrf'] = $csrf ?? bin2hex(random_bytes(32));
    }

    public static function adminId(): ?int
    {
        self::start();
        $id = $_SESSION['admin_id'] ?? null;
        if (!is_int($id)) {
            return null;
        }
        $now = time();
        if ($now - (int) ($_SESSION['admin_seen'] ?? 0) > self::ADMIN_IDLE_SECONDS
            || $now - (int) ($_SESSION['admin_since'] ?? 0) > self::ADMIN_ABSOLUTE_SECONDS) {
            self::logout();
            return null;
        }
        $_SESSION['admin_seen'] = $now;
        return $id;
    }

    // ---------- "Manter conectado" (cookie próprio, só neste aparelho; conteúdo criado e validado em Auth) ----------

    private static function rememberName(): string
    {
        return self::isHttps() ? '__Host-doublea_adm' : 'doublea_adm';
    }

    public static function rememberCookie(): ?string
    {
        $v = $_COOKIE[self::rememberName()] ?? null;
        return is_string($v) && $v !== '' ? $v : null;
    }

    public static function setRememberCookie(string $token, int $expires): void
    {
        self::sendRemember($token, $expires);
        $_COOKIE[self::rememberName()] = $token;
    }

    public static function clearRememberCookie(): void
    {
        if (self::rememberCookie() !== null) {
            self::sendRemember('', 1);
            unset($_COOKIE[self::rememberName()]);
        }
    }

    private static function sendRemember(string $value, int $expires): void
    {
        if (!headers_sent()) {
            setcookie(self::rememberName(), $value, [
                'expires' => $expires,
                'path' => '/',
                'secure' => self::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        session_regenerate_id(true);
    }
}
