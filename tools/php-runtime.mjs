// Ambiente PHP local (WebAssembly) usado APENAS em desenvolvimento.
// Em produção (HostGator) o site corre no PHP nativo do servidor.
import { PHP, setPhpIniEntries } from '@php-wasm/universal';
import { loadNodeRuntime, createNodeFsMountHandler } from '@php-wasm/node';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
export const VFS_ROOT = '/srv/doublea';

export async function createPhp(version = '8.2') {
  const php = new PHP(
    await loadNodeRuntime(version, { emscriptenOptions: { processId: process.pid } })
  );
  php.mkdirTree(VFS_ROOT);
  await php.mount(VFS_ROOT, createNodeFsMountHandler(ROOT));
  php.chdir(VFS_ROOT);
  await setPhpIniEntries(php, {
    display_errors: 'stderr',
    log_errors: '1',
    error_reporting: String(32767),
    'date.timezone': 'UTC',
    memory_limit: '256M',
    'session.save_path': `${VFS_ROOT}/storage/sessions`,
  });
  return php;
}
