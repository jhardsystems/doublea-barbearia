<?php
declare(strict_types=1);

namespace DoubleA\Controllers;

use DoubleA\Availability;
use DoubleA\BookingService;
use DoubleA\Clock;
use DoubleA\Csrf;
use DoubleA\SlotUnavailableException;
use DoubleA\ValidationException;

/** API JSON usada pelo assistente de marcação (public/assets/js/booking.js). */
final class ApiController extends Controller
{
    public function config(): void
    {
        $db = $this->app->db;
        $settings = $this->app->settings;
        $services = $db->all('SELECT id, name, description, duration_min, price_cents, price_from, is_placeholder FROM services WHERE is_active = 1 ORDER BY sort_order, id');
        $staffEnabled = $settings->bool('staff_selection_enabled');
        $staff = [];
        if ($staffEnabled) {
            $links = [];
            foreach ($db->all('SELECT staff_id, service_id FROM staff_services') as $l) {
                $links[(int) $l['staff_id']][] = (int) $l['service_id'];
            }
            foreach ($db->all('SELECT id, name, role_title, is_placeholder FROM staff WHERE is_active = 1 ORDER BY sort_order, id') as $s) {
                $staff[] = [
                    'id' => (int) $s['id'],
                    'name' => $s['name'],
                    'role' => $s['role_title'],
                    'placeholder' => (bool) $s['is_placeholder'],
                    'services' => $links[(int) $s['id']] ?? [],
                ];
            }
        }
        $this->json([
            'csrf' => Csrf::token(),
            'today' => Clock::todayLocal(),
            'timezone' => Clock::LOCAL_TZ,
            'maxAdvanceDays' => $settings->int('max_advance_days'),
            'maxServices' => Availability::MAX_SERVICES,
            'staffSelection' => $staffEnabled,
            'autoConfirm' => $settings->bool('auto_confirm'),
            'services' => array_map(static fn ($s) => [
                'id' => (int) $s['id'],
                'name' => $s['name'],
                'description' => $s['description'],
                'duration' => (int) $s['duration_min'],
                'durationLabel' => BookingService::formatDuration((int) $s['duration_min']),
                'price' => (int) $s['price_cents'],
                'priceLabel' => money((int) $s['price_cents'], (bool) $s['price_from']),
                'priceFrom' => (bool) $s['price_from'],
                'placeholder' => (bool) $s['is_placeholder'],
            ], $services),
            'staff' => $staff,
            'policies' => [
                'cancellation' => $settings->get('cancellation_policy'),
                'change' => $settings->get('change_policy'),
                'late' => $settings->get('late_policy'),
            ],
        ]);
    }

    public function days(): void
    {
        $ctx = $this->context();
        if ($ctx === null) {
            return;
        }
        $from = $this->query('from', Clock::todayLocal());
        if (!Clock::isValidDate($from)) {
            $this->json(['error' => 'validation', 'message' => 'Data inválida.'], 422);
            return;
        }
        if ($from < Clock::todayLocal()) {
            $from = Clock::todayLocal();
        }
        $days = (int) $this->query('days', '14');
        $this->json([
            'days' => $this->app->availability->daysOverview($from, $days, $ctx['duration'], $ctx['staffIds']),
            'duration' => $ctx['duration'],
        ]);
    }

    public function slots(): void
    {
        $ctx = $this->context();
        if ($ctx === null) {
            return;
        }
        $date = $this->query('date');
        if (!Clock::isValidDate($date)) {
            $this->json(['error' => 'validation', 'message' => 'Escolhe uma data válida.'], 422);
            return;
        }
        $slots = $this->app->availability->slotsForRange($date, $date, $ctx['duration'], $ctx['staffIds'])[$date] ?? [];
        $this->json([
            'date' => $date,
            'label' => pt_long_date(Clock::localDayStart($date)),
            'timezone' => Clock::LOCAL_TZ,
            'slots' => array_map(static fn ($s) => ['time' => $s['time']], $slots),
        ]);
    }

