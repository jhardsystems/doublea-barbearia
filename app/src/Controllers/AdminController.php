<?php
declare(strict_types=1);

namespace DoubleA\Controllers;

use DoubleA\Accounting;
use DoubleA\Auth;
use DoubleA\BookingService;
use DoubleA\Clock;
use DoubleA\Csrf;
use DoubleA\HttpException;
use DoubleA\Notifier;
use DoubleA\Session;
use DoubleA\Settings;
use DoubleA\SlotUnavailableException;
use DoubleA\TimeOff;
use DoubleA\ValidationException;
use DoubleA\Validator;
use DoubleA\WebPush;

/** Painel administrativo. Todas as ações exigem sessão de administrador; todos os POST exigem token CSRF. */
final class AdminController extends Controller
{
    /** @var array<string,mixed>|null */
    private ?array $admin = null;

    private function guard(): void
    {
        $this->admin = $this->app->auth->current();
        if ($this->admin === null) {
            $target = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/admin'), PHP_URL_PATH);
            if ($_SERVER['REQUEST_METHOD'] === 'GET' && str_starts_with($target, base_path() . '/admin')) {
                Session::set('after_login', substr($target, strlen(base_path())));
            }
            $this->redirect('admin/entrar');
            throw new AdminRedirect();
        }
    }

    /** Executa a ação protegida; trata o redirecionamento para o login. */
    private function protect(callable $fn, bool $isPost = false): void
    {
        try {
            $this->guard();
            if ($isPost) {
                $this->requireCsrf();
            }
            $fn();
        } catch (AdminRedirect) {
            // resposta de redirecionamento já enviada
        }
    }

    /** @param array<string,mixed> $data */
    private function page(string $template, array $data = []): void
    {
        $this->view('admin/' . $template, $data + ['admin' => $this->admin, 'flash' => Session::takeFlash()], 'admin');
    }

    private function back(string $path, string $type, string $message): void
    {
        Session::flash($type, $message);
        $this->redirect($path);
    }

    // ---------------- Autenticação ----------------

    public function loginForm(): void
    {
        if ($this->app->auth->current() !== null) {
            $this->redirect('admin');
            return;
        }
        $this->view('admin/login', ['flash' => Session::takeFlash(), 'email' => '', 'remember' => true, 'error' => null], 'admin');
    }

    public function login(): void
    {
        $this->requireCsrf();
        $email = trim($this->post('email'));
        $password = $this->post('password');
        $result = $this->app->auth->attempt($email, $password, client_ip());
        if (is_string($result)) {
            app_log('warning', 'Tentativa de login falhada');
            $this->view('admin/login', ['flash' => [], 'email' => $email, 'remember' => $this->post('remember') === '1', 'error' => $result], 'admin', 401);
            return;
        }
        $after = Session::get('after_login');
        $this->app->auth->login($result, $this->post('remember') === '1');
        Session::forget('after_login');
        $dest = is_string($after) && preg_match('~^/admin(/[a-z0-9/_-]*)?$~', $after) ? ltrim($after, '/') : 'admin';
        $this->redirect($dest);
    }

    public function logout(): void
    {
        $this->requireCsrf();
        // sair neste aparelho também desliga os avisos dele (têm nomes de clientes)
        $endpoint = Session::get('push_endpoint');
        if (is_string($endpoint) && $this->app->notifier->ready()) {
            $this->app->notifier->unsubscribe('a', $endpoint);
        }
        Session::logout();
        Session::clearRememberCookie();
        Session::flash('success', 'Sessão terminada.');
        $this->redirect('admin/entrar');
    }

    // ---------------- Agenda ----------------

