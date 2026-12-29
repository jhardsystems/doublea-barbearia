// Testes HTTP de ponta a ponta contra o servidor local.
//   node tests/http.mjs [URL_A] [URL_B]
// URL_B (opcional) é uma segunda instância do servidor (outro processo PHP) com a MESMA base de dados,
// usada para enviar marcações verdadeiramente em simultâneo.
import fs from 'node:fs';

const A = process.argv[2] || 'http://localhost:8080';
const B = process.argv[3] || A;
let pass = 0;
const fails = [];
const ok = (cond, label) => { if (cond) pass++; else { fails.push(label); console.log('  FALHOU:', label); } };
const section = (s) => console.log('- ' + s);

class Client {
  constructor(base) { this.base = base; this.cookies = {}; this.csrf = null; }
  async req(path, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const cookie = Object.entries(this.cookies).map(([k, v]) => `${k}=${v}`).join('; ');
    if (cookie) headers.cookie = cookie;
    const res = await fetch(this.base + path, { method: opts.method || 'GET', headers, body: opts.body, redirect: 'manual' });
    for (const c of res.headers.getSetCookie?.() || []) {
      const [pair] = c.split(';');
      const i = pair.indexOf('=');
      this.cookies[pair.slice(0, i)] = pair.slice(i + 1);
    }
    const text = await res.text();
    let json = null;
    try { json = JSON.parse(text); } catch { /* html */ }
    return { status: res.status, headers: res.headers, text, json };
  }
  async config() { const r = await this.req('/api/marcacao/config'); this.csrf = r.json.csrf; return r.json; }
  book(body, { csrf = this.csrf, type = 'application/json' } = {}) {
    return this.req('/api/marcacao', { method: 'POST', headers: { 'content-type': type, 'x-csrf-token': csrf || '' }, body: typeof body === 'string' ? body : JSON.stringify(body) });
  }
  form(path, data) {
    return this.req(path, { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(data).toString() });
  }
}
const csrfFrom = (html) => (html.match(/name="_csrf" value="([a-f0-9]{64})"/) || [])[1];
let phoneSeq = 0;
const phone = () => '93' + String(1000000 + Math.floor(Math.random() * 8000000) + (phoneSeq++)).slice(0, 7);

// ---------------------------------------------------------------
section('Páginas públicas e cabeçalhos de segurança');
const anon = new Client(A);
for (const p of ['/', '/servicos', '/marcar', '/privacidade', '/sitemap.xml', '/robots.txt']) {
  const r = await anon.req(p);
  ok(r.status === 200, `${p} responde 200 (obtido ${r.status})`);
}
const home = await anon.req('/');
ok((home.headers.get('content-security-policy') || '').includes("default-src 'self'"), 'Content-Security-Policy presente');
ok(home.headers.get('x-frame-options') === 'DENY', 'X-Frame-Options: DENY');
ok(home.headers.get('x-content-type-options') === 'nosniff', 'X-Content-Type-Options: nosniff');
ok(!home.headers.get('set-cookie'), 'a página inicial não cria cookies');
ok(home.text.includes('Barbearia em Braga') || home.text.includes('barbearia em Braga'), 'título/metadados com "barbearia em Braga"');
ok((await anon.req('/nao-existe')).status === 404, 'página inexistente: 404');
ok((await anon.req('/.env')).status === 404, '.env não é servido');
ok((await anon.req('/../app/bootstrap.php')).status === 404, 'código da aplicação não é servido');
ok((await anon.req('/marcacao/ABCDEF?t=' + 'a'.repeat(48))).status === 404, 'marcação com token inválido: 404');

// ---------------------------------------------------------------
section('API de marcação: validação no servidor');
const c1 = new Client(A);
const cfg = await c1.config();
ok(cfg && cfg.services.length > 0 && /^[a-f0-9]{64}$/.test(cfg.csrf), 'configuração com serviços e token CSRF');
const svc = cfg.services[0];
const staff = cfg.staff.find((s) => s.services.includes(svc.id));
ok(!!staff, 'existe profissional para o primeiro serviço');