    public function create(): void
    {
        $this->requireCsrf();
        $ctype = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (!str_starts_with($ctype, 'application/json')) {
            $this->json(['error' => 'bad_request', 'message' => 'Pedido inválido.'], 415);
            return;
        }
        $raw = file_get_contents('php://input', false, null, 0, 20000);
        try {
            $in = json_decode((string) $raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $in = null;
        }
        if (!is_array($in)) {
            $this->json(['error' => 'bad_request', 'message' => 'Pedido inválido.'], 400);
            return;
        }
        // Campo-armadilha para robôs: invisível para pessoas
        if (!empty($in['website'])) {
            $this->json(['error' => 'bad_request', 'message' => 'Não foi possível concluir a marcação.'], 400);
            return;
        }

        try {
            $res = $this->app->bookings->create($in, client_ip());
        } catch (ValidationException $e) {
            $this->json(['error' => $e->kind, 'message' => $e->getMessage(), 'errors' => $e->errors], $e->kind === 'rate_limited' ? 429 : 422);
            return;
        } catch (SlotUnavailableException $e) {
            $this->json(['error' => 'slot_unavailable', 'message' => $e->getMessage()], 409);
            return;
        }

        $b = $res['booking'];
        $this->app->notifier->bookingCreated($b);
        $this->app->notifier->bookingConfirmation($b);
        $start = BookingService::startLocal($b);
        $manage = url('marcacao/' . $b['reference'], ['t' => $res['token']]);
        $this->json([
            'reference' => $b['reference'],
            'status' => $b['status'],
            'statusLabel' => BookingService::STATUSES[$b['status']],
            'dateLabel' => pt_long_date($start),
            'time' => $start->format('H:i'),
            'endTime' => Clock::toLocal((string) $b['ends_at'])->format('H:i'),
            'staff' => $b['staff_name'],
            'services' => array_map(static fn ($s) => ['name' => $s['service_name'], 'durationLabel' => duration((int) $s['duration_min']), 'priceLabel' => money((int) $s['price_cents'])], $b['services']),
            'totalLabel' => money((int) $b['total_price_cents']),
            'durationLabel' => duration((int) $b['total_duration_min']),
            'manageUrl' => $manage,
            'lookupUrl' => url('consultar'),
            'icsUrl' => url('marcacao/' . $b['reference'] . '/calendario.ics', ['t' => $res['token']]),
            'canCancelOnline' => $this->app->settings->bool('allow_customer_cancel'),
            'cancelMinHours' => $this->app->settings->int('cancel_min_hours'),
        ], 201);
    }

    /**
     * Lê os serviços e o profissional da query string e devolve a duração e os profissionais elegíveis.
     *
     * @return array{duration:int, staffIds:list<int>}|null
     */
    private function context(): ?array
    {
        $ids = array_filter(explode(',', $this->query('services')), static fn ($v) => $v !== '');
        try {
            $services = $this->app->availability->resolveServices($ids);
        } catch (ValidationException $e) {
            $this->json(['error' => 'validation', 'message' => (array_values($e->errors)[0] ?? $e->getMessage())], 422);
            return null;
        }
        $staffParam = $this->query('staff', 'any');
        $staffId = null;
        if ($this->app->settings->bool('staff_selection_enabled') && $staffParam !== 'any' && $staffParam !== '') {
            if (!ctype_digit($staffParam)) {
                $this->json(['error' => 'validation', 'message' => 'Profissional inválido.'], 422);
                return null;
            }
            $staffId = (int) $staffParam;
        }
        $serviceIds = array_map(static fn ($s) => (int) $s['id'], $services);
        $staff = $this->app->availability->eligibleStaff($serviceIds, $staffId);
        return [
            'duration' => Availability::totalDuration($services),
            'staffIds' => array_map(static fn ($s) => (int) $s['id'], $staff),
        ];
    }
}
