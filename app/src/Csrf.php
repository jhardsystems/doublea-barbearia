<?php
declare(strict_types=1);

namespace DoubleA;

/** Token CSRF por sessão (padrão "synchronizer token"), validado em todos os POST. */
final class Csrf
{
    public static function token(): string
    {
        $t = Session::get('_csrf');
        if (!is_string($t) || strlen($t) !== 64) {
            $t = bin2hex(random_bytes(32));
            Session::set('_csrf', $t);
        }
        return $t;
    }

    public static function check(?string $given): bool
    {
        $t = Session::get('_csrf');
        return is_string($t) && is_string($given) && $given !== '' && hash_equals($t, $given);
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }
}