const days = (await c1.req(`/api/marcacao/dias?services=${svc.id}&staff=${staff.id}&days=21`)).json.days;
const freeDays = days.filter((d) => d.slots > 3);
ok(freeDays.length >= 2, 'há dias com horários livres');
const day = freeDays[freeDays.length - 1].date;
let slots = (await c1.req(`/api/marcacao/horarios?services=${svc.id}&staff=${staff.id}&date=${day}`)).json.slots.map((s) => s.time);
ok(slots.length > 3, `horários livres em ${day}`);

const good = (time, extra = {}) => ({ services: [svc.id], staff_id: String(staff.id), date: day, time, name: 'Teste HTTP', phone: phone(), email: '', notes: '', website: '', ...extra });

ok((await c1.book(good(slots[0]), { csrf: 'x'.repeat(64) })).status === 419, 'sem token CSRF válido: 419');
ok((await new Client(A).book(good(slots[0]), { csrf: '' })).status === 419, 'pedido sem sessão: 419');
ok((await c1.book('name=x', { type: 'application/x-www-form-urlencoded' })).status === 415, 'formato que não é JSON: 415');
ok((await c1.book('{isto não é json')).status === 400, 'JSON inválido: 400');
ok((await c1.book(good(slots[0], { website: 'http://spam' }))).status === 400, 'campo-armadilha preenchido: 400');
let r = await c1.book(good(slots[0], { phone: '123' }));
ok(r.status === 422 && r.json.errors.phone, 'telemóvel inválido: 422 com mensagem do campo');
r = await c1.book(good(slots[0], { name: '' }));
ok(r.status === 422 && r.json.errors.name, 'nome em falta: 422');
r = await c1.book(good(slots[0], { services: [] }));
ok(r.status === 422 && r.json.errors.services, 'sem serviços: 422');
r = await c1.book(good(slots[0], { services: ["1; DROP TABLE bookings"] }));
ok(r.status === 422, 'injeção no id de serviço recusada');
r = await c1.book(good('03:00'));
ok(r.status === 409, 'hora fora do horário: 409');
r = await c1.book(good(slots[0], { date: '2020-01-01' }));
ok(r.status === 409, 'data passada: 409');

// ---------------------------------------------------------------
section('Criar e consultar uma marcação');
r = await c1.book(good(slots[0], { name: "Inês O'Neil <b>", phone: '914000001' }));
ok(r.status === 422, 'nome com HTML recusado');
r = await c1.book(good(slots[0], { name: "Inês O'Neil", phone: '914000001' }));
ok(r.status === 201 && /^[A-Z0-9]{6}$/.test(r.json.reference), `marcação criada (${r.status})`);
const created = r.json;
const again = await c1.book(good(slots[0]));
ok(again.status === 409, 'repetir o mesmo horário e profissional: 409');
slots = (await c1.req(`/api/marcacao/horarios?services=${svc.id}&staff=${staff.id}&date=${day}`)).json.slots.map((s) => s.time);
ok(!slots.includes(created.time), 'o horário marcado deixou de aparecer');
const manage = await anon.req(created.manageUrl);
ok(manage.status === 200 && manage.text.includes(created.reference) && (manage.text.includes('Inês O&apos;Neil') || manage.text.includes('Inês O&#039;Neil')), 'página de gestão mostra a marcação com o nome escapado');
ok(manage.headers.get('cache-control')?.includes('no-store'), 'página de gestão não fica em cache');
const ics = await anon.req(created.icsUrl);
ok(ics.status === 200 && ics.text.includes('BEGIN:VEVENT') && ics.text.includes('DTSTART:'), 'ficheiro de calendário (.ics)');