    public function agenda(): void
    {
        $this->protect(function () {
            $today = Clock::todayLocal();
            $from = $this->query('de', $today);
            $to = $this->query('ate', $from);
            if (!Clock::isValidDate($from)) {
                $from = $today;
            }
            if (!Clock::isValidDate($to) || $to < $from) {
                $to = $from;
            }
            // limitar o período a 62 dias para manter a página leve
            $maxTo = Clock::localDayStart($from)->modify('+61 days')->format('Y-m-d');
            if ($to > $maxTo) {
                $to = $maxTo;
            }
            $status = $this->query('estado');
            $staff = $this->query('profissional');

            $sql = 'SELECT b.*, s.name AS staff_name FROM bookings b JOIN staff s ON s.id = b.staff_id WHERE b.starts_at >= ? AND b.starts_at < ?';
            $params = [Clock::toDb(Clock::localDayStart($from)), Clock::toDb(Clock::localDayStart($to)->modify('+1 day'))];
            if (array_key_exists($status, BookingService::STATUSES)) {
                $sql .= ' AND b.status = ?';
                $params[] = $status;
            }
            if (ctype_digit($staff)) {
                $sql .= ' AND b.staff_id = ?';
                $params[] = (int) $staff;
            }
            $sql .= ' ORDER BY b.starts_at, b.id';
            $rows = $this->app->db->all($sql, $params);

            $services = [];
            if ($rows !== []) {
                $ids = array_map(static fn ($r) => (int) $r['id'], $rows);
                foreach ($this->app->db->all('SELECT booking_id, service_name FROM booking_services WHERE booking_id IN (' . $this->app->db->inClause($ids) . ') ORDER BY position', $ids) as $s) {
                    $services[(int) $s['booking_id']][] = $s['service_name'];
                }
            }
            $byDay = [];
            foreach ($rows as $r) {
                $r['service_names'] = $services[(int) $r['id']] ?? [];
                $byDay[Clock::toLocal((string) $r['starts_at'])->format('Y-m-d')][] = $r;
            }

            $this->page('agenda', [
                'title' => 'Agenda',
                'nav' => 'agenda',
                'from' => $from,
                'to' => $to,
                'status' => $status,
                'staffFilter' => $staff,
                'byDay' => $byDay,
                'total' => count($rows),
                'staffList' => $this->app->db->all('SELECT id, name FROM staff ORDER BY sort_order, id'),
                'today' => $today,
            ]);
        });
    }

    // ---------------- Calendário (grelha hora x profissional) ----------------

    public function calendar(): void
    {
        $this->protect(function () {
            $date = $this->query('dia', Clock::todayLocal());
            $this->page('calendar', [
                'title' => 'Calendário',
                'nav' => 'calendario',
                'date' => Clock::isValidDate($date) ? $date : Clock::todayLocal(),
            ]);
        });
    }

    // ---------------- Contabilidade (só leitura) ----------------

    public function accounting(): void
    {
        $this->protect(function () {
            $today = Clock::todayLocal();
            // anos fora deste intervalo são sempre engano ao escrever a data
            $valid = static fn (string $d): bool => Clock::isValidDate($d) && $d >= '2000-01-01' && $d <= '2100-12-31';
            [$from, $to] = Accounting::month($today);
            $qFrom = $this->query('de');
            $qTo = $this->query('ate', $qFrom);
            $notice = null;
            if ($valid($qFrom)) {
                $from = $qFrom;
                $to = $valid($qTo) ? $qTo : $from;
                if ($to < $from) {
                    [$from, $to] = [$to, $from];
                }
                if (Accounting::days($from, $to) > Accounting::MAX_DAYS) {
                    $to = Accounting::shift($from, Accounting::MAX_DAYS - 1);
                    $notice = 'O período máximo é de 3 anos: a data final foi ajustada.';
                }
            }
            $staffList = $this->app->db->all('SELECT id, name FROM staff ORDER BY sort_order, id');
            $staff = $this->query('profissional');
            $staffId = in_array($staff, array_map(static fn ($s) => (string) $s['id'], $staffList), true) ? (int) $staff : null;

            $n = Accounting::days($from, $to);
            $by = $this->query('por');
            if (!in_array($by, ['dia', 'semana', 'mes'], true) || ($by === 'dia' && $n > Accounting::MAX_DAILY)) {
                $by = $n <= 31 ? 'dia' : ($n <= 182 ? 'semana' : 'mes');
            }
            $month = $this->query('mes');
            $month = preg_match('/^\d{4}-\d{2}$/', $month) && $valid($month . '-01') ? $month . '-01' : ($today >= $from && $today <= $to ? $today : $from);
            [$mFrom, $mTo] = Accounting::month($month);
            $gridFrom = Accounting::week($mFrom)[0];
            $gridTo = Accounting::week($mTo)[1];

            $quick = [
                'Hoje' => [$today, $today],
                'Esta semana' => Accounting::week($today),
                'Este mês' => Accounting::month($today),
                'Este ano' => Accounting::year($today),
            ];
            $acc = $this->app->accounting;
            $around = $acc->read(min(array_column($quick, 0)), max(array_column($quick, 1)), $staffId)['days'];
            $report = $acc->read($from, $to, $staffId);
            $prev = Accounting::previous($from, $to, $today);

            $this->page('accounting', [
                'title' => 'Contabilidade',
                'nav' => 'contabilidade',
                'today' => $today,
                'from' => $from,
                'to' => $to,
                'by' => $by,
                'numDays' => $n,
                'notice' => $notice,
                'staffId' => $staffId,
                'staffList' => $staffList,
                'cards' => array_map(static fn (array $r): array => [$r[0], $r[1], Accounting::sum($around, $r[0], $r[1])], $quick),
                'report' => $report,
                'total' => Accounting::sum($report['days'], $from, $to),
                'series' => Accounting::split($report['days'], $from, $to, $by),
                'prev' => $prev,
                'prevBilled' => $prev === null ? 0 : Accounting::sum($acc->read($prev[0], $prev[1], $staffId)['days'], $prev[0], $prev[1])['billed'],
                'mFrom' => $mFrom,
                'mTo' => $mTo,
                'gridDays' => $acc->read($gridFrom, $gridTo, $staffId)['days'],
                'gridFrom' => $gridFrom,
                'gridTo' => $gridTo,
            ]);
        });
    }

