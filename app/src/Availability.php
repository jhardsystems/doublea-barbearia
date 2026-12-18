<?php
declare(strict_types=1);

namespace DoubleA;

use DateTimeImmutable;

/**
 * Cálculo de disponibilidade — feito SEMPRE no servidor.
 *
 * Um horário de início T (duração D, intervalo de preparação B) é proposto se:
 *  - T e T+D estão dentro do horário de funcionamento do dia (hora de Portugal);
 *  - [T, T+D) não interseta nenhuma pausa do dia nem indisponibilidade da barbearia;
 *  - T está na grelha de horários (de slot_step_min em slot_step_min minutos desde a abertura)
 *    ou é o fim de uma marcação existente (mais o intervalo B), para marcar logo a seguir;
 *  - T respeita a antecedência mínima e o limite de dias no futuro;
 *  - existe pelo menos um profissional elegível (faz todos os serviços escolhidos) sem
 *    indisponibilidade em [T, T+D) e sem marcações ativas a menos de B minutos de [T, T+D).
 */
final class Availability
{
    /** Estados que ocupam o horário. "Concluída" também conta: o tempo foi (ou vai ser) usado. */
    public const BLOCKING_STATUSES = ['pending', 'confirmed', 'completed'];
    public const MAX_SERVICES = 6;

    public function __construct(private Database $db, private Settings $settings)
    {
    }

