<?php
declare(strict_types=1);

namespace DoubleA;

use DateTimeImmutable;

/**
 * Converte o formulário de indisponibilidades em períodos [início, fim) em hora de Portugal.
 *
 * Tipos:
 *  - full:  dias completos, da data de início à data de fim (inclusive);
 *  - daily: pausa nas mesmas horas em cada dia, da data de início à data de fim
 *           (ex.: 31/12 a 02/01, das 18:00 até ao fecho) — um período por dia;
 *  - range: período seguido, de uma data e hora até outra.
 */
final class TimeOff
{
    public const MAX_DAYS = 62;

    /**
     * @return list<array{0:DateTimeImmutable,1:DateTimeImmutable}>|null null se os dados forem inválidos
     */
    public static function periods(string $mode, string $startDate, string $endDate, string $startTime, string $endTime, bool $untilEndOfDay): ?array
    {
        if (!Clock::isValidDate($startDate) || !Clock::isValidDate($endDate) || $endDate < $startDate) {
            return null;
        }
        $days = (int) Clock::localDayStart($startDate)->diff(Clock::localDayStart($endDate))->days + 1;
        if ($days > self::MAX_DAYS + 1) {
            return null;
        }

        if ($mode === 'full') {
            return [[Clock::localDayStart($startDate), Clock::localDayStart($endDate)->modify('+1 day')]];
        }

        if ($mode === 'range') {
            $start = Clock::parseLocal($startDate, $startTime);
            $end = $untilEndOfDay ? Clock::localDayStart($endDate)->modify('+1 day') : Clock::parseLocal($endDate, $endTime);
            if ($start === null || $end === null || $end <= $start) {
                return null;
            }
            return [[$start, $end]];
        }

        if ($mode === 'daily') {
            $out = [];
            $day = Clock::localDayStart($startDate);
            for ($i = 0; $i < $days; $i++) {
                $date = $day->format('Y-m-d');
                $start = Clock::parseLocal($date, $startTime);
                $end = $untilEndOfDay ? $day->modify('+1 day') : Clock::parseLocal($date, $endTime);
                if ($start === null || $end === null || $end <= $start) {
                    return null;
                }
                $out[] = [$start, $end];
                $day = $day->modify('+1 day');
            }
            return $out;
        }

        return null;
    }
}
