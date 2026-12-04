// Executa um script PHP local: npm run php -- caminho/script.php [args]
import { createPhp, VFS_ROOT } from './php-runtime.mjs';

const [, , script, ...args] = process.argv;
if (!script) {
  console.error('Uso: node tools/php.mjs <script.php> [args...]');
  process.exit(2);
}
const php = await createPhp(process.env.PHP_VERSION || '8.2');
const scriptPath = `${VFS_ROOT}/${script.replace(/\\/g, '/')}`;
const res = await php.cli(['php', scriptPath, ...args]);
res.stdout.pipeTo(new WritableStream({ write(c) { process.stdout.write(c); } }));
res.stderr.pipeTo(new WritableStream({ write(c) { process.stderr.write(c); } }));
const code = await res.exitCode;
await new Promise((r) => setTimeout(r, 50));
process.exit(code);