    /**
     * Valida e devolve os serviços ativos pedidos, pela ordem pedida.
     *
     * @param array<mixed> $ids
     * @return list<array<string,mixed>>
     */
    public function resolveServices(array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                $i = (int) $id;
                if ($i > 0 && !in_array($i, $clean, true)) {
                    $clean[] = $i;
                }
            }
        }
        if ($clean === []) {
            throw new ValidationException(['services' => 'Escolhe pelo menos um serviço.']);
        }
        if (count($clean) > self::MAX_SERVICES) {
            throw new ValidationException(['services' => sprintf('Podes escolher até %d serviços numa marcação.', self::MAX_SERVICES)]);
        }
        $rows = $this->db->all(
            'SELECT id, name, description, duration_min, price_cents, price_from FROM services WHERE is_active = 1 AND id IN (' . $this->db->inClause($clean) . ')',
            $clean
        );
        if (count($rows) !== count($clean)) {
            throw new ValidationException(['services' => 'Um dos serviços escolhidos já não está disponível. Volta ao primeiro passo e escolhe novamente.']);
        }
        $byId = [];
        foreach ($rows as $r) {
            $byId[(int) $r['id']] = $r;
        }
        return array_map(static fn (int $i) => $byId[$i], $clean);
    }

    /** @param list<array<string,mixed>> $services */
    public static function totalDuration(array $services): int
    {
        return array_sum(array_map(static fn ($s) => (int) $s['duration_min'], $services));
    }

    /** @param list<array<string,mixed>> $services */
    public static function totalPrice(array $services): int
    {
        return array_sum(array_map(static fn ($s) => (int) $s['price_cents'], $services));
    }

    /**
     * Profissionais ativos que fazem TODOS os serviços indicados.
     *
     * @param list<int> $serviceIds
     * @return list<array<string,mixed>>
     */
    public function eligibleStaff(array $serviceIds, ?int $onlyStaffId = null): array
    {
        if ($serviceIds === []) {
            return [];
        }
        $params = $serviceIds;
        $sql = 'SELECT s.id, s.name, s.role_title, s.sort_order FROM staff s
                JOIN staff_services ss ON ss.staff_id = s.id
                WHERE s.is_active = 1 AND ss.service_id IN (' . $this->db->inClause($serviceIds) . ')';
        if ($onlyStaffId !== null) {
            $sql .= ' AND s.id = ?';
            $params[] = $onlyStaffId;
        }
        $sql .= ' GROUP BY s.id, s.name, s.role_title, s.sort_order HAVING COUNT(DISTINCT ss.service_id) = ? ORDER BY s.sort_order, s.id';
        $params[] = count($serviceIds);
        return $this->db->all($sql, $params);
    }

    /**
     * Horários disponíveis por dia local, entre duas datas (inclusive).
     *
     * @param list<int> $staffIds
     * @return array<string, list<array{time:string, ts:int, staff:list<int>}>>
     */
    public function slotsForRange(string $fromDate, string $toDate, int $duration, array $staffIds, ?int $ignoreBookingId = null): array
    {
        $result = [];
        if ($staffIds === [] || $duration <= 0 || !Clock::isValidDate($fromDate) || !Clock::isValidDate($toDate) || $fromDate > $toDate) {
            return $result;
        }

        $step = max(5, $this->settings->int('slot_step_min'));
        $buffer = max(0, $this->settings->int('buffer_min')) * 60;
        $earliest = Clock::now()->getTimestamp() + max(0, $this->settings->int('min_notice_min')) * 60;
        $today = Clock::todayLocal();
        $lastDate = Clock::localDayStart($today)->modify('+' . max(1, $this->settings->int('max_advance_days')) . ' days')->format('Y-m-d');
        $durSec = $duration * 60;

        $hours = [];
        foreach ($this->db->all('SELECT weekday, is_open, opens_at, closes_at FROM business_hours') as $h) {
            $hours[(int) $h['weekday']] = $h;
        }
        $breaks = [];
        foreach ($this->db->all('SELECT weekday, starts_at, ends_at FROM breaks') as $b) {
            $breaks[(int) $b['weekday']][] = $b;
        }

        $rangeStart = Clock::toDb(Clock::localDayStart($fromDate)->modify('-1 day'));
        $rangeEnd = Clock::toDb(Clock::localDayStart($toDate)->modify('+2 days'));

        // Marcações que ocupam tempo (pendentes, confirmadas e concluídas)
        $busy = [];
        $params = array_merge($staffIds, [$rangeEnd, $rangeStart]);
        $sql = 'SELECT id, staff_id, starts_at, ends_at FROM bookings
                WHERE status IN (\'pending\', \'confirmed\', \'completed\') AND staff_id IN (' . $this->db->inClause($staffIds) . ')
                AND starts_at < ? AND ends_at > ?';
        foreach ($this->db->all($sql, $params) as $b) {
            if ($ignoreBookingId !== null && (int) $b['id'] === $ignoreBookingId) {
                continue;
            }
            $busy[(int) $b['staff_id']][] = [Clock::fromDb($b['starts_at'])->getTimestamp(), Clock::fromDb($b['ends_at'])->getTimestamp() + $buffer];
        }

        // Indisponibilidades (toda a barbearia ou por profissional)
        $shopOff = [];
        $staffOff = [];
        $sql = 'SELECT staff_id, starts_at, ends_at FROM time_off
                WHERE starts_at < ? AND ends_at > ? AND (staff_id IS NULL OR staff_id IN (' . $this->db->inClause($staffIds) . '))';
        foreach ($this->db->all($sql, array_merge([$rangeEnd, $rangeStart], $staffIds)) as $t) {
            $iv = [Clock::fromDb($t['starts_at'])->getTimestamp(), Clock::fromDb($t['ends_at'])->getTimestamp()];
            if ($t['staff_id'] === null) {
                $shopOff[] = $iv;
            } else {
                $staffOff[(int) $t['staff_id']][] = $iv;
            }
        }

        $day = Clock::localDayStart($fromDate);
        $end = Clock::localDayStart($toDate);
        while ($day <= $end) {
            $date = $day->format('Y-m-d');
            $slots = [];
            $wd = (int) $day->format('N');
            $h = $hours[$wd] ?? null;
            if ($date >= $today && $date <= $lastDate && $h !== null && (int) $h['is_open'] === 1) {
                $open = self::localTs($date, (string) $h['opens_at']);
                $close = self::localTs($date, (string) $h['closes_at']);
                $dayBreaks = [];
                foreach ($breaks[$wd] ?? [] as $b) {
                    $dayBreaks[] = [self::localTs($date, (string) $b['starts_at']), self::localTs($date, (string) $b['ends_at'])];
                }
                // Horários da grelha (de "step" em "step" minutos) e, além disso, o fim de cada
                // marcação existente: o cliente seguinte pode marcar logo a seguir ao anterior.
                $candidates = [];
                for ($t = $open; $t + $durSec <= $close; $t += $step * 60) {
                    $candidates[$t] = true;
                }
                foreach ($busy as $intervals) {
                    foreach ($intervals as [, $busyEnd]) {
                        if ($busyEnd > $open && $busyEnd + $durSec <= $close) {
                            $candidates[$busyEnd] = true;
                        }
                    }
                }
                ksort($candidates);
                foreach (array_keys($candidates) as $t) {
                    $tEnd = $t + $durSec;
                    if ($t < $earliest || self::overlapsAny($t, $tEnd, $dayBreaks) || self::overlapsAny($t, $tEnd, $shopOff)) {
                        continue;
                    }
                    $free = [];
                    foreach ($staffIds as $sid) {
                        if (self::overlapsAny($t, $tEnd, $staffOff[$sid] ?? [])) {
                            continue;
                        }
                        // ocupado se uma marcação existente (com o seu intervalo) toca [T, T+D+B)
                        if (self::overlapsAny($t, $tEnd + $buffer, $busy[$sid] ?? [])) {
                            continue;
                        }
                        $free[] = $sid;
                    }
                    if ($free !== []) {
                        $slots[] = [
                            'time' => (new DateTimeImmutable('@' . $t))->setTimezone(Clock::local())->format('H:i'),
                            'ts' => $t,
                            'staff' => $free,
                        ];
                    }
                }
            }
            $result[$date] = $slots;
            $day = $day->modify('+1 day');
        }
        return $result;
    }

    /**
     * Resumo de dias para o calendário: abertos/fechados e número de horários livres.
     *
     * @param list<int> $staffIds
     * @return list<array{date:string, open:bool, slots:int}>
     */
    public function daysOverview(string $fromDate, int $days, int $duration, array $staffIds): array
    {
        $days = max(1, min(62, $days));
        $to = Clock::localDayStart($fromDate)->modify('+' . ($days - 1) . ' days')->format('Y-m-d');
        $slots = $this->slotsForRange($fromDate, $to, $duration, $staffIds);
        $openDays = [];
        foreach ($this->db->all('SELECT weekday FROM business_hours WHERE is_open = 1') as $h) {
            $openDays[(int) $h['weekday']] = true;
        }
        $out = [];
        foreach ($slots as $date => $list) {
            $wd = (int) Clock::localDayStart($date)->format('N');
            $out[] = ['date' => $date, 'open' => isset($openDays[$wd]), 'slots' => count($list)];
        }
        return $out;
    }

    /** Converte "Y-m-d" + "H:i" local num timestamp (horas inexistentes avançam como no relógio). */
    private static function localTs(string $date, string $time): int
    {
        $dt = Clock::parseLocal($date, $time) ?? new DateTimeImmutable("$date $time", Clock::local());
        return $dt->getTimestamp();
    }

    /** @param list<array{0:int,1:int}> $intervals */
    private static function overlapsAny(int $start, int $end, array $intervals): bool
    {
        foreach ($intervals as [$s, $e]) {
            if ($start < $e && $s < $end) {
                return true;
            }
        }
        return false;
    }
}
