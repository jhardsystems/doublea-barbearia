<?php
declare(strict_types=1);

namespace DoubleA;

/**
 * Contas da barbearia a partir das marcações (só leitura).
 *
 * Faturado = marcação concluída já começada, ou confirmada cuja hora já passou.
 * Por atender = marcação ativa que ainda não aconteceu.
 * Por confirmar = pendente cuja hora já passou: não entra nos valores até ser resolvida.
 * As canceladas nunca contam. O valor é o que ficou gravado na marcação, não o preço atual do serviço.
 */
final class Accounting
{
    public const MAX_DAYS = 1096;
    public const MAX_DAILY = 62;
    public const EMPTY = ['clients' => 0, 'services' => 0, 'billed' => 0, 'next_clients' => 0, 'next_services' => 0, 'next' => 0, 'unconfirmed' => 0];

    public function __construct(private Database $db)
    {
    }

    /** "billed", "next" ou "unconfirmed"; null se não conta. @param array<string,mixed> $b */
    public static function kind(array $b, string $nowDb): ?string
    {
        return match ($b['status']) {
            'completed' => (string) $b['starts_at'] <= $nowDb ? 'billed' : 'next',
            'confirmed' => (string) $b['ends_at'] <= $nowDb ? 'billed' : 'next',
            'pending' => (string) $b['ends_at'] <= $nowDb ? 'unconfirmed' : 'next',
            default => null,
        };
    }

    /**
     * Totais por dia local, por serviço e por profissional, entre duas datas (inclusive).
     *
     * @return array{days:array<string,array<string,int>>, services:list<array{name:string,count:int,billed:int}>, staff:list<array{name:string,count:int,billed:int}>}
     */
    public function read(string $from, string $to, ?int $staffId = null): array
    {
        $where = " WHERE b.status <> 'cancelled' AND b.starts_at >= ? AND b.starts_at < ?" . ($staffId !== null ? ' AND b.staff_id = ?' : '');
        $params = [Clock::toDb(Clock::localDayStart($from)), Clock::toDb(Clock::localDayStart($to)->modify('+1 day'))];
        if ($staffId !== null) {
            $params[] = $staffId;
        }
        $now = Clock::nowDb();
        $days = $services = $staff = $kinds = $dayOf = [];
        foreach ($this->db->all('SELECT b.id, b.staff_id, b.starts_at, b.ends_at, b.status, b.total_price_cents, s.name AS staff_name FROM bookings b JOIN staff s ON s.id = b.staff_id' . $where . ' ORDER BY b.starts_at', $params) as $b) {
            $id = (int) $b['id'];
            $kind = $kinds[$id] = self::kind($b, $now);
            $day = $dayOf[$id] = Clock::toLocal((string) $b['starts_at'])->format('Y-m-d');
            $days[$day] ??= self::EMPTY;
            if ($kind === 'billed') {
                $days[$day]['clients']++;
                $days[$day]['billed'] += (int) $b['total_price_cents'];
                $who = (int) $b['staff_id'];
                $staff[$who] ??= ['name' => (string) $b['staff_name'], 'count' => 0, 'billed' => 0];
                $staff[$who]['count']++;
                $staff[$who]['billed'] += (int) $b['total_price_cents'];
            } elseif ($kind === 'next') {
                $days[$day]['next_clients']++;
                $days[$day]['next'] += (int) $b['total_price_cents'];
            } else {
                $days[$day]['unconfirmed']++;
            }
        }
        foreach ($this->db->all('SELECT bs.booking_id, bs.service_id, bs.service_name, bs.price_cents FROM booking_services bs JOIN bookings b ON b.id = bs.booking_id' . $where . ' ORDER BY b.starts_at', $params) as $s) {
            $id = (int) $s['booking_id'];
            $kind = $kinds[$id] ?? null;
            if ($kind === 'next') {
                $days[$dayOf[$id]]['next_services']++;
            } elseif ($kind === 'billed') {
                $days[$dayOf[$id]]['services']++;
                $key = $s['service_id'] !== null ? 'i' . $s['service_id'] : 'n' . $s['service_name'];
                $services[$key] ??= ['name' => '', 'count' => 0, 'billed' => 0];
                $services[$key]['name'] = (string) $s['service_name'];
                $services[$key]['count']++;
                $services[$key]['billed'] += (int) $s['price_cents'];
            }
        }
        $top = static fn (array $a, array $b): int => [$b['billed'], $b['count']] <=> [$a['billed'], $a['count']];
        usort($services, $top);
        usort($staff, $top);
        return ['days' => $days, 'services' => $services, 'staff' => $staff];
    }

    /** Soma os dias entre duas datas. @param array<string,array<string,int>> $days @return array<string,int> */
    public static function sum(array $days, string $from, string $to): array
    {
        $t = self::EMPTY;
        foreach ($days as $day => $d) {
            if ($day >= $from && $day <= $to) {
                foreach ($d as $k => $v) {
                    $t[$k] += $v;
                }
            }
        }
        return $t;
    }

    /**
     * Divide o período em dias, semanas (segunda a domingo) ou meses, cortados pelos limites do período.
     *
     * @param array<string,array<string,int>> $days
     * @return list<array{from:string,to:string,sum:array<string,int>}>
     */
    public static function split(array $days, string $from, string $to, string $by): array
    {
        $out = [];
        for ($start = $from; $start <= $to; $start = self::shift($end, 1)) {
            $end = min($to, match ($by) {
                'mes' => self::month($start)[1],
                'semana' => self::week($start)[1],
                default => $start,
            });
            $out[] = ['from' => $start, 'to' => $end, 'sum' => self::sum($days, $start, $end)];
        }
        return $out;
    }

    /**
     * Período anterior equivalente. Mês e ano inteiros comparam com o mês e o ano anteriores;
     * se o período ainda está a decorrer, compara só com a mesma parte do anterior.
     *
     * @return array{0:string,1:string}|null
     */
    public static function previous(string $from, string $to, string $today): ?array
    {
        if ($from >= $today) {
            return null; // hoje ainda não acabou: comparar com ontem inteiro enganava
        }
        if ([$from, $to] === self::month($from)) {
            [$pf, $pt] = self::month(self::shift($from, -1));
        } elseif ([$from, $to] === self::year($from)) {
            [$pf, $pt] = self::year(self::shift($from, -1));
        } else {
            $pt = self::shift($from, -1);
            $pf = self::shift($pt, 1 - self::days($from, $to));
        }
        return $to > $today ? [$pf, min($pt, self::shift($pf, self::days($from, $today) - 1))] : [$pf, $pt];
    }

    public static function shift(string $date, int $days): string
    {
        return Clock::localDayStart($date)->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /** Número de dias entre duas datas, inclusive. */
    public static function days(string $from, string $to): int
    {
        return (int) (new \DateTimeImmutable($from, Clock::utc()))->diff(new \DateTimeImmutable($to, Clock::utc()))->days + 1;
    }

    /** @return array{0:string,1:string} */
    public static function week(string $date): array
    {
        $monday = self::shift($date, 1 - (int) Clock::localDayStart($date)->format('N'));
        return [$monday, self::shift($monday, 6)];
    }

    /** @return array{0:string,1:string} */
    public static function month(string $date): array
    {
        $d = Clock::localDayStart($date);
        return [$d->format('Y-m-01'), $d->format('Y-m-t')];
    }

    /** @return array{0:string,1:string} */
    public static function year(string $date): array
    {
        return [substr($date, 0, 4) . '-01-01', substr($date, 0, 4) . '-12-31'];
    }
}
