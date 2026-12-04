// Cria (ou repõe) a conta de administrador LOCAL com uma palavra-passe aleatória,
// guardada em storage/DEV-ADMIN.txt (ficheiro ignorado pelo Git). Só para desenvolvimento.
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { ROOT } from './php-runtime.mjs';

const file = path.join(ROOT, 'storage', 'DEV-ADMIN.txt');
const email = 'admin@doublea.test';
const pw = 'dev-' + crypto.randomBytes(18).toString('base64url');
fs.mkdirSync(path.dirname(file), { recursive: true });
fs.writeFileSync(file, `Conta de administrador APENAS para desenvolvimento local (SQLite).\nEmail: ${email}\nPalavra-passe: ${pw}\nNunca usar em produção: em produção criar com php bin/create-admin.php\n`, { mode: 0o600 });
const r = spawnSync(process.execPath, [path.join(ROOT, 'tools/php.mjs'), 'bin/create-admin.php', email, 'Admin (dev)', '--password-file=storage/DEV-ADMIN.txt'], { cwd: ROOT, stdio: 'inherit' });
console.log(r.status === 0 ? `Credenciais locais em ${path.relative(ROOT, file)}` : 'Falhou a criação do administrador.');
process.exit(r.status ?? 1);
