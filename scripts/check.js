import { readdirSync } from 'node:fs';
import { join } from 'node:path';
import { spawnSync } from 'node:child_process';
let failed = false;
for (const folder of ['src','public','scripts','tests']) for (const name of readdirSync(folder)) {
  if (!name.endsWith('.js')) continue;
  const result=spawnSync(process.execPath,['--check',join(folder,name)],{ stdio:'inherit' });
  if (result.status) failed=true;
}
if (failed) process.exit(1);
console.log('JavaScript syntax checks passed.');