    /** Pedidos JSON do calendário: sessão + CSRF obrigatórios; erros em JSON em vez de redirecionar. */
    private function api(callable $fn, bool $isPost): void
    {
        $this->admin = $this->app->auth->current();
        if ($this->admin === null) {
            $this->json(['error' => 'unauthorized', 'message' => 'A sessão terminou. Recarrega a página e entra novamente.'], 401);
            return;
        }
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? null);
        if ($isPost && !Csrf::check(is_string($token) ? $token : null)) {
            $this->json(['error' => 'csrf', 'message' => 'A página expirou. Recarrega e tenta novamente.'], 419);
            return;
        }
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->json(['error' => 'validation', 'message' => $e->errors !== [] ? implode(' ', $e->errors) : $e->getMessage(), 'errors' => $e->errors], 422);
        } catch (SlotUnavailableException $e) {
            $this->json(['error' => 'conflict', 'message' => $e->getMessage()], 409);
        }
    }

    public function calendarDay(): void
    {
        $this->api(function () {
            $date = $this->query('dia', Clock::todayLocal());
            if (!Clock::isValidDate($date)) {
                throw new ValidationException(['dia' => 'Data inválida.']);
            }
            $this->json($this->app->calendar->day($date));
        }, false);
    }

    /** @param array<string,string> $p */
    public function calendarMove(array $p): void
    {
        $this->api(function () use ($p) {
            $staff = $this->post('staff_id');
            if (!ctype_digit($staff)) {
                throw new ValidationException(['staff_id' => 'Escolhe o profissional.']);
            }
            $before = $this->app->bookings->find((int) $p['id']);
            $res = $this->app->calendar->move((int) $p['id'], $this->post('date'), $this->post('time'), (int) $staff, $this->post('force') === '1');
            if ($res['warnings'] === [] && $before !== null) {
                $res['notified'] = $this->app->notifier->bookingMoved($before, (array) $this->app->bookings->find((int) $p['id']));
            }
            $this->json($res, $res['warnings'] !== [] ? 202 : 200);
        }, true);
    }

    /** Muda o estado e avisa o cliente. @return array{0: ?string, 1: bool} [erro, cliente avisado] */
    private function changeStatus(int $id, string $to): array
    {
        $before = $this->app->bookings->find($id);
        $err = $this->app->bookings->changeStatus($id, $to);
        if ($err !== null || $before === null) {
            return [$err, false];
        }
        return [null, $this->app->notifier->bookingStatusChanged($before, (array) $this->app->bookings->find($id))];
    }

    /** @param array<string,string> $p */
    public function calendarStatus(array $p): void
    {
        $this->api(function () use ($p) {
            [$err, $notified] = $this->changeStatus((int) $p['id'], $this->post('status'));
            if ($err !== null) {
                throw new ValidationException(['status' => $err]);
            }
            $this->json(['ok' => true, 'notified' => $notified]);
        }, true);
    }

    public function calendarWalkIn(): void
    {
        $this->api(function () {
            $in = [
                'services' => is_array($_POST['services'] ?? null) ? $_POST['services'] : [],
                'staff_id' => $this->post('staff_id'),
                'date' => $this->post('date'),
                'time' => $this->post('time'),
                'name' => $this->post('name'),
                'phone' => $this->post('phone'),
                'notes' => $this->post('notes'),
            ];
            $res = $this->app->calendar->walkIn($in, $this->post('force') === '1');
            if (isset($res['booking'])) {
                $res['notified'] = $this->app->notifier->bookingAdded((array) $this->app->bookings->find((int) $res['booking']['id']));
            }
            $this->json($res, $res['warnings'] !== [] ? 202 : 201);
        }, true);
    }

    /** @param array<string,string> $p */
    public function bookingShow(array $p): void
    {
        $this->protect(function () use ($p) {
            $b = $this->app->bookings->find((int) $p['id']);
            if ($b === null) {
                throw new HttpException(404);
            }
            $this->page('booking', ['title' => 'Marcação ' . $b['reference'], 'nav' => 'agenda', 'b' => $b]);
        });
    }

    /** @param array<string,string> $p */
    public function bookingStatus(array $p): void
    {
        $this->protect(function () use ($p) {
            $id = (int) $p['id'];
            [$err, $notified] = $this->changeStatus($id, $this->post('status'));
            $ret = $this->post('return');
            $dest = preg_match('~^admin(\?[a-z0-9=&_%-]*)?$~i', $ret) ? $ret : 'admin/marcacoes/' . $id;
            $this->back($dest, $err ? 'error' : 'success', $err ?? ('Estado da marcação atualizado.' . ($notified ? ' O cliente vai receber um aviso.' : '')));
        }, true);
    }

    /** @param array<string,string> $p */
    public function bookingNotes(array $p): void
    {
        $this->protect(function () use ($p) {
            $id = (int) $p['id'];
            $notes = Validator::cleanText($this->post('admin_notes'), true);
            if (mb_strlen($notes) > 500) {
                $this->back('admin/marcacoes/' . $id, 'error', 'As notas internas podem ter até 500 caracteres.');
                return;
            }
            $this->app->db->update('bookings', ['admin_notes' => $notes === '' ? null : $notes, 'updated_at' => Clock::nowDb()], ['id' => $id]);
            $this->back('admin/marcacoes/' . $id, 'success', 'Notas guardadas.');
        }, true);
    }

    // ---------------- App e avisos ----------------

    public function app(): void
    {
        $this->protect(function () {
            $key = $this->app->notifier->publicKey();
            $this->page('app', [
                'title' => 'App e avisos',
                'nav' => 'app',
                'pushKey' => $key,
                'devices' => $key === null ? [] : $this->app->notifier->devices(Notifier::adminAudience((int) $this->admin['id'])),
                'reminder' => $this->app->settings->get('reminder_min'),
                'reminderRun' => Notifier::lastReminderRun(),
            ]);
        });
    }

    public function reminderSave(): void
    {
        $this->protect(function () {
            [$values, $errors] = Settings::validate($_POST, 'avisos');
            if ($errors !== []) {
                $this->back('admin/app#lembrete', 'error', implode(' ', $errors));
                return;
            }
            $this->app->settings->save($values);
            $this->back('admin/app#lembrete', 'success', $values['reminder_min'] === '0'
                ? 'O lembrete ao cliente ficou desligado.'
                : 'Guardado: o cliente é lembrado ' . Settings::FIELDS['reminder_min']['options'][$values['reminder_min']] . '.');
        }, true);
    }

    /** @param array<string,string> $p */
    public function deviceDelete(array $p): void
    {
        $this->protect(function () use ($p) {
            if ($this->app->notifier->ready()) {
                $this->app->notifier->removeDevice(Notifier::adminAudience((int) $this->admin['id']), (int) $p['id']);
            }
            $this->back('admin/app', 'success', 'Esse aparelho deixou de receber avisos.');
        }, true);
    }

    public function pushSubscribe(): void
    {
        $this->api(function () {
            $sub = WebPush::parseSubscription($this->jsonBody()['subscription'] ?? null);
            if ($sub === null || !$this->app->notifier->ready()) {
                throw new ValidationException(['form' => 'Este navegador não permitiu ligar os avisos.']);
            }
            $this->app->notifier->subscribe(Notifier::adminAudience((int) $this->admin['id']), $sub, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            Session::set('push_endpoint', hash('sha256', $sub['endpoint']));
            $this->json(['ok' => true]);
        }, true);
    }

    public function pushUnsubscribe(): void
    {
        $this->api(function () {
            $endpoint = $this->jsonBody()['endpoint'] ?? null;
            if (is_string($endpoint) && $this->app->notifier->ready()) {
                $this->app->notifier->unsubscribe('a', hash('sha256', $endpoint));
            }
            Session::forget('push_endpoint');
            $this->json(['ok' => true]);
        }, true);
    }

    public function pushTest(): void
    {
        $this->api(function () {
            $endpoint = $this->jsonBody()['endpoint'] ?? null;
            $sent = is_string($endpoint) && $this->app->notifier->ready()
                && $this->app->notifier->test(Notifier::adminAudience((int) $this->admin['id']), hash('sha256', $endpoint));
            if (!$sent) {
                throw new ValidationException(['form' => 'Liga primeiro os avisos neste aparelho.']);
            }
            $this->json(['ok' => true]);
        }, true);
    }

    // ---------------- Serviços ----------------

    public function services(): void
    {
        $this->protect(function () {
            $this->page('services', [
                'title' => 'Serviços',
                'nav' => 'servicos',
                'services' => $this->app->db->all('SELECT * FROM services ORDER BY sort_order, id'),
            ]);
        });
    }

    /** @param array<string,string> $p */
    public function serviceForm(array $p = []): void
    {
        $this->protect(function () use ($p) {
            $svc = null;
            if (isset($p['id'])) {
                $svc = $this->app->db->one('SELECT * FROM services WHERE id = ?', [(int) $p['id']]);
                if ($svc === null) {
                    throw new HttpException(404);
                }
                $svc['staff_ids'] = array_map('intval', array_column($this->app->db->all('SELECT staff_id FROM staff_services WHERE service_id = ?', [(int) $svc['id']]), 'staff_id'));
            }
            $this->page('service-form', [
                'title' => $svc ? 'Editar serviço' : 'Novo serviço',
                'nav' => 'servicos',
                'svc' => $svc ?? ['id' => null, 'name' => '', 'description' => '', 'duration_min' => 30, 'price_cents' => 0, 'price_from' => 0, 'is_featured' => 0, 'is_active' => 1, 'is_placeholder' => 0, 'sort_order' => 100, 'staff_ids' => array_map('intval', array_column($this->app->db->all('SELECT id FROM staff'), 'id'))],
                'staffList' => $this->app->db->all('SELECT id, name, is_active FROM staff ORDER BY sort_order, id'),
                'errors' => [],
            ]);
        });
    }

    public function serviceSave(): void
    {
        $this->protect(function () {
            $id = ctype_digit($this->post('id')) ? (int) $this->post('id') : null;
            $errors = [];
            $name = Validator::cleanText($this->post('name'));
            $desc = Validator::cleanText($this->post('description'), true);
            $durationRaw = $this->post('duration_min');
            $priceCents = Validator::parsePriceToCents($this->post('price'));
            $sort = $this->post('sort_order', '100');

            if ($name === '' || mb_strlen($name) > 120) {
                $errors['name'] = 'Indica um nome com até 120 caracteres.';
            }
            if (mb_strlen($desc) > 400) {
                $errors['description'] = 'A descrição pode ter até 400 caracteres.';
            }
            if (!ctype_digit($durationRaw) || (int) $durationRaw < 5 || (int) $durationRaw > 480) {
                $errors['duration_min'] = 'Indica uma duração entre 5 e 480 minutos.';
            }
            if ($priceCents === null) {
                $errors['price'] = 'Indica o preço em euros, por exemplo 15 ou 12,50.';
            }
            if (!preg_match('/^-?\d{1,6}$/', $sort)) {
                $errors['sort_order'] = 'Indica um número inteiro.';
            }
            $staffIds = array_values(array_filter(array_map('intval', (array) ($_POST['staff_ids'] ?? [])), static fn ($v) => $v > 0));

            $data = [
                'name' => $name,
                'description' => $desc,
                'duration_min' => (int) $durationRaw,
                'price_cents' => (int) $priceCents,
                'price_from' => isset($_POST['price_from']) ? 1 : 0,
                'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
                'is_active' => isset($_POST['is_active']) ? 1 : 0,
                'is_placeholder' => isset($_POST['is_placeholder']) ? 1 : 0,
                'sort_order' => (int) $sort,
            ];

            if ($errors !== []) {
                $this->page('service-form', [
                    'title' => $id ? 'Editar serviço' : 'Novo serviço',
                    'nav' => 'servicos',
                    'svc' => $data + ['id' => $id, 'staff_ids' => $staffIds, 'price_raw' => $this->post('price')],
                    'staffList' => $this->app->db->all('SELECT id, name, is_active FROM staff ORDER BY sort_order, id'),
                    'errors' => $errors,
                ]);
                return;
            }

            $this->app->db->transaction(function ($db) use (&$id, $data, $staffIds) {
                $now = Clock::nowDb();
                if ($id !== null) {
                    if ($db->update('services', $data + ['updated_at' => $now], ['id' => $id]) === 0 && $db->value('SELECT 1 FROM services WHERE id = ?', [$id]) === null) {
                        throw new HttpException(404);
                    }
                } else {
                    $id = $db->insert('services', $data + ['created_at' => $now, 'updated_at' => $now]);
                }
                $db->run('DELETE FROM staff_services WHERE service_id = ?', [$id]);
                foreach ($staffIds as $sid) {
                    if ($db->value('SELECT 1 FROM staff WHERE id = ?', [$sid]) !== null) {
                        $db->insert('staff_services', ['staff_id' => $sid, 'service_id' => $id]);
                    }
                }
            });
            $warn = $staffIds === [] ? ' Atenção: nenhum profissional faz este serviço, por isso não aparece horas livres para ele.' : '';
            $this->back('admin/servicos', $warn ? 'warning' : 'success', 'Serviço guardado.' . $warn);
        }, true);
    }

    /** @param array<string,string> $p */
    public function serviceDelete(array $p): void
    {
        $this->protect(function () use ($p) {
            $id = (int) $p['id'];
            // As marcações guardam uma cópia do nome/preço; apagar o serviço não as altera.
            $this->app->db->run('DELETE FROM services WHERE id = ?', [$id]);
            $this->back('admin/servicos', 'success', 'Serviço apagado. As marcações existentes mantêm o registo do serviço.');
        }, true);
    }

    // ---------------- Profissionais ----------------

    public function staff(): void
    {
        $this->protect(function () {
            $this->page('staff', [
                'title' => 'Profissionais',
                'nav' => 'profissionais',
                'staff' => $this->app->db->all('SELECT s.*, (SELECT COUNT(*) FROM staff_services ss WHERE ss.staff_id = s.id) AS n_services FROM staff s ORDER BY sort_order, id'),
                'selectionEnabled' => $this->app->settings->bool('staff_selection_enabled'),
            ]);
        });
    }

    /** @param array<string,string> $p */
    public function staffForm(array $p = []): void
    {
        $this->protect(function () use ($p) {
            $st = null;
            if (isset($p['id'])) {
                $st = $this->app->db->one('SELECT * FROM staff WHERE id = ?', [(int) $p['id']]);
                if ($st === null) {
                    throw new HttpException(404);
                }
                $st['service_ids'] = array_map('intval', array_column($this->app->db->all('SELECT service_id FROM staff_services WHERE staff_id = ?', [(int) $st['id']]), 'service_id'));
            }
            $this->page('staff-form', [
                'title' => $st ? 'Editar profissional' : 'Novo profissional',
                'nav' => 'profissionais',
                'st' => $st ?? ['id' => null, 'name' => '', 'role_title' => '', 'bio' => '', 'is_active' => 1, 'is_placeholder' => 0, 'sort_order' => 100, 'service_ids' => array_map('intval', array_column($this->app->db->all('SELECT id FROM services'), 'id'))],
                'services' => $this->app->db->all('SELECT id, name, is_active FROM services ORDER BY sort_order, id'),
                'errors' => [],
            ]);
        });
    }

    public function staffSave(): void
    {
        $this->protect(function () {
            $id = ctype_digit($this->post('id')) ? (int) $this->post('id') : null;
            $errors = [];
            $name = Validator::cleanText($this->post('name'));
            $role = Validator::cleanText($this->post('role_title'));
            $bio = Validator::cleanText($this->post('bio'), true);
            $sort = $this->post('sort_order', '100');
            if ($name === '' || mb_strlen($name) > 80) {
                $errors['name'] = 'Indica um nome com até 80 caracteres.';
            }
            if (mb_strlen($role) > 80) {
                $errors['role_title'] = 'Máximo de 80 caracteres.';
            }
            if (mb_strlen($bio) > 400) {
                $errors['bio'] = 'Máximo de 400 caracteres.';
            }
            if (!preg_match('/^-?\d{1,6}$/', $sort)) {
                $errors['sort_order'] = 'Indica um número inteiro.';
            }
            $serviceIds = array_values(array_filter(array_map('intval', (array) ($_POST['service_ids'] ?? [])), static fn ($v) => $v > 0));
            $data = [
                'name' => $name,
                'role_title' => $role,
                'bio' => $bio,
                'is_active' => isset($_POST['is_active']) ? 1 : 0,
                'is_placeholder' => isset($_POST['is_placeholder']) ? 1 : 0,
                'sort_order' => (int) $sort,
            ];
            if ($errors !== []) {
                $this->page('staff-form', [
                    'title' => $id ? 'Editar profissional' : 'Novo profissional',
                    'nav' => 'profissionais',
                    'st' => $data + ['id' => $id, 'service_ids' => $serviceIds],
                    'services' => $this->app->db->all('SELECT id, name, is_active FROM services ORDER BY sort_order, id'),
                    'errors' => $errors,
                ]);
                return;
            }
            $this->app->db->transaction(function ($db) use (&$id, $data, $serviceIds) {
                $now = Clock::nowDb();
                if ($id !== null) {
                    if ($db->value('SELECT 1 FROM staff WHERE id = ?', [$id]) === null) {
                        throw new HttpException(404);
                    }
                    $db->update('staff', $data + ['updated_at' => $now], ['id' => $id]);
                } else {
                    $id = $db->insert('staff', $data + ['created_at' => $now, 'updated_at' => $now]);
                }
                $db->run('DELETE FROM staff_services WHERE staff_id = ?', [$id]);
                foreach ($serviceIds as $sid) {
                    if ($db->value('SELECT 1 FROM services WHERE id = ?', [$sid]) !== null) {
                        $db->insert('staff_services', ['staff_id' => $id, 'service_id' => $sid]);
                    }
                }
            });
            $this->back('admin/profissionais', 'success', 'Profissional guardado.');
        }, true);
    }

    /** @param array<string,string> $p */
    public function staffDelete(array $p): void
    {
        $this->protect(function () use ($p) {
            $id = (int) $p['id'];
            $has = (int) $this->app->db->value('SELECT COUNT(*) FROM bookings WHERE staff_id = ?', [$id]);
            if ($has > 0) {
                $this->back('admin/profissionais', 'error', 'Este profissional tem marcações registadas e não pode ser apagado. Desativa-o em vez disso: deixa de aparecer no site e de receber marcações.');
                return;
            }
            $this->app->db->run('DELETE FROM staff WHERE id = ?', [$id]);
            $this->back('admin/profissionais', 'success', 'Profissional apagado.');
        }, true);
    }

    // ---------------- Horário e pausas ----------------

    public function hours(): void
    {
        $this->protect(function () {
            $hours = [];
            foreach ($this->app->db->all('SELECT * FROM business_hours') as $h) {
                $hours[(int) $h['weekday']] = $h;
            }
            $this->page('hours', [
                'title' => 'Horário',
                'nav' => 'horario',
                'hours' => $hours,
                'breaks' => $this->app->db->all('SELECT * FROM breaks ORDER BY weekday, starts_at'),
                'errors' => [],
            ]);
        });
    }

    public function hoursSave(): void
    {
        $this->protect(function () {
            $rows = [];
            $errors = [];
            for ($d = 1; $d <= 7; $d++) {
                $open = isset($_POST['open'][$d]);
                $o = (string) ($_POST['opens'][$d] ?? '09:00');
                $c = (string) ($_POST['closes'][$d] ?? '19:00');
                if (!Validator::isTime($o) || !Validator::isTime($c)) {
                    $errors[] = PT_WEEKDAYS[$d] . ': horas inválidas (usa o formato 09:30).';
                } elseif ($open && $c <= $o) {
                    $errors[] = PT_WEEKDAYS[$d] . ': a hora de fecho tem de ser depois da abertura.';
                }
                $rows[$d] = ['is_open' => $open ? 1 : 0, 'opens_at' => $o, 'closes_at' => $c];
            }
            if ($errors !== []) {
                $this->back('admin/horario', 'error', implode(' ', $errors));
                return;
            }
            $this->app->db->transaction(function ($db) use ($rows) {
                foreach ($rows as $d => $r) {
                    $db->run('DELETE FROM business_hours WHERE weekday = ?', [$d]);
                    $db->insert('business_hours', ['weekday' => $d] + $r);
                }
            });
            $this->back('admin/horario', 'success', 'Horário guardado. As marcações já feitas não foram alteradas.');
        }, true);
    }

    public function breakAdd(): void
    {
        $this->protect(function () {
            $days = array_values(array_filter(array_map('intval', (array) ($_POST['weekdays'] ?? [])), static fn ($d) => $d >= 1 && $d <= 7));
            $s = $this->post('starts_at');
            $e = $this->post('ends_at');
            $label = Validator::cleanText($this->post('label'));
            if ($days === [] || !Validator::isTime($s) || !Validator::isTime($e) || $e <= $s || mb_strlen($label) > 80) {
                $this->back('admin/horario', 'error', 'Pausa não adicionada: escolhe pelo menos um dia e uma hora de fim depois da hora de início.');
                return;
            }
            foreach ($days as $d) {
                $this->app->db->insert('breaks', ['weekday' => $d, 'starts_at' => $s, 'ends_at' => $e, 'label' => $label]);
            }
            $this->back('admin/horario', 'success', 'Pausa adicionada.');
        }, true);
    }

    /** @param array<string,string> $p */
    public function breakDelete(array $p): void
    {
        $this->protect(function () use ($p) {
            $this->app->db->run('DELETE FROM breaks WHERE id = ?', [(int) $p['id']]);
            $this->back('admin/horario', 'success', 'Pausa removida.');
        }, true);
    }

    // ---------------- Indisponibilidades ----------------

    public function timeOff(): void
    {
        $this->protect(function () {
            $rows = $this->app->db->all(
                'SELECT t.*, s.name AS staff_name FROM time_off t LEFT JOIN staff s ON s.id = t.staff_id WHERE t.ends_at >= ? ORDER BY t.starts_at',
                [Clock::nowDb()]
            );
            $this->page('timeoff', [
                'title' => 'Indisponibilidades',
                'nav' => 'indisponibilidades',
                'rows' => $rows,
                'staffList' => $this->app->db->all('SELECT id, name FROM staff WHERE is_active = 1 ORDER BY sort_order, id'),
                'today' => Clock::todayLocal(),
            ]);
        });
    }

    public function timeOffAdd(): void
    {
        $this->protect(function () {
            $staff = $this->post('staff_id');
            $staffId = ctype_digit($staff) ? (int) $staff : null;
            $mode = $this->post('mode', isset($_POST['all_day']) ? 'full' : 'range');
            $sd = $this->post('start_date');
            $ed = $this->post('end_date', $sd);
            $periods = TimeOff::periods($mode, $sd, $ed, $this->post('start_time'), $this->post('end_time'), isset($_POST['until_close']));
            $reason = Validator::cleanText($this->post('reason'));
            if ($periods === null || mb_strlen($reason) > 160) {
                $this->back('admin/indisponibilidades', 'error', 'Indisponibilidade não adicionada: confirma as datas e horas (o fim tem de ser depois do início, até ' . TimeOff::MAX_DAYS . ' dias).');
                return;
            }
            if ($staffId !== null && $this->app->db->value('SELECT 1 FROM staff WHERE id = ?', [$staffId]) === null) {
                $this->back('admin/indisponibilidades', 'error', 'Profissional inválido.');
                return;
            }
            $conflicts = 0;
            foreach ($periods as [$start, $end]) {
                $this->app->db->insert('time_off', [
                    'staff_id' => $staffId,
                    'starts_at' => Clock::toDb($start),
                    'ends_at' => Clock::toDb($end),
                    'reason' => $reason,
                    'created_at' => Clock::nowDb(),
                ]);
                $conflicts += (int) $this->app->db->value(
                    "SELECT COUNT(*) FROM bookings WHERE status IN ('pending','confirmed','completed') AND starts_at < ? AND ends_at > ?" . ($staffId !== null ? ' AND staff_id = ?' : ''),
                    array_merge([Clock::toDb($end), Clock::toDb($start)], $staffId !== null ? [$staffId] : [])
                );
            }
            $msg = count($periods) > 1
                ? sprintf('%d pausas registadas (uma por dia). Esses horários deixam de aparecer para marcação.', count($periods))
                : 'Indisponibilidade registada. Esse período deixa de aparecer para marcação.';
            if ($conflicts > 0) {
                $msg .= sprintf(' Atenção: já existem %d marcação(ões) nesse período — contacta os clientes e cancela-as na agenda, se necessário.', $conflicts);
            }
            $this->back('admin/indisponibilidades', $conflicts > 0 ? 'warning' : 'success', $msg);
        }, true);
    }

    /** @param array<string,string> $p */
    public function timeOffDelete(array $p): void
    {
        $this->protect(function () use ($p) {
            $this->app->db->run('DELETE FROM time_off WHERE id = ?', [(int) $p['id']]);
            $this->back('admin/indisponibilidades', 'success', 'Indisponibilidade removida.');
        }, true);
    }

    // ---------------- Definições ----------------

    public function settings(): void
    {
        $this->protect(function () {
            $this->page('settings', [
                'title' => 'Definições',
                'nav' => 'definicoes',
                'values' => $this->app->settings->all(),
                'errors' => [],
                'group' => null,
            ]);
        });
    }

    /** @param array<string,string> $p */
    public function settingsSave(array $p): void
    {
        $this->protect(function () use ($p) {
            [$values, $errors] = Settings::validate($_POST, $p['group']);
            if ($errors !== []) {
                $this->page('settings', [
                    'title' => 'Definições',
                    'nav' => 'definicoes',
                    'values' => $values + $this->app->settings->all(),
                    'errors' => $errors,
                    'group' => $p['group'],
                ]);
                return;
            }
            $this->app->settings->save($values);
            $this->back('admin/definicoes#' . $p['group'], 'success', Settings::GROUPS[$p['group']] . ': alterações guardadas.');
        }, true);
    }

    // ---------------- Conta ----------------

    public function account(): void
    {
        $this->protect(function () {
            $this->page('account', ['title' => 'A minha conta', 'nav' => 'conta']);
        });
    }

    public function accountSave(): void
    {
        $this->protect(function () {
            $new = $this->post('new_password');
            if ($new !== $this->post('new_password_confirm')) {
                $this->back('admin/conta', 'error', 'A confirmação não coincide com a nova palavra-passe.');
                return;
            }
            $err = $this->app->auth->changePassword((int) $this->admin['id'], $this->post('current_password'), $new);
            if ($err === null) {
                $this->app->auth->renewAfterPasswordChange((int) $this->admin['id']); // novo identificador de sessão
            }
            $this->back('admin/conta', $err ? 'error' : 'success', $err ?? 'Palavra-passe alterada.');
        }, true);
    }
}

/** @internal Interrompe a ação depois de enviar o redirecionamento para o login. */
final class AdminRedirect extends \RuntimeException
{
}
