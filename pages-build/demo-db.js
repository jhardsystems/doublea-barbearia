/*
 * DoubleA — base de dados de demonstração no navegador (GitHub Pages, sem servidor).
 * Corre o mesmo SQL do projeto (supabase/schema.sql + seed.sql) em PGlite (Postgres em
 * WebAssembly). As marcações ficam guardadas só neste navegador (IndexedDB) e NÃO são
 * enviadas à barbearia. Carregado a pedido por pages.js.
 */
import { PGlite } from './pglite/index.js';
import { pgcrypto } from './pglite/contrib/pgcrypto.js';
import { btree_gist } from './pglite/contrib/btree_gist.js';

const ALLOWED = ['booking_config', 'booking_days', 'booking_slots', 'create_booking', 'get_booking', 'cancel_booking', 'site_info', 'next_slots',
  // painel de demonstração (pages-build/painel.html): só existe neste navegador
  'admin_calendar', 'admin_move_booking', 'admin_walk_in', 'admin_change_status'];
let dbPromise = null;

function open(cfg) {
  if (!dbPromise) {
    dbPromise = (async () => {
      const db = await PGlite.create('idb://doublea-demo-' + cfg.demoVersion, { extensions: { pgcrypto, btree_gist } });
      const ready = (await db.query("select to_regclass('public.bookings') is not null as ok")).rows[0].ok;
      if (!ready) {
        const res = await fetch(cfg.base + '/assets/demo/demo.sql?v=' + cfg.demoVersion);
        if (!res.ok) throw new Error('demo.sql ' + res.status);
        await db.exec(await res.text());
      }
      return db;
    })();
    dbPromise.catch(() => { dbPromise = null; });
  }
  return dbPromise;
}

export async function rpc(cfg, fn, args) {
  if (!ALLOWED.includes(fn)) return { status: 404, ok: false, data: { error: 'not_found', message: 'Pedido inválido.' } };
  const db = await open(cfg);
  const keys = Object.keys(args || {});
  const sql = `select public.${fn}(${keys.map((k, i) => `${k.replace(/[^a-z_]/g, '')} => $${i + 1}`).join(', ')}) r`;
  const vals = keys.map((k) => (args[k] !== null && typeof args[k] === 'object' ? JSON.stringify(args[k]) : args[k]));
  try {
    const data = (await db.query(sql, vals)).rows[0].r;
    const status = (data && data._status) || 200;
    return { status, ok: status < 400, data };
  } catch (e) {
    console.error(e);
    return { status: 500, ok: false, data: { error: 'server_error', message: 'Ocorreu um erro inesperado. Recarrega a página e tenta novamente.' } };
  }
}