section('Cancelamento pelo cliente (ligação da marcação)');
const extra = await c1.book(good(slots[1] || slots[0], { phone: '914000002' }));
ok(extra.status === 201, 'segunda marcação criada para cancelar');
const cust = new Client(A);
const mp = await cust.req(extra.json.manageUrl);
const tokenT = new URL(extra.json.manageUrl, A).searchParams.get('t');
let cr = await cust.form(`/marcacao/${extra.json.reference}/cancelar`, { _csrf: 'z'.repeat(64), t: tokenT });
ok(cr.status === 419, 'cancelar sem CSRF válido: 419');
cr = await cust.form(`/marcacao/${extra.json.reference}/cancelar`, { _csrf: csrfFrom(mp.text), t: 'a'.repeat(48) });
ok(cr.status === 404, 'cancelar com token errado: 404');
cr = await cust.form(`/marcacao/${extra.json.reference}/cancelar`, { _csrf: csrfFrom(mp.text), t: tokenT });
ok(cr.status === 303, 'cancelar com token certo');
const after = await cust.req(extra.json.manageUrl);
ok(after.text.includes('status--cancelled') && after.text.includes('foi cancelada'), 'página mostra a marcação cancelada');
const freed = (await c1.req(`/api/marcacao/horarios?services=${svc.id}&staff=${staff.id}&date=${day}`)).json.slots.map((s) => s.time);
ok(freed.includes(extra.json.time), 'o horário cancelado voltou a ficar livre');
slots = freed.filter((t) => t !== created.time);

// ---------------------------------------------------------------
section(`Marcações simultâneas (${A} e ${B})`);
let raceOk = 0;
// horas espaçadas pela duração do serviço, para que cada ronda dispute um horário independente
const toMin = (t) => +t.slice(0, 2) * 60 + +t.slice(3);
const raceTimes = [];
for (const t of [...slots].reverse()) {
  if (raceTimes.every((u) => Math.abs(toMin(u) - toMin(t)) >= svc.duration)) raceTimes.push(t);
  if (raceTimes.length === 4) break;
}
const rounds = raceTimes.length;
for (let i = 0; i < rounds; i++) {
  const t = raceTimes[i];
  const x = new Client(A), y = new Client(B);
  await Promise.all([x.config(), y.config()]);
  const [rx, ry] = await Promise.all([x.book(good(t)), y.book(good(t))]);
  const codes = [rx.status, ry.status].sort().join(',');
  if (codes === '201,409') raceOk++;
  else console.log(`    ronda ${i + 1} (${t}): ${codes}`);
}
ok(raceOk === rounds, `${raceOk}/${rounds} rondas: exatamente uma marcação aceite e a outra recusada (409)`);
const dup = (await c1.req(`/api/marcacao/horarios?services=${svc.id}&staff=${staff.id}&date=${day}`)).json.slots.map((s) => s.time);
ok(raceTimes.every((t) => !dup.includes(t)), 'horários disputados ficaram ocupados');

// ---------------------------------------------------------------
section('Painel: controlo de acesso');
const guest = new Client(A);
for (const p of ['/admin', '/admin/contabilidade', '/admin/servicos', '/admin/definicoes', '/admin/marcacoes/1']) {
  const g = await guest.req(p);
  ok(g.status === 303 && (g.headers.get('location') || '').endsWith('/admin/entrar'), `${p} sem sessão redireciona para o login`);
}
await guest.req('/admin/entrar');
const loginPage = await guest.req('/admin/entrar');
const gtok = csrfFrom(loginPage.text);
const g2 = await guest.form('/admin/servicos/guardar', { _csrf: gtok, name: 'Hack', duration_min: '30', price: '1' });
ok(g2.status === 303 && (g2.headers.get('location') || '').endsWith('/admin/entrar'), 'POST ao painel sem sessão é recusado');
ok((await guest.req('/admin')).headers.get('x-robots-tag')?.includes('noindex'), 'painel com noindex');

