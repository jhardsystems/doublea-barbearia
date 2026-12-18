<?php
declare(strict_types=1);

namespace DoubleA;

final class Validator
{
    /** Remove espaços, hífenes, pontos e parênteses de um número de telefone. */
    public static function normalizePhone(string $phone): string
    {
        $p = preg_replace('/[\s\-\.\(\)]/', '', trim($phone)) ?? '';
        if (str_starts_with($p, '00')) {
            $p = '+' . substr($p, 2);
        }
        return $p;
    }

    /** Aceita números portugueses (9 dígitos, 2/3/9...) com ou sem +351, ou internacionais E.164. */
    public static function isPhone(string $phone): bool
    {
        $p = self::normalizePhone($phone);
        if (preg_match('/^(\+351)?[239]\d{8}$/', $p)) {
            return true;
        }
        return (bool) preg_match('/^\+[1-9]\d{7,14}$/', $p);
    }

    /**
     * Telemóvel português (para contactar o cliente pelo WhatsApp): 9 dígitos começados por
     * 91, 92, 93 ou 96, com ou sem +351/00351. Devolve o número no formato +351XXXXXXXXX,
     * ou null se não for válido.
     */
    public static function ptMobile(string $phone): ?string
    {
        $p = self::normalizePhone($phone);
        if (preg_match('/^(?:\+?351)?(9[1236]\d{7})$/', $p, $m)) {
            return '+351' . $m[1];
        }
        return null;
    }

    public static function isEmail(string $email): bool
    {
        return mb_strlen($email) <= 160 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function isHttpUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true);
    }

    /** Remove caracteres de controlo (exceto mudança de linha) e espaços nas pontas. */
    public static function cleanText(mixed $value, bool $multiline = false): string
    {
        $s = is_scalar($value) ? (string) $value : '';
        if (!mb_check_encoding($s, 'UTF-8')) {
            return '';
        }
        $s = str_replace("\r\n", "\n", $s);
        $pattern = $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u';
        $s = preg_replace($pattern, '', $s) ?? '';
        return trim($s);
    }

    public static function isTime(string $t): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
    }

    /** Converte "12,50" ou "12.50" em cêntimos; null se inválido. */
    public static function parsePriceToCents(string $value): ?int
    {
        $v = str_replace([' ', '€'], '', trim($value));
        $v = str_replace(',', '.', $v);
        if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $v)) {
            return null;
        }
        return (int) round(((float) $v) * 100);
    }
}
