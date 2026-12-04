<?php
declare(strict_types=1);

namespace DoubleA;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Datas e horas. Regra: a base de dados guarda UTC ("Y-m-d H:i:s");
 * tudo o que é mostrado ou introduzido pelo cliente/administrador está em Europe/Lisbon.
 */
final class Clock
{
    public const LOCAL_TZ = 'Europe/Lisbon';
    public const DB_FORMAT = 'Y-m-d H:i:s';

    private static ?DateTimeImmutable $frozen = null;

    public static function utc(): DateTimeZone
    {
        static $tz;
        return $tz ??= new DateTimeZone('UTC');
    }

    public static function local(): DateTimeZone
    {
        static $tz;
        return $tz ??= new DateTimeZone(self::LOCAL_TZ);
    }

    /** Agora, em UTC. */
    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('now', self::utc());
    }

    /** Apenas para testes. */
    public static function freeze(?DateTimeImmutable $at): void
    {
        self::$frozen = $at?->setTimezone(self::utc());
    }

    public static function nowDb(): string
    {
        return self::now()->format(self::DB_FORMAT);
    }

    public static function toDb(DateTimeImmutable $dt): string
    {
        return $dt->setTimezone(self::utc())->format(self::DB_FORMAT);
    }

    public static function fromDb(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, self::utc());
    }

    public static function toLocal(DateTimeImmutable|string $dt): DateTimeImmutable
    {
        if (is_string($dt)) {
            $dt = self::fromDb($dt);
        }
        return $dt->setTimezone(self::local());
    }

    /** Data local de hoje (Y-m-d). */
    public static function todayLocal(): string
    {
        return self::now()->setTimezone(self::local())->format('Y-m-d');
    }

    /**
     * Converte "Y-m-d" + "H:i" (hora local de Portugal) num instante.
     * Devolve null se o formato for inválido ou se a hora não existir (mudança para a hora de verão).
     */
    public static function parseLocal(string $date, string $time): ?DateTimeImmutable
    {
        if (!self::isValidDate($date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $time", self::local());
        if ($dt === false || $dt->format('Y-m-d H:i') !== "$date $time") {
            return null;
        }
        return $dt;
    }

    public static function isValidDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        return checkdate($m, $d, $y);
    }

    /** Início do dia local, como instante. */
    public static function localDayStart(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date . ' 00:00:00', self::local());
    }
}