section('Painel: login, CSRF e alteração de estado');
const credFile = new URL('../storage/DEV-ADMIN.txt', import.meta.url);
if (!fs.existsSync(credFile)) {
  console.log('  (sem storage/DEV-ADMIN.txt: testes de login ignorados)');
} else {
  const txt = fs.readFileSync(credFile, 'utf8');
  const email = txt.match(/Email:\s*(\S+)/)[1];
  const pw = txt.match(/Palavra-passe:\s*(\S+)/)[1];
  const adm = new Client(A);
  let p = await adm.req('/admin/entrar');
  const before = adm.cookies;
  let res = await adm.form('/admin/entrar', { _csrf: 'errado', email, password: pw });
  ok(res.status === 419, 'login sem token CSRF: 419');
  p = await adm.req('/admin/entrar');
  const sidBefore = JSON.stringify(adm.cookies);
  res = await adm.form('/admin/entrar', { _csrf: csrfFrom(p.text), email, password: pw });
  ok(res.status === 303, 'login correto redireciona');
  ok(JSON.stringify(adm.cookies) !== sidBefore, 'identificador de sessão renovado no login');
  const setCookie = res.headers.get('set-cookie') || '';
  ok(/httponly/i.test(setCookie) && /samesite=lax/i.test(setCookie), 'cookie de sessão HttpOnly e SameSite=Lax');
  const ag = await adm.req(`/admin?de=${day}&ate=${day}`);
  ok(ag.status === 200 && ag.text.includes('Inês O'), 'agenda mostra a marcação criada');
  const id = (ag.text.match(new RegExp(`/admin/marcacoes/(\\d+)"[^>]*>Inês`)) || [])[1];
  ok(!!id, 'ligação para o detalhe da marcação');
  const det = await adm.req('/admin/marcacoes/' + id);
  const tok = csrfFrom(det.text);
  res = await adm.form(`/admin/marcacoes/${id}/estado`, { _csrf: 'f'.repeat(64), status: 'cancelled' });
  ok(res.status === 419, 'mudar estado sem CSRF válido: 419');
  res = await adm.form(`/admin/marcacoes/${id}/estado`, { _csrf: tok, status: 'completed' });
  ok(res.status === 303, 'marcar como concluída');
  const det2 = await adm.req('/admin/marcacoes/' + id);
  ok(det2.text.includes('a-status--completed'), 'estado guardado como concluída');
  const out = await adm.form('/admin/sair', { _csrf: csrfFrom(det2.text) });
  ok(out.status === 303, 'terminar sessão');
  ok((await adm.req('/admin')).status === 303, 'depois de sair, o painel volta a pedir login');

  section('Manter conectado');
  const form = await adm.req('/admin/entrar');
  ok(/name="remember"[^>]*checked/.test(form.text), 'opção "Manter conectado" no login');
  const inn = await adm.form('/admin/entrar', { _csrf: csrfFrom(form.text), email, password: pw, remember: '1' });
  const rc = (inn.headers.getSetCookie?.() || []).find((c) => c.includes('doublea_adm=')) || '';
  ok(/httponly/i.test(rc) && /samesite=lax/i.test(rc) && /max-age=8(64000|63999)/i.test(rc), 'cookie de 10 dias, HttpOnly e SameSite');
  const oldCsrf = csrfFrom((await adm.req('/admin/conta')).text);
  delete adm.cookies.doublea_sess; // fechar a app
  ok((await adm.req('/admin')).status === 200, 'ao reabrir vai direto para o painel');
  delete adm.cookies.doublea_sess;
  const late = await adm.form('/admin/conta', { _csrf: oldCsrf, new_password: 'a', new_password_confirm: 'b', current_password: '' });
  ok(late.status === 303 && (late.headers.get('location') || '').endsWith('/admin/conta'), 'formulário aberto antes continua a funcionar');
  await adm.form('/admin/sair', { _csrf: oldCsrf });
  delete adm.cookies.doublea_sess;
  ok((await adm.req('/admin')).status === 303, 'depois de sair, não volta a entrar sozinho');
  void before;
}

console.log(`\n${pass} verificações passaram, ${fails.length} falharam.`);
process.exit(fails.length ? 1 : 0);
